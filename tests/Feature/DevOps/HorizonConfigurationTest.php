<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;

test('horizon gate allows admin', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();

    expect(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue();
});

test('horizon gate denies supervisor', function () {
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();

    expect(Gate::forUser($supervisor)->allows('viewHorizon'))->toBeFalse();
});

test('horizon gate denies operator', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();

    expect(Gate::forUser($operator)->allows('viewHorizon'))->toBeFalse();
});

test('horizon config lists all required queues', function () {
    $config = config('horizon.defaults.supervisor-1.queue');

    expect($config)->toContain('whatsapp-webhooks');
    expect($config)->toContain('whatsapp-outbound');
    expect($config)->not->toContain('whatsapp-template-management', 'whatsapp-campaigns');
    expect($config)->toContain('default');
    expect($config)->toContain('media');
    expect($config)->toContain('maintenance');
});

test('horizon config has wait thresholds', function () {
    $waits = config('horizon.waits');

    expect($waits)->toHaveKey('redis:whatsapp-webhooks');
    expect($waits)->toHaveKey('redis:whatsapp-outbound');
    expect($waits)->not->toHaveKey('redis:whatsapp-template-management');
    expect($waits)->not->toHaveKey('redis:whatsapp-campaigns');
});

test('whatsapp-webhooks has lowest wait threshold', function () {
    $waits = config('horizon.waits');

    expect($waits['redis:whatsapp-webhooks'])->toBeLessThan($waits['redis:default']);
});

test('horizon snapshot is scheduled for metrics', function () {
    $events = app(Schedule::class)->events();

    $hasSnapshot = collect($events)->contains(function ($event) {
        return str_contains((string) $event->command, 'horizon:snapshot')
            && $event->expression === '*/5 * * * *';
    });

    expect($hasSnapshot)->toBeTrue();
});
