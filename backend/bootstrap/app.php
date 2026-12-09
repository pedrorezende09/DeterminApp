<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Exceptions\ApiException;
use App\Support\ApiErrorCode;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : route('login')
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'code' => ApiErrorCode::AuthenticationRequired->value,
                    'message' => 'Não autenticado.',
                    'errors' => null,
                ], 401);
            }
        });

        $exceptions->render(function (ValidationException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'code' => ApiErrorCode::Validation->value,
                    'message' => $exception->validator->errors()->first(),
                    'errors' => $exception->errors(),
                ], 422);
            }
        });

        $exceptions->render(function (ModelNotFoundException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'code' => ApiErrorCode::ResourceNotFound->value,
                    'message' => 'Recurso não encontrado.',
                    'errors' => null,
                ], 404);
            }
        });

        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'code' => ApiErrorCode::Internal->value,
                    'message' => $exception->getMessage() ?: 'Erro interno do servidor.',
                    'errors' => null,
                ], $exception->getStatusCode());
            }
        });

        $exceptions->render(function (ApiException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(array_merge([
                    'code' => $exception->errorCode->value,
                    'message' => $exception->getMessage(),
                    'errors' => $exception->errors,
                ], $exception->meta), $exception->status);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) {
            if ($request->is('api/*')) {
                $response = response()->json([
                    'code' => 'RATE_LIMIT_EXCEEDED',
                    'message' => 'Muitas requisições. Tente novamente mais tarde.',
                    'errors' => null,
                ], 429);

                foreach ($exception->getHeaders() as $header => $value) {
                    $response->header($header, $value);
                }

                return $response;
            }
        });

        $exceptions->render(function (\Throwable $exception, Request $request) {
            if ($request->is('api/*')) {
                report($exception);

                return response()->json([
                    'code' => ApiErrorCode::Internal->value,
                    'message' => 'Erro interno do servidor.',
                    'errors' => null,
                ], 500);
            }
        });
    })->create();
