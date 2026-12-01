<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\QasCommerceEvidenceGuard;
use App\Services\System\QasCommerceEvidenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class QasCommerceEvidenceController extends Controller
{
    public function __invoke(Request $request, QasCommerceEvidenceService $evidence): JsonResponse
    {
        $environment = $request->attributes->get(QasCommerceEvidenceGuard::ENVIRONMENT);
        abort_unless(in_array($environment, ['QAS', 'TEST_ONLY'], true), 404);
        $guard = Auth::guard('web');
        $user = $guard->user();
        abort_unless($user && $request->hasSession()
            && (string) $request->session()->get($guard->getName()) === (string) $user->getAuthIdentifier()
            && ! $guard->viaRemember(), 401);
        abort_unless($user->isLegacyAdmin() && $user->roles()->exists(), 403);
        // Existing variadic permission middleware is OR, not AND.
        foreach (['settings.manage', 'orders.view', 'payments.view', 'inventory.manage', 'catalog.manage'] as $permission) {
            abort_unless($user->hasPermission($permission), 403);
        }
        $input = $request->query->all();
        // Raw query contract also rejects repeated keys or whitespace that
        // PHP/Laravel could otherwise collapse or normalize.
        $raw = (string) $request->server->get('QUERY_STRING', '');
        abort_unless(($raw === '' || preg_match('/\Acase=[A-Za-z0-9-]+\z/', $raw) === 1)
            && array_diff(array_keys($input), ['case']) === [] && $request->getContent() === '', 422);
        $tag = $input['case'] ?? null;
        abort_unless(! array_key_exists('case', $input) || (is_string($tag) && $evidence->validTag($tag)), 422);
        try {
            return response()->json($evidence->snapshot($environment, $tag));
        } catch (HttpExceptionInterface $exception) {
            abort($exception->getStatusCode());
        } catch (Throwable) {
            // Do not chain a QueryException or other sensitive original error.
            abort(503);
        }
    }
}
