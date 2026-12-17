<?php

use App\Enums\MessageType;
use App\Enums\UserRole;
use App\Jobs\DownloadWhatsappMedia;
use App\Models\Attachment;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Attachments\AttachmentService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

test('DownloadWhatsappMedia job downloads and stores attachment', function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    Http::fake([
        'https://graph.facebook.com/v22.0/media-id-123' => Http::response([
            'url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=media-id-123',
            'mime_type' => 'image/jpeg',
            'filename' => 'photo.jpg',
        ], 200),
        'https://lookaside.fbsbx.com/whatsapp_business/attachments/*' => Http::response('fake-binary-content', 200),
    ]);

    $conversation = Conversation::factory()->create();
    $message = Message::factory()->create([
        'conversation_id' => $conversation->id,
        'contact_id' => $conversation->contact_id,
        'whatsapp_message_id' => 'wamid.msg-123',
        'whatsapp_media_id' => 'media-id-123',
        'type' => MessageType::Image,
    ]);

    (new DownloadWhatsappMedia($message->id))->handle(app(AttachmentService::class));

    $attachment = Attachment::where('message_id', $message->id)->first();
    expect($attachment)->not->toBeNull();
    expect($attachment->mime_type)->toBe('image/jpeg');
    Storage::disk('local')->assertExists($attachment->path);
});

test('private attachment storage allows group access and blocks access for other users', function (): void {
    $disk = Storage::fake('local', config('filesystems.disks.local'));
    $umask = umask(0022);

    try {
        $disk->put('whatsapp/media/document.pdf', 'test PDF content');
    } finally {
        umask($umask);
    }

    $path = $disk->path('whatsapp/media/document.pdf');
    expect(fileperms($path) & 0777)->toBe(0640)
        ->and(fileperms(dirname($path)) & 0777)->toBe(0750);
})->skip(PHP_OS_FAMILY === 'Windows', 'POSIX filesystem permissions require a Unix-like platform.');

test('DownloadWhatsappMedia skips if attachment already exists', function () {
    Storage::fake('local');
    Http::fake();

    $conversation = Conversation::factory()->create();
    $message = Message::factory()->create([
        'conversation_id' => $conversation->id,
        'contact_id' => $conversation->contact_id,
        'whatsapp_media_id' => 'media-id-456',
    ]);

    Attachment::create([
        'message_id' => $message->id,
        'disk' => 'local',
        'path' => 'existing/path.jpg',
    ]);

    (new DownloadWhatsappMedia($message->id))->handle(app(AttachmentService::class));

    Http::assertNothingSent();
    expect(Attachment::where('message_id', $message->id)->count())->toBe(1);
});

test('assigned operator can view attachment', function () {
    Storage::fake('local');
    Storage::disk('local')->put('test/file.jpg', 'content');

    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create(['assigned_operator_id' => $operator->id]);
    $message = Message::factory()->create(['conversation_id' => $conversation->id, 'contact_id' => $conversation->contact_id]);
    $attachment = Attachment::factory()->create(['message_id' => $message->id, 'path' => 'test/file.jpg', 'disk' => 'local']);

    $response = $this->actingAs($operator)->get(route('attachments.show', $attachment));

    $response->assertOk()->assertDownload('file.jpg');
});

test('unauthorized operator cannot view attachment', function () {
    Storage::fake('local');
    Storage::disk('local')->put('test/file2.jpg', 'content');

    $assignedOp = User::factory()->withRole(UserRole::Operator)->create();
    $otherOp = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create(['assigned_operator_id' => $assignedOp->id]);
    $message = Message::factory()->create(['conversation_id' => $conversation->id, 'contact_id' => $conversation->contact_id]);
    $attachment = Attachment::factory()->create(['message_id' => $message->id, 'path' => 'test/file2.jpg', 'disk' => 'local']);

    $response = $this->actingAs($otherOp)->get(route('attachments.show', $attachment));

    $response->assertForbidden();
});

test('admin can view any attachment', function () {
    Storage::fake('local');
    Storage::disk('local')->put('test/file3.jpg', 'content');

    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $conversation = Conversation::factory()->create();
    $message = Message::factory()->create(['conversation_id' => $conversation->id, 'contact_id' => $conversation->contact_id]);
    $attachment = Attachment::factory()->create(['message_id' => $message->id, 'path' => 'test/file3.jpg', 'disk' => 'local']);

    $response = $this->actingAs($admin)->get(route('attachments.show', $attachment));

    $response->assertOk();
});

test('the assigned operator can preview the stored PDF while other operators are denied', function () {
    Storage::fake('local');
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $other = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->for($operator, 'assignedOperator')->create();
    $message = Message::factory()->outbound()->for($conversation)->create(['operator_id' => $operator->id]);
    $attachment = Attachment::factory()->for($message)->create([
        'original_filename' => 'plano.pdf', 'mime_type' => 'application/pdf', 'path' => 'whatsapp/outbound/uuid',
    ]);
    $content = "%PDF-1.7\n";
    Storage::disk('local')->put($attachment->path, $content);
    $preview = route('attachments.show', ['attachment' => $attachment, 'preview' => 1]);

    $this->actingAs($operator)->get($preview)->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename=plano.pdf')
        ->assertStreamedContent($content);
    $this->actingAs($other)->get($preview)->assertForbidden();

    Storage::disk('local')->put($attachment->path, '<html>Invalid PDF</html>');
    $this->actingAs($operator)->get($preview)->assertDownload('plano.pdf');
});
