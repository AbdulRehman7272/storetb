<?php

namespace App\Http\Middleware;

use App\Models\Product;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class TrackCustomerJourney
{
    private const VISIT_ROUTES = [
        'home', 'super-store', 'categories', 'category.show', 'category.legacy',
        'collection.show', 'shop', 'search', 'product.show', 'cart.index', 'checkout.index',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            if (!$request->hasSession()) return;

            $route = $request->route()?->getName();
            $status = $response->getStatusCode();
            $events = [];
            if ($request->isMethod('GET') && $status === 200 && in_array($route, self::VISIT_ROUTES, true)) {
                $events[] = ['website_visit', null, 'session'];
                if ($route === 'product.show') {
                    $id = Product::where('slug', $request->route('slug'))->where('status', 'published')->value('id');
                    if ($id) $events[] = ['product_viewed', $id, 'view'];
                }
                if ($route === 'checkout.index') $events[] = ['checkout_initiated', null, 'view'];
            } elseif ($request->isMethod('POST')) {
                $events = $this->postEvents($route, $request, $response);
            }
            if (!$events) return;

            $secret = config('app.key');
            if (!is_string($secret) || $secret === '') return;
            $session = hash_hmac('sha256', $request->session()->getId(), $secret);
            $time = now();
            $agent = $request->userAgent() ?? '';
            $common = [
                'session_hash' => $session,
                'utm_source' => $this->utm($request->query->all()['utm_source'] ?? null),
                'utm_medium' => $this->utm($request->query->all()['utm_medium'] ?? null),
                'utm_campaign' => $this->utm($request->query->all()['utm_campaign'] ?? null),
                'device' => match (true) {
                    $agent === '' => 'unknown',
                    (bool) preg_match('/iPad|tablet|Android(?!.*Mobile)/i', $agent) => 'tablet',
                    (bool) preg_match('/Mobile|iPhone/i', $agent) => 'mobile',
                    default => 'desktop',
                },
                'browser' => match (true) {
                    str_contains($agent, 'Edg') => 'edge',
                    str_contains($agent, 'Firefox') || str_contains($agent, 'FxiOS') => 'firefox',
                    str_contains($agent, 'Chrome') || str_contains($agent, 'CriOS') => 'chrome',
                    str_contains($agent, 'Safari') => 'safari',
                    default => 'other',
                },
                'occurred_at' => $time,
            ];
            $rows = [];
            foreach ($events as [$event, $product, $key]) {
                $scope = match ($key) {
                    'session' => $session,
                    'view' => $session.'|'.intdiv($time->timestamp, 30),
                    default => $key,
                };
                $rows[] = $common + [
                    'event' => $event, 'product_id' => $product,
                    'event_key' => hash_hmac('sha256', "$event|$product|$scope", $secret),
                ];
            }
            DB::table('customer_journey_events')->insertOrIgnore($rows);
        } catch (Throwable) {
            // Analytics must not affect the response, including before its migration is installed.
        }
    }

    private function postEvents(?string $route, Request $request, Response $response): array
    {
        $status = $response->getStatusCode();
        if ($route === 'journey.events') {
            $event = $request->attributes->get('customer_journey_event');
            if ($status !== 204 || !$event) return [];

            $key = $event['event'] === 'checkout_cart_opened'
                ? 'view'
                : $request->session()->getId().'|client:'.$event['event_id'];
            return [[$event['event'], $event['product_id'] ?? null, $key]];
        }
        $location = $response->headers->get('Location');
        if ($route === 'cart.add' && $response->isRedirect()) {
            $buyNow = $request->boolean('buy_now');
            if ($location !== route($buyNow ? 'checkout.index' : 'cart.index')) return [];
            $product = $request->route('product');
            if (!$product instanceof Product) return [];
            $key = 'request:'.bin2hex(random_bytes(16));
            return $buyNow
                ? [['add_to_cart', $product->id, $key], ['buy_now', $product->id, $key]]
                : [['add_to_cart', $product->id, $key]];
        }
        if (!in_array($route, ['checkout.frontend', 'checkout.store'], true)) return [];

        if ($route === 'checkout.frontend' && $response->isSuccessful()) {
            $body = json_decode($response->getContent(), true);
            if (is_int($body['order_id'] ?? null) && $body['order_id'] > 0) {
                return [['order_placed', null, 'order:'.$body['order_id']]];
            }
        }
        if ($route === 'checkout.store' && $response->isRedirect()
            && preg_match('~/checkout/success/([1-9][0-9]*)$~', parse_url($location ?? '', PHP_URL_PATH) ?: '', $match)
            && strtok($location, '?') === route('checkout.success', ['order' => $match[1]])) {
            return [['order_placed', null, 'order:'.$match[1]]];
        }
        if ($status >= 400 || ($response->isRedirect() && $request->session()->has('errors'))) {
            return [['checkout_error', null, 'view']];
        }
        return [];
    }

    private function utm(mixed $value): ?string
    {
        // Accept short campaign tags only. Never retain arbitrary URLs or query text.
        return is_string($value) && preg_match('/^[a-z0-9_-]{1,80}$/iD', $value)
            && !preg_match('/[0-9]{7,}/', $value) ? $value : null;
    }
}
