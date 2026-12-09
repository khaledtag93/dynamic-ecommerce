<div data-live-results aria-busy="false">
<div class="admin-card">
    <div class="admin-card-body">
        <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-3">
            <div>
                <h4 class="mb-1">{{ __('Inventory movements') }}</h4>
                <div class="text-muted small">{{ __('Showing :count movement record(s) on this page.', ['count' => $movements->count()]) }}</div>
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                @if($filters['order_id'])
                    <span class="admin-chip" data-inventory-order-scope>{{ __('Order') }} <bdi>#{{ $filters['order_id'] }}</bdi></span>
                @endif
                @if($filters['purchase_id'])
                    <span class="admin-chip" data-inventory-purchase-scope>{{ __('Purchase') }} <bdi>#{{ $filters['purchase_id'] }}</bdi></span>
                @endif
                @if($filters['search'] || $filters['type'] || $filters['reference'] || $filters['order_id'] || $filters['purchase_id'])
                    <span class="admin-chip">{{ __('Filtered results') }}</span>
                @endif
                <span class="text-muted small">{{ __(':count total matching movement(s)', ['count' => $movements->total()]) }}</span>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table admin-table align-middle mb-0 inventory-trace-table" role="table" aria-label="{{ __('Inventory movements') }}">
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col" role="columnheader">{{ __('When') }}</th>
                        <th scope="col" role="columnheader">{{ __('Item') }}</th>
                        <th scope="col" role="columnheader">{{ __('Type') }}</th>
                        <th scope="col" role="columnheader">{{ __('Change') }}</th>
                        <th scope="col" role="columnheader">{{ __('Balance') }}</th>
                        <th scope="col" role="columnheader">{{ __('Reference') }}</th>
                        <th scope="col" role="columnheader">{{ __('Reason') }}</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @forelse($movements as $movement)
                        <tr role="row">
                            <td role="cell"><span aria-hidden="true" class="inventory-field-label">{{ __('When') }}</span>{{ optional($movement->created_at)->format('M d, Y H:i') ?: '—' }}</td>
                            <td role="cell"><span aria-hidden="true" class="inventory-field-label">{{ __('Item') }}</span>
                                <div class="fw-semibold"><span translate="no">{{ $movement->product?->name ?? __('Missing product') }}</span></div>
                                @if($movement->variant?->sku ?? $movement->product?->sku)
                                    <div class="text-muted small"><bdi dir="ltr"><span translate="no">{{ $movement->variant?->sku ?? $movement->product?->sku }}</span></bdi></div>
                                @endif
                            </td>
                            <td role="cell"><span aria-hidden="true" class="inventory-field-label">{{ __('Type') }}</span>
                                <span class="badge admin-status-badge badge-soft-secondary">{{ $movement->type_label }}</span>
                            </td>
                            <td class="{{ (int) $movement->quantity_change >= 0 ? 'text-success' : 'text-danger' }} fw-bold" role="cell"><span aria-hidden="true" class="inventory-field-label">{{ __('Change') }}</span>
                                {{ (int) $movement->quantity_change >= 0 ? '+' : '' }}{{ (int) $movement->quantity_change }}
                            </td>
                            <td role="cell"><span aria-hidden="true" class="inventory-field-label">{{ __('Balance') }}</span>{{ $movement->balance_after ?? '—' }}</td>
                            <td role="cell"><span aria-hidden="true" class="inventory-field-label">{{ __('Reference') }}</span>
                                @if($movement->purchase)
                                    <a class="small fw-semibold" data-movement-purchase-link href="{{ route('admin.purchases.show', $movement->purchase) }}">{{ __('Purchase') }} <bdi><span translate="no">{{ $movement->purchase->reference ?: ('#'.$movement->purchase->id) }}</span></bdi></a>
                                @elseif($movement->order)
                                    @if(auth()->user()?->hasPermission('orders.view'))
                                        <a class="small fw-semibold" data-movement-order-link href="{{ route('admin.orders.show', $movement->order) }}">{{ __('Order') }} <bdi><span translate="no">{{ $movement->order->order_number ?? ('#'.$movement->order->id) }}</span></bdi></a>
                                    @else
                                        <span class="small">{{ __('Order') }} <bdi><span translate="no">{{ $movement->order->order_number ?? ('#'.$movement->order->id) }}</span></bdi></span>
                                    @endif
                                @else
                                    <span class="text-muted small">{{ match ($movement->meta['source'] ?? null) {
                                        'manual_adjustment' => __('Manual adjustment'),
                                        'catalog_editor' => __('Product editor'),
                                        'catalog_inline' => __('Catalog quick edit'),
                                        default => __('Manual / system'),
                                    } }}</span>
                                @endif
                            </td>
                            <td role="cell"><span aria-hidden="true" class="inventory-field-label">{{ __('Reason') }}</span><span translate="no">{{ $movement->reason ?: '—' }}</span></td>
                        </tr>
                    @empty
                        <tr role="row">
                            <td colspan="7" role="cell" class="py-5">
                                <div class="admin-empty-state py-4">
                                    <div class="empty-icon"><i class="mdi mdi-archive-off-outline"></i></div>
                                    <h5 class="mb-2">{{ __('No inventory movements found') }}</h5>
                                    <p class="text-muted mb-0">{{ __('Try clearing the filters or wait for new stock activity.') }}</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@if($movements->hasPages())
    <div class="mt-4">{{ $movements->links() }}</div>
@endif
</div>
