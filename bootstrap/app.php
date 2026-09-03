<?php

use App\Http\Middleware\AuthenticateApi;
use App\Http\Middleware\RequirePermission;
use App\Support\AppError;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The API must always answer JSON — even for thrown HTML-style 404s.
        $middleware->api(prepend: [
            \Illuminate\Http\Middleware\HandleCors::class,
        ]);

        $middleware->alias([
            'auth.api' => AuthenticateApi::class,
            'permission' => RequirePermission::class,
            'require.admin' => \App\Http\Middleware\RequireAdmin::class,
            'web.auth' => \App\Http\Middleware\WebAuth::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Operational errors — the Persian message is safe to expose,
        // and optional validation `errors` list is forwarded as-is.
        $exceptions->render(function (AppError $e, Request $request) {
            $payload = ['success' => false, 'message' => $e->getMessage()];
            if ($e->errors !== null) {
                $payload['errors'] = $e->errors;
            }

            return response()->json($payload, $e->statusCode);
        });

        // Unknown route — same message the Express 404 handler produced.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['success' => false, 'message' => 'مسیر موردنظر یافت نشد.'], 404);
            }
        });

        // Authentication exceptions (session guard) → 401 shape.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            return response()->json(['success' => false, 'message' => 'توکن احراز هویت ارسال نشده است.'], 401);
        });

        // Form-request validation (unused by our manual validators, but keep
        // the envelope consistent just in case).
        $exceptions->render(function (ValidationException $e, Request $request) {
            $errors = collect($e->errors())
                ->map(fn ($messages, $field) => ['field' => $field, 'message' => $messages[0]])
                ->values()
                ->all();

            return response()->json([
                'success' => false,
                'message' => 'اطلاعات ارسالی نامعتبر است.',
                'errors' => $errors,
            ], 422);
        });

        // Database violations → translated Persian client errors instead of 500s,
        // mirroring the Sequelize error mapping in the Node errorHandler.
        $exceptions->render(function (QueryException $e, Request $request) {
            $code = $e->getCode();
            $message = $e->getMessage();

            $isUnique = $code == 1062 || str_contains($message, 'UNIQUE constraint failed');
            $isFk = $code == 1451 || $code == 1452 || str_contains($message, 'FOREIGN KEY constraint failed');
            $isCheck = $code == 3819 || str_contains($message, 'CHECK constraint failed');

            if ($isUnique) {
                return response()->json(['success' => false, 'message' => 'رکوردی با این مشخصات قبلاً ثبت شده است.'], 409);
            }
            if ($isFk) {
                return response()->json(['success' => false, 'message' => 'رکورد مرتبط (کلاس، درس، دانش‌آموز یا معلم) وجود ندارد.'], 422);
            }
            if ($isCheck) {
                return response()->json(['success' => false, 'message' => 'داده ارسالی با محدودیت‌های ثبت نمره همخوانی ندارد (نمره باید بین ۰ و ۲۰ باشد).'], 422);
            }

            return response()->json(['success' => false, 'message' => 'خطا در پایگاه‌داده رخ داد.'], 422);
        });

        // Rate limit (429) — same Persian message the Express limiter sent.
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, Request $request) {
            return response()->json(['success' => false, 'message' => 'تعداد درخواست‌ها بیش از حد مجاز است، کمی بعد دوباره تلاش کنید.'], 429);
        });

        // Generic HTTP errors (abort(403), abort(429) ...) → same envelope.
        $exceptions->render(function (HttpException $e, Request $request) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage() ?: 'خطای داخلی سرور رخ داد.',
            ], $e->getStatusCode() ?: 500);
        });

        // Anything else → generic 500, no stack trace (production-safe).
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (config('app.debug')) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'stack' => $e->getTraceAsString(),
                ], method_exists($e, 'getStatusCode') && $e->getStatusCode() ? $e->getStatusCode() : 500);
            }

            return response()->json(['success' => false, 'message' => 'خطای داخلی سرور رخ داد.'], 500);
        });
    })->create();
