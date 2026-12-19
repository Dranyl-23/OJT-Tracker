<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailIsVerifiedWhenRequired
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            config('auth.require_email_verification', false)
            && $user !== null
            && ! $user->hasVerifiedEmail()
        ) {
            return response()->json([
                'message' => 'Please verify your email address before continuing.',
                'code' => 'email_not_verified',
            ], 403);
        }

        return $next($request);
    }
}
