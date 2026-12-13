<?php

use App\Jobs\ProcessWhatsappWebhookEvent;
use App\Models\WhatsAppWebhookEvent;
use Illuminate\Support\Facades\Bus;

beforeEach(function () {
    Bus::fake();

    config()->set('services.whatsapp.app_secret', 'test_secret');
});

function signedWhatsAppHeaders(array $payload, string $secret = 'test_secret'): array
{
    $encodedPayload = json_encode($payload);

    return [
        'X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', (string) $encodedPayload, $secret),
    ];
}

function validWhatsAppPayload(): array
{
    return [
        'object' => 'whatsapp_business_account',
        'entry' => [
            [
                'id' => '123',
                'changes' => [
                    [
                        'value' => [
                            'messaging_product' => 'whatsapp',
                            'metadata' => [
                                'display_phone_number' => '123456',
                                'phone_number_id' => '789',
                            ],
                            'messages' => [
                                [
                                    'from' => '34600000000',
                                    'id' => 'wamid.test123',
                                    'text' => ['body' => 'Hola desde test'],
                                    'type' => 'text',
                                    'timestamp' => '1700000000',
                                ],
                            ],
                        ],
                        'field' => 'messages',
                    ],
                ],
            ],
        ],
    ];
}

test('POST webhook stores raw payload and returns 200', function () {
    $payload = validWhatsAppPayload();

    $response = $this->postJson('/webhooks/whatsapp', $payload, signedWhatsAppHeaders($payload));

    $response->assertStatus(200);
    $response->assertJson(['status' => 'ok']);

    expect(WhatsAppWebhookEvent::count())->toBe(1);

    $event = WhatsAppWebhookEvent::first();
    expect($event->event_type)->toBe('message');
    expect($event->processed_at)->toBeNull();
});

test('POST webhook dispatches and processes webhook event', function () {
    Bus::assertNothingDispatched();

    $payload = validWhatsAppPayload();

    $this->postJson('/webhooks/whatsapp', $payload, signedWhatsAppHeaders($payload));

    Bus::assertDispatched(ProcessWhatsappWebhookEvent::class, function ($job) {
        return $job->webhookEventId === WhatsAppWebhookEvent::first()->id;
    });
});

test('POST webhook returns 403 on invalid signature', function () {
    $response = $this->postJson('/webhooks/whatsapp', validWhatsAppPayload(), [
        'X-Hub-Signature-256' => 'sha256=invalid_signature',
    ]);

    $response->assertForbidden();
    expect(WhatsAppWebhookEvent::count())->toBe(0);
});

test('POST webhook accepts request with valid signature', function () {
    $secret = 'test_secret';

    $payload = validWhatsAppPayload();

    $response = $this->postJson('/webhooks/whatsapp', $payload, signedWhatsAppHeaders($payload, $secret));

    $response->assertStatus(200);
    expect(WhatsAppWebhookEvent::count())->toBe(1);
});

test('POST webhook detects status event type', function () {
    $statusPayload = [
        'object' => 'whatsapp_business_account',
        'entry' => [
            [
                'id' => '123',
                'changes' => [
                    [
                        'value' => [
                            'messaging_product' => 'whatsapp',
                            'metadata' => [
                                'display_phone_number' => '123456',
                                'phone_number_id' => '789',
                            ],
                            'statuses' => [
                                [
                                    'id' => 'wamid.test123',
                                    'status' => 'delivered',
                                    'timestamp' => '1700000000',
                                    'recipient_id' => '34600000000',
                                ],
                            ],
                        ],
                        'field' => 'messages',
                    ],
                ],
            ],
        ],
    ];

    $response = $this->postJson('/webhooks/whatsapp', $statusPayload, signedWhatsAppHeaders($statusPayload));

    $response->assertStatus(200);
    expect(WhatsAppWebhookEvent::first()->event_type)->toBe('status');
});

test('POST webhook ignores empty payload gracefully', function () {
    $payload = [];

    $response = $this->postJson('/webhooks/whatsapp', $payload, signedWhatsAppHeaders($payload));

    $response->assertStatus(200);
    expect(WhatsAppWebhookEvent::count())->toBe(1);
});

test('POST webhook rejects events when the app secret is missing', function () {
    config()->set('services.whatsapp.app_secret', null);

    $this->postJson('/webhooks/whatsapp', validWhatsAppPayload())->assertForbidden();

    expect(WhatsAppWebhookEvent::count())->toBe(0);
    Bus::assertNotDispatched(ProcessWhatsappWebhookEvent::class);
});
