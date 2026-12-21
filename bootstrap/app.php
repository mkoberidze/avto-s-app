<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);

        // Check the admin role before route-model binding, so a non-admin
        // gets 403 for /api/admin/orders/999 instead of learning it is a 404.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: RoleMiddleware::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The API always answers JSON, whatever the Accept header says.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        // A missing route-bound model, or a resource the user may not see
        // (policy denyAsNotFound), is {"message": "Not found"}.
        $exceptions->render(function (HttpException $e, Request $request) {
            $previous = $e->getPrevious();
            if ($request->is('api/*') && $e->getStatusCode() === 404
                && ($previous instanceof ModelNotFoundException || $previous instanceof AuthorizationException)) {
                return response()->json(['message' => 'Not found'], 404);
            }
        });
    })->create();
