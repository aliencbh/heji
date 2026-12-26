<?php

use Tests\TestCase;

pest()->extend(TestCase::class);

it('renders a supported appearance preference on the shared document', function (?string $cookie, string $expected) {
    $this->withoutVite();

    if ($cookie !== null) {
        $this->withUnencryptedCookie('appearance', $cookie);
    }

    $response = $this->get(route('home'))
        ->assertOk()
        ->assertSee('data-appearance="'.$expected.'"', false)
        ->assertSee('const appearance = document.documentElement.dataset.appearance;', false);

    expect(str_contains($response->getContent(), 'class="dark"'))->toBe($expected === 'dark');
})->with([
    'light theme' => ['light', 'light'],
    'dark theme' => ['dark', 'dark'],
    'system theme' => ['system', 'system'],
    'missing cookie' => [null, 'system'],
    'empty cookie' => ['', 'system'],
    'unsupported theme' => ['legacy-theme', 'system'],
    'different casing' => ['Dark', 'system'],
]);
