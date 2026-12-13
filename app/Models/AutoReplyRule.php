<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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

    public function isEnabled(): bool
    {
        return $this->enabled;
    }
}
