<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use App\Support\NotificationActionFeedback as Feedback;
use App\Support\NotificationPrivacy;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Illuminate\Http\Exceptions\HttpResponseException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /** Render only the approved notification mutation routes without raw exception details. */
    public function render($request, Throwable $e)
    {
        if (! Feedback::applies($request)) {
            return parent::render($request, $e);
        }
        if ($e instanceof AuthenticationException) {
            $response = parent::render($request, $e);
            $response->headers->add(NotificationPrivacy::HEADERS);
            return $response;
        }
        if ($e instanceof ValidationException) {
            $errors = Feedback::validationErrors($e);
            if ($request->expectsJson()) {
                $request->session()->flashInput([]);
                return response()->json(['message' => __('Invalid action input.'), 'errors' => $errors],
                    $e->status, NotificationPrivacy::HEADERS);
            }
            return Feedback::redirect($request)->withErrors($errors, $e->errorBag);
        }

        // Framework reporting remains unchanged; never render a debug stack
        // or raw exception message in the scoped mutation response.
        $prepared = $this->prepareException($e);
        $status = $prepared instanceof HttpExceptionInterface ? $prepared->getStatusCode()
            : ($prepared instanceof HttpResponseException ? $prepared->getResponse()->getStatusCode() : 500);
        $message = $status >= 500 ? __('Outcome unconfirmed; review required.') : __('Action could not be completed.');
        return $request->expectsJson()
            ? response()->json(['message' => $message], $status, NotificationPrivacy::HEADERS)
            : response($message, $status, NotificationPrivacy::HEADERS);
    }

    /** Register the exception handling callbacks for the application. */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }
}
