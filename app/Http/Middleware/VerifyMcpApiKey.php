<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final class VerifyMcpApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $apiKey = config('services.mcp.api_key');

        if ($apiKey === null || mb_trim($apiKey) === '') {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $authorization = $request->bearerToken();

        if ($authorization === null) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        if ( ! hash_equals($apiKey, $authorization)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $response = $next($request);

        Log::info('MCP request', [
            'method' => $request->input('method'),
            'tool' => data_get($request->input('params'), 'name'),
            'status' => $response->getStatusCode(),
            'ip' => $request->ip(),
        ]);

        return $response;
    }
}
