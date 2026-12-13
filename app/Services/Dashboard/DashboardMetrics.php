<?php

namespace App\Services\Dashboard;

use App\Enums\ConversationLanguage;
use App\Enums\ConversationLanguageSource;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardMetrics
{
    private const string EFFECTIVE_LANGUAGE = 'COALESCE(conversations.manual_language, contacts.language)';

    /** @return array{pending: int, mine: int, active: int, out_of_hours: int} */
    public function queue(User $user, bool $todayOnly = false): array
    {
        $active = Conversation::query()->notClosed();

        if ($todayOnly) {
            $active->where('last_message_at', '>=', $this->today()->utc());
        } else {
            $active->whereNotNull('assigned_operator_id');
        }

        return [
            'pending' => $this->pending()->count(),
            'mine' => Conversation::query()->notClosed()->forOperator($user->id)->count(),
            'active' => $active->count(),
            'out_of_hours' => $this->outsideHours()->count(),
        ];
    }

    public function pendingWait(): ?int
    {
        $seconds = $this->pending()->whereNotNull('started_at')
            ->selectRaw('AVG(GREATEST(0, TIMESTAMPDIFF(SECOND, started_at, ?))) AS seconds', [now()])
            ->first()->seconds;

        return $seconds === null ? null : (int) round($seconds);
    }

    public function captureQueue(): void
    {
        $assigned = $this->assignedCounts();

        DB::table('dashboard_queue_snapshots')->upsert([[
            'snapshot_on' => $this->today()->toDateString(),
            'pending' => $this->pending()->count(),
            'active' => $assigned->sum(),
            'out_of_hours' => $this->outsideHours()->count(),
            'assigned_counts' => $assigned->toJson(),
            'captured_at' => now(),
        ]], ['snapshot_on'], ['pending', 'active', 'out_of_hours', 'assigned_counts', 'captured_at']);
    }

    public function queueHistory(User $user, int $days): array
    {
        $start = $this->today()->subDays($days);
        $snapshots = DB::table('dashboard_queue_snapshots')
            ->where('snapshot_on', '>=', $start->toDateString())
            ->where('snapshot_on', '<', $this->today()->toDateString())
            ->orderBy('snapshot_on')->get();

        return $snapshots->map(function (object $row) use ($user): array {
            $assigned = json_decode($row->assigned_counts, true, flags: JSON_THROW_ON_ERROR);

            return [
                'date' => $row->snapshot_on,
                'pending' => (int) $row->pending,
                'mine' => (int) ($assigned[$user->id] ?? 0),
                'active' => (int) $row->active,
                'out_of_hours' => (int) $row->out_of_hours,
            ];
        })->all();
    }

    public function volume(int $days): array
    {
        $buckets = $this->buckets($days);
        $incoming = $this->countsByBucket($this->incoming(), 'created_at', $buckets)->first();
        $outgoing = $this->countsByBucket($this->outgoing(), 'sent_at', $buckets)->first();

        return $this->chartRows($buckets, $incoming, $outgoing);
    }

    public function personalActivity(User $user): array
    {
        $peers = User::query()->where('role', UserRole::Operator)->whereKeyNot($user->id)->pluck('id');
        $peerCount = $peers->count();
        $operators = $peers->prepend($user->id);
        $buckets = $this->buckets(7);
        $counts = $this->countsByBucket(
            $this->outgoing()->whereIn('operator_id', $operators),
            'sent_at',
            $buckets,
            'operator_id',
        )->keyBy('operator_id');
        $personal = $counts->pull($user->id);
        $results = [];

        foreach ($buckets as $index => $bucket) {
            $column = 'bucket'.$index;
            $results[] = [
                'label' => $bucket['label'],
                'first' => (int) ($personal?->{$column} ?? 0),
                'second' => $peerCount ? round($counts->sum($column) / $peerCount, 1) : null,
            ];
        }

        return $results;
    }

    /**
     * @return array{
     *     languages: list<array{label: string, total: int}>,
     *     categories: list<array{label: string, color: ?string, total: int}>,
     *     categoryTotal: int
     * }
     */
    public function breakdown(int $days): array
    {
        $start = $this->today()->subDays($days - 1)->utc();
        $languages = Message::query()->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->join('contacts', 'contacts.id', '=', 'conversations.contact_id')
            ->where(function (Builder $query) use ($start): void {
                $query->where(fn (Builder $incoming) => $this->incoming($incoming)->where('messages.created_at', '>=', $start))
                    ->orWhere(fn (Builder $outgoing) => $this->outgoing($outgoing)->where('messages.sent_at', '>=', $start));
            })
            ->selectRaw(Conversation::LANGUAGE_EXPRESSION.' AS effective_language, COUNT(*) AS total', [ConversationLanguageSource::Text->value])
            ->groupBy('effective_language')->orderByDesc('total')->get()
            ->map(fn (Message $row): array => [
                'label' => ConversationLanguage::tryFrom($row->effective_language ?? '')?->label() ?? 'Sin clasificar',
                'total' => (int) $row->total,
            ])->all();

        $periodConversations = Conversation::query()->where(fn (Builder $query) => $query
            ->where('conversations.last_message_at', '>=', $start)
            ->orWhere(fn (Builder $withoutMessages) => $withoutMessages
                ->whereNull('conversations.last_message_at')
                ->where('conversations.started_at', '>=', $start)));

        $categories = (clone $periodConversations)->toBase()
            ->join('conversation_tag', 'conversation_tag.conversation_id', '=', 'conversations.id')
            ->join('tags', 'tags.id', '=', 'conversation_tag.tag_id')
            ->selectRaw('tags.name AS label, tags.color, COUNT(*) AS total')
            ->groupBy('tags.id', 'tags.name', 'tags.color')->orderByDesc('total')->orderBy('tags.name')->limit(5)->get()
            ->map(fn (object $row): array => [
                'label' => $row->label,
                'color' => $row->color,
                'total' => (int) $row->total,
            ])->all();

        return [
            'languages' => $languages,
            'categories' => $categories,
            'categoryTotal' => $periodConversations->count(),
        ];
    }

    public function team(User $viewer, bool $analytic, int $days): Collection
    {
        $users = User::query()->whereIn('role', UserRole::cases())
            ->when(! $analytic, fn (Builder $query) => $query->whereKeyNot($viewer->id))
            ->with('operatorStatus')->orderBy('name')->get();
        $presence = app(OperatorPresence::class)->forUsers($users->modelKeys());
        $assigned = $this->assignedCounts();
        $average = $analytic ? $this->responseTimes($days) : collect();

        return $users->map(fn (User $user): array => [
            'id' => $user->id,
            'name' => $user->name,
            'initials' => $user->initials(),
            'presence' => $presence[$user->id],
            'manual' => $user->operatorStatus?->status,
            'chats' => (int) ($assigned[$user->id] ?? 0),
            'response' => isset($average[$user->id]) ? (int) round((float) $average[$user->id]) : null,
        ])->filter(fn (array $member): bool => $analytic || $member['presence']['connected']);
    }

    public function myUnanswered(User $user): Builder
    {
        $conversations = Conversation::query()->notClosed()->forOperator($user->id);
        $inbounds = $this->incoming()->whereNull('conversation_period_id')->whereIn('conversation_id', (clone $conversations)->select('conversations.id'))
            ->selectRaw('conversation_id, MAX(id) AS latest_id')->groupBy('conversation_id');

        return $conversations
            ->joinSub($inbounds, 'last_incoming', 'last_incoming.conversation_id', '=', 'conversations.id')
            ->join('messages as incoming', 'incoming.id', '=', 'last_incoming.latest_id')
            ->whereNotExists(
                $this->outgoing()->whereNull('conversation_period_id')->selectRaw('1')->whereColumn('messages.conversation_id', 'conversations.id')
                    ->where(function (Builder $query): void {
                        $query->whereColumn('messages.sent_at', '>', 'incoming.created_at')
                            ->orWhere(fn (Builder $tie) => $tie->whereColumn('messages.sent_at', '=', 'incoming.created_at')
                                ->whereColumn('messages.id', '>', 'incoming.id'));
                    }),
            )
            ->with(['contact', 'latestIncomingMessage'])
            ->orderBy('incoming.created_at')
            ->select('conversations.*');
    }

    public function recent(User $user, string $language): Collection
    {
        return $this->incoming()->whereNull('conversation_period_id')
            ->whereHas('conversation', function (Builder $query) use ($user, $language): void {
                $query->notClosed()
                    ->where(fn (Builder $visible) => $visible->forOperator($user->id)
                        ->orWhere(fn (Builder $queue) => $queue->pending()->whereNull('assigned_operator_id')->where('out_of_hours', false)))
                    ->when($language === 'unclassified' || ConversationLanguage::tryFrom($language) !== null, function (Builder $filtered) use ($language): void {
                        $filtered->join('contacts', 'contacts.id', '=', 'conversations.contact_id');

                        if ($language === 'unclassified') {
                            $filtered->whereRaw(self::EFFECTIVE_LANGUAGE.' IS NULL');
                        } else {
                            $filtered->whereRaw(self::EFFECTIVE_LANGUAGE.' = ?', [$language]);
                        }
                    });
            })
            ->with(['conversation.contact', 'conversation.tags'])->latest('id')->limit(8)->get();
    }

    private function pending(): Builder
    {
        return Conversation::query()->pending()->where('out_of_hours', false);
    }

    private function outsideHours(): Builder
    {
        return Conversation::query()->notClosed()->where('out_of_hours', true)->whereNull('assigned_operator_id');
    }

    private function assignedCounts(): Collection
    {
        return Conversation::query()->notClosed()->whereNotNull('assigned_operator_id')
            ->selectRaw('assigned_operator_id, COUNT(*) AS total')->groupBy('assigned_operator_id')
            ->pluck('total', 'assigned_operator_id');
    }

    private function responseTimes(int $days): Collection
    {
        $start = $this->today()->subDays($days - 1)->utc();
        $replies = $this->outgoing()->where('sent_at', '>=', $start)
            ->selectRaw('conversation_id, conversation_period_id, MIN(sent_at) AS first_reply')
            ->groupBy('conversation_id', 'conversation_period_id');

        $current = DB::table('conversations')->selectRaw('id AS conversation_id, NULL AS period_id, started_at, assigned_operator_id');
        $periods = DB::table('conversation_periods')->selectRaw('conversation_id, id AS period_id, started_at, assigned_operator_id')
            ->unionAll($current);

        return DB::query()->fromSub($periods, 'periods')->where('started_at', '>=', $start)->whereNotNull('assigned_operator_id')
            ->joinSub($replies, 'first_replies', fn ($join) => $join
                ->on('first_replies.conversation_id', '=', 'periods.conversation_id')
                ->on('first_replies.conversation_period_id', '<=>', 'periods.period_id'))
            ->whereColumn('first_replies.first_reply', '>=', 'periods.started_at')
            ->selectRaw('assigned_operator_id, AVG(TIMESTAMPDIFF(SECOND, started_at, first_reply)) AS seconds')
            ->groupBy('assigned_operator_id')->pluck('seconds', 'assigned_operator_id');
    }

    private function incoming(?Builder $query = null): Builder
    {
        return ($query ?? Message::query())->where('messages.direction', MessageDirection::Inbound)->where('messages.origin', MessageOrigin::Customer);
    }

    private function outgoing(?Builder $query = null): Builder
    {
        return ($query ?? Message::query())->where('messages.direction', MessageDirection::Outbound)->where('messages.origin', MessageOrigin::Operator)
            ->whereIn('messages.status', [MessageStatus::Sent, MessageStatus::Delivered, MessageStatus::Read])->whereNotNull('messages.sent_at');
    }

    private function today(): CarbonImmutable
    {
        return now(Setting::businessTimezone())->startOfDay();
    }

    private function buckets(int $days): array
    {
        $start = $this->today()->subDays($days - 1);
        $step = match ($days) {
            90 => 30,
            30 => 6,
            default => 1,
        };
        $buckets = [];

        for ($offset = 0; $offset < $days; $offset += $step) {
            $from = $start->addDays($offset);
            $until = $from->addDays($step);
            $buckets[] = [
                'label' => $step === 1 ? $from->format('d/m') : $from->format('d/m').' – '.$until->subDay()->format('d/m'),
                'from' => $from->utc(),
                'until' => $until->utc(),
            ];
        }

        return $buckets;
    }

    private function countsByBucket(Builder $query, string $column, array $buckets, ?string $group = null): Collection
    {
        $query->where($column, '>=', $buckets[0]['from'])->where($column, '<', end($buckets)['until']);

        if ($group !== null) {
            $query->select($group)->groupBy($group);
        }

        foreach ($buckets as $index => $bucket) {
            $query->selectRaw("SUM(CASE WHEN {$column} >= ? AND {$column} < ? THEN 1 ELSE 0 END) AS bucket{$index}", [
                $bucket['from'], $bucket['until'],
            ]);
        }

        return $query->get();
    }

    private function chartRows(array $buckets, ?Message $first, ?Message $second): array
    {
        return array_map(function (array $bucket, int $index) use ($first, $second): array {
            $column = 'bucket'.$index;

            return ['label' => $bucket['label'], 'first' => (int) $first?->{$column}, 'second' => (int) $second?->{$column}];
        }, $buckets, array_keys($buckets));
    }
}
