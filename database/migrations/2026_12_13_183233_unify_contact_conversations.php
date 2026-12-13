<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('conversations')->select('contact_id')->groupBy('contact_id')
                ->havingRaw('COUNT(*) > 1')->chunkById(100, function ($contacts): void {
                    foreach ($contacts as $contact) {
                        $this->merge($contact->contact_id);
                    }
                }, 'contact_id');
        });

        Schema::table('conversations', fn (Blueprint $table) => $table->unique('contact_id'));
    }

    private function merge(int $contactId): void
    {
        DB::table('contacts')->where('id', $contactId)->lockForUpdate()->first();
        $threads = DB::table('conversations')->where('contact_id', $contactId)
            ->orderByRaw("status = 'closed' DESC")->orderByRaw('COALESCE(started_at, created_at)')->orderBy('id')
            ->lockForUpdate()->get();
        $current = $threads->pop();
        if ($threads->contains('status', '!=', 'closed')) {
            throw new RuntimeException("Multiple active conversations for contact {$contactId}.");
        }

        $originalTags = DB::table('conversation_tag')->where('conversation_id', $current->id)->pluck('tag_id');
        foreach ($threads as $index => $thread) {
            $next = $threads[$index + 1] ?? $current;
            $tags = DB::table('conversation_tag')->where('conversation_id', $thread->id)->get();
            $assignments = DB::table('conversation_assignments')->where('conversation_id', $thread->id);
            $periodId = DB::table('conversation_periods')->insertGetId([
                'conversation_id' => $current->id,
                'assigned_operator_id' => $thread->assigned_operator_id,
                'started_at' => $thread->started_at,
                'closed_at' => $thread->closed_at,
                'closed_by' => $thread->closed_by,
                'reopened_at' => $next->started_at ?? $next->created_at,
                'legacy_conversation_id' => $thread->id,
                'legacy_data' => json_encode([
                    'thread' => $thread, 'tags' => $tags, 'original_tags' => $originalTags,
                    'assignment_ids' => $assignments->pluck('id'),
                ], JSON_THROW_ON_ERROR),
            ]);

            DB::table('messages')->where('conversation_id', $thread->id)->update([
                'conversation_id' => $current->id, 'conversation_period_id' => $periodId,
            ]);
            $assignments->update(['conversation_id' => $current->id]);
            foreach ($tags as $tag) {
                DB::table('conversation_tag')->insertOrIgnore(['conversation_id' => $current->id] + (array) $tag);
            }
            DB::table('conversations')->where('id', $thread->id)->delete();
        }
    }

    public function down(): void
    {
        // MySQL may have replaced the foreign key's original index with this unique one.
        if (! Schema::hasIndex('conversations', 'conversations_contact_id_index')) {
            Schema::table('conversations', fn (Blueprint $table) => $table->index('contact_id'));
        }
        Schema::table('conversations', fn (Blueprint $table) => $table->dropUnique(['contact_id']));
        DB::transaction(function (): void {
            foreach (DB::table('conversation_periods')->whereNotNull('legacy_data')->lazyById() as $period) {
                $data = json_decode($period->legacy_data, true, flags: JSON_THROW_ON_ERROR);
                DB::table('conversations')->insert($data['thread']);
                DB::table('messages')->where('conversation_period_id', $period->id)
                    ->update(['conversation_id' => $period->legacy_conversation_id, 'conversation_period_id' => null]);
                DB::table('conversation_assignments')->whereIn('id', $data['assignment_ids'])
                    ->update(['conversation_id' => $period->legacy_conversation_id]);
                DB::table('conversation_tag')->insertOrIgnore($data['tags']);
                DB::table('conversation_tag')->where('conversation_id', $period->conversation_id)
                    ->whereIn('tag_id', array_diff(array_column($data['tags'], 'tag_id'), $data['original_tags']))->delete();
                DB::table('conversation_periods')->where('id', $period->id)->delete();
            }
        });
    }
};
