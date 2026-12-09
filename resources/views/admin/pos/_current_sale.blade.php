            <div class="admin-card">
                <div class="admin-card-body">
                    <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-3">
                        <div>
                            <h4 class="mb-1">{{ __('Current sale') }}</h4>
                            <div class="text-muted small">{{ __(':lines line(s) · :items unit(s)', ['lines' => $summary['lines_count'], 'items' => $summary['items_count']]) }}</div>
                        </div>
                        @if($cart->items->isNotEmpty())
                            <div class="d-flex gap-2 align-items-center flex-wrap">
                                <form id="posHoldForm" method="POST" action="{{ route('admin.pos.hold', $cart) }}" class="d-flex gap-2 align-items-center flex-wrap" data-submit-loading>
                                    @csrf
                                    <input type="hidden" name="customer_name" id="posHoldCustomerName">
                                    <input type="hidden" name="notes" id="posHoldNotes">
                                    <div>
                                        <input type="text" name="hold_label" maxlength="80" value="{{ old('hold_label', $cart->hold_label) }}" class="form-control form-control-sm @error('hold_label') is-invalid @enderror" style="width: 190px; max-width: 100%" aria-label="{{ __('Hold label (optional)') }}" placeholder="{{ __('Hold label (optional)') }}">
                                        @error('hold_label')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <button class="btn btn-light border btn-sm btn-text-icon" data-loading-text="{{ __('Holding...') }}">
                                        <i class="mdi mdi-pause-circle-outline"></i><span>{{ __('Hold sale') }}</span>
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.pos.clear', $cart) }}" data-submit-loading data-confirm-title="{{ __('Clear POS cart?') }}" data-confirm-message="{{ __('Remove every item from the current cashier cart?') }}" data-confirm-ok="{{ __('Clear cart') }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-light border btn-sm">{{ __('Clear cart') }}</button>
                                </form>
                            </div>
                        @endif
                    </div>

                    <div class="pos-sale-list" data-pos-sale-list>
                    @forelse($cart->items as $item)
                        @php
                            $availableStock = (int) ($item->variant?->stock ?? $item->product?->quantity ?? 0);
                            $lineSummary = $summary['lines'][$item->id] ?? ['gross_total' => 0, 'discount_total' => 0, 'net_total' => 0];
                            $lineGrossTotal = (float) $lineSummary['gross_total'];
                            $lineDiscount = (float) $lineSummary['discount_total'];
                            $lineTotal = (float) $lineSummary['net_total'];
                        @endphp
                        <div class="pos-cart-line">
                            <div class="pos-cart-line__item">
                                <div class="pos-line-name">{{ $item->product_name }}</div>
                                <div class="pos-line-meta">
                                    {{ $item->variant_name ?: __('Simple product') }}
                                    @if($item->sku) · {{ $item->sku }} @endif
                                    @if($item->barcode) · <span class="font-monospace">{{ $item->barcode }}</span> @endif
                                </div>
                                <div class="pos-line-meta mt-1">{{ __('Available stock') }}: {{ $availableStock }}</div>
                            </div>

                            <div class="pos-cart-line__unit">
                                <div class="text-muted small">{{ __('Unit price') }}</div>
                                <div class="pos-money">EGP {{ number_format((float) $item->unit_price, 2) }}</div>
                            </div>

                            <form method="POST" action="{{ route('admin.pos.items.update', ['posCart' => $cart->id, 'posCartItem' => $item->id]) }}" class="pos-quantity-control" data-pos-quantity="{{ $item->id }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="expected_quantity" value="{{ $item->quantity }}">
                                <button type="button" class="btn btn-sm btn-light border pos-qty-step" data-pos-step="-1" aria-label="{{ __('Decrease quantity') }}">−</button>
                                <input id="posQuantity-{{ $item->id }}" type="number" name="quantity" min="1" max="{{ max(1, min(9999, $availableStock)) }}" step="1" inputmode="numeric" required value="{{ $item->quantity }}" class="form-control form-control-sm @error('quantity') is-invalid @enderror" aria-label="{{ __('Quantity') }}">
                                <button type="button" class="btn btn-sm btn-light border pos-qty-step" data-pos-step="1" aria-label="{{ __('Increase quantity') }}">+</button>
                                <button class="btn btn-sm btn-light border pos-qty-fallback" title="{{ __('Update quantity') }}"><i class="mdi mdi-check"></i></button>
                            </form>

                            <div class="pos-cart-line__total">
                                <div class="text-muted small">{{ __('Line total') }}</div>
                                <div class="pos-money">EGP {{ number_format($lineTotal, 2) }}</div>
                                @if($lineDiscount > 0)
                                    <div class="text-muted small"><s>EGP {{ number_format($lineGrossTotal, 2) }}</s> · -EGP {{ number_format($lineDiscount, 2) }}</div>
                                @endif
                            </div>

                            <form method="POST" action="{{ route('admin.pos.items.destroy', ['posCart' => $cart->id, 'posCartItem' => $item->id]) }}" class="pos-cart-line__remove" data-pos-routine>
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-light border text-danger" title="{{ __('Remove item') }}"><i class="mdi mdi-delete-outline"></i></button>
                            </form>

                            @if($canDiscount || $lineDiscount > 0)
                                <div class="pos-cart-line__discount">
                                    <details class="pos-discount-panel" @if($lineDiscount > 0) open @endif>
                                        <summary class="d-flex justify-content-between align-items-center gap-2">
                                            <span><i class="mdi mdi-sale-outline me-1"></i>{{ __('Line discount') }}</span>
                                            @if($lineDiscount > 0)
                                                <span class="badge badge-soft-success">-EGP {{ number_format($lineDiscount, 2) }}</span>
                                            @endif
                                        </summary>
                                        <div class="mt-3">
                                            @if($canDiscount)
                                                <form method="POST" action="{{ route('admin.pos.items.discount.update', ['posCart' => $cart->id, 'posCartItem' => $item->id]) }}" class="pos-discount-form" data-pos-routine>
                                                    @csrf
                                                    @method('PATCH')
                                                    <div>
                                                        <label class="form-label small fw-semibold" for="posLineDiscountType-{{ $item->id }}">{{ __('Discount type') }}</label>
                                                        <select id="posLineDiscountType-{{ $item->id }}" name="discount_type" class="form-select form-select-sm" required aria-required="true">
                                                            <option value="{{ \App\Services\Commerce\PosService::DISCOUNT_TYPE_FIXED }}" @selected($item->discount_type === \App\Services\Commerce\PosService::DISCOUNT_TYPE_FIXED)>{{ __('Fixed amount') }}</option>
                                                            <option value="{{ \App\Services\Commerce\PosService::DISCOUNT_TYPE_PERCENT }}" @selected($item->discount_type === \App\Services\Commerce\PosService::DISCOUNT_TYPE_PERCENT)>{{ __('Percentage') }}</option>
                                                        </select>
                                                    </div>
                                                    <div>
                                                        <label class="form-label small fw-semibold" for="posLineDiscountValue-{{ $item->id }}">{{ __('Discount value') }}</label>
                                                        <input id="posLineDiscountValue-{{ $item->id }}" name="discount_value" type="number" min="0.01" step="0.01" max="999999999.99" value="{{ (float) ($item->discount_value ?? 0) ?: '' }}" class="form-control form-control-sm" required aria-required="true">
                                                    </div>
                                                    <div>
                                                        <label class="form-label small fw-semibold" for="posLineDiscountReason-{{ $item->id }}">{{ __('Discount reason') }}</label>
                                                        <input id="posLineDiscountReason-{{ $item->id }}" name="discount_reason" type="text" maxlength="255" value="{{ $item->discount_reason }}" class="form-control form-control-sm" placeholder="{{ __('Required for audit') }}" required aria-required="true">
                                                    </div>
                                                    <button class="btn btn-sm btn-light border" data-loading-text="{{ __('Applying...') }}">{{ __('Apply discount') }}</button>
                                                </form>
                                            @endif

                                            @if($lineDiscount > 0)
                                                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mt-2">
                                                    <div class="text-muted small">{{ $item->discount_reason }}</div>
                                                    <form method="POST" action="{{ route('admin.pos.items.discount.destroy', ['posCart' => $cart->id, 'posCartItem' => $item->id]) }}" data-pos-routine>
                                                        @csrf
                                                        @method('DELETE')
                                                        <button class="btn btn-sm btn-link text-danger p-0">{{ __('Remove discount') }}</button>
                                                    </form>
                                                </div>
                                            @endif
                                        </div>
                                    </details>
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="admin-empty-state py-5">
                            <div class="admin-empty-icon"><i class="mdi mdi-cart-outline"></i></div>
                            <h5>{{ __('POS cart is empty') }}</h5>
                            <p class="text-muted mb-0">{{ __('Scan the first physical item to start this sale.') }}</p>
                        </div>
                    @endforelse
                    </div>
                </div>
            </div>
