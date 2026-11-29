<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\CustomerEmailVerification;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class VerificationController extends Controller
{
    public function __construct(private CustomerEmailVerification $verification)
    {
        $this->middleware('auth');
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless((int) $user->role_as === 0 && $this->verification->matchesOrigin($request), 403);

        return $user;
    }

    public function show(Request $request)
    {
        $user = $this->customer($request);

        return $user->hasVerifiedEmail()
            ? redirect()->route('account.index')
            : view('auth.verify');
    }

    public function resend(Request $request)
    {
        $user = $this->customer($request);
        if ($user->hasVerifiedEmail()) {
            return redirect()->route('account.index')->with('status', __('Your email is already verified.'));
        }
        $status = $this->verification->requestLink($user, $request);

        return redirect()->route('verification.notice')->with('verification_feedback', $this->verification->message($status));
    }

    public function verify(Request $request, string $id, string $hash)
    {
        $user = $this->customer($request);
        if (! URL::hasValidSignature($request)) {
            return response()->view('auth.verify', [
                'verificationError' => __('This verification link is invalid or expired. Request a new link.'),
            ], 403);
        }

        // Re-read under the row lock so a simultaneous role/email change or
        // second verification cannot verify the wrong account or emit twice.
        $version = $request->query('version');
        $verified = DB::transaction(function () use ($user, $id, $hash, $version) {
            $current = User::query()->lockForUpdate()->findOrFail($user->getKey());
            abort_unless((int) $current->role_as === 0
                && hash_equals((string) $current->getKey(), $id)
                && is_string($version)
                && hash_equals((string) $current->email_identity_version, $version)
                && hash_equals(sha1($current->getEmailForVerification()), $hash), 403);
            if ($current->hasVerifiedEmail()) {
                return null;
            }

            abort_unless($current->markEmailAsVerified(), 500);

            return $current;
        });
        if ($verified) {
            event(new Verified($verified));
        }

        return redirect()->route('account.index')->with('success', __('Your email is verified.'));
    }
}
