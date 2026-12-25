<?php

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;

test('a team invitation cannot be cancelled through another team route', function () {
    $owner = User::factory()->create();
    $authorizedTeam = Team::factory()->create();
    $foreignTeam = Team::factory()->create();

    $authorizedTeam->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->create([
        'team_id' => $foreignTeam->id,
        'invited_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->delete(route('teams.invitations.destroy', [$authorizedTeam, $invitation]))
        ->assertNotFound();

    $this->assertDatabaseHas('team_invitations', [
        'id' => $invitation->id,
        'team_id' => $foreignTeam->id,
    ]);
});
