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

namespace Infection\TestFramework\PhpSpec\Config;

use function array_map;
use function array_unique;
use function explode;
use function implode;
use Infection\AbstractTestFramework\Coverage\TestLocation;
use Infection\TestFramework\PhpSpec\Throwable\UnrecognisableConfiguration;
use function sprintf;
use Symfony\Component\Filesystem\Filesystem;
use function version_compare;

/**
 * @phpstan-import-type DecodedPhpSpecConfig from PhpSpecConfigurationBuilder
 *
 * @internal
 * @final
 */
readonly class MutationConfigBuilder
{
    /**
     * @param DecodedPhpSpecConfig $originalPhpSpecConfigDecodedContents
     */
    public function __construct(
        private string $tmpDirectory,
        private array $originalPhpSpecConfigDecodedContents,
        private MutationAutoloadTemplate $autoloadTemplate,
        private Filesystem $filesystem,
    ) {
    }

    /**
     * @param TestLocation[] $tests
     *
     * @throws UnrecognisableConfiguration
     */
    public function build(
        array $tests,
        string $mutantFilePath,
        string $mutationHash,
        string $mutationOriginalFilePath,
        string $version,
    ): RunConfig {
        $mutationAutoloadPath = $this->getMutationAutoloadPath($mutationHash);
        $mutationPhpSpecConfigPath = $this->getMutationPhpSpecConfigPath($mutationHash);
        // Note: do not inline this as it may throw! We do not want to dump files before this.
        $mutationPhpSpecConfig = $this->getMutationPhpSpecConfig(
            $version,
            $mutationAutoloadPath,
        );

        $this->filesystem->dumpFile(
            $mutationAutoloadPath,
            $this->autoloadTemplate->build(
                $mutationOriginalFilePath,
                $mutantFilePath,
            ),
        );
        $this->filesystem->dumpFile(
            $mutationPhpSpecConfigPath,
            $mutationPhpSpecConfig,
        );

        $options = [];

        if ($tests !== [] && self::readsThePathsToRunFromAFile($version)) {
            $pathsFilePath = $this->getPathsFilePath($mutationHash);

            $this->filesystem->dumpFile(
                $pathsFilePath,
                implode("\n", self::getSpecPaths($tests)) . "\n",
            );

            $options[] = '--paths-from=' . $pathsFilePath;
        }

        return new RunConfig($mutationPhpSpecConfigPath, $options);
    }

    /**
     * PhpSpec 9 names each test after the spec or feature file it is in.
     */
    private static function readsThePathsToRunFromAFile(string $version): bool
    {
        return version_compare($version, '9', '>=');
    }

    /**
     * @param TestLocation[] $tests
     *
     * @return string[]
     */
    private static function getSpecPaths(array $tests): array
    {
        return array_unique(
            array_map(
                static fn (TestLocation $test): string => explode('::', $test->getMethod())[0],
                $tests,
            ),
        );
    }

    private function getPathsFilePath(string $mutationHash): string
    {
        return sprintf(
            '%s/phpspecPaths.%s.infection.txt',
            $this->tmpDirectory,
            $mutationHash,
        );
    }

    /**
     * @return non-empty-string
     */
    private function getMutationAutoloadPath(string $mutationHash): string
    {
        return sprintf(
            '%s/interceptor.phpspec.autoload.%s.infection.php',
            $this->tmpDirectory,
            $mutationHash,
        );
    }

    /**
     * @return non-empty-string
     */
    private function getMutationPhpSpecConfigPath(string $mutationHash): string
    {
        return sprintf(
            '%s/phpspecConfiguration.%s.infection.yml',
            $this->tmpDirectory,
            $mutationHash,
        );
    }

    /**
     * @param non-empty-string $mutationAutoloadPath
     *
     * @throws UnrecognisableConfiguration
     */
    private function getMutationPhpSpecConfig(
        string $version,
        string $mutationAutoloadPath,
    ): string {
        try {
            $configuration = PhpSpecConfigurationBuilder::create(
                '/unused',
                $this->originalPhpSpecConfigDecodedContents,
            );
        } catch (UnrecognisableConfiguration $exception) {
            throw $exception->enrichWithVersion($version);
        }

        $configuration->setBootstrap($mutationAutoloadPath);
        $configuration->removeCoverageExtension();

        return $configuration->getYaml();
    }
}
