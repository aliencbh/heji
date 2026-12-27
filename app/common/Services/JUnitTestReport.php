<?php

namespace App\common\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

final class JUnitTestReport
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    /**
     * @return array{hash: string, status: string, summary: array{passed: int, failed: int, errors: int, skipped: int}}
     */
    public function read(string $file): array
    {
        $path = realpath($file);
        $xml = $path !== false && is_file($path) && is_readable($path)
            ? @file_get_contents($path, length: self::MAX_BYTES + 1)
            : false;

        if ($xml === false || $xml === '' || strlen($xml) > self::MAX_BYTES) {
            throw new RuntimeException('Provide a readable local JUnit XML file up to 5 MiB.');
        }

        $document = new DOMDocument;
        if (! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            || $document->doctype !== null
            || ! in_array($document->documentElement?->tagName, ['testsuite', 'testsuites'], true)) {
            throw new RuntimeException('The file must be a valid JUnit report without a document type.');
        }

        $xpath = new DOMXPath($document);
        $cases = $xpath->query('/testsuite/testcase | /*//testsuite/testcase');
        if ($cases === false || $cases->length === 0) {
            throw new RuntimeException('The JUnit report does not contain any test cases.');
        }

        $summary = ['passed' => 0, 'failed' => 0, 'errors' => 0, 'skipped' => 0];
        foreach ($cases as $case) {
            if (! $case instanceof DOMElement) {
                continue;
            }

            $result = match (true) {
                $xpath->evaluate('boolean(error)', $case) => 'errors',
                $xpath->evaluate('boolean(failure)', $case) => 'failed',
                $xpath->evaluate('boolean(skipped)', $case) => 'skipped',
                default => 'passed',
            };

            $summary[$result]++;
        }

        return [
            'hash' => hash('sha256', $xml),
            'status' => match (true) {
                $summary['errors'] + $summary['failed'] > 0 => 'failed',
                $summary['passed'] > 0 => 'passed',
                default => 'skipped',
            },
            'summary' => $summary,
        ];
    }
}
