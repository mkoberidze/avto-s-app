<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateCatalogFeedProxy
{
    public function handle(Request $request, Closure $next): Response
    {
        $username = (string) config('catalog.proxy.username');
        $password = (string) config('catalog.proxy.password');
        $providedUsername = $request->getUser();
        $providedPassword = $request->getPassword();

        if ($providedUsername === null || $providedPassword === null) {
            $authorization = trim((string) $request->header('Authorization', ''));
            if (preg_match('/^Basic\s+(\S+)$/i', $authorization, $matches) === 1) {
                $decoded = base64_decode($matches[1], true);
                if ($decoded !== false && str_contains($decoded, ':')) {
                    [$providedUsername, $providedPassword] = explode(':', $decoded, 2);
                }
            }
        }

        if ($username === '' || $password === '') {
            abort(404);
        }

        if (
            ! is_string($providedUsername)
            || ! is_string($providedPassword)
            || ! hash_equals($username, $providedUsername)
            || ! hash_equals($password, $providedPassword)
        ) {
            return response()->json(['message' => 'Unauthorized'], 401, [
                'WWW-Authenticate' => 'Basic realm="Catalog feed", charset="UTF-8"',
            ]);
        }

        return $next($request);
    }
}
