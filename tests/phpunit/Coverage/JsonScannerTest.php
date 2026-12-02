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

use function fopen;
use function fwrite;
use Infection\TestFramework\PhpSpec\Coverage\JsonScanner;
use JsonException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function rewind;

#[CoversClass(JsonScanner::class)]
final class JsonScannerTest extends TestCase
{
    private const string DOCUMENT = <<<'JSON'
        {
            "version": 1,
            "a \"quoted\" key \\": [1, 2.5e3, true, null, "]}"],
            "nested": {"deep": {"deeper": ["{", "\\", "\""]}, "empty": {}, "list": []},
            "text": "a \"quoted\" value with a brace } and an escaped backslash \\",
            "last": -12
        }
        JSON;

    /**
     * @param positive-int $chunkSize
     */
    #[DataProvider('chunkSizeProvider')]
    public function test_it_reads_the_members_of_an_object_one_value_at_a_time_whatever_the_size_of_what_it_reads_at_once(int $chunkSize): void
    {
        $scanner = $this->scan(self::DOCUMENT, $chunkSize);

        $members = [];

        $scanner->consume('{');

        do {
            $key = $scanner->readString();
            $scanner->consume(':');
            $members[$key] = $scanner->readValue();
        } while ($scanner->consumeIf(','));

        $scanner->consume('}');

        $this->assertSame(
            [
                'version' => '1',
                'a "quoted" key \\' => '[1, 2.5e3, true, null, "]}"]',
                'nested' => '{"deep": {"deeper": ["{", "\\\\", "\""]}, "empty": {}, "list": []}',
                'text' => '"a \"quoted\" value with a brace } and an escaped backslash \\\\"',
                'last' => '-12',
            ],
            $members,
        );
        $this->assertSame('', $scanner->peek());
    }

    /**
     * @param positive-int $chunkSize
     */
    #[DataProvider('chunkSizeProvider')]
    public function test_it_skips_a_value_without_keeping_it(int $chunkSize): void
    {
        $scanner = $this->scan(self::DOCUMENT, $chunkSize);

        $keys = [];

        $scanner->consume('{');

        do {
            $keys[] = $scanner->readString();
            $scanner->consume(':');
            $scanner->skipValue();
        } while ($scanner->consumeIf(','));

        $scanner->consume('}');

        $this->assertSame(
            ['version', 'a "quoted" key \\', 'nested', 'text', 'last'],
            $keys,
        );
    }

    /**
     * @return iterable<string, array{positive-int}>
     */
    public static function chunkSizeProvider(): iterable
    {
        yield 'a byte at a time' => [1];

        yield 'two bytes at a time' => [2];

        yield 'seven bytes at a time' => [7];

        yield 'the whole document at once' => [65536];
    }

    public function test_it_shows_the_next_character_that_is_not_white_space_without_consuming_it(): void
    {
        $scanner = $this->scan(" \t\r\n  [1]", 2);

        $this->assertSame('[', $scanner->peek());
        $this->assertSame('[', $scanner->peek());
        $this->assertSame('[1]', $scanner->readValue());
    }

    public function test_it_takes_white_space_for_the_end_of_the_document(): void
    {
        $scanner = $this->scan("1 \n\t ", 2);

        $this->assertSame('1', $scanner->readValue());

        $scanner->consumeEnd();

        $this->assertSame('', $scanner->peek());
    }

    public function test_it_only_consumes_the_character_it_is_asked_for_when_it_comes_next(): void
    {
        $scanner = $this->scan('[1]', 65536);

        $this->assertFalse($scanner->consumeIf(','));
        $this->assertTrue($scanner->consumeIf('['));
        $this->assertSame('1', $scanner->readValue());
    }

    /**
     * @param callable(JsonScanner): mixed $read
     */
    #[DataProvider('malformedProvider')]
    public function test_it_cannot_read_what_is_not_json(string $json, callable $read, string $expectedMessage): void
    {
        $scanner = $this->scan($json, 3);

        $this->expectExceptionObject(new JsonException($expectedMessage));

        $read($scanner);
    }

    /**
     * @return iterable<string, array{string, callable(JsonScanner): mixed, string}>
     */
    public static function malformedProvider(): iterable
    {
        yield 'another character than the one expected' => [
            '[1]',
            static fn (JsonScanner $scanner) => $scanner->consume('{'),
            'Expected "{", found "[".',
        ];

        yield 'the end where a character is expected' => [
            '  ',
            static fn (JsonScanner $scanner) => $scanner->consume('{'),
            'Expected "{", found the end.',
        ];

        yield 'something where the end is expected' => [
            '  ]',
            static fn (JsonScanner $scanner) => $scanner->consumeEnd(),
            'Expected the end, found "]".',
        ];

        yield 'something else than a string where one is expected' => [
            '12',
            static fn (JsonScanner $scanner) => $scanner->readString(),
            'Expected a string.',
        ];

        yield 'a string that never ends' => [
            '"never ends',
            static fn (JsonScanner $scanner) => $scanner->readString(),
            'Unexpected end.',
        ];

        yield 'a string that ends on an escape' => [
            '"ends on \\',
            static fn (JsonScanner $scanner) => $scanner->readString(),
            'Unexpected end.',
        ];

        yield 'an object that never ends' => [
            '{"a": [1, 2',
            static fn (JsonScanner $scanner) => $scanner->readValue(),
            'Unexpected end.',
        ];

        yield 'no value at all' => [
            ' ',
            static fn (JsonScanner $scanner) => $scanner->skipValue(),
            'Unexpected end.',
        ];
    }

    /**
     * @param positive-int $chunkSize
     */
    private function scan(string $json, int $chunkSize): JsonScanner
    {
        $stream = fopen('php://memory', 'r+');
        $this->assertNotFalse($stream);

        fwrite($stream, $json);
        rewind($stream);

        return new JsonScanner($stream, $chunkSize);
    }
}
