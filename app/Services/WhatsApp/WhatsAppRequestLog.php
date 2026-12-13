<?php

namespace App\Services\WhatsApp;

use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WhatsAppRequestLog
{
    public function record(ResponseReceived|ConnectionFailed $event): void
    {
        $operation = $event->request->attributes()['whatsapp_operation'] ?? null;

        if (! is_string($operation)) {
            return;
        }

        $response = $event instanceof ResponseReceived ? $event->response : null;
        $error = $response?->failed() ? $response->json('error') : null;
        $code = data_get($error, 'code');
        $subcode = data_get($error, 'error_subcode');
        $trace = data_get($error, 'fbtrace_id');

        try {
            DB::table('whatsapp_api_requests')->insert([
                'operation' => $operation,
                'method' => $event->request->method(),
                'http_status' => $response?->status(),
                'meta_code' => is_int($code) ? $code : null,
                'meta_subcode' => is_int($subcode) ? $subcode : null,
                'meta_trace_id' => is_string($trace) && preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $trace) === 1 ? $trace : null,
                'created_at' => now(),
            ]);
        } catch (QueryException) {
            Log::warning('Could not store WhatsApp API request log.', ['operation' => $operation]);
        }
    }
}
