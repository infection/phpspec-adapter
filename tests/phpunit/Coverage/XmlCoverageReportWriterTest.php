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

use function dirname;
use function file_get_contents;
use Infection\TestFramework\PhpSpec\Coverage\JsonCoverageReport;
use Infection\TestFramework\PhpSpec\Coverage\XmlCoverageReportWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use function sys_get_temp_dir;
use function uniqid;

#[Group('integration')]
#[CoversClass(XmlCoverageReportWriter::class)]
final class XmlCoverageReportWriterTest extends TestCase
{
    private string $coverageDirectory;

    protected function setUp(): void
    {
        $this->coverageDirectory = sys_get_temp_dir() . '/phpspec-adapter-' . uniqid('', true) . '/coverage-xml';
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(dirname($this->coverageDirectory));
    }

    public function test_it_writes_an_index_of_the_sources_the_report_covers(): void
    {
        $this->write('coverage.json');

        $this->assertSame(
            <<<'XML'
                <?xml version="1.0" encoding="UTF-8"?>
                <phpunit xmlns="https://schema.phpunit.de/coverage/1.0">
                  <project source="/path/to/project">
                    <directory name="/">
                      <totals>
                        <lines executable="7" executed="4" percent="57.14"/>
                      </totals>
                      <file name="Calculator.php" href="src/Calculator.php.xml">
                        <totals>
                          <lines executable="6" executed="3" percent="50.00"/>
                        </totals>
                      </file>
                      <file name="functions.php" href="functions.php.xml">
                        <totals>
                          <lines executable="1" executed="1" percent="100.00"/>
                        </totals>
                      </file>
                    </directory>
                  </project>
                </phpunit>

                XML,
            $this->read('index.xml'),
        );
    }

    public function test_it_writes_which_examples_ran_each_line_of_a_source_and_how_far_each_method_is_covered(): void
    {
        $this->write('coverage.json');

        $this->assertSame(
            <<<'XML'
                <?xml version="1.0" encoding="UTF-8"?>
                <phpunit xmlns="https://schema.phpunit.de/coverage/1.0">
                  <file name="Calculator.php" path="/src">
                    <totals>
                      <lines executable="6" executed="3" percent="50.00"/>
                    </totals>
                    <class>
                      <method name="add" start="7" end="10" coverage="100.00"/>
                      <method name="subtract" start="12" end="20" coverage="0.00"/>
                      <method name="divide" start="22" end="30" coverage="50.00"/>
                      <method name="one" start="32" end="32" coverage="100.00"/>
                    </class>
                    <coverage>
                      <line nr="9">
                        <covered by="spec/Calculator.spec.php::App\Calculator &gt; adds two numbers"/>
                        <covered by="spec/Calculator.spec.php::App\Calculator &gt; adds a negative &amp; a &quot;quoted&quot; &lt;number&gt;"/>
                      </line>
                      <line nr="24">
                        <covered by="spec/Calculator.spec.php::App\Calculator &gt; adds two numbers"/>
                      </line>
                      <line nr="32">
                        <covered by="spec/Calculator.spec.php::App\Calculator &gt; adds two numbers"/>
                      </line>
                    </coverage>
                  </file>
                </phpunit>

                XML,
            $this->read('src/Calculator.php.xml'),
        );
    }

    public function test_it_counts_the_lines_that_ran_as_executable_when_the_report_does_not_say_which_are(): void
    {
        $this->write('coverage.json');

        $this->assertSame(
            <<<'XML'
                <?xml version="1.0" encoding="UTF-8"?>
                <phpunit xmlns="https://schema.phpunit.de/coverage/1.0">
                  <file name="functions.php" path="/">
                    <totals>
                      <lines executable="1" executed="1" percent="100.00"/>
                    </totals>
                    <coverage>
                      <line nr="5">
                        <covered by="spec/Calculator.spec.php::App\Calculator &gt; adds two numbers"/>
                      </line>
                    </coverage>
                  </file>
                </phpunit>

                XML,
            $this->read('functions.php.xml'),
        );
    }

    public function test_it_writes_an_index_with_no_line_executed_for_a_report_that_covers_nothing(): void
    {
        $this->write('no-sources.json');

        $this->assertSame(
            <<<'XML'
                <?xml version="1.0" encoding="UTF-8"?>
                <phpunit xmlns="https://schema.phpunit.de/coverage/1.0">
                  <project source="/path/to/project">
                    <directory name="/">
                      <totals>
                        <lines executable="0" executed="0" percent="0.00"/>
                      </totals>
                    </directory>
                  </project>
                </phpunit>

                XML,
            $this->read('index.xml'),
        );
    }

    public function test_it_cannot_write_where_a_file_stands_in_the_way(): void
    {
        (new Filesystem())->dumpFile($this->coverageDirectory, '');

        $this->expectExceptionObject(
            new RuntimeException('Could not write the coverage file "' . $this->coverageDirectory . '/src/Calculator.php.xml".'),
        );

        $this->write('coverage.json');
    }

    private function write(string $fixture): void
    {
        (new XmlCoverageReportWriter())->write(
            JsonCoverageReport::fromFile(__DIR__ . '/Fixtures/' . $fixture),
            '/path/to/project',
            $this->coverageDirectory,
        );
    }

    private function read(string $file): string
    {
        return (string) file_get_contents($this->coverageDirectory . '/' . $file);
    }
}
