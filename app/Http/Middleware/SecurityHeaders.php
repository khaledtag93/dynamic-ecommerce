<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $privateNotificationPage = in_array($request->method(), ['GET', 'HEAD'], true)
            && $request->routeIs('admin.settings.notifications', 'admin.settings.notifications.logs',
                'admin.settings.notifications.templates', 'admin.settings.notifications.automation',
                'admin.settings.notifications.diagnostics', 'admin.settings.whatsapp');
        $privateWorkforceOrOperationsPage = in_array($request->method(), ['GET', 'HEAD'], true)
            && $request->routeIs('admin.workforce.*', 'admin.settings.deploy-center');
        if ($privateNotificationPage || $privateWorkforceOrOperationsPage || \App\Support\NotificationActionFeedback::applies($request) || $request->routeIs('account.email.confirm', 'account.email.commit')) {
            $response->headers->set('Referrer-Policy', 'no-referrer');
            $response->headers->set('Cache-Control', 'no-store, private');
        } else {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        if ($request->isSecure()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains'
            );
        }

        return $response;
    }
}
