@extends('layouts.admin')

@section('title', __('Invalid reporting period'))

@section('content')
<div class="admin-page-shell">
    <x-admin.page-header :title="__('Invalid reporting period')" :description="__('Choose valid calendar dates in YYYY-MM-DD format, from oldest to newest, ending no later than today, for a maximum of 90 days.')">
        <a href="{{ $retryUrl }}" class="btn btn-primary">{{ __('Return to report') }}</a>
    </x-admin.page-header>
    <div class="alert alert-warning" role="alert">{{ __('The report was not generated. Choose a valid period and try again.') }}</div>
</div>
@endsection
