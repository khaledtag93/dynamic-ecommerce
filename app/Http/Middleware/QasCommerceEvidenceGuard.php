<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Admin\QasCommerceEvidenceController;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** The same exact-path classifier guards boot and the pre-session boundary. */
final class QasCommerceEvidenceGuard
{
    public const PATH = 'admin/qa/commerce-evidence';
    public const ENVIRONMENT = 'qas.commerce-evidence.environment';

    private static function matches(Request $request): bool
    {
        return trim(rawurldecode($request->getPathInfo()), '/') === self::PATH;
    }

    public static function isEvidenceRequest(Application $app): bool
    {
        return $app->bound('request') && $app['request'] instanceof Request && self::matches($app['request']);
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::matches($request)) {
            return $next($request);
        }

        try {
            $environment = match (true) {
                app()->environment('staging') && config('app.env') === 'staging'
                    && rtrim((string) config('app.url'), '/') === 'https://v42.tag-marketplace.com'
                    && strtolower($request->getHost()) === 'v42.tag-marketplace.com' => 'QAS',
                app()->environment('testing') && config('app.env') === 'testing' => 'TEST_ONLY',
                default => null,
            };
            abort_unless($environment !== null && config('app.debug') === false, 404);
            abort_unless(in_array($request->getRealMethod(), ['GET', 'HEAD'], true)
                && $request->getMethod() === $request->getRealMethod(), 405);
            $session = config('session.driver');
            $cacheStore = config('cache.limiter') ?: config('cache.default');
            $cache = config('cache.stores.'.$cacheStore.'.driver');
            $defaultCache = config('cache.stores.'.config('cache.default').'.driver');
            abort_unless(($environment === 'QAS' ? $session === 'file' : in_array($session, ['array', 'file'], true))
                && in_array($cache, ['array', 'file'], true) && in_array($defaultCache, ['array', 'file'], true)
                && config('auth.defaults.guard') === 'web', 503);

            $connection = DB::connection();
            abort_unless($connection->getDriverName() === 'mysql', 404);
            $identity = $connection->selectOne('SELECT DATABASE() AS connected_database', [], false);
            abort_unless(hash_equals($environment === 'QAS' ? 'u637857322_v42_rehearsal' : 'dynamic_test',
                (string) ($identity->connected_database ?? '')), 404);

            // Refuse stale/incorrect cached routing before any action executes.
            $route = app('router')->getRoutes()->match($request);
            // Laravel retains the bare invokable class in the controller metadata;
            // the normalized 'uses' action is the actual dispatch target.
            abort_unless($route->getName() === 'admin.qa.commerce-evidence'
                && $route->uri() === self::PATH
                && $route->getAction('uses') === QasCommerceEvidenceController::class.'@__invoke', 404);
            // Existing session only; no remember-cookie login or token write.
            $request->cookies->remove(Auth::guard('web')->getRecallerName());
            abort_unless($connection->transactionLevel() === 0 && ! $connection->getPdo()->inTransaction(), 503);

            // Fixed MySQL transaction control, not arbitrary SQL or DML.
            $connection->getPdo()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $connection->beginTransaction();
            try {
                $request->attributes->set(self::ENVIRONMENT, $environment);
                $response = $next($request);
            } finally {
                $request->attributes->remove(self::ENVIRONMENT);
                $connection->rollBack();
            }
            if ($response->getStatusCode() !== 200) {
                $status = $response->getStatusCode();
                return $this->denied($status >= 300 && $status < 400 ? 403 : $status);
            }

            return $this->headers($response);
        } catch (HttpExceptionInterface $exception) {
            return $this->denied($exception->getStatusCode());
        } catch (Throwable) {
            return $this->denied(503);
        }
    }

    private function denied(int $status): Response
    {
        $status = in_array($status, [401, 403, 404, 405, 409, 422, 429, 503], true) ? $status : 503;
        return $this->headers(response()->json(['status' => 'BLOCKED', 'code' => match ($status) {
            401 => 'AUTH_REQUIRED',
            403 => 'ACCESS_DENIED',
            404 => 'NOT_FOUND',
            405 => 'METHOD_NOT_ALLOWED',
            409 => 'SCOPE_OR_INTEGRITY_MISMATCH',
            422 => 'INVALID_INPUT',
            429 => 'RATE_LIMITED',
            default => 'EVIDENCE_UNAVAILABLE',
        }], $status));
    }

    private function headers(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        return $response;
    }
}
