<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\PasswordRecoveryIdentity;
use App\Services\Auth\PendingEmailChange;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class ResetPasswordController extends Controller
{
    use ResetsPasswords;

    protected $redirectTo = '/home';

    public function reset(Request $request)
    {
        $request->validate($this->rules(), $this->validationErrorMessages());
        $resetUser = null;
        $credentials = $this->credentials($request);

        $response = app(PasswordRecoveryIdentity::class)->withLockedOwner(
            $request->input('email'),
            function (User $owner) use ($credentials, &$resetUser) {
                $credentials['id'] = $owner->id;
                $credentials['email'] = $owner->email;

                return $this->broker()->reset($credentials, function (User $user, string $password) use ($owner, &$resetUser) {
                    if (! $user->is($owner) || $user->email !== $owner->email) {
                        throw new \LogicException('Password recovery identity changed.');
                    }
                    $this->setUserPassword($user, $password);
                    $user->setRememberToken(Str::random(60));
                    PendingEmailChange::clear($user);
                    $user->saveOrFail();
                    $resetUser = $user;
                });
            }
        );

        if ($response === Password::PASSWORD_RESET) {
            event(new PasswordReset($resetUser));
            $this->guard()->login($resetUser);

            return $this->sendResetResponse($request, $response);
        }

        return $this->sendResetFailedResponse($request, $response);
    }
}
