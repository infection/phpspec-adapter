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

use function array_keys;
use Infection\AbstractTestFramework\Coverage\TestLocation;
use Infection\TestFramework\PhpSpec\Config\MutationAutoloadTemplate;
use Infection\TestFramework\PhpSpec\Config\MutationConfigBuilder;
use Infection\TestFramework\PhpSpec\Config\RunConfig;
use Infection\TestFramework\PhpSpec\Throwable\UnrecognisableConfiguration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function preg_replace;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

#[CoversClass(MutationConfigBuilder::class)]
final class MutationConfigBuilderTest extends TestCase
{
    private const string MUTATION_HASH = 'a1b2c3';

    private const string ORIGINAL_FILE_PATH = '/original/file/path';

    private const string MUTATED_FILE_PATH = '/mutated/file/path';

    public function test_it_builds_path_to_mutation_config_file(): void
    {
        $projectDir = '/project/dir';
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

        $expectedMutationConfig = <<<'YAML'
            bootstrap: /path/to/tmp/interceptor.phpspec.autoload.a1b2c3.infection.php
            suites:
                default: { namespace: Infection\PhpSpecAdapter\E2ETests\PhpSpec, psr4_prefix: Infection\PhpSpecAdapter\E2ETests\PhpSpec }
            extensions: {}

            YAML;

        $expectedInterceptorPath = '/path/to/tmp/interceptor.phpspec.autoload.a1b2c3.infection.php';
        $expectedMutationConfigPath = '/path/to/tmp/phpspecConfiguration.a1b2c3.infection.yml';

        $dumpedFiles = [];

        $fileSystemMock = $this->createMock(Filesystem::class);
        $fileSystemMock
            ->expects($this->exactly(2))
            ->method('dumpFile')
            ->with(
                $this->logicalOr(
                    $this->equalTo($expectedInterceptorPath),
                    $this->equalTo($expectedMutationConfigPath),
                ),
                $this->callback(
                    static function (string $contents) use (&$dumpedFiles) {
                        $dumpedFiles[] = $contents;

                        return true;
                    },
                ),
            );

        $builder = new MutationConfigBuilder(
            '/path/to/tmp',
            $originalPhpSpecConfigDecodedContents,
            MutationAutoloadTemplate::create(
                $projectDir,
                $originalPhpSpecConfigDecodedContents,
            ),
            $fileSystemMock,
        );

        $actual = $builder->build(
            [],
            self::MUTATED_FILE_PATH,
            self::MUTATION_HASH,
            self::ORIGINAL_FILE_PATH,
            '2.0',
        );
        // This is because we first dump the interceptor.
        $actualMutationConfig = preg_replace(
            '/\{(\s+)\}/',
            '{}',
            $dumpedFiles[1],
        );

        $this->assertEquals(new RunConfig($expectedMutationConfigPath), $actual);
        $this->assertSame($expectedMutationConfig, $actualMutationConfig);
    }

    public function test_it_provides_a_friendly_error_if_the_configuration_is_invalid(): void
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
            ->method('dumpFile')
            ->withAnyParameters();

        $builder = new MutationConfigBuilder(
            '/path/to/tmp',
            $originalPhpSpecConfigDecodedContents,
            MutationAutoloadTemplate::create(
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

        $builder->build(
            [],
            self::MUTATED_FILE_PATH,
            self::MUTATION_HASH,
            self::ORIGINAL_FILE_PATH,
            '2.0',
        );
    }

    public function test_it_has_phpspec_9_run_only_the_specs_that_cover_the_mutation(): void
    {
        $dumpedFiles = [];

        $actual = $this->createBuilderFor($dumpedFiles)->build(
            [
                TestLocation::forTestMethod('spec/App/Calculator.spec.php::Calculator > adds two numbers'),
                TestLocation::forTestMethod('features/cart.feature::Cart > adds (1, 2)'),
                TestLocation::forTestMethod('spec/App/Calculator.spec.php::Calculator > subtracts'),
            ],
            self::MUTATED_FILE_PATH,
            self::MUTATION_HASH,
            self::ORIGINAL_FILE_PATH,
            '9.0.0-rc.10',
        );

        $this->assertEquals(
            new RunConfig(
                '/path/to/tmp/phpspecConfiguration.a1b2c3.infection.yml',
                ['--paths-from=/path/to/tmp/phpspecPaths.a1b2c3.infection.txt'],
            ),
            $actual,
        );
        $this->assertSame(
            [
                '/path/to/tmp/interceptor.phpspec.autoload.a1b2c3.infection.php',
                '/path/to/tmp/phpspecConfiguration.a1b2c3.infection.yml',
                '/path/to/tmp/phpspecPaths.a1b2c3.infection.txt',
            ],
            array_keys($dumpedFiles),
        );
        $this->assertSame(
            <<<'TXT'
                spec/App/Calculator.spec.php
                features/cart.feature

                TXT,
            $dumpedFiles['/path/to/tmp/phpspecPaths.a1b2c3.infection.txt'],
        );
    }

    /**
     * @param list<TestLocation> $tests
     */
    #[DataProvider('wholeSuiteProvider')]
    public function test_it_has_phpspec_run_every_spec_when_it_cannot_tell_which_cover_the_mutation(
        array $tests,
        string $version,
    ): void {
        $dumpedFiles = [];

        $actual = $this->createBuilderFor($dumpedFiles)->build(
            $tests,
            self::MUTATED_FILE_PATH,
            self::MUTATION_HASH,
            self::ORIGINAL_FILE_PATH,
            $version,
        );

        $this->assertEquals(
            new RunConfig('/path/to/tmp/phpspecConfiguration.a1b2c3.infection.yml'),
            $actual,
        );
        $this->assertSame(
            [
                '/path/to/tmp/interceptor.phpspec.autoload.a1b2c3.infection.php',
                '/path/to/tmp/phpspecConfiguration.a1b2c3.infection.yml',
            ],
            array_keys($dumpedFiles),
        );
    }

    /**
     * @return iterable<string, array{list<TestLocation>, string}>
     */
    public static function wholeSuiteProvider(): iterable
    {
        yield 'PhpSpec 9 without a test that covers the mutation' => [
            [],
            '9.0.0',
        ];

        yield 'PhpSpec 8, which cannot read the specs to run from a file' => [
            [TestLocation::forTestMethod('spec\\App\\CalculatorSpec::it_adds')],
            '8.4.0',
        ];
    }

    /**
     * @param array<string, string> $dumpedFiles
     */
    private function createBuilderFor(array &$dumpedFiles): MutationConfigBuilder
    {
        $phpSpecConfig = ['spec_path' => 'spec'];

        $fileSystemMock = $this->createMock(Filesystem::class);
        $fileSystemMock
            ->method('dumpFile')
            ->willReturnCallback(
                static function (string $path, string $contents) use (&$dumpedFiles): void {
                    $dumpedFiles[$path] = $contents;
                },
            );

        return new MutationConfigBuilder(
            '/path/to/tmp',
            $phpSpecConfig,
            MutationAutoloadTemplate::create('/project/dir', $phpSpecConfig),
            $fileSystemMock,
        );
    }
}
