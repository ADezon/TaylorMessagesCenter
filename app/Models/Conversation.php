<?php

namespace App\Models;

use App\Enums\ConversationLanguage;
use App\Enums\ConversationLanguageSource;
use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use Carbon\CarbonInterface;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * @property ConversationLanguage|null $manual_language
 * @property ConversationLanguage|null $detected_language
 * @property ConversationLanguageSource|null $detected_language_source
 * @property ConversationStatus $status
 */
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    public const string LANGUAGE_EXPRESSION = 'COALESCE(
        conversations.manual_language,
        CASE WHEN conversations.detected_language_source = ? THEN conversations.detected_language END,
        contacts.language,
        conversations.detected_language
    )';

    protected $attributes = ['period_number' => 1];

    protected $fillable = [
        'contact_id',
        'title',
        'period_number',
        'assigned_operator_id',
        'status',
        'manual_language',
        'detected_language',
        'detected_language_source',
        'source',
        'priority',
        'started_at',
        'assigned_at',
        'first_response_at',
        'last_message_at',
        'closed_at',
        'reopened_at',
        'closed_by',
        'out_of_hours',
        'started_out_of_hours',
        'busy_auto_reply_sent_at',
        'out_of_hours_auto_reply_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ConversationStatus::class,
            'manual_language' => ConversationLanguage::class,
            'detected_language' => ConversationLanguage::class,
            'detected_language_source' => ConversationLanguageSource::class,
            'started_at' => 'datetime',
            'assigned_at' => 'datetime',
            'first_response_at' => 'datetime',
            'last_message_at' => 'datetime',
            'closed_at' => 'datetime',
            'reopened_at' => 'datetime',
            'out_of_hours' => 'boolean',
            'started_out_of_hours' => 'boolean',
            'busy_auto_reply_sent_at' => 'datetime',
            'out_of_hours_auto_reply_sent_at' => 'datetime',
        ];
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        $conversation = parent::resolveRouteBinding($value, $field);
        if ($conversation || ($field ?? $this->getRouteKeyName()) !== 'id' || ! ctype_digit((string) $value)) {
            return $conversation;
        }

        return self::find(DB::table('conversation_periods')->where('legacy_conversation_id', $value)->value('conversation_id'));
    }

    public function displayTitle(): string
    {
        $name = $this->contact?->display_name ?: ($this->contact?->profile_name ?: $this->contact?->phone_number ?? 'Contacto');

        return $this->title === null ? $name : $name.': '.$this->title;
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->withTimestamps()->orderBy('tags.name');
    }

    public function assignedOperator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_operator_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('created_at');
    }

    /** @return HasMany<Message, $this> */
    public function unreadMessages(): HasMany
    {
        return $this->hasMany(Message::class)
            ->where('direction', MessageDirection::Inbound)
            ->whereNull('read_at');
    }

    public function language(): ?ConversationLanguage
    {
        return $this->manual_language ?? $this->automaticLanguage();
    }

    public function automaticLanguage(): ?ConversationLanguage
    {
        $textLanguage = $this->detected_language_source === ConversationLanguageSource::Text
            ? $this->detected_language
            : null;

        return $textLanguage ?? $this->contact?->language ?? $this->detected_language;
    }

    public function scopeForLanguage(Builder $query, ConversationLanguage $language): Builder
    {
        return $query->whereHas('contact', fn (Builder $contact): Builder => $contact->whereRaw(
            self::LANGUAGE_EXPRESSION.' = ?',
            [ConversationLanguageSource::Text->value, $language->value],
        ));
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    /** @return HasOne<Message, $this> */
    public function latestIncomingMessage(): HasOne
    {
        return $this->hasOne(Message::class)
            ->where('direction', MessageDirection::Inbound)
            ->where('origin', MessageOrigin::Customer)
            ->orderByRaw('COALESCE(messages.received_at, messages.created_at) DESC')
            ->orderByDesc('messages.id')
            ->limit(1);
    }

    public function serviceWindowEndsAt(): ?CarbonInterface
    {
        $incoming = $this->latestIncomingMessage;
        $receivedAt = $incoming ? ($incoming->received_at ?? $incoming->created_at) : null;

        return $receivedAt?->copy()->addHours(24);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ConversationAssignment::class);
    }

    public function isClosed(): bool
    {
        return $this->status === ConversationStatus::Closed;
    }

    public function alreadyRepliedSinceClosing(?int $closing): bool
    {
        return $this->out_of_hours_auto_reply_sent_at !== null
            && ($closing === null || $this->out_of_hours_auto_reply_sent_at->timestamp >= $closing);
    }

    public function startedOutOfHours(): bool
    {
        return $this->started_out_of_hours || $this->out_of_hours;
    }

    public function isAssigned(): bool
    {
        return $this->assigned_operator_id !== null;
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', ConversationStatus::Pending);
    }

    public function scopeAssigned(Builder $query): Builder
    {
        return $query->where('status', ConversationStatus::Assigned);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', ConversationStatus::Active);
    }

    public function scopeNotClosed(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), '!=', ConversationStatus::Closed);
    }

    public function scopeForOperator(Builder $query, int $operatorId): Builder
    {
        return $query->where('assigned_operator_id', $operatorId);
    }
}
