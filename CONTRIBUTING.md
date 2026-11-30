# Contributing

Thanks for helping improve the DiOTP PHP SDK. Bug reports and pull requests are welcome at
https://github.com/Diorbit-Technologies-LLP/diotp-php. For security issues, see
[SECURITY.md](SECURITY.md) instead of opening an issue.

## Setup

You need PHP 8.1 or newer with pcov (or Xdebug) and Composer 2.

```bash
composer update
composer test           # PHPUnit
composer test:coverage  # PHPUnit with coverage; fails below 90% line coverage
composer lint           # PHP_CodeSniffer, PSR-12 (composer lint:fix to fix what it can)
composer stan           # PHPStan level 8
```

No PHP on your machine? Use the image in `docker/`:

```bash
docker build -t diotp-php-dev --build-arg PHP_VERSION=8.3 docker
docker run --rm -v "$PWD":/app -w /app diotp-php-dev composer update
docker run --rm -v "$PWD":/app -w /app diotp-php-dev composer test:coverage
```

Change `PHP_VERSION` to 8.1, 8.2 or 8.4 to test another version. CI runs all four.

## Guidelines

- Match the API exactly as documented at https://diotp.diorbit.com/docs. Do not add fields or
  behaviour the API does not have.
- Add tests for every change. Tests use a fake PSR-18 client and never call the network.
- Never log or include an API key or webhook secret in messages.
- Keep the public API backwards compatible within a major version, and add an entry to
  [CHANGELOG.md](CHANGELOG.md).

## Releasing

1. Update `Client::VERSION` and `CHANGELOG.md`.
2. Tag the commit: `git tag v1.2.3 && git push origin v1.2.3`.
3. The release workflow runs the checks, confirms the tag matches `Client::VERSION` and creates the
   GitHub Release. Packagist picks up the tag through its GitHub webhook; no token is needed.
