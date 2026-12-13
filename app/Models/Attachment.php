<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attachment extends Model
{
    /** @use HasFactory<\Database\Factories\AttachmentFactory> */
    use HasFactory;

    protected $fillable = [
        'message_id',
        'disk',
        'path',
        'original_filename',
        'mime_type',
        'size',
        'whatsapp_media_id',
        'sha256',
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
