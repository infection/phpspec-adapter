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

use Infection\TestFramework\PhpSpec\Config\CoverageAutoloadTemplate;
use Infection\TestFramework\PhpSpec\Config\InitialConfigBuilder;
use Infection\TestFramework\PhpSpec\Config\RunConfig;
use Infection\TestFramework\PhpSpec\Throwable\NoCodeCoverageConfigured;
use Infection\TestFramework\PhpSpec\Throwable\UnrecognisableConfiguration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

#[Group('integration')]
#[CoversClass(InitialConfigBuilder::class)]
final class InitialConfigBuilderTest extends TestCase
{
    public function test_it_builds_path_to_initial_config_file(): void
    {
        $originalPhpSpecConfigDecodedContents = Yaml::parse(
            <<<'YAML'
                suites:
                    default:
                        namespace: Infection\PhpSpecAdapter\E2ETests\PhpSpec
                        psr4_prefix: Infection\PhpSpecAdapter\E2ETests\PhpSpec

                extensions:
                    FriendsOfPhpSpec\PhpSpec\CodeCoverage\CodeCoverageExtension:
                        format:
                            - xml
                        output:
                            xml: var/phpspec-coverage

                YAML,
        );
        $tmpDirectory = '/path/to/tmp';
        $coverageDirectoryPath = '/path/to/tmp/phpspec-coverage-xml';

        $expectedInitialConfigFilePath = '/path/to/tmp/phpspecConfiguration.initial.infection.yml';

        $expectedMutationConfig = <<<'YAML'
            suites:
                default: { namespace: Infection\PhpSpecAdapter\E2ETests\PhpSpec, psr4_prefix: Infection\PhpSpecAdapter\E2ETests\PhpSpec }
            extensions:
                FriendsOfPhpSpec\PhpSpec\CodeCoverage\CodeCoverageExtension: { format: [xml], output: { xml: /path/to/tmp/phpspec-coverage-xml } }

            YAML;

        $fileSystemMock = $this->createMock(Filesystem::class);
        $fileSystemMock
            ->expects($this->once())
            ->method('dumpFile')
            ->with($expectedInitialConfigFilePath, $expectedMutationConfig);

        $builder = new InitialConfigBuilder(
            $tmpDirectory,
            $coverageDirectoryPath,
            $originalPhpSpecConfigDecodedContents,
            false,
            CoverageAutoloadTemplate::create(
                '/path/to/project',
                $originalPhpSpecConfigDecodedContents,
            ),
            $fileSystemMock,
        );

        $actual = $builder->build('2.0');

        $this->assertEquals(new RunConfig($expectedInitialConfigFilePath), $actual);
    }

    public function test_it_provides_a_friendly_error_if_the_configuration_is_invalud(): void
    {
        $originalPhpSpecConfigDecodedContents = Yaml::parse(
            <<<'YAML'
                suites: ~
                extensions:
                    - Acme\Extension\FirstExampleExtension
                    - Acme\Extension\CodeCoverageExtension
                    - Acme\Extension\SecondExampleExtension

                YAML,
        );

        $fileSystemMock = $this->createMock(Filesystem::class);
        $fileSystemMock
            ->expects($this->never())
            ->method('dumpFile');

        $builder = new InitialConfigBuilder(
            '/path/to/tmp',
            '/path/to/tmp/phpspec-coverage-xml',
            $originalPhpSpecConfigDecodedContents,
            false,
            CoverageAutoloadTemplate::create(
                '/path/to/project',
                $originalPhpSpecConfigDecodedContents,
            ),
            $fileSystemMock,
        );

        $this->expectExceptionObject(
            new UnrecognisableConfiguration(
                'Could not recognise the current configuration format for the version "2.0": The "extensions" configuration key must be null or an associative array.',
            ),
        );

        $builder->build('2.0');
    }

    public function test_it_removes_the_code_coverage_extension_when_no_coverage_is_wanted(): void
    {
        $originalPhpSpecConfigDecodedContents = Yaml::parse(
            <<<'YAML'
                extensions:
                    FriendsOfPhpSpec\PhpSpec\CodeCoverage\CodeCoverageExtension:
                        format:
                            - html
                    Acme\Extension\AnotherExtension: ~

                YAML,
        );

        $fileSystemMock = $this->createMock(Filesystem::class);
        $fileSystemMock
            ->expects($this->once())
            ->method('dumpFile')
            ->with(
                '/path/to/tmp/phpspecConfiguration.initial.infection.yml',
                <<<'YAML'
                    extensions:
                        Acme\Extension\AnotherExtension: null

                    YAML,
            );

        $builder = new InitialConfigBuilder(
            '/path/to/tmp',
            '/path/to/tmp/coverage-xml',
            $originalPhpSpecConfigDecodedContents,
            true,
            CoverageAutoloadTemplate::create(
                '/path/to/project',
                $originalPhpSpecConfigDecodedContents,
            ),
            $fileSystemMock,
        );

        $this->assertEquals(
            new RunConfig('/path/to/tmp/phpspecConfiguration.initial.infection.yml'),
            $builder->build('8.4.0'),
        );
    }

