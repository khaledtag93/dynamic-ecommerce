<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Services\Auth\PendingEmailChange;
use Illuminate\Http\Request;

final class PendingEmailController extends Controller
{
    public function __construct(private PendingEmailChange $change) {}

    public function show(Request $request, string $id, string $nonce)
    {
        $user = $request->user()->fresh();
        abort_unless($user && $this->change->matchesLink($request, $user, $id, $nonce), 403);

        return response()->view('frontend.account.confirm-email', [
            'pendingEmail' => $user->pending_email,
            'confirmationUrl' => $request->fullUrl(),
        ])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function confirm(Request $request, string $id, string $nonce)
    {
        $user = $request->user()->fresh();
        abort_unless($user && $this->change->matchesLink($request, $user, $id, $nonce), 403);
        $request->validate(['current_password' => ['required', 'string']]);
        $this->change->confirm($request, $id, $nonce);
        $request->user()->refresh();

        return redirect()->route('account.index')->with('success', __('Your email address has been changed.'));
    }

    public function resend(Request $request)
    {
        $request->validate(['current_password' => ['required', 'string']]);
        $status = $this->change->resend($request);

        return redirect()->route('account.index')->with('success', $this->change->message($status));
    }

    public function cancel(Request $request)
    {
        $this->change->cancel($request);

        return redirect()->route('account.index')->with('success', __('Pending email change cancelled.'));
    }
}
