<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CustomerJourneyReportController extends Controller
{
    private const TABLE = 'customer_journey_events';
    private const TZ = 'Asia/Karachi';
    private const EVENTS = [
        'product_viewed' => 'Product views',
        'add_to_cart_clicked' => 'Add to Cart clicks',
        'cart_product_added' => 'Successful cart adds (browser)',
        'add_to_cart' => 'Successful cart adds (server)',
        'buy_now_clicked' => 'Buy Now clicks',
        'buy_now' => 'Buy Now completed (server)',
        'checkout_initiated' => 'Checkout page opened',
        'checkout_cart_opened' => 'Checkout opened with items',
        'checkout_validation_failed' => 'Checkout form validation failures',
        'checkout_error' => 'Backend checkout errors',
        'order_placed' => 'Tracked orders placed',
    ];

    public function __invoke(Request $request)
    {
        $input = $request->validate([
            'period' => 'nullable|in:today,yesterday,7,30,custom',
            'from' => 'required_if:period,custom|nullable|date_format:Y-m-d',
            'to' => 'required_if:period,custom|nullable|date_format:Y-m-d|after_or_equal:from',
            'session' => ['nullable', 'regex:/^[a-f0-9]{64}$/D'],
            'test_mode' => 'nullable|in:exclude,only',
            'test_sessions' => ['nullable', 'string', 'max:2000', 'regex:/^[a-f0-9,\s]+$/D'],
        ]);
        $period = $input['period'] ?? '7';
        $today = now(self::TZ)->startOfDay();
        $from = match ($period) {
            'today' => $today->copy(),
            'yesterday' => $today->copy()->subDay(),
            'custom' => Carbon::parse($input['from'], self::TZ),
            default => $today->copy()->subDays((int) $period - 1),
        };
        $to = match ($period) {
            'yesterday' => $today->copy(),
            'custom' => Carbon::parse($input['to'], self::TZ)->addDay(),
            default => $today->copy()->addDay(),
        };
        if (!Schema::hasTable(self::TABLE)) {
            return view('admin.reports.customer-journey', ['ready' => false]);
        }

        $tests = preg_split('/[\s,]+/', $input['test_sessions'] ?? '', -1, PREG_SPLIT_NO_EMPTY);
        abort_if(array_filter($tests, fn ($id) => strlen($id) !== 64), 422, 'Enter complete anonymous session IDs.');
        $events = DB::table(self::TABLE)->where('occurred_at', '>=', $from->copy()->utc())
            ->where('occurred_at', '<', $to->copy()->utc());
        if (($input['test_mode'] ?? 'exclude') === 'only') {
            $events->whereIn('session_hash', $tests);
        } elseif ($tests) {
            $events->whereNotIn('session_hash', $tests);
        }

        $counts = (clone $events)->selectRaw('event, COUNT(*) AS total, COUNT(DISTINCT session_hash) AS sessions')
            ->groupBy('event')->get()->keyBy('event');
        $sessions = (clone $events)->select('session_hash')->selectRaw('MAX(occurred_at) AS last_seen, COUNT(*) AS total')
            ->selectRaw("MAX(CASE WHEN event = 'product_viewed' THEN 1 ELSE 0 END) AS viewed")
            ->selectRaw("MAX(CASE WHEN event IN ('cart_product_added', 'add_to_cart') THEN 1 ELSE 0 END) AS added")
            ->selectRaw("MAX(CASE WHEN event IN ('checkout_cart_opened', 'checkout_initiated') THEN 1 ELSE 0 END) AS checkout")
            ->selectRaw("MAX(CASE WHEN event IN ('checkout_cart_opened', 'buy_now') THEN 1 ELSE 0 END) AS checkout_with_cart")
            ->selectRaw("MAX(CASE WHEN event = 'order_placed' THEN 1 ELSE 0 END) AS ordered")
            ->groupBy('session_hash');
        $cohort = DB::query()->fromSub($sessions, 'journeys');
        $funnel = (clone $cohort)->selectRaw('COUNT(*) AS visitors, SUM(viewed) AS viewed, SUM(added) AS added, SUM(checkout) AS checkout, SUM(ordered) AS ordered')
            ->selectRaw('SUM(viewed * added) AS viewed_added, SUM(added * checkout) AS added_checkout, SUM(checkout * ordered) AS checkout_ordered')->first();
        $inactive = (clone $cohort)->where('last_seen', '<=', now()->subMinutes(30))
            ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from(self::TABLE.' as history')
                ->whereColumn('history.session_hash', 'journeys.session_hash')
                ->where(fn (Builder $history) => $history->where('history.event', 'order_placed')
                    ->orWhereColumn('history.occurred_at', '>', 'journeys.last_seen')));
        $abandoned = $inactive->selectRaw('SUM(CASE WHEN added = 1 AND checkout_with_cart = 0 THEN 1 ELSE 0 END) AS carts, SUM(checkout_with_cart) AS checkouts')->first();

        $attributed = (clone $cohort)->leftJoin(self::TABLE.' as landing', function ($join) {
            $join->whereRaw("landing.id = (SELECT first_event.id FROM customer_journey_events AS first_event
                WHERE first_event.session_hash = journeys.session_hash AND first_event.event = 'website_visit'
                ORDER BY first_event.id LIMIT 1)");
        });
        $breakdowns = [];
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'device', 'browser'] as $field) {
            $breakdowns[$field] = (clone $attributed)->select('landing.'.$field.' as label')
                ->selectRaw('COUNT(*) AS total, SUM(journeys.ordered) AS converted')
                ->groupBy('landing.'.$field)->orderByDesc('total')->limit(10)->get();
        }
        $products = DB::query()->fromSub((clone $events)->whereNotNull('product_id')
            ->select('product_id')->selectRaw('COUNT(*) AS total, COUNT(DISTINCT session_hash) AS sessions')
            ->selectRaw("SUM(CASE WHEN event = 'product_viewed' THEN 1 ELSE 0 END) AS views")
            ->selectRaw("SUM(CASE WHEN event = 'add_to_cart_clicked' THEN 1 ELSE 0 END) AS clicks")
            ->selectRaw("SUM(CASE WHEN event IN ('cart_product_added', 'add_to_cart') THEN 1 ELSE 0 END) AS adds")
            ->selectRaw("SUM(CASE WHEN event = 'buy_now_clicked' THEN 1 ELSE 0 END) AS buys")
            ->groupBy('product_id'), 'activity')->leftJoin('products', 'products.id', '=', 'activity.product_id')
            ->select('activity.*', 'products.name')->orderByDesc('total')->orderBy('product_id')
            ->simplePaginate(15, ['*'], 'products_page')->withQueryString();
        $journeys = $attributed->select('journeys.*', 'landing.utm_source', 'landing.utm_medium', 'landing.utm_campaign')
            ->orderByDesc('last_seen')->orderBy('journeys.session_hash')->simplePaginate(15, ['*'], 'sessions_page')->withQueryString();
        $timeline = isset($input['session']) ? (clone $events)->where('session_hash', $input['session'])
            ->select('event', 'product_id', 'occurred_at')->orderBy('occurred_at')->orderBy('id')
            ->simplePaginate(25, ['*'], 'timeline_page')->withQueryString() : null;

        return view('admin.reports.customer-journey', [
            'ready' => true, 'period' => $period, 'from' => $from, 'to' => $to->copy()->subDay(),
            'counts' => $counts, 'eventLabels' => self::EVENTS, 'funnel' => $funnel, 'abandoned' => $abandoned,
            'breakdowns' => $breakdowns, 'products' => $products, 'journeys' => $journeys, 'timeline' => $timeline,
            'orderCounts' => Order::where('created_at', '>=', $from->copy()->utc())
                ->where('created_at', '<', $to->copy()->utc())
                ->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }
}
