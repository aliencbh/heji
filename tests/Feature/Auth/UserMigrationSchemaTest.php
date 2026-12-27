<?php

use Illuminate\Support\Facades\Schema;

test('the initial users migration contains all user security fields', function () {
    foreach ([
        'username',
        'email',
        'phone',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
    ] as $column) {
        expect(Schema::hasColumn('users', $column))->toBeTrue();
    }

    expect(Schema::hasColumn('users', 'name'))->toBeFalse();
    expect(Schema::hasColumn('users', 'current_team_id'))->toBeFalse();
});
