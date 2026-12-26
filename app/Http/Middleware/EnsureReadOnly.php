<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets anyone read a resource, but blocks every write on routes that are not meant to change it.
 */
class EnsureReadOnly
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->isMethodSafe()) {
            return response()->json([
                'status' => 403,
                'message' => 'Forbidden: This resource is read-only.',
            ], 403);
        }

        return $next($request);
    }
}
