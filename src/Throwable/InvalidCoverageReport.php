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

namespace Infection\TestFramework\PhpSpec\Throwable;

use function json_encode;
use function sprintf;
use UnexpectedValueException;

final class InvalidCoverageReport extends UnexpectedValueException
{
    public static function unreadable(string $path): self
    {
        return new self(
            sprintf(
                'Could not read the PhpSpec coverage report "%s".',
                $path,
            ),
        );
    }

    public static function malformed(string $path): self
    {
        return new self(
            sprintf(
                'The PhpSpec coverage report "%s" is malformed.',
                $path,
            ),
        );
    }

    public static function withoutVersion(string $path): self
    {
        return new self(
            sprintf(
                'The PhpSpec coverage report "%s" has no version.',
                $path,
            ),
        );
    }

    public static function unknownVersion(string $path, mixed $version, int $expectedVersion): self
    {
        return new self(
            sprintf(
                'The PhpSpec coverage report "%s" has the version %s, expected %d.',
                $path,
                json_encode($version),
                $expectedVersion,
            ),
        );
    }
}
