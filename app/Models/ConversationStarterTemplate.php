<?php

namespace App\Models;

use Database\Factories\ConversationStarterTemplateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ConversationStarterTemplate extends Model
{
    /** @use HasFactory<ConversationStarterTemplateFactory> */
    use HasFactory;

    protected $fillable = ['name', 'language', 'description'];

    public static function forSending(?int $id): self
    {
        $template = self::find($id);

        if ($template === null) {
            throw ValidationException::withMessages([
                'templateId' => 'Selecciona una plantilla de WhatsApp disponible.',
            ]);
        }

        return $template;
    }
}
