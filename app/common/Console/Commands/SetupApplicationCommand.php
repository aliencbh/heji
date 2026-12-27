<?php

namespace App\common\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository;

final class SetupApplicationCommand extends Command
{
    protected $signature = 'heji:setup';

    protected $description = 'Initialize the application key and deploy the database for Composer setup';

    public function handle(Repository $configuration): int
    {
        if ($configuration->get('heji.profile') === null) {
            $key = $configuration->get('app.key');
            if (blank($key) && ($this->call('key:generate') !== self::SUCCESS || blank($configuration->get('app.key')))) {
                $this->error('The application key could not be initialized.');

                return self::FAILURE;
            }

            return $this->call('migrate', ['--force' => true]);
        }

        $administrator = getenv('HEJI_DATABASE_DEPLOY_ADMINISTRATOR', true);

        return $this->call('heji:database:deploy', [
            '--administrator' => $administrator === false ? 'postgres' : $administrator,
            '--no-interaction' => ! $this->input->isInteractive()
                || getenv('HEJI_DATABASE_DEPLOY_PASSWORD', true) !== false
                || getenv('COMPOSER_NO_INTERACTION', true) === '1',
        ]);
    }
}
