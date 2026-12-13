<?php

namespace App\Services\WhatsApp;

use Illuminate\Http\Request;

class WhatsAppSignatureValidator
{
    public function validate(Request $request): bool
    {
        $secret = config('services.whatsapp.app_secret');

        if (! is_string($secret) || trim($secret) === '') {
            return false;
        }

        $signature = $request->header('X-Hub-Signature-256');

        if (empty($signature)) {
            return false;
        }

        $payload = $request->getContent();

        $expected = 'sha256='.hash_hmac('sha256', $payload, $secret);

        return hash_equals($expected, $signature);
    }
}
