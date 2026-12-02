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

use Infection\TestFramework\PhpSpec\Throwable\NoCodeCoverageConfigured;
use Infection\TestFramework\PhpSpec\Throwable\UnrecognisableConfiguration;
use Symfony\Component\Filesystem\Filesystem;
use function version_compare;

/**
 * @phpstan-import-type DecodedPhpSpecConfig from PhpSpecConfigurationBuilder
 *
 * @internal
 * @final
 */
readonly class InitialConfigBuilder
{
    /**
     * @param DecodedPhpSpecConfig $originalPhpSpecConfigDecodedContents
     */
    public function __construct(
        private string $tmpDirectory,
        private string $coverageDirectoryPath,
        private array $originalPhpSpecConfigDecodedContents,
        private bool $skipCoverage,
        private CoverageAutoloadTemplate $coverageAutoloadTemplate,
        private Filesystem $filesystem,
    ) {
    }

    /**
     * @throws NoCodeCoverageConfigured
     * @throws UnrecognisableConfiguration
     */
    public function build(string $version): RunConfig
    {
        try {
            $configuration = PhpSpecConfigurationBuilder::create(
                $this->coverageDirectoryPath,
                $this->originalPhpSpecConfigDecodedContents,
            );
        } catch (UnrecognisableConfiguration $exception) {
            throw $exception->enrichWithVersion($version);
        }

        $options = [];

        if ($this->skipCoverage) {
            $configuration->removeCoverageExtension();
        } elseif (self::reportsItsCoverageInJson($version)) {
            $this->filesystem->dumpFile(
                $this->getCoverageAutoloadPath(),
                $this->coverageAutoloadTemplate->build(
                    $this->getJsonCoverageReportPath(),
                    $this->coverageDirectoryPath,
                ),
            );

            $configuration->setBootstrap($this->getCoverageAutoloadPath());
            $options[] = '--coverage-json=' . $this->getJsonCoverageReportPath();
        } else {
            $configuration->configureXmlCoverageReportIfNecessary();
        }

        $this->filesystem->dumpFile(
            $this->getInitialRunPhpSpecPath(),
            $configuration->getYaml(),
        );

        return new RunConfig(
            $this->getInitialRunPhpSpecPath(),
            $options,
        );
    }

    /**
     * PhpSpec 9 has no code coverage extension: it reports its coverage itself,
     * in JSON.
     */
    private static function reportsItsCoverageInJson(string $version): bool
    {
        return version_compare($version, '9', '>=');
    }

    private function getInitialRunPhpSpecPath(): string
    {
        return $this->tmpDirectory . '/phpspecConfiguration.initial.infection.yml';
    }

    /**
     * @return non-empty-string
     */
    private function getCoverageAutoloadPath(): string
    {
        return $this->tmpDirectory . '/coverage.phpspec.autoload.initial.infection.php';
    }

    private function getJsonCoverageReportPath(): string
    {
        return $this->tmpDirectory . '/phpspec-coverage.json';
    }
}
