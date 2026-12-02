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

use function fread;
use function is_string;
use function json_decode;
use const JSON_THROW_ON_ERROR;
use JsonException;
use function preg_match;
use function sprintf;
use function strcspn;
use function strlen;
use function strspn;
use function substr;

/**
 * Reads a JSON document a value at a time, without ever holding more of it
 * than the value it is asked for.
 *
 * @internal
 */
final class JsonScanner
{
    private const string WHITE_SPACE = " \t\n\r";

    private const string SCALAR_END = ",}] \t\n\r";

    private const string STRING = '/"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"/As';

    private string $buffer = '';

    private int $offset = 0;

    /**
     * Where the value being read starts, which is kept until it has been read whole.
     */
    private int $valueStart = 0;

    private bool $reading = false;

    /**
     * @param resource $stream
     * @param positive-int $chunkSize how much of the document is read at once
     */
    public function __construct(
        private readonly mixed $stream,
        private readonly int $chunkSize = 65536,
    ) {
    }

    /**
     * The next character that is not white space, left where it is; an empty
     * string at the end of the document.
     */
    public function peek(): string
    {
        do {
            $this->offset += strspn($this->buffer, self::WHITE_SPACE, $this->offset);
        } while ($this->available() === 0 && $this->fill());

        return $this->available() === 0 ? '' : $this->buffer[$this->offset];
    }

    /**
     * @throws JsonException
     */
    public function consume(string $character): void
    {
        if (!$this->consumeIf($character)) {
            $found = $this->peek();

            throw new JsonException(sprintf('Expected "%s", found %s.', $character, $found === '' ? 'the end' : sprintf('"%s"', $found)));
        }
    }

    /**
     * @throws JsonException when the document goes on
     */
    public function consumeEnd(): void
    {
        $found = $this->peek();

        if ($found !== '') {
            throw new JsonException(sprintf('Expected the end, found "%s".', $found));
        }
    }

    public function consumeIf(string $character): bool
    {
        if ($this->peek() !== $character) {
            return false;
        }

        ++$this->offset;

        return true;
    }

    /**
     * @throws JsonException
     */
    public function readString(): string
    {
        $string = json_decode($this->readValue(), flags: JSON_THROW_ON_ERROR);

        if (!is_string($string)) {
            throw new JsonException('Expected a string.');
        }

        return $string;
    }

    /**
     * The next value, as the document writes it.
     *
     * @throws JsonException
     */
    public function readValue(): string
    {
        $this->peek();
        $this->valueStart = $this->offset;
        $this->reading = true;

        $this->scanValue();

        $this->reading = false;

        return substr($this->buffer, $this->valueStart, $this->offset - $this->valueStart);
    }

    /**
     * @throws JsonException
     */
    public function skipValue(): void
    {
        $this->scanValue();
    }

    /**
     * @throws JsonException
     */
    private function scanValue(): void
    {
        $first = $this->peek();

        if ($first === '') {
            throw new JsonException('Unexpected end.');
        }

        if ($first === '"') {
            $this->scanString();
        } elseif ($first === '{' || $first === '[') {
            $this->scanContainer();
        } else {
            $this->scanScalar();
        }
    }

    /**
     * @throws JsonException
     */
    private function scanString(): void
    {
        // A string that is not whole yet does not match: more of the document is read.
        while (true) {
            if (preg_match(self::STRING, $this->buffer, $matches, 0, $this->offset) === 1) {
                $this->offset += strlen($matches[0]);

                return;
            }

            if (!$this->fill()) {
                throw new JsonException('Unexpected end.');
            }
        }
    }

    /**
     * @throws JsonException
     */
    private function scanContainer(): void
    {
        $depth = 0;

        do {
            $this->offset += strcspn($this->buffer, '"{}[]', $this->offset);
            $this->need(1);

            $character = $this->buffer[$this->offset];

            if ($character === '"') {
                $this->scanString();
            } elseif ($character === '{' || $character === '[') {
                ++$depth;
                ++$this->offset;
            } elseif ($character === '}' || $character === ']') {
                --$depth;
                ++$this->offset;
            }
        } while ($depth > 0);
    }

    private function scanScalar(): void
    {
        do {
            $this->offset += strcspn($this->buffer, self::SCALAR_END, $this->offset);
        } while ($this->available() === 0 && $this->fill());
    }

    private function available(): int
    {
        return strlen($this->buffer) - $this->offset;
    }

    /**
     * @throws JsonException when the document ends before that many characters
     */
    private function need(int $length): void
    {
        while ($this->available() < $length) {
            if (!$this->fill()) {
                throw new JsonException('Unexpected end.');
            }
        }
    }

    /**
     * Reads more of the document, letting go of what has been moved past,
     * save for the value being read.
     */
    private function fill(): bool
    {
        $chunk = fread($this->stream, $this->chunkSize);

        if ($chunk === false || $chunk === '') {
            return false;
        }

        $kept = $this->reading ? $this->valueStart : $this->offset;

        $this->buffer = substr($this->buffer, $kept) . $chunk;
        $this->offset -= $kept;
        $this->valueStart = 0;

        return true;
    }
}
