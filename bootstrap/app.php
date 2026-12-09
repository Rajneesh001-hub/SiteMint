<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
// PHP 8.6 warns when Laravel 12 session handlers are first loaded.
// Load them before Laravel registers its warning-to-exception handler.
foreach ([
    \Illuminate\Session\DatabaseSessionHandler::class,
    \Illuminate\Session\FileSessionHandler::class,
    \Illuminate\Session\ArraySessionHandler::class,
    \Illuminate\Session\CookieSessionHandler::class,
    \Illuminate\Session\CacheBasedSessionHandler::class,
    \Illuminate\Session\NullSessionHandler::class,
] as $sessionHandler) {
    @class_exists($sessionHandler);
}
return Application::configure(basePath: dirname(__DIR__))
 ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
 ->withMiddleware(function (Middleware $middleware) { $middleware->append(\App\Http\Middleware\SecurityHeaders::class); })
 ->withExceptions(function (Exceptions $exceptions) {})->create();
