@extends('layouts.app')

@section('title', __('Verify email') . ' | ' . ($storeSettings['store_name'] ?? 'Storefront'))

@section('content')
<section class="py-5 lc-page-shell">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-xl-5 col-lg-6">
                <div class="lc-card p-4 p-lg-5">
                    <div class="text-center mb-4">
                        <div class="text-uppercase small text-muted fw-bold">{{ __('Customer account access') }}</div>
                        <h1 class="fw-bold mb-2">{{ __('Verify your email') }}</h1>
                        <p class="text-muted mb-0">{{ __('Use the verification link to confirm your email. You can continue shopping without waiting.') }}</p>
                    </div>

                    <p class="text-center text-break fw-bold" dir="ltr">{{ auth()->user()->email }}</p>
                    @isset($verificationError)
                        <div class="alert alert-danger border-0 rounded-4" role="alert">{{ $verificationError }}</div>
                    @endisset
                    @if (session('verification_feedback'))
                        <div class="alert alert-info border-0 rounded-4" role="status">{{ session('verification_feedback') }}</div>
                    @endif
                    <p class="text-muted small">{{ __('Verification link expires in 60 minutes.') }} {{ __('Sign in using the account that requested this link.') }}</p>

                    <div class="d-grid gap-3">
                        <p class="text-muted mb-0">{{ __('Did not receive the email? You can request another verification link.') }}</p>
                        <form method="POST" action="{{ route('verification.resend') }}" data-submit-loading>
                            @csrf
                            <button type="submit" class="btn lc-btn-primary w-100" data-loading-text="{{ __('Sending verification link...') }}">{{ __('Send another verification link') }}</button>
                        </form>
                        <a href="{{ route('account.index') }}" class="btn lc-btn-soft">{{ __('Change email address') }}</a>
                        <a href="{{ route('frontend.home') }}" class="btn lc-btn-soft">{{ __('Back to store') }}</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
