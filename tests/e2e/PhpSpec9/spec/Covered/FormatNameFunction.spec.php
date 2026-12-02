<?php

use function Infection\PhpSpecAdapter\E2ETests\PhpSpec\Covered\formatName;

describe('formatName()', function () {
    it('formats name with both names', function () {
        expect(formatName('John', 'Doe'))->toBe('John Doe');
    });

    it('formats name with first name only', function () {
        expect(formatName('John', ''))->toBe('John');
    });

    it('formats name with last name only', function () {
        expect(formatName('', 'Doe'))->toBe('Doe');
    });

    it('formats name with no names', function () {
        expect(formatName('', ''))->toBe('Anonymous');
    });
});
