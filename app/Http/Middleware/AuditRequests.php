<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Throwable;

class AuditRequests
{
    public function handle(Request $request, Closure $next)
    {
        $startedAt = microtime(true);
        $exception = null;
        $status = 500;

        try {
            $response = $next($request);
            $status = $response->getStatusCode();

            return $response;
        } catch (Throwable $e) {
            $exception = class_basename($e).': '.$e->getMessage();
            $status = $e instanceof ValidationException
                ? $e->status
                : ($e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500);
            throw $e;
        } finally {
            try {
                $route = $request->route();
                $action = $route?->getActionName();
                $payload = $this->sanitize($request->except([
                    '_token', 'password', 'password_confirmation', 'token',
                    'access_token', 'authorization', 'code', 'otp',
                ]));

                AuditLog::create([
                    'user_id' => $request->user()?->getAuthIdentifier(),
                    'event' => $request->isMethod('GET') ? 'request.read' : 'request.write',
                    'service' => $action ?: ($route?->uri() ?? $request->path()),
                    'method' => $request->method(),
                    'route' => $route?->uri() ?? $request->path(),
                    'status_code' => $status,
                    'successful' => $status >= 200 && $status < 400,
                    'ip_address' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                    'request_data' => $payload,
                    'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                    'exception' => $exception ? substr($exception, 0, 2000) : null,
                    'created_at' => now(),
                ]);
            } catch (Throwable $auditException) {
                report($auditException);
            }
        }
    }

    private function sanitize(mixed $value, ?string $key = null): mixed
    {
        if ($key && preg_match('/password|secret|token|authorization|otp|code/i', $key)) {
            return '[REDACTED]';
        }

        if ($key && preg_match('/phone|mobile/i', $key) && is_string($value)) {
            return strlen($value) > 6 ? substr($value, 0, 2).'******'.substr($value, -3) : '[REDACTED]';
        }

        if (is_array($value)) {
            $clean = [];
            foreach ($value as $itemKey => $item) {
                $clean[$itemKey] = $this->sanitize($item, (string) $itemKey);
            }

            return $clean;
        }

        if (is_string($value)) {
            return mb_substr($value, 0, 1000);
        }

        return is_scalar($value) || $value === null ? $value : '[UNSUPPORTED]';
    }
}
