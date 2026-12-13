<?php

namespace App\Models;

use App\Enums\ConversationLanguage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AutoReplyRule extends Model
{
    protected $table = 'auto_reply_rules';

    protected $fillable = [
        'key',
        'enabled',
        'message_body',
        'delay_seconds',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'delay_seconds' => 'integer',
        ];
    }

    public function translations(): Builder
    {
        return DB::table('auto_reply_rule_translations')->where('auto_reply_rule_id', $this->id);
    }

    public function bodyFor(ConversationLanguage $language): string
    {
        if ($language !== ConversationLanguage::English) {
            $body = $this->translations()->where('language', $language->value)->value('body');
            if (filled($body)) {
                return $body;
            }
        }

        return $this->message_body;
    }

    public function saveTranslation(ConversationLanguage $language, string $body): void
    {
        if ($language === ConversationLanguage::English) {
            $this->update(['message_body' => $body]);

            return;
        }

        $this->translations()->upsert([
            'auto_reply_rule_id' => $this->id,
            'language' => $language->value,
            'body' => $body,
            'created_at' => now(),
            'updated_at' => now(),
        ], ['auto_reply_rule_id', 'language'], ['body', 'updated_at']);
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }
}
