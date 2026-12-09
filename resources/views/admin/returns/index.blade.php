@extends('layouts.admin')

@section('title', __('Returns & RMA') . ' | ' . __('Admin'))

@section('content')
<div class="admin-page-shell return-workspace" data-live-list>
    <x-admin.page-header :kicker="__('Operations')" :title="__('Returns & RMA')" :description="__('Review customer return requests, approve quantities, receive physical items, control restock, and link the final refund or exchange outcome.')" />

    <div class="admin-card mb-4">
        <div class="admin-card-body">
            <form method="GET" action="{{ route('admin.returns.index') }}" class="return-filter-grid" data-live-filter>
                <div>
                    <label class="form-label fw-semibold" for="returnSearch">{{ __('Search') }}</label>
                    <input id="returnSearch" type="search" name="search" maxlength="100" data-live-search autocomplete="off" class="form-control" value="{{ $filters['search'] }}" placeholder="{{ __('Return reference, order, customer, or email') }}">
                </div>
                <div>
                    <label class="form-label fw-semibold" for="returnStatus">{{ __('Status') }}</label>
                    <select id="returnStatus" name="status" class="form-select" data-live-filter-control>
                        <option value="">{{ __('All statuses') }}</option>
                        @foreach($statusOptions as $value => $label)
                            <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label fw-semibold" for="returnPerPage">{{ __('Per page') }}</label>
                    <select id="returnPerPage" name="per_page" class="form-select" data-live-filter-control>
                        @foreach([20,40,80] as $size)
                            <option value="{{ $size }}" @selected((int)$filters['per_page'] === $size)>{{ $size }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="return-filter-actions d-flex gap-2 flex-wrap justify-content-end">
                    <button class="btn btn-primary flex-fill">{{ __('Filter') }}</button>
                    <a href="{{ route('admin.returns.index') }}" class="btn btn-light border flex-fill" data-live-reset>{{ __('Reset') }}</a>
                </div>
            </form>
            <div class="small mt-2" role="status" aria-live="polite" data-live-status
                 data-loading="{{ __('Updating results...') }}"
                 data-updated="{{ __('Results updated.') }}"
                 data-error="{{ __('Could not update results. Open the full page to retry.') }}"></div>
            <a href="{{ route('admin.returns.index') }}" class="small" data-live-fallback hidden>{{ __('Open full page') }}</a>
        </div>
    </div>

    @include('admin.returns._results')
</div>
@endsection

@push('scripts')
    <script defer src="{{ asset('admin/js/live-list.js') }}"></script>
@endpush

@push('styles')
<style>
.return-workspace { grid-template-columns:minmax(0,1fr); min-width:0; max-width:100%; gap:1rem; }
.return-workspace > *, .return-workspace .admin-card, .return-workspace .admin-card-body, .return-workspace [data-live-results] { min-width:0; max-width:100%; }
.return-queue-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,9rem),1fr)); gap:.5rem; }
.return-queue-grid .btn { min-width:0; white-space:normal; overflow-wrap:anywhere; }
.return-filter-grid { display:grid; grid-template-columns:minmax(0,2fr) minmax(0,1fr) minmax(0,1fr); align-items:end; gap:.75rem; }
.return-filter-grid > * { min-width:0; }
.return-filter-grid .form-control, .return-filter-grid .form-select { width:100%; min-width:0; }
.return-filter-actions { grid-column:1/-1; }
.return-workspace .table-responsive { max-width:100%; overflow-x:auto; }
@media(max-width:767.98px) { .return-filter-grid { grid-template-columns:minmax(0,1fr); } .return-queue-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
</style>
@endpush
