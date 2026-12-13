<?php

test('registration screen is not accessible', function () {
    $response = $this->get('/register');

    $response->assertNotFound();
});

test('new users cannot register via public route', function () {
    $response = $this->post('/register', [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertNotFound();
    $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    $this->assertGuest();
});
