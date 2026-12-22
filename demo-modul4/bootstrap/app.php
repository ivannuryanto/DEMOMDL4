<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use App\Http\Middleware\ParseJsonRequest;
use App\Http\Middleware\EnsureUserHasRole;
use App\Models\Media;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->appendToGroup('api', ParseJsonRequest::class);
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, \Throwable $exception): bool => $request->is('api/*')
                || $request->expectsJson()
        );

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $previous = $exception->getPrevious();

            if ($previous instanceof ModelNotFoundException) {
                if ($previous->getModel() === Media::class) {
                    return response()->json([
                        'message' => 'Media tidak ditemukan.',
                    ], 404);
                }

                if ($previous->getModel() === User::class) {
                    return response()->json([
                        'message' => 'User tidak ditemukan.',
                    ], 404);
                }
            }

            return null;
        });

        $exceptions->render(function (ModelNotFoundException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            if ($exception->getModel() === Media::class) {
                return response()->json([
                    'message' => 'Media tidak ditemukan.',
                ], 404);
            }

            if ($exception->getModel() === User::class) {
                return response()->json([
                    'message' => 'User tidak ditemukan.',
                ], 404);
            }

            return response()->json([
                'message' => 'Data tidak ditemukan.',
            ], 404);
        });
    })->create();
