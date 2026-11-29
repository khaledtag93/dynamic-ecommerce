<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\Request;

final class CustomerVerifyEmail extends VerifyEmail
{
    protected function buildMailMessage($url)
    {
        return parent::buildMailMessage($url)->line(__('Verification link expires in 60 minutes.'));
    }

    protected function verificationUrl($notifiable)
    {
        // Reset the cloned route generator so it cannot retain the request
        // host through an already-resolved RouteUrlGenerator.
        $origin = rtrim(config('app.url'), '/');
        $generator = clone app('url');
        $generator->setRequest(Request::create($origin));
        $generator->useOrigin($origin);
        $generator->forceScheme(parse_url($origin, PHP_URL_SCHEME));

        return $generator->temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
            'version' => $notifiable->email_identity_version,
        ]);
    }
}