    public function test_it_requires_a_code_coverage_extension_before_phpspec_9(): void
    {
        $originalPhpSpecConfigDecodedContents = Yaml::parse(
            <<<'YAML'
                suites:
                    default:
                        namespace: Infection\PhpSpecAdapter\E2ETests\PhpSpec

                YAML,
        );

        $fileSystemMock = $this->createMock(Filesystem::class);
        $fileSystemMock
            ->expects($this->never())
            ->method('dumpFile');

        $builder = new InitialConfigBuilder(
            '/path/to/tmp',
            '/path/to/tmp/coverage-xml',
            $originalPhpSpecConfigDecodedContents,
            false,
            CoverageAutoloadTemplate::create(
                '/path/to/project',
                $originalPhpSpecConfigDecodedContents,
            ),
            $fileSystemMock,
        );

        $this->expectExceptionObject(
            new NoCodeCoverageConfigured(
                'No code coverage PhpSpec extension configured. Infection requires one.',
            ),
        );

        $builder->build('8.4.0');
    }

    #[DataProvider('phpSpecWithJsonCoverageProvider')]
    public function test_it_has_phpspec_report_its_coverage_in_json_and_converts_it_from_phpspec_9(string $version): void
    {
        $originalPhpSpecConfigDecodedContents = Yaml::parse(
            <<<'YAML'
                spec_path: spec
                bootstrap: spec/bootstrap.php
                extensions:
                    listeners:
                        - Acme\SlowTestReporter

                YAML,
        );
        $coverageAutoloadTemplate = CoverageAutoloadTemplate::create(
            '/path/to/project',
            $originalPhpSpecConfigDecodedContents,
        );

        $dumpedFiles = [];

        $fileSystemMock = $this->createMock(Filesystem::class);
        $fileSystemMock
            ->expects($this->exactly(2))
            ->method('dumpFile')
            ->willReturnCallback(
                static function (string $path, string $contents) use (&$dumpedFiles): void {
                    $dumpedFiles[$path] = $contents;
                },
            );

        $builder = new InitialConfigBuilder(
            '/path/to/tmp',
            '/path/to/tmp/coverage-xml',
            $originalPhpSpecConfigDecodedContents,
            false,
            $coverageAutoloadTemplate,
            $fileSystemMock,
        );

        $actual = $builder->build($version);

        $this->assertEquals(
            new RunConfig(
                '/path/to/tmp/phpspecConfiguration.initial.infection.yml',
                ['--coverage-json=/path/to/tmp/phpspec-coverage.json'],
            ),
            $actual,
        );
        $this->assertSame(
            [
                '/path/to/tmp/coverage.phpspec.autoload.initial.infection.php' => $coverageAutoloadTemplate->build(
                    '/path/to/tmp/phpspec-coverage.json',
                    '/path/to/tmp/coverage-xml',
                ),
                '/path/to/tmp/phpspecConfiguration.initial.infection.yml' => <<<'YAML'
                    bootstrap: /path/to/tmp/coverage.phpspec.autoload.initial.infection.php
                    spec_path: spec
                    extensions:
                        listeners: [Acme\SlowTestReporter]

                    YAML,
            ],
            $dumpedFiles,
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function phpSpecWithJsonCoverageProvider(): iterable
    {
        yield 'the first major with it' => ['9.0.0'];

        yield 'a release candidate of it' => ['9.0.0-rc.10'];

        yield 'a later major' => ['10.1.0'];
    }

    public function test_it_leaves_the_configuration_of_phpspec_9_as_it_is_when_no_coverage_is_wanted(): void
    {
        $originalPhpSpecConfigDecodedContents = Yaml::parse(
            <<<'YAML'
                spec_path: spec
                bootstrap: spec/bootstrap.php

                YAML,
        );

        $fileSystemMock = $this->createMock(Filesystem::class);
        $fileSystemMock
            ->expects($this->once())
            ->method('dumpFile')
            ->with(
                '/path/to/tmp/phpspecConfiguration.initial.infection.yml',
                <<<'YAML'
                    spec_path: spec
                    bootstrap: spec/bootstrap.php

                    YAML,
            );

        $builder = new InitialConfigBuilder(
            '/path/to/tmp',
            '/path/to/tmp/coverage-xml',
            $originalPhpSpecConfigDecodedContents,
            true,
            CoverageAutoloadTemplate::create(
                '/path/to/project',
                $originalPhpSpecConfigDecodedContents,
            ),
            $fileSystemMock,
        );

        $this->assertEquals(
            new RunConfig('/path/to/tmp/phpspecConfiguration.initial.infection.yml'),
            $builder->build('9.0.0'),
        );
    }
}
