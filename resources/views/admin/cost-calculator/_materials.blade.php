        <div class="col-xl-5 col-xxl-4" id="cost-materials">
            <div class="admin-card admin-card-body">
                <div class="cost-section-title">
                    <div>
                        <h5>{{ __('Raw Materials') }}</h5>
                        <p class="text-muted mb-0">{{ __('This is your reusable material price list.') }}</p>
                    </div>
                    <span class="badge bg-light text-dark">{{ $materials->count() }}</span>
                </div>

                <form method="POST" action="{{ route('admin.cost-calculator.materials.store') }}" class="mb-4" data-submit-loading>
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">{{ __('Material name') }}</label>
                        <input type="text" name="name" class="form-control" placeholder="{{ __('Example: MDF wood') }}" required>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label">{{ __('Code') }}</label>
                            <input type="text" name="code" class="form-control" placeholder="{{ __('Optional') }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">{{ __('Unit') }}</label>
                            <input type="text" name="unit" class="form-control" placeholder="{{ __('Meter') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">{{ __('Unit price') }}</label>
                            <input type="number" step="0.01" min="0" name="unit_price" class="form-control" required>
                        </div>
                    </div>
                    <div class="mt-3">
                        <label class="form-label">{{ __('Notes') }}</label>
                        <textarea name="notes" rows="2" class="form-control" placeholder="{{ __('Optional') }}"></textarea>
                    </div>
                    <button class="btn btn-primary w-100 mt-3" type="submit">
                        <i class="mdi mdi-plus"></i> {{ __('Add material') }}
                    </button>
                </form>

                <div class="table-responsive">
                    <table class="table table-sm align-middle cost-table">
                        <thead>
                            <tr>
                                <th>{{ __('Material') }}</th>
                                <th>{{ __('Unit') }}</th>
                                <th class="text-end">{{ __('Unit price') }}</th>
                                <th class="text-end">{{ __('Action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($materials as $material)
                                <tr>
                                    <td>
                                        <strong>{{ $material->name }}</strong>
                                        @if($material->code)
                                            <div class="small text-muted">{{ $material->code }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $material->unit }}</td>
                                    <td class="text-end">{{ number_format($material->unit_price, 2) }}</td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('admin.cost-calculator.materials.destroy', $material) }}" data-submit-loading data-confirm-title="{{ __('Delete material') }}" data-confirm-message="{{ __('Delete this material?') }}" data-confirm-subtitle="{{ __('This removes the reusable material record from the material list.') }}" data-confirm-ok="{{ __('Delete') }}" data-confirm-cancel="{{ __('Cancel') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" type="submit" title="{{ __('Delete') }}">
                                                <i class="mdi mdi-delete-outline"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">{{ __('No raw materials yet.') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
