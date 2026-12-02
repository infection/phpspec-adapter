# Test Framework Equality: PhpSpec 9

## Summary
This test proves that the mutations found and covered with PhpSpec 9 are the same as with the earlier versions of
PhpSpec: the source code is the one of the `PhpSpec` scenario, and the specs describe the same behaviour.

PhpSpec 9 has no code coverage extension. It reports its coverage itself, in JSON, and the adapter converts that
report.

## Full Ticket
https://github.com/phpspec/phpspec/issues/1514

Infection is installed with Composer here, not taken from its PHAR, so that the adapter it loads is the one of this
repository.
