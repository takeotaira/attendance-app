<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class Handler extends ExceptionHandler
{
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /** APIのエラーを仕様書のJSON形式で返す。 */
    public function register(): void
    {
        $this->renderable(function (AuthenticationException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json(['message' => 'Unauthenticated.'], 401);
        });

        $this->renderable(function (NotFoundHttpException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*') || ! ($exception->getPrevious() instanceof ModelNotFoundException)) {
                return null;
            }

            return response()->json(['error' => '勤怠情報が見つかりませんでした。'], 404);
        });

        $this->renderable(function (HttpException $exception, Request $request): ?JsonResponse {
            if (
                ! $request->is('api/*')
                || $exception->getStatusCode() !== 403
                || ! ($exception->getPrevious() instanceof AuthorizationException)
            ) {
                return null;
            }

            return response()->json(['error' => 'この操作を実行する権限がありません。'], 403);
        });

        $this->renderable(function (ValidationException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => $exception->errors(),
            ], 422);
        });
    }
}
