<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Simple CORS middleware
        $middleware->use([
            function ($request, $next) {
                if ($request->isMethod('OPTIONS')) {
                    return response('', 200, [
                        'Access-Control-Allow-Origin' => '*',
                        'Access-Control-Allow-Methods' => 'POST, GET, OPTIONS',
                        'Access-Control-Allow-Headers' => 'Content-Type',
                    ]);
                }
                
                $response = $next($request);
                $response->headers->set('Access-Control-Allow-Origin', '*');
                return $response;
            },
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Internal Server Error',
                'error' => $e->getMessage()
            ], 500);
        });
    })
    ->create();