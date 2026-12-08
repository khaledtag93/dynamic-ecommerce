@extends('layouts.admin')

@section('title', __('Customer Support') . ' | ' . __('Admin'))

@section('content')
<x-admin.page-header
    :kicker="__('Customer service')"
    :title="__('Customer Support')"
    :description="__('Track customer cases, ownership, urgency, order context, and conversation progress from one workspace.')"
>
    @if(auth()->user()?->hasPermission('support.manage'))
        <a href="{{ route('admin.support.settings') }}" class="btn btn-light border btn-text-icon"><i class="mdi mdi-tune-variant"></i><span>{{ __('Support settings') }}</span></a>
        <a href="{{ route('admin.support.create') }}" class="btn btn-primary btn-text-icon"><i class="mdi mdi-plus"></i><span>{{ __('New support case') }}</span></a>
    @endif
</x-admin.page-header>

<div class="admin-page-shell" data-live-list>
    <div class="admin-card mb-3">
        <div class="admin-card-body">
            <h2 class="h5 mb-2">{{ __('Support work queue') }}</h2>
            <p class="small text-muted mb-3">{{ __('Choose a queue to focus on cases that need your attention. Counts cover all cases, before search filters.') }}</p>
            <div class="d-flex flex-wrap gap-2" aria-label="{{ __('Support work queue') }}">
                @foreach([
                    ['queue'=>'overdue','label'=>__('SLA breached'),'value'=>$stats['sla_breached']],
                    ['queue'=>'urgent','label'=>__('Urgent'),'value'=>$stats['urgent']],
                    ['queue'=>'unassigned','label'=>__('Unassigned'),'value'=>$stats['unassigned']],
                    ['queue'=>'mine','label'=>__('Assigned to me'),'value'=>$stats['mine']],
                    ['queue'=>'active','label'=>__('Open cases'),'value'=>$stats['open']],
                    ['queue'=>'resolved','label'=>__('Resolved'),'value'=>$stats['resolved']],
                ] as $card)
                    <a data-live-link href="{{ route('admin.support.index', ['queue'=>$card['queue']]) }}" class="btn btn-light border text-start">
                        {{ $card['label'] }} <span class="badge text-bg-secondary">{{ $card['value'] }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>

    <div class="admin-card mb-4">
        <div class="admin-card-body">
            <form method="GET" action="{{ route('admin.support.index') }}" class="admin-filter-grid" data-live-filter>
                <div>
                    <label class="form-label fw-semibold" for="supportQueue">{{ __('Work queue') }}</label>
                    <select id="supportQueue" name="queue" class="form-select" data-live-filter-control>
                        @foreach([''=>'All cases','active'=>'Open cases','urgent'=>'Urgent','unassigned'=>'Unassigned','overdue'=>'SLA breached','mine'=>'Assigned to me','resolved'=>'Resolved'] as $key => $label)
                            <option value="{{ $key }}" @selected($filters['queue'] === $key)>{{ __($label) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label fw-semibold" for="supportCaseSearch">{{ __('Search cases') }}</label>
                    <input id="supportCaseSearch" type="search" name="search" maxlength="100" value="{{ $filters['search'] }}" class="form-control" placeholder="{{ __('Case, subject, customer, email, or order') }}" autocomplete="off" data-live-search>
                </div>
                <div>
                    <label class="form-label fw-semibold" for="supportCaseStatus">{{ __('Status') }}</label>
                    <select id="supportCaseStatus" name="status" class="form-select" data-live-filter-control>
                        <option value="">{{ __('All statuses') }}</option>
                        @foreach(\App\Models\SupportCase::statusOptions() as $value => $label)
                            <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label fw-semibold" for="supportCasePriority">{{ __('Priority') }}</label>
                    <select id="supportCasePriority" name="priority" class="form-select" data-live-filter-control>
                        <option value="">{{ __('All priorities') }}</option>
                        @foreach(\App\Models\SupportCase::priorityOptions() as $value => $label)
                            <option value="{{ $value }}" @selected($filters['priority'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label fw-semibold" for="supportCaseOwner">{{ __('Owner') }}</label>
                    <select id="supportCaseOwner" name="assigned_to_user_id" class="form-select" data-live-filter-control>
                        <option value="">{{ __('All owners') }}</option>
                        @foreach($staff as $member)
                            <option value="{{ $member->id }}" @selected((int)$filters['assigned_to_user_id'] === (int)$member->id)>{{ $member->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label fw-semibold" for="supportCasePerPage">{{ __('Per page') }}</label>
                    <select id="supportCasePerPage" name="per_page" class="form-select" data-live-filter-control>
                        @foreach([20,40,80] as $size)
                            <option value="{{ $size }}" @selected((int)$filters['per_page'] === $size)>{{ $size }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="admin-filter-actions">
                    <button class="btn btn-primary btn-text-icon"><i class="mdi mdi-filter-outline"></i><span>{{ __('Apply') }}</span></button>
                    <a href="{{ route('admin.support.index') }}" class="btn btn-light border btn-text-icon" data-live-reset><i class="mdi mdi-refresh"></i><span>{{ __('Reset') }}</span></a>
                </div>
            </form>
            <div class="small mt-2" role="status" aria-live="polite" data-live-status
                 data-loading="{{ __('Updating results...') }}"
                 data-updated="{{ __('Results updated.') }}"
                 data-error="{{ __('Could not update results. Open the full page to retry.') }}"></div>
            <a href="{{ route('admin.support.index') }}" class="small" data-live-fallback hidden>{{ __('Open full page') }}</a>
        </div>
    </div>

    @include('admin.support._results')
</div>
@endsection

@push('scripts')
    <script defer src="{{ asset('admin/js/live-list.js') }}"></script>
@endpush
