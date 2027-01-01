@extends('layouts.admin')
@section('title', 'Customer Journey')
@section('content')
@if(!$ready)
    <div class="alert alert-warning">Customer Journey reporting is unavailable until the tracking migration is installed.</div>
@else
    <form class="filters" method="get">
        <label>Period<select name="period">
            @foreach(['today' => 'Today', 'yesterday' => 'Yesterday', '7' => 'Last 7 Days', '30' => 'Last 30 Days', 'custom' => 'Custom Range'] as $value => $label)
                <option value="{{ $value }}" @selected($period === (string) $value)>{{ $label }}</option>
            @endforeach
        </select></label>
        <label>From<input name="from" type="date" value="{{ $from->toDateString() }}"></label>
        <label>To<input name="to" type="date" value="{{ $to->toDateString() }}"></label>
        <label>Test sessions<select name="test_mode"><option value="exclude">Exclude listed sessions</option><option value="only" @selected(request('test_mode') === 'only')>Only listed sessions</option></select></label>
        <label>Anonymous test session IDs<input name="test_sessions" maxlength="2000" value="{{ request('test_sessions') }}" placeholder="Comma-separated IDs"></label>
        <div class="filter-actions"><button class="btn-small"><i data-lucide="calendar-search"></i>Apply</button></div>
    </form>
    <p class="muted">{{ $from->toDateString() }} to {{ $to->toDateString() }} · Asia/Karachi</p>
    <div class="metric-grid">
        <div class="metric"><span>Unique visitor sessions</span><strong>{{ number_format($funnel->visitors) }}</strong></div>
        <div class="metric"><span>Abandoned carts</span><strong>{{ number_format($abandoned->carts ?? 0) }}</strong></div>
        <div class="metric"><span>Abandoned checkouts</span><strong>{{ number_format($abandoned->checkouts ?? 0) }}</strong></div>
    </div>
    <p class="muted">Abandonment requires 30 minutes of inactivity and no tracked order for the session.</p>

    <section class="panel">
        <div class="panel-heading"><h2>Actual orders</h2></div>
        <div class="metric-grid">
            <div class="metric"><span>Placed (all statuses)</span><strong>{{ number_format($orderCounts->sum()) }}</strong></div>
            @foreach(['cancelled', 'delivered', 'settled'] as $status)
                <div class="metric"><span>{{ \App\Models\Order::STATUSES[$status] }}</span><strong>{{ number_format($orderCounts->get($status, 0)) }}</strong></div>
            @endforeach
        </div>
        <p class="muted">Counts come from order records created in the selected dates. Cancelled, Delivered, and Settled are current statuses within the Placed total. Session filters apply only to tracked activity.</p>
    </section>

    <section class="panel data-panel">
        <div class="panel-heading"><h2>Session funnel</h2></div>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Stage</th><th>Unique sessions</th><th>Conversion from previous stage</th></tr></thead>
            <tbody>
                @foreach([
                    ['Visit', $funnel->visitors, null, null],
                    ['View product', $funnel->viewed, $funnel->viewed, $funnel->visitors],
                    ['Add to cart', $funnel->added, $funnel->viewed_added, $funnel->viewed],
                    ['Open checkout', $funnel->checkout, $funnel->added_checkout, $funnel->added],
                    ['Place order (tracked)', $funnel->ordered, $funnel->checkout_ordered, $funnel->checkout],
                ] as [$label, $total, $matched, $previous])
                    <tr><td>{{ $label }}</td><td>{{ number_format($total ?? 0) }}</td><td>{{ $previous ? number_format(100 * $matched / $previous, 1).'%' : '—' }}</td></tr>
                @endforeach
            </tbody>
        </table></div>
        <p class="muted">Conversion is the share of previous-stage sessions that also reached the next stage within the selected dates.</p>
    </section>

    <section class="panel data-panel">
        <div class="panel-heading"><h2>Tracked events</h2></div>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Event</th><th>Raw count</th><th>Unique sessions</th></tr></thead>
            <tbody>@foreach($eventLabels as $event => $label)
                <tr><td>{{ $label }}</td><td>{{ number_format($counts[$event]->total ?? 0) }}</td><td>{{ number_format($counts[$event]->sessions ?? 0) }}</td></tr>
            @endforeach</tbody>
        </table></div>
    </section>

    <div class="admin-grid">
        @foreach(['utm_source' => 'Traffic source', 'utm_medium' => 'UTM medium', 'utm_campaign' => 'UTM campaign', 'device' => 'Device', 'browser' => 'Browser'] as $field => $label)
            <section class="panel data-panel">
                <div class="panel-heading"><h2>{{ $label }}</h2></div>
                <div class="table-responsive"><table class="table">
                    <thead><tr><th>{{ $label }}</th><th>Sessions</th><th>Sessions with tracked orders</th></tr></thead>
                    <tbody>@forelse($breakdowns[$field] as $row)
                        <tr><td>{{ $row->label ?? 'Unattributed' }}</td><td>{{ number_format($row->total) }}</td><td>{{ number_format($row->converted) }}</td></tr>
                    @empty<tr><td colspan="3">No activity in this period.</td></tr>@endforelse</tbody>
                </table></div>
            </section>
        @endforeach
    </div>

    <section class="panel data-panel">
        <div class="panel-heading"><h2>Product activity</h2></div>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Product</th><th>Sessions</th><th>Views</th><th>Cart clicks</th><th>Successful adds</th><th>Buy Now clicks</th></tr></thead>
            <tbody>@forelse($products as $row)
                <tr><td>{{ $row->name ?? 'Unavailable product' }} (#{{ $row->product_id }})</td><td>{{ $row->sessions }}</td><td>{{ $row->views }}</td><td>{{ $row->clicks }}</td><td>{{ $row->adds }}</td><td>{{ $row->buys }}</td></tr>
            @empty<tr><td colspan="6">No product activity in this period.</td></tr>@endforelse</tbody>
        </table></div>
        {{ $products->links() }}
    </section>

    <section class="panel data-panel">
        <div class="panel-heading"><h2>Anonymous sessions</h2></div>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Session ID</th><th>Landing source / medium</th><th>Campaign</th><th>Events</th><th>Last activity (PKT)</th></tr></thead>
            <tbody>@forelse($journeys as $row)
                <tr><td><a href="{{ request()->fullUrlWithQuery(['session' => $row->session_hash, 'timeline_page' => 1]) }}#session-timeline" title="{{ $row->session_hash }}">{{ substr($row->session_hash, 0, 12) }}</a></td><td>{{ $row->utm_source ?? 'Unattributed' }} / {{ $row->utm_medium ?? '—' }}</td><td>{{ $row->utm_campaign ?? '—' }}</td><td>{{ $row->total }}</td><td>{{ \Illuminate\Support\Carbon::parse($row->last_seen, 'UTC')->tz('Asia/Karachi')->format('Y-m-d H:i:s') }}</td></tr>
            @empty<tr><td colspan="5">No sessions in this period.</td></tr>@endforelse</tbody>
        </table></div>
        {{ $journeys->links() }}
    </section>

    @if($timeline !== null)
        <section class="panel data-panel" id="session-timeline">
            <div class="panel-heading"><h2>Session timeline</h2></div>
            <label>Anonymous session ID<input readonly value="{{ request('session') }}"></label>
            <div class="table-responsive"><table class="table">
                <thead><tr><th>Time (PKT)</th><th>Event</th><th>Product ID</th></tr></thead>
                <tbody>@forelse($timeline as $row)
                    <tr><td>{{ \Illuminate\Support\Carbon::parse($row->occurred_at, 'UTC')->tz('Asia/Karachi')->format('Y-m-d H:i:s') }}</td><td>{{ $eventLabels[$row->event] ?? str($row->event)->headline() }}</td><td>{{ $row->product_id ?? '—' }}</td></tr>
                @empty<tr><td colspan="3">No events match this session and filter.</td></tr>@endforelse</tbody>
            </table></div>
            {{ $timeline->links() }}
        </section>
    @endif
@endif
@endsection
