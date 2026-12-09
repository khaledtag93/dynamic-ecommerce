@extends('layouts.admin')

@section('title', __('Inventory') . ' | ' . __('Admin'))

@section('content')
<x-admin.page-header :kicker="__('Operations')" :title="__('Inventory')" :description="__('Monitor stock movement, low stock alerts, and expiration risks with safer fallbacks.')">
    <a href="{{ route('admin.inventory.scan') }}" class="btn btn-light border btn-text-icon"><i class="mdi mdi-barcode-scan"></i><span>{{ __('Scan barcode') }}</span></a>
    <a href="{{ route('admin.inventory.adjust') }}" class="btn btn-primary btn-text-icon"><i class="mdi mdi-clipboard-edit-outline"></i><span>{{ __('Adjust stock') }}</span></a>
</x-admin.page-header>

<div class="admin-page-shell inventory-trace-workspace" data-live-list>
<details class="admin-task-overview" @if(!$filters['order_id'] && !$filters['purchase_id']) open @endif>
    <summary>{{ __('Overview') }} · {{ __('Low stock') }}: {{ $lowStockItems->count() }} · {{ __('Expiry attention') }}: {{ $expiryRiskItems->count() }}</summary>
    <div class="admin-task-overview-content">
<div class="row g-3 mb-4">
    <div class="col-md-6 col-xl-3">
        <x-admin.stat-card
            :label="__('Movements')"
            :value="$inventoryStats['total_movements']"
            icon="mdi-archive-outline"
            :help="__('Recorded stock movement entries.')"
            class="h-100"
        />
    </div>
    <div class="col-md-6 col-xl-3">
        <x-admin.stat-card
            :label="__('Low stock')"
            :value="$lowStockItems->count()"
            icon="mdi-alert-outline"
            tone="warning"
            :help="__('Showing up to 12 items that need replenishment attention.')"
            class="h-100"
        />
    </div>
    <div class="col-md-6 col-xl-3">
        <x-admin.stat-card
            :label="__('Expiry attention')"
            :value="$expiryRiskItems->count()"
            icon="mdi-calendar-clock-outline"
            tone="warning"
            :help="__('Showing up to 12 expired or expiring items within 30 days.')"
            class="h-100"
        />
    </div>
    <div class="col-md-6 col-xl-3">
        <x-admin.stat-card
            :label="__('Movement types')"
            :value="$inventoryStats['movement_types']"
            icon="mdi-format-list-bulleted-type"
            :help="__('Movement categories currently recorded in the inventory ledger.')"
            class="h-100"
        />
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="admin-card h-100">
            <div class="admin-card-body">
                <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
                    <h4 class="mb-0">{{ __('Low stock attention') }}</h4>
                    <span class="badge admin-status-badge badge-soft-warning">{{ $lowStockItems->count() }} {{ __('items') }}</span>
                </div>

                @forelse($lowStockItems as $item)
                    @php($product = $item['product'])
                    @php($variant = $item['variant'])
                    <div class="d-flex justify-content-between align-items-center gap-3 py-2 border-bottom">
                        <div>
                            <div class="fw-semibold">{{ $product?->name ?: __('Unnamed product') }}</div>
                            @if($variant)
                                <div class="text-muted small font-monospace">{{ $variant->sku ?: ('#' . $variant->id) }}</div>
                            @endif
                            <div class="text-muted small">{{ $product?->category?->name ?? __('No category') }}</div>
                            @if($product && auth()->user()?->hasPermission('catalog.manage'))
                                <a href="{{ route('admin.products.edit', $product) }}" class="small text-decoration-none">{{ __('Open product') }} <i class="mdi mdi-arrow-top-right"></i></a>
                            @endif
                        </div>
                        <div class="text-end">
                            <div class="fw-bold">{{ $item['stock'] }}</div>
                            <div class="text-muted small">{{ __('available') }}</div>
                            <div class="text-muted small">{{ __('Reorder point') }}: {{ $item['threshold'] }}</div>
                            <div class="small" data-incoming-purchase-quantity>{{ __('Awaiting purchase receipt') }}: {{ $item['incoming'] }}</div>
                            <a class="btn btn-sm btn-light border mt-2" data-replenish-product="{{ $product->id }}" href="{{ route('admin.purchases.create', array_filter(['replenish_product'=>$product->id,'replenish_variant'=>$variant?->id])) }}">{{ __('Prepare purchase') }}</a>
                        </div>
                    </div>
                @empty
                    <div class="admin-empty-state py-4">
                        <div class="empty-icon"><i class="mdi mdi-check-circle-outline"></i></div>
                        <h5 class="mb-2">{{ __('No low stock items right now') }}</h5>
                        <p class="text-muted mb-0">{{ __('Inventory looks healthy at the moment.') }}</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="admin-card h-100">
            <div class="admin-card-body">
                <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
                    <h4 class="mb-0">{{ __('Expiry attention') }}</h4>
                    <span class="badge admin-status-badge badge-soft-secondary">{{ $expiryRiskItems->count() }} {{ __('items') }}</span>
                </div>

                @forelse($expiryRiskItems as $item)
                    @php($product = $item['product'])
                    @php($variant = $item['variant'])
                    @php($expiryDate = $item['expiration_date'])
                    <div class="d-flex justify-content-between align-items-center gap-3 py-2 border-bottom">
                        <div>
                            <div class="fw-semibold">{{ $product?->name ?: __('Unnamed product') }}</div>
                            @if($variant)
                                <div class="text-muted small font-monospace">{{ $variant->sku ?: ('#' . $variant->id) }}</div>
                            @endif
                            <div class="text-muted small">{{ $product?->category?->name ?? __('No category') }}</div>
                            @if(!empty($item['lot_code']))
                                <div class="text-muted small font-monospace">{{ __('Batch') }}: {{ $item['lot_code'] }}</div>
                            @elseif(!empty($item['legacy']))
                                <div class="text-muted small">{{ __('Legacy stock record') }}</div>
                            @endif
                            <div class="text-muted small">{{ __('Quantity') }}: {{ (int) ($item['quantity'] ?? 0) }}</div>
                            @if($product && auth()->user()?->hasPermission('catalog.manage'))
                                <a href="{{ route('admin.products.edit', $product) }}" class="small text-decoration-none">{{ __('Open product') }} <i class="mdi mdi-arrow-top-right"></i></a>
                            @endif
                        </div>
                        <div class="text-end">
                            <div class="fw-semibold {{ $expiryDate?->lt(today()) ? 'text-danger' : '' }}">{{ optional($expiryDate)->format('M d, Y') ?: __('Not set') }}</div>
                            <div class="text-muted small">{{ __('expiry date') }}</div>
                            <span class="badge admin-status-badge {{ $expiryDate?->lt(today()) ? 'badge-soft-danger' : 'badge-soft-warning' }}">
                                {{ $expiryDate?->lt(today()) ? __('Expired') : __('Upcoming') }}
                            </span>
                        </div>
                    </div>
                @empty
                    <div class="admin-empty-state py-4">
                        <div class="empty-icon"><i class="mdi mdi-calendar-check-outline"></i></div>
                        <h5 class="mb-2">{{ __('No products near expiry') }}</h5>
                        <p class="text-muted mb-0">{{ __('No expired products or items expiring in the next 30 days.') }}</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
