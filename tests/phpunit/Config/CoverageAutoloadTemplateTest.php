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

namespace Infection\Tests\TestFramework\PhpSpec\Config;

use Infection\TestFramework\PhpSpec\Config\BootstrapPreamble;
use Infection\TestFramework\PhpSpec\Config\CoverageAutoloadTemplate;
use Infection\TestFramework\PhpSpec\Coverage\JsonCoverageReport;
use Infection\TestFramework\PhpSpec\Coverage\JsonScanner;
use Infection\TestFramework\PhpSpec\Coverage\XmlCoverageReportWriter;
use Infection\TestFramework\PhpSpec\Throwable\InvalidCoverageReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(CoverageAutoloadTemplate::class)]
#[CoversClass(BootstrapPreamble::class)]
final class CoverageAutoloadTemplateTest extends TestCase
{
    /**
     * @param array<string, mixed> $phpSpecConfig
     */
    #[DataProvider('autoloadTemplateProvider')]
    public function test_it_generates_an_autoload_file_that_converts_the_coverage_report_once_phpspec_is_done(
        array $phpSpecConfig,
        string $expectedBootstrap,
    ): void {
        $template = CoverageAutoloadTemplate::create(
            '/project/dir',
            $phpSpecConfig,
        );

        $actual = $template->build(
            '/path/to/tmp/phpspec-coverage.json',
            '/path/to/tmp/coverage-xml',
        );

        $invalidCoverageReportPath = (new ReflectionClass(InvalidCoverageReport::class))->getFileName();
        $jsonScannerPath = (new ReflectionClass(JsonScanner::class))->getFileName();
        $jsonCoverageReportPath = (new ReflectionClass(JsonCoverageReport::class))->getFileName();
        $xmlCoverageReportWriterPath = (new ReflectionClass(XmlCoverageReportWriter::class))->getFileName();

        $this->assertSame(
            <<<PHP
                <?php

                {$expectedBootstrap}

                require_once '{$invalidCoverageReportPath}';
                require_once '{$jsonScannerPath}';
                require_once '{$jsonCoverageReportPath}';
                require_once '{$xmlCoverageReportWriterPath}';

                register_shutdown_function(static function (): void {
                    if (!is_file('/path/to/tmp/phpspec-coverage.json')) {
                        return;
                    }

                    (new \Infection\TestFramework\PhpSpec\Coverage\XmlCoverageReportWriter())->write(
                        \Infection\TestFramework\PhpSpec\Coverage\JsonCoverageReport::fromFile('/path/to/tmp/phpspec-coverage.json'),
                        '/project/dir',
                        '/path/to/tmp/coverage-xml',
                    );
                });

                PHP,
            $actual,
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function autoloadTemplateProvider(): iterable
    {
        yield 'with bootstrap file' => [
            ['bootstrap' => 'bootstrap.php'],
            "require_once '/project/dir/bootstrap.php';",
        ];

        yield 'without bootstrap file' => [
            ['spec_path' => 'spec'],
            '',
        ];
    }
}
