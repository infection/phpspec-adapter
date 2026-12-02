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

use function array_filter;
use function array_keys;
use function array_merge;
use function array_unique;
use function basename;
use function count;
use function dirname;
use DOMDocument;
use DOMElement;
use function file_put_contents;
use function is_dir;
use function mkdir;
use RuntimeException;
use function sprintf;

/**
 * Writes what a PhpSpec coverage report holds as the PHPUnit XML coverage
 * report Infection reads: an index of the source files, and for each of them
 * the tests that ran each line.
 *
 * @phpstan-import-type SourceCoverage from JsonCoverageReport
 *
 * @internal
 */
final readonly class XmlCoverageReportWriter
{
    private const string XMLNS = 'https://schema.phpunit.de/coverage/1.0';

    /**
     * @throws RuntimeException
     */
    public function write(
        JsonCoverageReport $report,
        string $projectDirectory,
        string $coverageDirectory,
    ): void {
        [$index, $root] = self::createDocument();
        $project = self::append($index, $root, 'project', ['source' => $projectDirectory]);
        $directory = self::append($index, $project, 'directory', ['name' => '/']);
        $totals = self::append($index, $directory, 'totals');

        $executable = 0;
        $executed = 0;

        foreach ($report->getSources() as $path => $source) {
            $executableLines = self::getExecutableLines($source);
            $executedLines = array_keys($source['lines']);

            $executable += count($executableLines);
            $executed += count($executedLines);

            $file = self::append(
                $index,
                $directory,
                'file',
                [
                    'name' => basename($path),
                    'href' => $path . '.xml',
                ],
            );
            self::appendLinesTotal(
                $index,
                self::append($index, $file, 'totals'),
                count($executableLines),
                count($executedLines),
            );

            self::dump(
                $coverageDirectory . '/' . $path . '.xml',
                self::createSourceDocument($path, $source, $executableLines, $executedLines),
            );
        }

        self::appendLinesTotal($index, $totals, $executable, $executed);

        self::dump($coverageDirectory . '/index.xml', $index);
    }

    /**
     * @param SourceCoverage $source
     * @param int[] $executableLines
     * @param int[] $executedLines
     */
    private static function createSourceDocument(
        string $path,
        array $source,
        array $executableLines,
        array $executedLines,
    ): DOMDocument {
        [$document, $root] = self::createDocument();
        $file = self::append(
            $document,
            $root,
            'file',
            [
                'name' => basename($path),
                'path' => '/' . self::getDirectory($path),
            ],
        );

        self::appendLinesTotal(
            $document,
            self::append($document, $file, 'totals'),
            count($executableLines),
            count($executedLines),
        );

        if ($source['methods'] !== []) {
            $class = self::append($document, $file, 'class');

            foreach ($source['methods'] as $name => $method) {
                self::append(
                    $document,
                    $class,
                    'method',
                    [
                        'name' => $name,
                        'start' => sprintf('%d', $method['start']),
                        'end' => sprintf('%d', $method['end']),
                        'coverage' => self::getPercentage(
                            self::countLinesWithin($executableLines, $method['start'], $method['end']),
                            self::countLinesWithin($executedLines, $method['start'], $method['end']),
                        ),
                    ],
                );
            }
        }

        $coverage = self::append($document, $file, 'coverage');

        foreach ($source['lines'] as $number => $tests) {
            $line = self::append($document, $coverage, 'line', ['nr' => sprintf('%d', $number)]);

            foreach ($tests as $test) {
                self::append($document, $line, 'covered', ['by' => $test]);
            }
        }

        return $document;
    }

    /**
     * The lines of a source there are to run: the ones the report lists, and
     * the ones that ran, which is all it knows of when it lists none.
     *
     * @param SourceCoverage $source
     *
     * @return int[]
     */
    private static function getExecutableLines(array $source): array
    {
        return array_unique(
            array_merge(
                $source['executable'],
                array_keys($source['lines']),
            ),
        );
    }

    /**
     * @param int[] $lines
     */
    private static function countLinesWithin(array $lines, int $start, int $end): int
    {
        return count(
            array_filter(
                $lines,
                static fn (int $line): bool => $line >= $start && $line <= $end,
            ),
        );
    }

    private static function getDirectory(string $path): string
    {
        $directory = dirname($path);

        return $directory === '.' ? '' : $directory;
    }

    /**
     * @return array{DOMDocument, DOMElement} the document and its root element
     */
    private static function createDocument(): array
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;

        $root = $document->createElementNS(self::XMLNS, 'phpunit');
        $document->appendChild($root);

        return [$document, $root];
    }

    /**
     * @param array<string, string> $attributes
     */
    private static function append(
        DOMDocument $document,
        DOMElement $parent,
        string $name,
        array $attributes = [],
    ): DOMElement {
        $element = $document->createElementNS(self::XMLNS, $name);

        foreach ($attributes as $attribute => $value) {
            $element->setAttribute($attribute, $value);
        }

        $parent->appendChild($element);

        return $element;
    }

    private static function appendLinesTotal(
        DOMDocument $document,
        DOMElement $totals,
        int $executable,
        int $executed,
    ): void {
        self::append(
            $document,
            $totals,
            'lines',
            [
                'executable' => sprintf('%d', $executable),
                'executed' => sprintf('%d', $executed),
                'percent' => self::getPercentage($executable, $executed),
            ],
        );
    }

    private static function getPercentage(int $executable, int $executed): string
    {
        return sprintf(
            '%.2F',
            $executable === 0 ? 0 : $executed / $executable * 100,
        );
    }

    private static function dump(string $path, DOMDocument $document): void
    {
        $directory = dirname($path);

        if (!is_dir($directory)) {
            @mkdir($directory, recursive: true);
        }

        if (@file_put_contents($path, $document->saveXML()) === false) {
            throw new RuntimeException(
                sprintf(
                    'Could not write the coverage file "%s".',
                    $path,
                ),
            );
        }
    }
}
