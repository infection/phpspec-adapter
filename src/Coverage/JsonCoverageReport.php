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

namespace Infection\TestFramework\PhpSpec\Coverage;

use function fopen;
use Infection\TestFramework\PhpSpec\Throwable\InvalidCoverageReport;
use function is_file;
use function json_decode;
use const JSON_THROW_ON_ERROR;
use JsonException;

/**
 * The report PhpSpec 9 writes with `--coverage-json`: for each source file,
 * the examples that ran each of its lines.
 *
 * The report of a large project is large: its sources are read one at a time,
 * and never held together.
 *
 * @phpstan-type SourceCoverage = array{lines: array<int, list<string>>, executable: list<int>, methods: array<string, array{start: int, end: int}>}
 *
 * @internal
 */
final readonly class JsonCoverageReport
{
    private const int VERSION = 1;

    private function __construct(
        private string $path,
    ) {
    }

    /**
     * @throws InvalidCoverageReport
     */
    public static function fromFile(string $path): self
    {
        if (!is_file($path)) {
            throw InvalidCoverageReport::unreadable($path);
        }

        return new self($path);
    }

    /**
     * The coverage of each source file, by its path from the project root.
     * The report says its version before its sources.
     *
     * @throws InvalidCoverageReport
     *
     * @return iterable<string, SourceCoverage>
     */
    public function getSources(): iterable
    {
        $stream = fopen($this->path, 'r');

        if ($stream === false) {
            throw InvalidCoverageReport::unreadable($this->path);
        }

        try {
            yield from $this->scan(new JsonScanner($stream));
        } catch (JsonException) {
            throw InvalidCoverageReport::malformed($this->path);
        }
    }

    /**
     * @throws InvalidCoverageReport
     * @throws JsonException
     *
     * @return iterable<string, SourceCoverage>
     */
    private function scan(JsonScanner $scanner): iterable
    {
        $versioned = false;

        $scanner->consume('{');

        do {
            $key = $scanner->readString();
            $scanner->consume(':');

            if ($key === 'version') {
                $this->assertIsKnownVersion($scanner->readValue());
                $versioned = true;
            } elseif ($key === 'sources' && $versioned) {
                yield from self::scanSources($scanner);
            } elseif ($key === 'sources') {
                throw InvalidCoverageReport::withoutVersion($this->path);
            } else {
                $scanner->skipValue();
            }
        } while ($scanner->consumeIf(','));

        $scanner->consume('}');
        $scanner->consumeEnd();

        if (!$versioned) {
            throw InvalidCoverageReport::withoutVersion($this->path);
        }
    }

    /**
     * @throws JsonException
     *
     * @return iterable<string, SourceCoverage>
     */
    private static function scanSources(JsonScanner $scanner): iterable
    {
        $scanner->consume('{');

        if ($scanner->consumeIf('}')) {
            return;
        }

        do {
            $file = $scanner->readString();
            $scanner->consume(':');
            $source = json_decode($scanner->readValue(), true, flags: JSON_THROW_ON_ERROR);

            yield $file => [
                'lines' => $source['lines'] ?? [],
                'executable' => $source['executable'] ?? [],
                'methods' => $source['methods'] ?? [],
            ];
        } while ($scanner->consumeIf(','));

        $scanner->consume('}');
    }

    /**
     * @throws InvalidCoverageReport
     * @throws JsonException
     */
    private function assertIsKnownVersion(string $json): void
    {
        $version = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        if ($version !== self::VERSION) {
            throw InvalidCoverageReport::unknownVersion($this->path, $version, self::VERSION);
        }
    }
}
