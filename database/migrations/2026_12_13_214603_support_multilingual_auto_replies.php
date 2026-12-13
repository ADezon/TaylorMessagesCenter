<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array ENGLISH = [
        'out_of_hours' => 'Thank you for your message. We are currently closed and will get back to you on the next business day.',
        'operators_busy' => 'All our operators are currently busy. We will assist you as soon as possible. Thank you for your patience.',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('auto_reply_rule_translations')) {
            Schema::create('auto_reply_rule_translations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('auto_reply_rule_id')->constrained()->cascadeOnDelete();
                $table->string('language', 10);
                $table->text('body');
                $table->timestamps();
                $table->unique(['auto_reply_rule_id', 'language']);
            });
        }

        // Older installations moved the busy timeout to settings. Production uses the rule column.
        if (! Schema::hasColumn('auto_reply_rules', 'delay_seconds')) {
            Schema::table('auto_reply_rules', function (Blueprint $table): void {
                $table->integer('delay_seconds')->nullable();
            });
        }

        DB::transaction(function (): void {
            $delay = DB::table('settings')->where('key', 'auto_reply.delay_seconds')->value('value');
            DB::table('auto_reply_rules')->where('key', 'operators_busy')->whereNull('delay_seconds')
                ->update(['delay_seconds' => is_numeric($delay) ? (int) $delay : 300]);

            foreach (self::ENGLISH as $key => $english) {
                $rule = DB::table('auto_reply_rules')->where('key', $key)->lockForUpdate()->first();
                if (! $rule) {
                    continue;
                }

                // The original Spanish-only seeder stored its text in message_body.
                // Legacy multilingual installations already use that field for English.
                $translations = DB::table('auto_reply_rule_translations')->where('auto_reply_rule_id', $rule->id);
                if ($translations->exists() && filled($rule->message_body)) {
                    continue;
                }

                if (filled($rule->message_body) && $rule->message_body !== $english) {
                    $translations->insert([
                        'auto_reply_rule_id' => $rule->id,
                        'language' => 'es',
                        'body' => $rule->message_body,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                DB::table('auto_reply_rules')->where('id', $rule->id)
                    ->update(['message_body' => $english, 'updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        // Old application versions can still read the base text and timeout. Dropping
        // the translations table would also erase pre-existing and user-edited texts.
        if (Schema::hasTable('auto_reply_rule_translations') && ! DB::table('auto_reply_rule_translations')->exists()) {
            Schema::drop('auto_reply_rule_translations');
        }
    }
};
