<?php

use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Setting;
use App\Models\TeamInvitation;
use App\Models\WhatsAppWebhookEvent;
use App\Services\Dashboard\DashboardMetrics;
use App\Services\Dashboard\WhatsAppHealth;
use App\Services\WhatsApp\WhatsAppClient;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('horizon:snapshot')->everyFiveMinutes();

Artisan::command('dashboard:capture-queue', function (DashboardMetrics $metrics): void {
    $metrics->captureQueue();
})->purpose('Capture the current dashboard queue counts')->hourly()->withoutOverlapping(10);

Artisan::command('dashboard:refresh-whatsapp-health', function (WhatsAppHealth $health, WhatsAppClient $client): void {
    $meta = $health->refreshMeta($client);
    if ($meta === null) {
        $this->line('WhatsApp account credentials are missing.');

        return;
    }

    $this->line('Phone quality: '.($meta['quality'] ?? 'unavailable'));
    $this->line('Portfolio messaging limit: '.($meta['limit'] ?? 'unavailable'));
})->purpose('Refresh dashboard health details from WhatsApp')->everyFifteenMinutes()->withoutOverlapping(10);

Schedule::call(function () {
    TeamInvitation::query()
        ->whereNotNull('expires_at')
        ->where('expires_at', '<', now())
        ->delete();
})->daily()->description('Delete expired team invitations');

Schedule::call(function () {
    $cutoff = now()->subHours(Setting::conversationAutoCloseHours());

    Conversation::where('status', '!=', ConversationStatus::Closed->value)
        ->where('last_message_at', '<', $cutoff)
        ->where(fn ($query) => $query->whereNull('reopened_at')->orWhere('reopened_at', '<', $cutoff))
        ->where(fn ($query) => $query
            ->where(fn ($unflagged) => $unflagged->where('started_out_of_hours', false)->where('out_of_hours', false))
            ->orWhereHas('messages', fn ($messages) => $messages
                ->where('origin', MessageOrigin::Operator)
                ->where('direction', MessageDirection::Outbound)
                ->whereIn('status', [MessageStatus::Sent, MessageStatus::Delivered, MessageStatus::Read])))
        ->update([
            'status' => ConversationStatus::Closed,
            'closed_at' => now(),
        ]);
})->hourly()->description('Close inactive conversations');

Schedule::call(function () {
    WhatsAppWebhookEvent::whereNotNull('processed_at')
        ->where('created_at', '<', now()->subDays(30))
        ->delete();
})->weekly()->description('Cleanup old webhook events');
