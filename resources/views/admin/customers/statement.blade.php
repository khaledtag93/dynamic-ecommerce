@extends('layouts.admin')

@section('title', __('Account statement') . ' | ' . $user->name)

@section('content')
<div class="admin-page-shell customer-statement-workspace">
    <x-admin.page-header
        :kicker="__('Customer account')"
        :title="__('Account statement')"
        :description="__('Review dated commercial movements from canonical orders, captured payments, refunds, and returns without inventing a running balance.')"
    >
        <a href="{{ route('admin.customers.statement.print', array_merge(['user' => $user], $filters)) }}" target="_blank" rel="noopener" class="btn btn-light border btn-text-icon"><i class="mdi mdi-printer-outline"></i><span>{{ __('Print') }}</span></a>
        <a href="{{ route('admin.customers.statement.export', array_merge(['user' => $user], $filters)) }}" class="btn btn-outline-primary btn-text-icon"><i class="mdi mdi-file-delimited-outline"></i><span>{{ __('Export CSV') }}</span></a>
        <a href="{{ route('admin.customers.show', $user) }}" class="btn btn-light border">{{ __('Back to customer') }}</a>
    </x-admin.page-header>

    <div class="admin-card" data-statement-context>
        <div class="admin-card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="min-w-0">
                <div class="admin-inline-label">{{ __('Customer') }} <bdi>#{{ $user->id }}</bdi></div>
                <div class="fw-bold text-break"><span translate="no">{{ $user->name }}</span></div>
            </div>
            <div>
                <div class="admin-inline-label">{{ __('Period') }}</div>
                <bdi dir="ltr">{{ $statement['from']->format('Y-m-d') }} – {{ $statement['to']->format('Y-m-d') }}</bdi>
            </div>
        </div>
    </div>

    <div class="alert alert-info border-0 rounded-4">
        <div class="fw-semibold">{{ __('This is a commercial activity statement, not an accounting ledger.') }}</div>
        <div class="small">{{ __('Dynamic does not show a running balance here because no customer debit/credit ledger exists yet. Amounts are grouped by their recorded currency and are not converted.') }}</div>
    </div>

    @if($statement['matching_count'] > $statement['print_limit'] || $statement['matching_count'] > $statement['export_limit'])
        <div class="alert alert-warning border-0 rounded-4">
            {{ __('Large statements are paginated on screen. Print is limited to :print rows and CSV export to :export rows; narrow the filters to create a complete smaller document.', [
                'print' => number_format($statement['print_limit']),
                'export' => number_format($statement['export_limit']),
            ]) }}
        </div>
    @endif

    <div class="admin-card mb-4">
        <div class="admin-card-body">
            <form method="GET" action="{{ route('admin.customers.statement', $user) }}" class="admin-filter-grid">
                <div>
                    <label class="form-label fw-semibold" for="statementMovementType">{{ __('Movement type') }}</label>
                    <select id="statementMovementType" name="type" class="form-select">
                        <option value="">{{ __('All movements') }}</option>
                        <option value="order" @selected($filters['type'] === 'order')>{{ __('Orders') }}</option>
                        <option value="payment" @selected($filters['type'] === 'payment')>{{ __('Payments') }}</option>
                        <option value="refund" @selected($filters['type'] === 'refund')>{{ __('Refunds') }}</option>
                        <option value="return" @selected($filters['type'] === 'return')>{{ __('Returns') }}</option>
                    </select>
                </div>
                <div>
                    <label class="form-label fw-semibold" for="statementDateFrom">{{ __('From date') }}</label>
                    <input id="statementDateFrom" type="date" name="date_from" value="{{ $filters['date_from'] }}" class="form-control">
                </div>
                <div>
                    <label class="form-label fw-semibold" for="statementDateTo">{{ __('To date') }}</label>
                    <input id="statementDateTo" type="date" name="date_to" value="{{ $filters['date_to'] }}" class="form-control">
                </div>
                <div class="admin-filter-actions">
                    <button class="btn btn-primary btn-text-icon"><i class="mdi mdi-filter-outline"></i><span>{{ __('Apply') }}</span></button>
                    <a href="{{ route('admin.customers.statement', $user) }}" class="btn btn-light border">{{ __('Reset') }}</a>
                </div>
            </form>
        </div>
    </div>

    <details class="admin-task-overview" data-statement-overview>
        <summary>{{ __('Overview') }} · {{ __('All movements') }}: {{ number_format($statement['matching_count']) }}</summary>
        <div class="admin-task-overview-content">
    <div class="row g-3 mb-4">
        @foreach([
            ['label' => __('Orders'), 'value' => $statement['counts']['orders'], 'icon' => 'mdi-cart-outline'],
            ['label' => __('Captured payments'), 'value' => $statement['counts']['payments'], 'icon' => 'mdi-credit-card-check-outline'],
            ['label' => __('Refunds'), 'value' => $statement['counts']['refunds'], 'icon' => 'mdi-cash-refund'],
            ['label' => __('Returns'), 'value' => $statement['counts']['returns'], 'icon' => 'mdi-package-variant-closed-remove'],
        ] as $card)
            <div class="col-sm-6 col-xl-3">
                <x-admin.stat-card :label="$card['label']" :value="$card['value']" :icon="$card['icon']" class="h-100" />
            </div>
        @endforeach
    </div>

    @if($statement['totals_by_currency']->isNotEmpty())
        <div class="admin-card mb-4">
            <div class="admin-card-body">
                <h4 class="mb-1">{{ __('Recorded totals by currency') }}</h4>
                <p class="text-muted small mb-3">{{ __('These totals describe source records only; they are not combined into a customer balance.') }}</p>
                <div class="row g-3">
                    @foreach($statement['totals_by_currency'] as $currencyTotal)
                        <div class="col-md-6 col-xl-4">
                            <div class="rounded-4 border p-3 h-100">
                                <div class="admin-inline-label">{{ $currencyTotal['currency'] }}</div>
                                <div class="d-grid gap-2 mt-2">
                                    <div class="d-flex justify-content-between gap-3"><span class="text-muted">{{ __('Order value') }}</span><strong>{{ number_format($currencyTotal['order_value'], 2) }}</strong></div>
                                    <div class="d-flex justify-content-between gap-3"><span class="text-muted">{{ __('Captured') }}</span><strong>{{ number_format($currencyTotal['payments_captured'], 2) }}</strong></div>
                                    <div class="d-flex justify-content-between gap-3"><span class="text-muted">{{ __('Refunded') }}</span><strong>{{ number_format($currencyTotal['refunds_processed'], 2) }}</strong></div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

        </div>
    </details>

    <div class="admin-card">
        <div class="table-responsive admin-table-wrap">
            <table class="table admin-table align-middle mb-0 statement-record-table" role="table" aria-label="{{ __('All movements') }}">
                <thead role="rowgroup">
                    <tr role="row">
                        <th role="columnheader" scope="col">{{ __('Date') }}</th>
                        <th role="columnheader" scope="col">{{ __('Type') }}</th>
                        <th role="columnheader" scope="col">{{ __('Reference') }}</th>
                        <th role="columnheader" scope="col">{{ __('Status') }}</th>
                        <th role="columnheader" scope="col">{{ __('Details') }}</th>
                        <th class="text-end" role="columnheader" scope="col">{{ __('Amount') }}</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @forelse($statement['movements'] as $movement)
                        <tr role="row">
                            <td role="cell"><span class="statement-field-label" aria-hidden="true">{{ __('Date') }}</span><div>{{ $movement['occurred_at']->format('d M Y') }}</div><div class="text-muted small">{{ $movement['occurred_at']->format('H:i') }}</div></td>
                            <td role="cell"><span class="statement-field-label" aria-hidden="true">{{ __('Type') }}</span>{{ $movement['type_label'] }}</td>
                            <td role="cell"><span class="statement-field-label" aria-hidden="true">{{ __('Reference') }}</span>
                                @if($movement['url'] && auth()->user()?->hasPermission($movement['type'] === 'payment' ? 'payments.view' : 'orders.view'))
                                    <a href="{{ $movement['url'] }}" class="fw-semibold"><span translate="no">{{ $movement['reference'] }}</span></a>
                                @else
                                    <span class="fw-semibold"><span translate="no">{{ $movement['reference'] }}</span></span>
                                @endif
                            </td>
                            <td role="cell"><span class="statement-field-label" aria-hidden="true">{{ __('Status') }}</span>{{ $movement['status_label'] }}</td>
                            <td class="text-muted small" role="cell"><span class="statement-field-label" aria-hidden="true">{{ __('Details') }}</span><span translate="no">{{ $movement['details'] }}</span></td>
                            <td class="text-end fw-semibold" role="cell"><span class="statement-field-label" aria-hidden="true">{{ __('Amount') }}</span>
                                @if($movement['amount'] !== null)
                                    <bdi dir="ltr">{{ $movement['currency'] }} {{ number_format($movement['amount'], 2) }}</bdi>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr role="row"><td colspan="6" role="cell" class="text-center text-muted py-5">{{ __('No customer movements match this period and filter.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($statement['movements']->hasPages())
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mt-3">
            <div class="text-muted small">
                {{ __('Showing :from–:to of :total matching movements.', [
                    'from' => number_format($statement['movements']->firstItem() ?? 0),
                    'to' => number_format($statement['movements']->lastItem() ?? 0),
                    'total' => number_format($statement['movements']->total()),
                ]) }}
            </div>
            <div>{{ $statement['movements']->links() }}</div>
        </div>
    @endif
</div>
@endsection

@push('styles')
<style>
.customer-statement-workspace { grid-template-columns:minmax(0,1fr); }
.customer-statement-workspace > *, .customer-statement-workspace .table-responsive { min-width:0; max-width:100%; }
.customer-statement-workspace .statement-record-table { min-width:0; width:100%; }
.statement-record-table td { overflow-wrap:anywhere; }
.statement-field-label { display:none; }
@media(max-width:767.98px) {
    .customer-statement-workspace .table-responsive { margin-inline:0; border:0; box-shadow:none; background:transparent; }
    .customer-statement-workspace .statement-record-table, .statement-record-table tbody { display:block; width:100%; min-width:0; }
    .statement-record-table thead { position:absolute; width:1px; height:1px; overflow:hidden; clip-path:inset(50%); white-space:nowrap; }
    .statement-record-table tbody tr { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:.65rem; padding:.8rem; margin-block-end:.65rem; border:1px solid var(--admin-border); border-radius:.85rem; background:var(--admin-surface); }
    .statement-record-table tbody td { display:block; min-width:0; padding:0; white-space:normal; border:0; overflow-wrap:anywhere; text-align:start!important; }
    .statement-record-table tbody td:nth-child(3), .statement-record-table tbody td:nth-child(5), .statement-record-table tbody td[colspan] { grid-column:1/-1; }
    .statement-field-label { display:block; color:var(--admin-muted); font-size:.78rem; font-weight:700; margin-bottom:.2rem; }
    .statement-record-table td a { display:inline-flex; align-items:center; min-height:44px; max-width:100%; }
    .customer-statement-workspace .admin-task-overview-content .d-flex { flex-wrap:wrap; }
}
</style>
@endpush
