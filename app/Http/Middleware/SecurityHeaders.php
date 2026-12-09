<?php
namespace App\Http\Middleware;
class SecurityHeaders {
 public function handle($request, \Closure $next) { $response=$next($request); $response->headers->set('X-Content-Type-Options','nosniff'); $response->headers->set('Referrer-Policy','strict-origin-when-cross-origin'); $response->headers->set('X-Frame-Options','SAMEORIGIN'); return $response; }
}
