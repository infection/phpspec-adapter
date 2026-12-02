# PHPSpec Test Framework Adapter for Infection

This package provides the test framework adapter of [PHPSpec][PHPSpec] for [infection][infection].

![Architecture](./docs/test-framework-adapter.png)

## Installation

In a standard usage, infection should detect [`phpspec/phpspec`][PHPSpec] being used and
leverage its [`infection/extension-installer`][infection/extension-installer] to install this
package.

Otherwise, you can still install it as usual:

```shell
composer require --dev infection/phpspec-adapter
```

The adapter will be automatically registered in Infection's runtime through its auto-discovery mechanism.

## Usage

Once installed, you can run Infection:

```shell
vendor/bin/infection # optional: --test-framework=phpspec
```

Infection will automatically detect and use the [PHPSpec][PHPSpec] adapter when [PHPSpec][PHPSpec] is configured in your
project.

### Configuration

The adapter works with your existing PHPSpec configuration. No additional configuration is required beyond the standard
Infection configuration file `infection.json5.dist`.

For more information on configuring Infection, see the [Infection documentation][infection-configuration-docs].

### Code coverage

Infection needs to know which specs run each line of your code. Either way, a coverage driver (PCOV or Xdebug) must be
available.

- **PHPSpec 9** reports its coverage itself: there is nothing to install or to configure.
- **PHPSpec 7 and 8** need a code coverage extension configured in `phpspec.yml`, such as
  [`friends-of-phpspec/phpspec-code-coverage`][phpspec-code-coverage].

## Contributing

Contributions are welcome! Please see [CONTRIBUTING.md](.github/CONTRIBUTING.md) for details.

## License

This project is licensed under the BSD 3-Clause License. See the [LICENSE](LICENSE) file for details.


[infection]: https://infection.github.io
[infection-configuration-docs]: https://infection.github.io/guide/usage.html#Configuration
[infection/extension-installer]: https://packagist.org/packages/infection/extension-installer
[PHPSpec]: https://packagist.org/packages/phpspec/phpspec
[phpspec-code-coverage]: https://packagist.org/packages/friends-of-phpspec/phpspec-code-coverage
