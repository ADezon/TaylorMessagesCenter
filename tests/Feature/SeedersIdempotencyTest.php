<?php

use App\Models\AutoReplyRule;
use App\Models\BusinessHour;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

test('feature tests use the dedicated testing database', function () {
    expect(config('database.connections.mysql.database'))->toBe('TAYLOR_WHATSAPP_TESTING');
});

test('database seeder is idempotent', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(User::whereIn('email', [
        'admin@example.com',
        'supervisor@example.com',
        'operator@example.com',
    ])->count())->toBe(3);

    expect(Team::where('slug', 'tw')->count())->toBe(1);
    expect(BusinessHour::count())->toBe(7);
    expect(AutoReplyRule::whereIn('key', ['out_of_hours', 'operators_busy'])->count())->toBe(2);
    expect(Setting::whereIn('key', [
        'unassigned_conversation_timeout_seconds',
        'default_timezone',
        'conversation_auto_close_hours',
    ])->count())->toBe(3);

    expect(Tag::where('slug', 'cliente')->count())->toBe(1);
});
