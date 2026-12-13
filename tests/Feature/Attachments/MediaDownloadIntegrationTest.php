<?php

use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Jobs\DownloadWhatsappMedia;
use App\Jobs\ProcessWhatsappWebhookEvent;
use App\Jobs\SendOutOfHoursAutoReply;
use App\Models\Message;
use App\Models\WhatsAppWebhookEvent;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function mediaWebhookPayload(string $type, string $messageId, ?string $mediaId = null): array
{
    $message = [
        'from' => '34600000000',
        'id' => $messageId,
        'type' => $type,
        'timestamp' => (string) now()->timestamp,
    ];

    if ($mediaId !== null) {
        $message[$type] = [
            'id' => $mediaId,
            'caption' => 'Foto de ejemplo',
        ];
    }

    return [
        'object' => 'whatsapp_business_account',
        'entry' => [
            ['changes' => [
                ['field' => 'messages', 'value' => ['messages' => [$message]]],
            ]],
        ],
    ];
}

test('media messages queue a download with the stored media ID', function (string $type) {
    Bus::fake([DownloadWhatsappMedia::class, SendOutOfHoursAutoReply::class]);

    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode(mediaWebhookPayload($type, 'wamid.media001', '1234567890')),
    ]);

    app()->call([new ProcessWhatsappWebhookEvent($event->id), 'handle']);

    $message = Message::where('whatsapp_message_id', 'wamid.media001')->sole();
    expect($message->whatsapp_media_id)->toBe('1234567890');

    Bus::assertDispatched(
        DownloadWhatsappMedia::class,
        fn (DownloadWhatsappMedia $job): bool => $job->messageId === $message->id && $job->afterCommit === true,
    );
})->with(['image', 'audio', 'video', 'document', 'sticker']);

test('webhook media is downloaded with authentication after the message is committed', function () {
    Bus::fake([SendOutOfHoursAutoReply::class]);
    Storage::fake('local');
    config()->set('services.whatsapp.access_token', 'test-media-token');
    config()->set('services.whatsapp.graph_api_version', 'v22.0');

    $metadataUrl = 'https://graph.facebook.com/v22.0/1234567890';
    $mediaUrl = 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=1234567890';
    Http::preventStrayRequests();
    Http::fake([
        $metadataUrl => Http::response(['url' => $mediaUrl, 'mime_type' => 'image/jpeg']),
        $mediaUrl => Http::response('fake-binary-content', 200, ['Content-Type' => 'image/jpeg']),
    ]);

    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode(mediaWebhookPayload('image', 'wamid.img001', '1234567890')),
    ]);

    DB::transaction(function () use ($event): void {
        app()->call([new ProcessWhatsappWebhookEvent($event->id), 'handle']);

        Http::assertNothingSent();
        expect(Message::where('whatsapp_message_id', 'wamid.img001')->exists())->toBeTrue();
    });

    foreach ([$metadataUrl, $mediaUrl] as $url) {
        Http::assertSent(fn (Request $request): bool => $request->url() === $url
            && $request->hasHeader('Authorization', 'Bearer test-media-token'));
    }
    Http::assertSentCount(2);

    $message = Message::where('whatsapp_message_id', 'wamid.img001')->sole();
    $attachment = $message->attachment()->sole();

    expect($message->body)->toBe('Foto de ejemplo');
    expect($attachment->whatsapp_media_id)->toBe('1234567890');
    expect(Storage::disk('local')->get($attachment->path))->toBe('fake-binary-content');
});

test('a failed download keeps the inbound message and a successful retry clears the attachment error', function (): void {
    Storage::fake('local');
    config([
        'services.whatsapp.access_token' => 'test-media-token',
        'services.whatsapp.graph_api_version' => 'v22.0',
    ]);
    $message = Message::factory()->inbound()->create([
        'type' => MessageType::Document,
        'whatsapp_media_id' => '1234567890',
    ]);
    $mediaUrl = 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=1234567890';
    Http::preventStrayRequests();
    Http::fake([
        'https://graph.facebook.com/v22.0/1234567890' => Http::sequence()
            ->push([], 500)
            ->push(['url' => $mediaUrl, 'mime_type' => 'application/pdf']),
        $mediaUrl => Http::response('test PDF content', 200, ['Content-Type' => 'application/pdf']),
    ]);

    expect(fn () => DownloadWhatsappMedia::dispatchSync($message->id))->toThrow(RequestException::class);

    expect($message->refresh()->error_code)->toBe(Message::MEDIA_DOWNLOAD_FAILED)
        ->and($message->status)->toBe(MessageStatus::Received)
        ->and($message->attachment)->toBeNull();

    DownloadWhatsappMedia::dispatchSync($message->id);

    $attachment = $message->attachment()->sole();
    expect($message->refresh()->error_code)->toBeNull()
        ->and($attachment->mime_type)->toBe('application/pdf');
    Storage::disk('local')->assertExists($attachment->path);
});

test('messages without a media ID do not queue a download', function (string $type) {
    Bus::fake([DownloadWhatsappMedia::class, SendOutOfHoursAutoReply::class]);

    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode(mediaWebhookPayload($type, 'wamid.no-media')),
    ]);

    app()->call([new ProcessWhatsappWebhookEvent($event->id), 'handle']);

    Bus::assertNotDispatched(DownloadWhatsappMedia::class);
})->with(['text', 'image']);
