<?php

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;

test('a team owner cannot update a member through another team route', function () {
    $owner = User::factory()->create();
    $foreignOwner = User::factory()->create();
    $member = User::factory()->create();
    $authorizedTeam = Team::factory()->create();
    $foreignTeam = Team::factory()->create();

    $authorizedTeam->members()->attach($owner, ['role' => TeamRole::Owner->value]);
    $foreignTeam->members()->attach($foreignOwner, ['role' => TeamRole::Owner->value]);
    $foreignTeam->members()->attach($member, ['role' => TeamRole::Member->value]);

    $this->actingAs($owner)
        ->patch(route('teams.members.update', [$authorizedTeam, $member]), [
            'role' => TeamRole::Admin->value,
        ])
        ->assertNotFound();

    expect($foreignTeam->members()->whereKey($member->id)->first()->pivot->role)
        ->toBe(TeamRole::Member);
});
