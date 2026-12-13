<?php

namespace App\Http\Controllers\WhatsApp;

use App\Jobs\ProcessWhatsappWebhookEvent;
use App\Models\WhatsAppWebhookEvent;
use App\Services\WhatsApp\WhatsAppSignatureValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WhatsAppWebhookController
{
    public function verify(Request $request): Response
    {
        $mode = $request->query('hub_mode');
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');
        $expectedToken = config('services.whatsapp.verify_token');

        if ($mode === 'subscribe'
            && is_string($token)
            && is_string($challenge)
            && is_string($expectedToken)
            && trim($expectedToken) !== ''
            && hash_equals($expectedToken, $token)) {
            return response($challenge, 200)->header('Content-Type', 'text/plain');
        }

        abort(403);
    }

    public function receive(Request $request): JsonResponse
    {
        $validator = app(WhatsAppSignatureValidator::class);

        if (! $validator->validate($request)) {
            abort(403, 'Invalid signature.');
        }

        $webhookEvent = WhatsAppWebhookEvent::create([
            'event_type' => $this->extractEventType($request),
            'payload_json' => $request->getContent(),
        ]);

        ProcessWhatsappWebhookEvent::dispatch($webhookEvent->id);

        return response()->json(['status' => 'ok'], 200);
    }

    private function extractEventType(Request $request): ?string
    {
        $payload = $request->json()->all();

        $entry = $payload['entry'][0] ?? null;
        $change = $entry['changes'][0] ?? null;
        $value = $change['value'] ?? null;

        if (! $value) {
            return $payload['object'] ?? null;
        }

        $messages = $value['messages'] ?? null;
        $statuses = $value['statuses'] ?? null;

        if ($messages) {
            return 'message';
        }

        if ($statuses) {
            return 'status';
        }

        return $change['field'] ?? ($payload['object'] ?? null);
    }
}
