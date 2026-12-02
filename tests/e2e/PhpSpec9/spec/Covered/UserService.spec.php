<?php

use Infection\PhpSpecAdapter\E2ETests\PhpSpec\Covered\UserService;

describe(UserService::class, function () {
    this('service', fn () => new UserService());

    it('is initializable', function () {
        expect($this->service)->toBeAnInstanceOf(UserService::class);
    });

    it('adds user successfully', function () {
        expect($this->service->addUser('John Doe', 'john@example.com'))->toBe(true);
        expect($this->service->getUserCount())->toBe(1);
        expect($this->service->hasLogs())->toBe(true);
    });

    it('fails to add user with empty name', function () {
        expect($this->service->addUser('', 'john@example.com'))->toBe(false);
        expect($this->service->getUserCount())->toBe(0);
        expect($this->service->getLogs())->toBe(['Failed to add user: empty name or email']);
    });

    it('fails to add user with empty email', function () {
        expect($this->service->addUser('John Doe', ''))->toBe(false);
        expect($this->service->getUserCount())->toBe(0);
        expect($this->service->getLogs())->toBe(['Failed to add user: empty name or email']);
    });

    it('fails to add duplicate user', function () {
        $this->service->addUser('John Doe', 'john@example.com');
        $this->service->clearLogs();

        expect($this->service->addUser('Jane Doe', 'john@example.com'))->toBe(false);
        expect($this->service->getUserCount())->toBe(1);
        expect($this->service->getLogs())->toBe(['Failed to add user: email john@example.com already exists']);
    });

    it('removes user successfully', function () {
        $this->service->addUser('John Doe', 'john@example.com');
        $this->service->clearLogs();

        expect($this->service->removeUser('john@example.com'))->toBe(true);
        expect($this->service->getUserCount())->toBe(0);
        expect($this->service->getLogs())->toBe(['User john@example.com removed successfully']);
    });

    it('fails to remove non existent user', function () {
        expect($this->service->removeUser('john@example.com'))->toBe(false);
        expect($this->service->getLogs())->toBe(['Failed to remove user: email john@example.com not found']);
    });

    it('returns user data', function () {
        $this->service->addUser('John Doe', 'john@example.com');

        expect($this->service->getUser('john@example.com'))->toBe(['name' => 'John Doe', 'email' => 'john@example.com']);
    });

    it('returns null for non existent user', function () {
        expect($this->service->getUser('john@example.com'))->toBe(null);
    });

    it('checks if user exists', function () {
        expect($this->service->userExists('john@example.com'))->toBe(false);

        $this->service->addUser('John Doe', 'john@example.com');

        expect($this->service->userExists('john@example.com'))->toBe(true);
    });

    it('has logger trait methods', function () {
        expect($this->service->hasLogs())->toBe(false);
        expect($this->service->getLogs())->toHaveCount(0);

        $this->service->addUser('John Doe', 'john@example.com');

        expect($this->service->hasLogs())->toBe(true);

        $this->service->clearLogs();

        expect($this->service->hasLogs())->toBe(false);
        expect($this->service->getLogs())->toHaveCount(0);
    });

    it('has public log method', function () {
        expect((new ReflectionMethod(UserService::class, 'log'))->isPublic())->toBe(true);

        $this->service->log('Direct log call');

        expect($this->service->getLogs())->toContain('Direct log call');
    });
});
