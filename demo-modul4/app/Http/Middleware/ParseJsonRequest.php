<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ParseJsonRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $contentType = (string) $request->headers->get('Content-Type', '');

        if (
            $request->is('api/*')
            && $request->getContent() !== ''
            && ! str_contains(strtolower($contentType), 'application/json')
        ) {
            $payload = json_decode($request->getContent(), true);

            if (is_array($payload)) {
                $request->headers->set('Content-Type', 'application/json');
                $request->merge($payload);
            }
        }

        return $next($request);
    }
}
