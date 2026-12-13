<?php

namespace App\Services\Dashboard;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Models\Conversation;
use App\Models\User;
use App\Models\WhatsAppWebhookEvent;
use App\Services\WhatsApp\WhatsAppClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class WhatsAppHealth
{
    private const string META_CACHE_KEY = 'dashboard:whatsapp-health';

    private function isMetaConfigured(): bool
    {
        return filled(config('services.whatsapp.phone_number_id')) && filled(config('services.whatsapp.access_token'));
    }

    /** @return array{quality: ?string, limit: ?string, quality_status: ?int, limit_status: ?int, checked_at: string}|null */
    public function refreshMeta(WhatsAppClient $client): ?array
    {
        if (! $this->isMetaConfigured()) {
            Cache::forget(self::META_CACHE_KEY);

            return null;
        }

        $quality = $client->readPhoneNumberField('quality_rating');
        $limit = $client->readPhoneNumberField('whatsapp_business_manager_messaging_limit');

        $health = [
            'quality' => match ($quality['value']) {
                'GREEN' => 'Alta',
                'YELLOW' => 'Media',
                'RED' => 'Baja',
                default => null,
            },
            'limit' => match ($limit['value']) {
                'TIER_50' => '50',
                'TIER_250' => '250',
                'TIER_2K' => '2.000',
                'TIER_10K' => '10.000',
                'TIER_100K' => '100.000',
                'TIER_UNLIMITED' => 'Sin límite',
                'UNTIERED' => 'Sin nivel asignado',
                default => null,
            },
            'quality_status' => $quality['status'],
            'limit_status' => $limit['status'],
            'checked_at' => now()->toIso8601String(),
        ];

        Cache::put(self::META_CACHE_KEY, $health, now()->addMinutes(30));

        return $health;
    }

    public function summary(User $user, bool $analytic): array
    {
        $now = now();
        $oneDayAgo = $now->subHours(24);
        $events = WhatsAppWebhookEvent::query()->where('created_at', '>=', $oneDayAgo)
            ->selectRaw('MAX(created_at) AS latest_received_at, MAX(processed_at) AS latest_processed_at')
            ->selectRaw('COUNT(CASE WHEN failed_at IS NOT NULL AND processed_at IS NULL THEN 1 END) AS failed_count')
            ->selectRaw('COUNT(CASE WHEN processed_at IS NULL AND failed_at IS NULL THEN 1 END) AS pending_count')
            ->first();

        $incoming = DB::table('messages')
            ->where('direction', MessageDirection::Inbound->value)
            ->where('origin', MessageOrigin::Customer->value)->whereNotNull('whatsapp_message_id')
            ->where(function ($query) use ($oneDayAgo): void {
                $query->where('received_at', '>', $oneDayAgo)
                    ->orWhere(fn ($legacy) => $legacy->whereNull('received_at')->where('created_at', '>', $oneDayAgo));
            })
            ->selectRaw('contact_id, MAX(COALESCE(received_at, created_at)) AS last_inbound, MAX(received_at) AS last_confirmed')
            ->groupBy('contact_id');

        $expiring = Conversation::query()->notClosed()
            ->when(! $analytic, fn (Builder $query) => $query->forOperator($user->id))
            ->joinSub($incoming, 'windows', 'windows.contact_id', '=', 'conversations.contact_id')
            ->where('windows.last_inbound', '<=', $now->subHours(20))
            ->with('contact')->orderBy('windows.last_inbound')->orderBy('conversations.id')
            ->select(['conversations.*', 'windows.last_inbound', 'windows.last_confirmed']);

        return [
            'lastReceived' => $events->latest_received_at ? Carbon::parse($events->latest_received_at) : null,
            'lastProcessed' => $events->latest_processed_at ? Carbon::parse($events->latest_processed_at) : null,
            'failed' => (int) $events->failed_count,
            'pending' => (int) $events->pending_count,
            'expiringCount' => (clone $expiring)->count(),
            'windows' => $expiring->limit(4)->get()->map(fn (Conversation $conversation): array => [
                'conversation' => $conversation,
                'expires' => Carbon::parse($conversation->last_inbound)->addHours(24),
                'estimated' => $conversation->last_inbound !== $conversation->last_confirmed,
            ]),
            'meta' => Cache::get(self::META_CACHE_KEY, []),
            'metaConfigured' => $this->isMetaConfigured(),
        ];
    }
}
