<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\PasswordRecoveryIdentity;
use App\Services\Auth\PasswordResetLink;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class ForgotPasswordController extends Controller
{
    use SendsPasswordResetEmails;

    public function sendResetLinkEmail(Request $request)
    {
        $this->validateEmail($request);
        $delivery = null;

        $response = app(PasswordRecoveryIdentity::class)->withLockedOwner(
            $request->input('email'),
            function (User $owner) use (&$delivery) {
                return $this->broker()->sendResetLink(
                    ['id' => $owner->id, 'email' => $owner->email],
                    function (User $user, string $token) use (&$delivery, $owner) {
                        if (! $user->is($owner) || $user->email !== $owner->email) {
                            throw new \LogicException('Password recovery identity changed.');
                        }
                        // Preserve the framework notification and event, but
                        // deliver only after the transaction releases its lock.
                        $delivery = [$user, $token];

                        return Password::RESET_LINK_SENT;
                    }
                );
            }
        );

        // The broker has already completed its existing token/throttle work.
        // Invalid origin suppresses delivery and its event, not token issuance.
        if ($delivery && PasswordResetLink::origin() !== null) {
            [$user, $token] = $delivery;
            $user->sendPasswordResetNotification($token);
            event(new PasswordResetLinkSent($user));
        }

        return $response === Password::RESET_LINK_SENT
            ? $this->sendResetLinkResponse($request, $response)
            : $this->sendResetLinkFailedResponse($request, $response);
    }

    /**
     * Hide whether an email is registered or an actual account was throttled.
     */
    protected function sendResetLinkFailedResponse(Request $request, $response)
    {
        return $this->sendResetLinkResponse($request, Password::RESET_LINK_SENT);
    }
}
