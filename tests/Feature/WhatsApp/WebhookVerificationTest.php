<?php

beforeEach(function () {
    config()->set('services.whatsapp.verify_token', 'test-verify-token');
});

test('webhook verification returns challenge on valid token', function () {
    $query = http_build_query([
        'hub.mode' => 'subscribe',
        'hub.verify_token' => config('services.whatsapp.verify_token'),
        'hub.challenge' => '123456789',
    ]);

    $response = $this->get('/webhooks/whatsapp?'.$query);

    $response->assertStatus(200);
    $response->assertSee('123456789');
    expect($response->headers->get('Content-Type'))->toContain('text/plain');
});

test('webhook verification returns 403 on invalid token', function () {
    $query = http_build_query([
        'hub_mode' => 'subscribe',
        'hub_verify_token' => 'wrong_token',
        'hub_challenge' => '123456789',
    ]);

    $response = $this->get('/webhooks/whatsapp?'.$query);

    $response->assertForbidden();
});

test('webhook verification returns 403 on wrong mode', function () {
    $query = http_build_query([
        'hub_mode' => 'wrong_mode',
        'hub_verify_token' => config('services.whatsapp.verify_token'),
        'hub_challenge' => '123456789',
    ]);

    $response = $this->get('/webhooks/whatsapp?'.$query);

    $response->assertForbidden();
});

test('webhook verification returns 403 on missing parameters', function () {
    $response = $this->get('/webhooks/whatsapp');

    $response->assertForbidden();
});

test('webhook route is exempt from CSRF protection', function () {
    $response = $this->postJson('/webhooks/whatsapp', ['test' => 'data']);

    expect($response->status())->not->toBe(419);
});

test('webhook verification requires a configured verification token', function () {
    config()->set('services.whatsapp.verify_token', null);

    $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_challenge=123456789')
        ->assertForbidden();
});
