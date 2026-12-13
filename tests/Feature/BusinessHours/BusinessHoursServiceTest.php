<?php

use App\Models\BusinessHour;
use App\Models\Setting;
use App\Services\BusinessHours\BusinessHoursService;
use Carbon\Carbon;

beforeEach(function () {
    // Monday (1) open 09:00-18:00
    BusinessHour::create(['weekday' => 1, 'is_open' => true, 'opens_at' => '09:00', 'closes_at' => '18:00']);
    // Tuesday (2) open 09:00-18:00
    BusinessHour::create(['weekday' => 2, 'is_open' => true, 'opens_at' => '09:00', 'closes_at' => '18:00']);
    // Wednesday (3) open 09:00-18:00
    BusinessHour::create(['weekday' => 3, 'is_open' => true, 'opens_at' => '09:00', 'closes_at' => '18:00']);
    // Thursday (4) open 09:00-18:00
    BusinessHour::create(['weekday' => 4, 'is_open' => true, 'opens_at' => '09:00', 'closes_at' => '18:00']);
    // Friday (5) open 09:00-15:00
    BusinessHour::create(['weekday' => 5, 'is_open' => true, 'opens_at' => '09:00', 'closes_at' => '15:00']);
    // Saturday (6) closed
    BusinessHour::create(['weekday' => 6, 'is_open' => false, 'opens_at' => null, 'closes_at' => null]);
    // Sunday (7) closed
    BusinessHour::create(['weekday' => 7, 'is_open' => false, 'opens_at' => null, 'closes_at' => null]);
});

test('isOpenAt returns true during business hours', function () {
    $service = app(BusinessHoursService::class);

    // Tuesday at 10:00 should be open
    $tuesday = Carbon::create(2026, 6, 16, 10, 0, 0, 'Europe/Madrid'); // Tuesday
    expect($service->isOpenAt($tuesday))->toBeTrue();

    // Monday at 14:30 should be open
    $monday = Carbon::create(2026, 6, 15, 14, 30, 0, 'Europe/Madrid'); // Monday
    expect($service->isOpenAt($monday))->toBeTrue();
});

test('isOpenAt returns false outside business hours', function () {
    $service = app(BusinessHoursService::class);

    // Tuesday at 20:00 should be closed
    $tuesdayNight = Carbon::create(2026, 6, 16, 20, 0, 0, 'Europe/Madrid');
    expect($service->isOpenAt($tuesdayNight))->toBeFalse();

    // Tuesday at 8:00 (before opening) should be closed
    $tuesdayMorning = Carbon::create(2026, 6, 16, 8, 0, 0, 'Europe/Madrid');
    expect($service->isOpenAt($tuesdayMorning))->toBeFalse();
});

test('isOpenAt returns false on weekends', function () {
    $service = app(BusinessHoursService::class);

    // Saturday at noon should be closed
    $saturday = Carbon::create(2026, 6, 20, 12, 0, 0, 'Europe/Madrid'); // Saturday
    expect($service->isOpenAt($saturday))->toBeFalse();

    // Sunday at noon should be closed
    $sunday = Carbon::create(2026, 6, 21, 12, 0, 0, 'Europe/Madrid'); // Sunday
    expect($service->isOpenAt($sunday))->toBeFalse();
});

test('isOpenAt returns false on Friday afternoon', function () {
    $service = app(BusinessHoursService::class);

    // Friday at 16:00 should be closed (closes at 15:00)
    $fridayAfternoon = Carbon::create(2026, 6, 19, 16, 0, 0, 'Europe/Madrid'); // Friday
    expect($service->isOpenAt($fridayAfternoon))->toBeFalse();
});

test('nextBusinessOpeningAfter returns Monday when called on Friday night', function () {
    $service = app(BusinessHoursService::class);

    // Friday at 20:00
    $fridayNight = Carbon::create(2026, 6, 19, 20, 0, 0, 'Europe/Madrid');
    $next = $service->nextBusinessOpeningAfter($fridayNight);

    // Should be Monday
    expect($next->dayOfWeekIso)->toBe(1);
    expect($next->format('H:i'))->toBe('09:00');
});

test('nextBusinessOpeningAfter returns same day if before opening time', function () {
    $service = app(BusinessHoursService::class);

    // Tuesday at 7:00
    $tuesdayEarly = Carbon::create(2026, 6, 16, 7, 0, 0, 'Europe/Madrid');
    $next = $service->nextBusinessOpeningAfter($tuesdayEarly);

    // Should be Tuesday at 9:00
    expect($next->dayOfWeekIso)->toBe(2);
    expect($next->format('H:i'))->toBe('09:00');
});

test('business hours interpret UTC timestamps using Madrid daylight saving time', function () {
    $service = app(BusinessHoursService::class);

    expect($service->isOpenAt(Carbon::parse('2026-06-15 07:30:00', 'UTC')))->toBeTrue();
    expect($service->isOpenAt(Carbon::parse('2026-01-19 07:30:00', 'UTC')))->toBeFalse();
});

test('business hours use the configured timezone for opening and closing', function () {
    Setting::create(['key' => 'default_timezone', 'value' => 'Atlantic/Canary', 'type' => 'string']);

    $service = app(BusinessHoursService::class);
    $beforeOpening = Carbon::parse('2026-01-19 08:59:00', 'UTC');

    expect($service->isOpenAt($beforeOpening))->toBeFalse();
    expect($service->nextBusinessOpeningAfter($beforeOpening)->toIso8601String())
        ->toBe('2026-01-19T09:00:00+00:00');
    expect($service->isOpenAt(Carbon::parse('2026-01-19 09:00:00', 'UTC')))->toBeTrue();
});
