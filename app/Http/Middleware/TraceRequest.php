<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class TraceRequest
{
    /** @var array Keys to redact from logged input (sensitive data) */
    protected array $redactKeys = [
        'password', 'password_confirmation', 'id_token', 'token', 'access_token',
        'refresh_token', 'current_password', 'new_password',
    ];

    /**
     * Handle an incoming request and log request/response.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $start = hrtime(true);
        $routeName = $request->route()?->getActionName() ?? $request->path();

        $requestData = $this->sanitizeInput($request->all());

        Log::info('Api Request', [
            'route' => $routeName,
            'method' => $request->method(),
            'uri' => $request->fullUrl(),
            'input' => $requestData,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $response = $next($request);

        $durationMs = round((hrtime(true) - $start) / 1_000_000, 2);

        $responseData = $this->getResponseSummary($response);

        Log::info('Api Response', [
            'route' => $routeName,
            'status' => $response->getStatusCode(),
            'duration_ms' => $durationMs,
            'response' => $responseData,
        ]);

        return $response;
    }

    /**
     * Sanitize input by redacting sensitive keys.
     */
    protected function sanitizeInput(array $input): array
    {
        return $this->redactRecursive($input, $this->redactKeys);
    }

    /**
     * Recursively redact sensitive keys from array.
     */
    protected function redactRecursive(array $data, array $keys): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            $keyLower = strtolower($key);
            if (in_array($keyLower, $keys) || str_contains($keyLower, 'password') || str_contains($keyLower, 'token')) {
                $result[$key] = '[REDACTED]';

                continue;
            }
            $result[$key] = is_array($value)
                ? $this->redactRecursive($value, $keys)
                : $value;
        }

        return $result;
    }

    /**
     * Get a summary of the response for logging.
     * Always returns array/object when possible so the log context stays structured
     * (avoids double-encoding when a JSON string gets escaped in the log).
     */
    protected function getResponseSummary(Response $response): mixed
    {
        $content = $response->getContent();

        if ($content === false || $content === '') {
            return null;
        }

        $decoded = json_decode($content, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $decoded = $this->redactRecursive($decoded, array_merge($this->redactKeys, ['token', 'access_token', 'refresh_token']));
            $encoded = json_encode($decoded);
            if (strlen($encoded) > 5000) {
                return [
                    '_truncated' => true,
                    'size' => strlen($encoded),
                    'preview' => $this->truncateArray($decoded, 15),
                ];
            }

            return $decoded;
        }

        return strlen($content) > 500 ? substr($content, 0, 500).'...[truncated]' : $content;
    }

    /**
     * Recursively truncate array for logging (limit items per level).
     */
    protected function truncateArray(array $data, int $maxItems = 15): array
    {
        $result = [];
        $count = 0;
        foreach ($data as $key => $value) {
            if ($count >= $maxItems) {
                $result['_truncated_items'] = count($data) - $maxItems.' more';
                break;
            }
            $result[$key] = is_array($value) ? $this->truncateArray($value, $maxItems) : $value;
            $count++;
        }

        return $result;
    }
}
