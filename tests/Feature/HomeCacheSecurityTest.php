<?php

use App\Models\User;

it('marks the home response as private and uncacheable for authenticated users', function () {
    $this->withoutVite();

    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertOk()
        ->assertHeaderContains('Cache-Control', 'private')
        ->assertHeaderContains('Cache-Control', 'no-store');
});
