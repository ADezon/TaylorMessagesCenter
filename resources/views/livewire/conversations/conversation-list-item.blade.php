<?php

use App\Models\Conversation;

new class extends \Livewire\Component
{
    public Conversation $conversation;
};
?>

<div
    {{ $attributes->merge(['class' => 'flex items-center justify-between px-4 py-3 border-b border-gray-100 hover:bg-gray-50']) }}
>
    <div class="flex-1 min-w-0">
        <p class="text-sm font-medium text-gray-900 truncate">
            {{ $conversation->contact?->display_name ?? $conversation->contact?->phone_number }}
        </p>
        <p class="text-xs text-gray-500 truncate">
            {{ \Illuminate\Support\Str::limit($conversation->messages()->latest()->first()?->body ?? '', 50) }}
        </p>
    </div>
    <span class="text-xs text-gray-400">{{ $conversation->last_message_at?->diffForHumans() }}</span>
</div>