</div>

    </div>
</details>

<div class="admin-card mb-4">
    <div class="admin-card-body">
        <div class="mb-3">
            <h4 class="mb-1">{{ __('Movement explorer') }}</h4>
            <p class="text-muted small mb-0">{{ __('Trace stock changes by product, SKU, order, movement type, or source.') }}</p>
        </div>
        <form method="GET" action="{{ route('admin.inventory.index') }}" class="inventory-trace-filter" data-live-filter>
            <input type="hidden" name="order_id" value="{{ $filters['order_id'] }}">
            <input type="hidden" name="purchase_id" value="{{ $filters['purchase_id'] }}">
            <div class="inventory-trace-search">
                <label class="form-label fw-semibold" for="inventorySearch">{{ __('Search movements') }}</label>
                <input id="inventorySearch" type="search" name="search" maxlength="100" data-live-search autocomplete="off" value="{{ $filters['search'] }}" class="form-control" placeholder="{{ __('Product, SKU, order number, purchase reference, or reason') }}">
            </div>
            <div class="inventory-trace-actions">
                <button class="btn btn-primary">{{ __('Apply') }}</button>
                <a href="{{ route('admin.inventory.index') }}" class="btn btn-light border" data-live-reset>{{ __('Reset') }}</a>
            </div>
            <details class="inventory-trace-advanced" @if($filters['type'] || $filters['reference'] || (int)$filters['per_page'] !== 20) open @endif>
                <summary>{{ __('More filters') }}</summary>
                <div class="inventory-trace-advanced-fields">
            <div class="inventory-trace-field">
                <label class="form-label fw-semibold" for="inventoryMovementType">{{ __('Movement type') }}</label>
                <select id="inventoryMovementType" name="type" class="form-select" data-live-filter-control>
                    <option value="">{{ __('All types') }}</option>
                    @foreach($movementTypes as $type)
                        <option value="{{ $type }}" @selected($filters['type'] === $type)>{{ \App\Models\InventoryMovement::typeOptions()[$type] ?? \Illuminate\Support\Str::headline($type) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="inventory-trace-field">
                <label class="form-label fw-semibold" for="inventorySource">{{ __('Source') }}</label>
                <select id="inventorySource" name="reference" class="form-select" data-live-filter-control>
                    <option value="">{{ __('All sources') }}</option>
                    <option value="order" @selected($filters['reference'] === 'order')>{{ __('Orders') }}</option>
                    <option value="purchase" @selected($filters['reference'] === 'purchase')>{{ __('Purchases') }}</option>
                    <option value="manual" @selected($filters['reference'] === 'manual')>{{ __('Manual / system') }}</option>
                </select>
            </div>
            <div class="inventory-trace-field">
                <label class="form-label fw-semibold" for="inventoryPerPage">{{ __('Per page') }}</label>
                <select id="inventoryPerPage" name="per_page" class="form-select" data-live-filter-control>
                    @foreach([20, 50, 100] as $size)
                        <option value="{{ $size }}" @selected((int)$filters['per_page'] === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </div>
                </div>
            </details>
        </form>
        <div class="small mt-2" role="status" aria-live="polite" data-live-status
             data-loading="{{ __('Updating results...') }}"
             data-updated="{{ __('Results updated.') }}"
             data-error="{{ __('Could not update results. Open the full page to retry.') }}"></div>
        <a href="{{ route('admin.inventory.index') }}" class="small" data-live-fallback hidden>{{ __('Open full page') }}</a>
    </div>
</div>

@include('admin.inventory._results')
</div>
@endsection

@push('styles')
<style>
    .inventory-trace-workspace { grid-template-columns: minmax(0, 1fr); }
    .inventory-trace-workspace > *, .inventory-trace-workspace [data-live-results] > *,
    .inventory-trace-workspace .table-responsive { min-width: 0; max-width: 100%; }
    .inventory-trace-filter { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:.7rem; align-items:end; }
    .inventory-trace-filter > *, .inventory-trace-advanced-fields > * { min-width:0; }
    .inventory-trace-filter .form-control, .inventory-trace-filter .form-select { min-width:0; max-width:100%; }
    .inventory-trace-actions { display:flex; flex-wrap:wrap; gap:.5rem; }
    .inventory-trace-actions > * { min-height:44px; white-space:normal; }
    .inventory-trace-advanced { grid-column:1/-1; border-top:1px solid var(--admin-border); }
    .inventory-trace-advanced > summary { cursor:pointer; font-weight:700; padding:.65rem 0; }
    .inventory-trace-advanced > summary:focus-visible { outline:2px solid var(--admin-text); outline-offset:2px; }
    .inventory-trace-advanced-fields { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,10rem),1fr)); gap:.65rem; }
    .inventory-trace-workspace .inventory-trace-table { min-width:0; width:100%; }
    .inventory-trace-table td { overflow-wrap:anywhere; }
    .inventory-trace-table .inventory-field-label { display:none; }
    @media (max-width:767.98px) {
        .inventory-trace-filter { grid-template-columns:minmax(0,1fr); }
        .inventory-trace-actions > * { flex:1 1 0; }
        .inventory-trace-workspace .table-responsive { margin-inline:0; border:0; box-shadow:none; background:transparent; }
        .inventory-trace-workspace .inventory-trace-table,
        .inventory-trace-table tbody { display:block; min-width:0; width:100%; }
        .inventory-trace-table thead { position:absolute; width:1px; height:1px; overflow:hidden; clip-path:inset(50%); white-space:nowrap; }
        .inventory-trace-table tbody tr { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:.65rem; padding:.8rem; margin-block-end:.65rem; border:1px solid var(--admin-border); border-radius:.85rem; background:var(--admin-surface); }
        .inventory-trace-table tbody td { display:block; min-width:0; padding:0; border:0; white-space:normal; overflow-wrap:anywhere; }
        .inventory-trace-table tbody td:nth-child(1), .inventory-trace-table tbody td:nth-child(2),
        .inventory-trace-table tbody td:nth-child(3), .inventory-trace-table tbody td:nth-child(6),
        .inventory-trace-table tbody td:nth-child(7), .inventory-trace-table tbody td[colspan] { grid-column:1/-1; }
        .inventory-trace-table .inventory-field-label { display:block; color:var(--admin-muted); font-size:.78rem; font-weight:700; margin-bottom:.2rem; }
        .inventory-trace-table a[data-movement-order-link], .inventory-trace-table a[data-movement-purchase-link] { display:inline-flex; align-items:center; flex-wrap:wrap; gap:.25rem; min-height:44px; max-width:100%; }
        .inventory-trace-table .badge { white-space:normal; max-width:100%; }
        .inventory-trace-workspace .admin-task-overview-content .d-flex { flex-wrap:wrap; }
        .inventory-trace-workspace .admin-task-overview-content .d-flex > * { min-width:0; overflow-wrap:anywhere; }
    }
</style>
@endpush

@push('scripts')
    <script defer src="{{ asset('admin/js/live-list.js') }}"></script>
@endpush
