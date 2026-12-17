<?php

namespace App\Models;

use Database\Factories\AttachmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attachment extends Model
{
    /** @use HasFactory<AttachmentFactory> */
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

    public function canPreview(): bool
    {
        return in_array($this->mime_type, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);
    }

    public function formatLabel(): string
    {
        $mime = (string) $this->mime_type;

        return match (true) {
            str_starts_with($mime, 'image/') => 'IMG',
            str_starts_with($mime, 'audio/') => 'AUDIO',
            str_starts_with($mime, 'video/') => 'VIDEO',
            default => match ($mime) {
                'application/pdf' => 'PDF',
                'application/msword' => 'DOC',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'DOCX',
                'application/vnd.ms-excel' => 'XLS',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'XLSX',
                'application/vnd.ms-powerpoint' => 'PPT',
                'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'PPTX',
                'text/plain' => 'TXT',
                default => 'Archivo',
            },
        };
    }

    /** @return BelongsTo<Message, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
