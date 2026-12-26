<?php

use App\common\Services\ClearSiteAccounts;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('requires an explicit force flag for noninteractive account cleanup', function () {
    $this->artisan('heji:accounts:clear', ['--no-interaction' => true])
        ->expectsOutput('Interactive confirmation or --force is required.')
        ->assertFailed();
});

it('clears all account data and returns the removed account count', function () {
    $users = User::factory(2)->create();
    $team = Team::factory()->create();

    $team->members()->attach($users->first(), ['role' => 'owner']);
    TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'invited_by' => $users->first()->id,
    ]);

    DB::table('passkeys')->insert([
        'user_id' => $users->first()->id,
        'name' => 'Fixture passkey',
        'credential_id' => 'fixture-credential',
        'credential' => json_encode([]),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('password_reset_tokens')->insert([
        'email' => $users->first()->email,
        'token' => 'fixture-token',
        'created_at' => now(),
    ]);
    DB::table('sessions')->insert([
        'id' => 'fixture-session',
        'user_id' => $users->first()->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'fixture',
        'payload' => 'fixture',
        'last_activity' => now()->timestamp,
    ]);

    expect(app(ClearSiteAccounts::class)->clear())->toBe(2)
        ->and(User::query()->count())->toBe(0)
        ->and(DB::table('teams')->count())->toBe(0)
        ->and(DB::table('team_members')->count())->toBe(0)
        ->and(DB::table('team_invitations')->count())->toBe(0)
        ->and(DB::table('passkeys')->count())->toBe(0)
        ->and(DB::table('sessions')->count())->toBe(0)
        ->and(DB::table('password_reset_tokens')->count())->toBe(0);
});
