<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

test('campaigns and their templates are absent from the application', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();

    $this->actingAs($admin)->get('/campaigns')->assertNotFound();
    $this->get('/campaigns/templates')->assertNotFound();

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Campañas')
        ->assertDontSee('/campaigns/templates');
});

test('campaign and template tables are absent from a fresh database', function () {
    expect(Schema::hasTable('campaign_recipients'))->toBeFalse();
    expect(Schema::hasTable('campaigns'))->toBeFalse();
    expect(Schema::hasTable('whatsapp_templates'))->toBeFalse();
});
