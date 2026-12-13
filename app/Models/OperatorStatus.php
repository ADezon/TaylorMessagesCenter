<?php

namespace App\Models;

use App\Enums\OperatorStatus as OperatorStatusEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperatorStatus extends Model
{
    protected $table = 'operator_statuses';

    protected $fillable = [
        'user_id',
        'status',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => OperatorStatusEnum::class,
            'last_seen_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
