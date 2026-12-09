                    <div class="pos-total-row">
                        <span class="text-muted">{{ __('Units') }}</span>
                        <strong>{{ $summary['items_count'] }}</strong>
                    </div>
                    <div class="pos-total-row">
                        <span class="text-muted">{{ __('Subtotal') }}</span>
                        <strong>EGP {{ number_format($summary['subtotal'], 2) }}</strong>
                    </div>
                    @if($summary['line_discount_total'] > 0)
                        <div class="pos-total-row">
                            <span class="text-muted">{{ __('Line discounts') }}</span>
                            <strong>-EGP {{ number_format($summary['line_discount_total'], 2) }}</strong>
                        </div>
                    @endif

                    @if($canDiscount || $summary['order_discount_total'] > 0)
                        <details class="pos-discount-panel my-2" @if($summary['order_discount_total'] > 0) open @endif>
                            <summary class="d-flex justify-content-between align-items-center gap-2">
                                <span><i class="mdi mdi-sale-outline me-1"></i>{{ __('Sale discount') }}</span>
                                @if($summary['order_discount_total'] > 0)
                                    <span class="badge badge-soft-success">-EGP {{ number_format($summary['order_discount_total'], 2) }}</span>
                                @endif
                            </summary>
                            <div class="mt-3">
                                @if($canDiscount)
                                    <form method="POST" action="{{ route('admin.pos.discount.update', $cart) }}" class="d-grid gap-2" data-pos-routine>
                                        @csrf
                                        @method('PATCH')
                                        <div class="row g-2">
                                            <div class="col-sm-5">
                                                <label class="form-label small fw-semibold" for="posSaleDiscountType">{{ __('Discount type') }}</label>
                                                <select id="posSaleDiscountType" name="discount_type" class="form-select form-select-sm" required aria-required="true">
                                                    <option value="{{ \App\Services\Commerce\PosService::DISCOUNT_TYPE_FIXED }}" @selected($cart->discount_type === \App\Services\Commerce\PosService::DISCOUNT_TYPE_FIXED)>{{ __('Fixed amount') }}</option>
                                                    <option value="{{ \App\Services\Commerce\PosService::DISCOUNT_TYPE_PERCENT }}" @selected($cart->discount_type === \App\Services\Commerce\PosService::DISCOUNT_TYPE_PERCENT)>{{ __('Percentage') }}</option>
                                                </select>
                                            </div>
                                            <div class="col-sm-7">
                                                <label class="form-label small fw-semibold" for="posSaleDiscountValue">{{ __('Discount value') }}</label>
                                                <input id="posSaleDiscountValue" name="discount_value" type="number" min="0.01" step="0.01" max="999999999.99" value="{{ (float) ($cart->discount_value ?? 0) ?: '' }}" class="form-control form-control-sm" required aria-required="true">
                                            </div>
                                        </div>
                                        <div>
                                            <label class="form-label small fw-semibold" for="posSaleDiscountReason">{{ __('Discount reason') }}</label>
                                            <input id="posSaleDiscountReason" name="discount_reason" type="text" maxlength="255" value="{{ $cart->discount_reason }}" class="form-control form-control-sm" placeholder="{{ __('Required for audit') }}" required aria-required="true">
                                        </div>
                                        <div class="small text-muted">{{ __('Fixed discounts are amounts in EGP; percentage discounts are calculated from current locked prices.') }}</div>
                                        <button class="btn btn-sm btn-light border" data-loading-text="{{ __('Applying...') }}">{{ __('Apply discount') }}</button>
                                    </form>
                                @endif

                                @if($summary['order_discount_total'] > 0)
                                    <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mt-2">
                                        <div class="text-muted small">{{ $cart->discount_reason }}</div>
                                        <form method="POST" action="{{ route('admin.pos.discount.destroy', $cart) }}" data-pos-routine>
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-link text-danger p-0">{{ __('Remove discount') }}</button>
                                        </form>
                                    </div>
                                @endif
                                <div class="small text-muted mt-2">{{ __('The discount reason is kept in the admin audit trail and is not printed on the customer receipt.') }}</div>
                            </div>
                        </details>
                    @endif

                    @if($summary['discount_total'] > 0)
                        <div class="pos-total-row">
                            <span class="text-muted">{{ __('Discount total') }}</span>
                            <strong>-EGP {{ number_format($summary['discount_total'], 2) }}</strong>
                        </div>
                    @endif
                    <div class="pos-total-row pos-total-row--grand">
                        <span>{{ __('Total') }}</span>
                        <strong>EGP {{ number_format($summary['grand_total'], 2) }}</strong>
                    </div>
