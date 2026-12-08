<?php

namespace App\Exceptions;

use App\Helpers\AppHelper;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Psr\Log\LogLevel;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use Closure;

class Handler extends ExceptionHandler
{
    /**
     * A list of exception types with their corresponding custom log levels.
     *
     * @var array<class-string<Throwable>, LogLevel::*>
     */
    protected $levels = [
        //
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
        'step_up_password',
        'asset_password',
        'screen_time_passcode',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }


    protected function unauthenticated($request, AuthenticationException $exception)
    {
        if ($this->shouldReturnJson($request, $exception)) {
            $sessions = app(\App\Services\Auth\EmployeeSessionService::class);
            if ($request->bearerToken() && $sessions->wasClearedByAdmin($request)) {
                // An admin signed this phone out from Admin › Phone Sessions.
                return AppHelper::sendErrorResponse(
                    'Your session on this phone was ended by an administrator. Please sign in again.',
                    401,
                    ['error_code' => \App\Services\Auth\EmployeeSessionService::CLEARED_ERROR_CODE]
                )->header(\App\Services\Auth\EmployeeSessionService::CLEARED_HEADER, '1');
            }

            return AppHelper::sendErrorResponse(__('auth.unauthenticated'), 401);
        }

        return parent::unauthenticated($request, $exception);
    }

    protected function shouldReturnJson($request, Throwable $e)
    {
        // Export clients request CSV, but API failures must remain machine-readable.
        return ($request->is('api/sell-out-reports') && $request->boolean('paginated'))
            || parent::shouldReturnJson($request, $e);
    }

    /**
     * Convert a validation exception into a JSON response.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Illuminate\Validation\ValidationException  $exception
     * @return \Illuminate\Http\JsonResponse
     */
    protected function invalidJson($request, ValidationException $exception): JsonResponse
    {
        return AppHelper::sendErrorResponse($exception->getMessage(), $exception->status);
    }


}
