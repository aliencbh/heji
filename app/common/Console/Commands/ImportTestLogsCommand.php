<?php

namespace App\common\Console\Commands;

use App\common\Models\BackendTestLog;
use App\common\Services\CreateSiteAdministrator;
use App\common\Services\JUnitTestReport;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use RuntimeException;

final class ImportTestLogsCommand extends Command
{
    protected $signature = 'heji:test-logs:import
        {report : Local JUnit XML report}
        {scope : common, frontend or backend}';

    protected $description = 'Import JUnit test counts into the selected site database';

    public function handle(CreateSiteAdministrator $site, JUnitTestReport $report): int
    {
        try {
            $profile = $site->assertTarget();
        } catch (RuntimeException) {
            $this->error('Select a site profile and check its database configuration.');

            return self::FAILURE;
        }

        $scope = $this->argument('scope');
        if (! isset(BackendTestLog::scopes(Str::before($profile->value, '.'))[$scope])) {
            $this->error('The selected site does not support this scope.');

            return self::FAILURE;
        }

        try {
            $result = $report->read((string) $this->argument('report'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        try {
            $entry = BackendTestLog::query()->firstOrCreate(
                ['scope' => $scope, 'report_hash' => $result['hash']],
                ['status' => $result['status'], 'summary' => $result['summary'], 'title' => 'Pest / PHPUnit 自动测试'],
            );
        } catch (QueryException) {
            $this->error('Unable to write the test log. Check the site migrations and database.');

            return self::FAILURE;
        }

        $this->info($entry->wasRecentlyCreated ? 'Imported test log #'.$entry->id.'.' : 'This report is already recorded in the selected scope.');

        return self::SUCCESS;
    }
}
