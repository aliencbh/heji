<?php

use App\common\Services\JUnitTestReport;

it('derives the report status from executed cases and handles skipped-only runs', function (string $xml, string $status, array $summary) {
    $file = tempnam(sys_get_temp_dir(), 'heji-junit-');
    try {
        file_put_contents($file, $xml);
        expect((new JUnitTestReport)->read($file))->toBe([
            'hash' => hash('sha256', $xml),
            'status' => $status,
            'summary' => $summary,
        ]);
    } finally {
        unlink($file);
    }
})->with([
    'passing with skips' => [
        '<testsuite><testcase/><testcase><skipped/></testcase></testsuite>',
        'passed',
        ['passed' => 1, 'failed' => 0, 'errors' => 0, 'skipped' => 1],
    ],
    'all skipped' => [
        '<testsuites><testsuite><testcase><skipped/></testcase></testsuite></testsuites>',
        'skipped',
        ['passed' => 0, 'failed' => 0, 'errors' => 0, 'skipped' => 1],
    ],
]);

it('rejects malformed, empty, oversized or disallowed report files', function (string $content, string $message) {
    $file = tempnam(sys_get_temp_dir(), 'heji-junit-');
    try {
        file_put_contents($file, $content);
        expect(fn () => (new JUnitTestReport)->read($file))->toThrow(RuntimeException::class, $message);
    } finally {
        unlink($file);
    }
})->with([
    'missing cases' => ['<testsuites/>', 'The JUnit report does not contain any test cases.'],
    'malformed' => ['<testsuite>', 'The file must be a valid JUnit report without a document type.'],
    'external declaration' => ['<!DOCTYPE testsuite SYSTEM "file:///invalid.xml"><testsuite><testcase/></testsuite>', 'The file must be a valid JUnit report without a document type.'],
    'wrong format' => ['<root><testsuite><testcase/></testsuite></root>', 'The file must be a valid JUnit report without a document type.'],
    'empty' => ['', 'Provide a readable local JUnit XML file up to 5 MiB.'],
    'oversized' => [fn () => str_repeat(' ', 5 * 1024 * 1024 + 1), 'Provide a readable local JUnit XML file up to 5 MiB.'],
]);

it('requires a local readable file', function () {
    expect(fn () => (new JUnitTestReport)->read(sys_get_temp_dir()))->toThrow(RuntimeException::class);
    expect(fn () => (new JUnitTestReport)->read('https://example.test/report.xml'))->toThrow(RuntimeException::class);
});
