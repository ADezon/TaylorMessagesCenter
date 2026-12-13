<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('auto-reply upgrade preserves the configured messages, activation and wait', function (bool $legacy) {
    $default = DB::getDefaultConnection();
    config(['database.connections.upgrade' => ['driver' => 'sqlite', 'database' => ':memory:']]);
    DB::setDefaultConnection('upgrade');

    try {
        (require database_path('migrations/2026_06_15_165455_create_settings_table.php'))->up();
        (require database_path('migrations/2026_06_15_165455_create_auto_reply_rules_table.php'))->up();
        $migration = require database_path('migrations/2026_12_13_214603_support_multilingual_auto_replies.php');
        $rule = DB::table('auto_reply_rules')->insertGetId([
            'key' => 'operators_busy', 'enabled' => false, 'delay_seconds' => 135,
            'message_body' => $legacy ? 'Our custom reply' : 'Nuestro mensaje personalizado',
        ]);
        if ($legacy) {
            Schema::table('auto_reply_rules', fn (Blueprint $table) => $table->dropColumn('delay_seconds'));
            Schema::create('auto_reply_rule_translations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('auto_reply_rule_id');
                $table->string('language');
                $table->text('body');
                $table->timestamps();
                $table->unique(['auto_reply_rule_id', 'language']);
            });
            DB::table('settings')->insert(['key' => 'auto_reply.delay_seconds', 'value' => '135']);
            DB::table('auto_reply_rule_translations')->insert([
                'auto_reply_rule_id' => $rule, 'language' => 'es', 'body' => 'Nuestro mensaje personalizado',
            ]);
        }

        $migration->up();
        $migration->up();

        $updated = DB::table('auto_reply_rules')->sole();
        $translation = DB::table('auto_reply_rule_translations')->sole();
        expect($updated->delay_seconds)->toBe(135)
            ->and((bool) $updated->enabled)->toBeFalse()
            ->and($updated->message_body)->toStartWith($legacy ? 'Our custom reply' : 'All our operators')
            ->and($translation->language)->toBe('es')
            ->and($translation->body)->toBe('Nuestro mensaje personalizado');
    } finally {
        DB::setDefaultConnection($default);
        DB::purge('upgrade');
    }
})->with(['production' => false, 'legacy' => true]);
