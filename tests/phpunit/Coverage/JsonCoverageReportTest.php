<?php
/**
 * This code is licensed under the BSD 3-Clause License.
 *
 * Copyright (c) 2017, Maks Rafalko
 * All rights reserved.
 *
 * Redistribution and use in source and binary forms, with or without
 * modification, are permitted provided that the following conditions are met:
 *
 * * Redistributions of source code must retain the above copyright notice, this
 *   list of conditions and the following disclaimer.
 *
 * * Redistributions in binary form must reproduce the above copyright notice,
 *   this list of conditions and the following disclaimer in the documentation
 *   and/or other materials provided with the distribution.
 *
 * * Neither the name of the copyright holder nor the names of its
 *   contributors may be used to endorse or promote products derived from
 *   this software without specific prior written permission.
 *
 * THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS"
 * AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE
 * IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
 * DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT HOLDER OR CONTRIBUTORS BE LIABLE
 * FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL
 * DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR
 * SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER
 * CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY,
 * OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE
 * OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
 */

namespace Infection\Tests\TestFramework\PhpSpec\Coverage;

use Infection\TestFramework\PhpSpec\Coverage\JsonCoverageReport;
use Infection\TestFramework\PhpSpec\Coverage\JsonScanner;
use Infection\TestFramework\PhpSpec\Throwable\InvalidCoverageReport;
use function iterator_to_array;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('integration')]
#[CoversClass(JsonCoverageReport::class)]
#[CoversClass(JsonScanner::class)]
#[CoversClass(InvalidCoverageReport::class)]
final class JsonCoverageReportTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures';

    public function test_it_reads_which_examples_ran_each_line_of_each_source(): void
    {
        $report = JsonCoverageReport::fromFile(self::FIXTURES . '/coverage.json');

        $this->assertSame(
            [
                'src/Calculator.php' => [
                    'lines' => [
                        9 => [
                            'spec/Calculator.spec.php::App\Calculator > adds two numbers',
                            'spec/Calculator.spec.php::App\Calculator > adds a negative & a "quoted" <number>',
                        ],
                        24 => [
                            'spec/Calculator.spec.php::App\Calculator > adds two numbers',
                        ],
                        32 => [
                            'spec/Calculator.spec.php::App\Calculator > adds two numbers',
                        ],
                    ],
                    'executable' => [9, 14, 19, 24, 26, 32],
                    'methods' => [
                        'add' => ['start' => 7, 'end' => 10],
                        'subtract' => ['start' => 12, 'end' => 20],
                        'divide' => ['start' => 22, 'end' => 30],
                        'one' => ['start' => 32, 'end' => 32],
                    ],
                ],
                'functions.php' => [
                    'lines' => [
                        5 => [
                            'spec/Calculator.spec.php::App\Calculator > adds two numbers',
                        ],
                    ],
                    'executable' => [],
                    'methods' => [],
                ],
            ],
            iterator_to_array($report->getSources()),
        );
    }

    public function test_it_reads_the_sources_wherever_they_come_after_the_version(): void
    {
        $report = JsonCoverageReport::fromFile(self::FIXTURES . '/sources-before-tests.json');

        $this->assertSame(
            [
                'src/A.php' => [
                    'lines' => [3 => ['a']],
                    'executable' => [],
                    'methods' => [],
                ],
            ],
            iterator_to_array($report->getSources()),
        );
    }

    public function test_it_reads_no_source_from_a_report_that_lists_none(): void
    {
        $report = JsonCoverageReport::fromFile(self::FIXTURES . '/no-sources-key.json');

        $this->assertSame([], iterator_to_array($report->getSources()));
    }

    public function test_it_reads_the_sources_that_come_before_the_part_it_cannot_read(): void
    {
        $report = JsonCoverageReport::fromFile(self::FIXTURES . '/truncated.json');

        [$files, $exception] = $this->readUntilItCannot($report);

        $this->assertSame(['src/A.php'], $files);
        $this->assertEquals(
            new InvalidCoverageReport('The PhpSpec coverage report "' . self::FIXTURES . '/truncated.json" is malformed.'),
            $exception,
        );
    }

    #[DataProvider('invalidReportProvider')]
    public function test_it_cannot_read_what_is_not_a_report_it_knows(
        string $path,
        string $expectedMessage,
    ): void {
        $this->expectExceptionObject(new InvalidCoverageReport($expectedMessage));

        iterator_to_array(JsonCoverageReport::fromFile($path)->getSources());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidReportProvider(): iterable
    {
        yield 'a file that does not exist' => [
            self::FIXTURES . '/unknown.json',
            'Could not read the PhpSpec coverage report "' . self::FIXTURES . '/unknown.json".',
        ];

        yield 'a file that is not JSON' => [
            self::FIXTURES . '/not-json.json',
            'The PhpSpec coverage report "' . self::FIXTURES . '/not-json.json" is malformed.',
        ];

        yield 'a JSON value that is not a report' => [
            self::FIXTURES . '/not-a-report.json',
            'The PhpSpec coverage report "' . self::FIXTURES . '/not-a-report.json" is malformed.',
        ];

        yield 'a report without a version' => [
            self::FIXTURES . '/no-version.json',
            'The PhpSpec coverage report "' . self::FIXTURES . '/no-version.json" has no version.',
        ];

        yield 'a report without a version nor sources' => [
            self::FIXTURES . '/no-version-nor-sources.json',
            'The PhpSpec coverage report "' . self::FIXTURES . '/no-version-nor-sources.json" has no version.',
        ];

        yield 'a report that says its version after its sources' => [
            self::FIXTURES . '/version-after-sources.json',
            'The PhpSpec coverage report "' . self::FIXTURES . '/version-after-sources.json" has no version.',
        ];

        yield 'a report that is never closed' => [
            self::FIXTURES . '/unclosed.json',
            'The PhpSpec coverage report "' . self::FIXTURES . '/unclosed.json" is malformed.',
        ];

        yield 'a report followed by something else' => [
            self::FIXTURES . '/trailing.json',
            'The PhpSpec coverage report "' . self::FIXTURES . '/trailing.json" is malformed.',
        ];

        yield 'a version of the report it does not know' => [
            self::FIXTURES . '/unknown-version.json',
            'The PhpSpec coverage report "' . self::FIXTURES . '/unknown-version.json" has the version 2, expected 1.',
        ];
    }

    /**
     * @return array{list<string>, InvalidCoverageReport|null} the sources read, and why no more were
     */
    private function readUntilItCannot(JsonCoverageReport $report): array
    {
        $files = [];

        try {
            foreach ($report->getSources() as $file => $source) {
                $files[] = $file;
            }
        } catch (InvalidCoverageReport $exception) {
            return [$files, $exception];
        }

        return [$files, null];
    }
}
