<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class IdempotencyKeyMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = trim((string) $request->header('Idempotency-Key'));
        if ($key === '' || strlen($key) > 128) {
            return response()->json([
                'error' => ['code' => 'IDEMPOTENCY_KEY_REQUIRED', 'message' => 'Header Idempotency-Key wajib diisi (maksimal 128 karakter).'],
            ], 422);
        }

        $userId = $request->user()->id;
        $requestHash = hash('sha256', $request->getContent());
        $now = now();

        DB::table('api_idempotency_keys')
            ->where('user_id', $userId)
            ->where('idempotency_key', $key)
            ->where('expires_at', '<', $now)
            ->delete();

        $inserted = DB::table('api_idempotency_keys')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'idempotency_key' => $key,
            'request_hash' => $requestHash,
            'expires_at' => $now->copy()->addHours(24),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $record = DB::table('api_idempotency_keys')
            ->where('user_id', $userId)
            ->where('idempotency_key', $key)
            ->first();

        if (!$record || !hash_equals($record->request_hash, $requestHash)) {
            return response()->json([
                'error' => ['code' => 'IDEMPOTENCY_CONFLICT', 'message' => 'Idempotency-Key sudah digunakan untuk request berbeda.'],
            ], 409);
        }

        if ($record->response_status !== null && $record->response_body !== null) {
            $body = is_string($record->response_body)
                ? json_decode($record->response_body, true)
                : (array) $record->response_body;
            return response()->json($body, (int) $record->response_status);
        }

        // insertOrIgnore returns 0 when a concurrent/previous request already owns this key.
        // If its response is not stored yet, ask the client to retry the same key later.
        if ($inserted !== 1) {
            return response()->json([
                'error' => ['code' => 'IDEMPOTENCY_IN_PROGRESS', 'message' => 'Request dengan key ini masih diproses. Coba lagi menggunakan key yang sama.'],
            ], 409);
        }

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            // Allow a client retry after an unhandled exception; no successful result was cached.
            DB::table('api_idempotency_keys')->where('id', $record->id)->delete();
            throw $exception;
        }

        // Never persist transient server failures as replayable results. The client
        // may retry the same idempotency key after the server-side problem is fixed.
        if ($response->getStatusCode() >= 500) {
            DB::table('api_idempotency_keys')->where('id', $record->id)->delete();
            return $response;
        }

        $body = method_exists($response, 'getData') ? $response->getData(true) : ['message' => 'Request completed.'];
        DB::table('api_idempotency_keys')->where('id', $record->id)->update([
            'response_status' => $response->getStatusCode(),
            'response_body' => json_encode($body, JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);

        return $response;
    }
}
