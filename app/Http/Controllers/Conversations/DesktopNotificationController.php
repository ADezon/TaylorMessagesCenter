<?php

namespace App\Http\Controllers\Conversations;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Http\Controllers\Controller;
use App\Models\Message;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DesktopNotificationController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['after' => ['sometimes', 'integer', 'min:0']]);
        $query = Message::query()
            ->where('direction', MessageDirection::Inbound)
            ->where('origin', MessageOrigin::Customer)
            ->whereNotNull('whatsapp_message_id');

        if (! isset($data['after'])) {
            return $this->result((int) $query->max('id'), []);
        }

        $after = (int) $data['after'];
        $incoming = $query->where('id', '>', $after)
            ->with('conversation')
            ->orderBy('id')
            ->limit(50)
            ->get(['id', 'conversation_id']);
        $gate = Gate::forUser($request->user());

        $operatorId = $request->user()->id;
        $visible = $incoming->filter(function (Message $message) use ($gate, $operatorId): bool {
            $conversation = $message->conversation;

            return $conversation !== null
                && ! $conversation->isClosed()
                && ($conversation->assigned_operator_id === null || $conversation->assigned_operator_id === $operatorId)
                && $gate->allows('view', $conversation);
        })->map(fn (Message $message): array => [
            'id' => $message->id,
            'url' => route('conversations.show', $message->conversation_id, absolute: false),
        ])->values()->all();

        return $this->result($incoming->last()?->id ?? $after, $visible);
    }

    /** @param list<array{id: int, url: string}> $messages */
    private function result(int $cursor, array $messages): JsonResponse
    {
        return response()->json(['cursor' => $cursor, 'messages' => $messages])
            ->header('Cache-Control', 'no-store');
    }
}
