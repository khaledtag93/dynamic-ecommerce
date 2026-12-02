<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\PendingEmailChange;
use App\Services\Auth\SessionCredentialBinding;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        return view('frontend.account.index', [
            'recentOrders' => $user->orders()->latest()->limit(3)->get(),
            'ordersCount' => $user->orders()->count(),
            'unreadCount' => $user->unreadNotifications()->count(),
            'addressesCount' => $user->addresses()->count(),
        ]);
    }

    public function updateProfile(Request $request, PendingEmailChange $change): RedirectResponse|JsonResponse
    {
        $original = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($original->id)],
            'current_password' => [Rule::requiredIf($request->input('email') !== $original->email), 'nullable', 'string', 'current_password'],
        ]);
        $status = null;
        $prepared = null;
        $staffChanged = false;

        try {
            $user = DB::transaction(function () use ($original, $data, $request, $change, &$status, &$prepared, &$staffChanged) {
                $user = User::query()->lockForUpdate()->findOrFail($original->id);
                $user->name = $data['name'];
                if ($user->email !== $data['email']) {
                    abort_unless((int) $user->role_as === (int) $original->role_as, 403);
                    PendingEmailChange::requirePassword($user, $request->input('current_password'));
                    if ((int) $user->role_as === 0) {
                        $status = $change->prepare($user, $data['email'], $request);
                        if ($status === 'prepared') {
                            $prepared = $user;
                        }
                    } else {
                        // Preserve the existing staff profile behavior, but serialize
                        // its email-keyed recovery state with the same identity lock.
                        $old = $user->email;
                        $user->email = $data['email'];
                        $user->email_verified_at = null;
                        $user->email_identity_version++;
                        PendingEmailChange::clear($user);
                        $user->saveOrFail();
                        PendingEmailChange::deleteResetTokens($old, $user->email);
                        $staffChanged = true;
                    }
                }
                $user->saveOrFail();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('The email has already been taken.')]);
        }

        if ($prepared) {
            $status = $change->send($prepared);
        }
        $message = $status ? $change->message($status) : __('Profile updated.');
        $user = $original->refresh();
        $pending = PendingEmailChange::state($user);

        if ($request->expectsJson() || $request->header('X-Account-Live') === '1') {
            return response()->json([
                'message' => $message,
                'user' => ['name' => $user->name, 'email' => $user->email],
                'email_verification_required' => $staffChanged || $pending !== null,
                'email_verified' => $user->hasVerifiedEmail(),
                'pending_email_change' => $pending,
            ]);
        }

        return back()->with('success', $message);
    }

    public function updatePassword(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validateWithBag('passwordUpdate', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $updatedUser = DB::transaction(function () use ($request, $data) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            PendingEmailChange::requirePassword($user, $data['current_password'], 'passwordUpdate');
            $user->password = Hash::make($data['password']);
            $user->setRememberToken(Str::random(60));
            PendingEmailChange::clear($user);
            $user->saveOrFail();

            return $user;
        });
        // Bind only the credential generation committed by this request.
        Auth::guard('web')->setUser($updatedUser);
        $request->session()->regenerate(true);
        SessionCredentialBinding::bind($request->session(), $updatedUser);
        $message = __('Password updated.');

        if ($request->expectsJson() || $request->header('X-Account-Live') === '1') {
            return response()->json(['message' => $message, 'pending_email_change' => null]);
        }

        return back()->with('success', $message);
    }
}
