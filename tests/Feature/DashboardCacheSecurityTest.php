<?php

use App\Models\User;

it('marks the authenticated dashboard response as private and uncacheable', function () {
    $this->withoutVite();

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertHeaderContains('Cache-Control', 'private')
        ->assertHeaderContains('Cache-Control', 'no-store');
});
