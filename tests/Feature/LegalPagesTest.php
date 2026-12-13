<?php

test('legal pages are publicly accessible for meta review', function (string $routeName, string $expectedText) {
    $this->withoutVite();

    $this->get(route($routeName))
        ->assertOk()
        ->assertSee($expectedText);
})->with([
    ['legal.privacy-policy', 'Privacy Policy'],
    ['legal.data-deletion', 'Data Deletion Instructions'],
    ['legal.terms', 'Terms of Service'],
]);
