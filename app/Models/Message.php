<?php

namespace App\Models;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use Carbon\CarbonInterface;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property MessageType $type
 * @property MessageStatus $status
 * @property array<string, string>|null $whatsapp_template_parameters
 * @property CarbonInterface|null $received_at
 */
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    public const string MEDIA_DOWNLOAD_FAILED = 'media_download_failed';

    protected $fillable = [
        'conversation_id',
        'contact_id',
        'operator_id',
        'direction',
        'origin',
        'type',
        'body',
        'whatsapp_message_id',
        'whatsapp_template_name',
        'whatsapp_template_language',
        'whatsapp_template_parameters',
        'whatsapp_profile_name',
        'reopening_for_message_id',
        'whatsapp_media_id',
        'status',
        'error_code',
        'error_message',
        'received_at',
        'sent_at',
        'delivered_at',
        'read_at',
        'failed_at',
    ];

    protected function casts(): array
    {
        return [
            'direction' => MessageDirection::class,
            'origin' => MessageOrigin::class,
            'type' => MessageType::class,
            'status' => MessageStatus::class,
            'whatsapp_template_parameters' => 'array',
            'received_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    /** @return HasOne<Attachment, $this> */
    public function attachment(): HasOne
    {
        return $this->hasOne(Attachment::class);
    }

    public function isInbound(): bool
    {
        return $this->direction === MessageDirection::Inbound;
    }

    public function isOutbound(): bool
    {
        return $this->direction === MessageDirection::Outbound;
    }
}
