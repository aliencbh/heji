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
        'current_team_id',
    ] as $column) {
        expect(Schema::hasColumn('users', $column))->toBeTrue();
    }

    expect(collect(Schema::getForeignKeys('users'))->contains(
        fn (array $foreignKey): bool => $foreignKey['columns'] === ['current_team_id'],
    ))->toBeTrue();
});
