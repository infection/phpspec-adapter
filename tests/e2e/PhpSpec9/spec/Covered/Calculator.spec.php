<?php

use Infection\PhpSpecAdapter\E2ETests\PhpSpec\Covered\Calculator;

describe(Calculator::class, function () {
    this('calculator', fn () => new Calculator());

    it('is initializable', function () {
        expect($this->calculator)->toBeAnInstanceOf(Calculator::class);
    });

    it('adds two positive numbers', function () {
        expect($this->calculator->add(2, 3))->toBe(5);
    });

    it('adds negative and positive numbers', function () {
        expect($this->calculator->add(-5, 5))->toBe(0);
    });

    it('adds two negative numbers', function () {
        expect($this->calculator->add(-5, -5))->toBe(-10);
    });

    it('subtracts two numbers', function () {
        expect($this->calculator->subtract(5, 3))->toBe(2);
    });

    it('subtracts with negative result', function () {
        expect($this->calculator->subtract(-5, 5))->toBe(-10);
    });

    it('subtracts equal numbers', function () {
        expect($this->calculator->subtract(5, 5))->toBe(0);
    });

    it('multiplies two positive numbers', function () {
        expect($this->calculator->multiply(3, 5))->toBe(15);
    });

    it('multiplies negative and positive numbers', function () {
        expect($this->calculator->multiply(-3, 5))->toBe(-15);
    });

    it('multiplies by zero', function () {
        expect($this->calculator->multiply(0, 5))->toBe(0);
    });

    it('divides two numbers', function () {
        expect($this->calculator->divide(5, 2))->toBe(2.5);
    });

    it('divides negative and positive numbers', function () {
        expect($this->calculator->divide(-5, 2))->toBe(-2.5);
    });

    it('divides equal numbers', function () {
        expect($this->calculator->divide(5, 5))->toBe(1.0);
    });

    it('throws exception when dividing by zero', function () {
        expect(fn () => $this->calculator->divide(5, 0))->toThrow(InvalidArgumentException::class);
    });

    it('checks if positive number is positive', function () {
        expect($this->calculator->isPositive(5))->toBe(true);
    });

    it('checks if negative number is not positive', function () {
        expect($this->calculator->isPositive(-5))->toBe(false);
    });

    it('checks if zero is positive', function () {
        expect($this->calculator->isPositive(0))->toBe(true);
    });

    it('returns absolute value of positive number', function () {
        expect($this->calculator->absolute(5))->toBe(5);
    });

    it('returns absolute value of negative number', function () {
        expect($this->calculator->absolute(-5))->toBe(5);
    });

    it('returns absolute value of zero', function () {
        expect($this->calculator->absolute(0))->toBe(0);
    });

    it('handles boundary values for absolute', function () {
        expect($this->calculator->absolute(1))->toBe(1);
        expect($this->calculator->absolute(-1))->toBe(1);
    });

    it('ensures zero is not negated in absolute', function () {
        expect($this->calculator->absolute(0))->toBe(0);
    });
});
