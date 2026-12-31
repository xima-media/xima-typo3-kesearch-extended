# Contributing

Thanks for considering contributing to this extension!

For development, we use [DDEV](https://ddev.readthedocs.io/en/stable/). Set it up before continuing.

## Preparation

```bash
# Clone repository
git clone git@github.com:xima-media/xima-typo3-kesearch-extended.git
cd xima-typo3-kesearch-extended

# Start DDEV project
ddev start

# Install dependencies
ddev composer install

# Setup TYPO3 with a prefilled database (destroys the local DDEV database)
ddev init-typo3
ddev restart
```

The demo has two sites and a filled search index. Use the URL reported by `ddev describe`, with `/search` (or `/de/suche`) for the search and `/typo3/` for the backend. Backend login: `admin` / `Passw0rd!`. Frontend login for the protected page: `member` / `member`. Do not expose the demo publicly with these credentials.

Rebuild the index after changing pages or indexer configurations:

```bash
ddev exec vendor/bin/typo3 ke_search:indexing
```

Check that the demo searches still find the expected pages, like the CI. The expectations are in `Tests/Fixtures/`, in `sites/main/kesearch/expectations.yaml` and `demo.sql`:

```bash
ddev exec vendor/bin/typo3 kesearch-extended:expectations
```

## Code analysis and linters

```bash
# Fix what can be fixed automatically and run all linters
ddev composer sca

# Run all linters in check mode, like the CI
ddev composer ci:sca

# Run a specific linter
ddev composer php:lint
ddev composer php:rector
ddev composer php:fixer
ddev composer php:stan
ddev composer typoscript:lint
ddev composer yaml:lint
ddev composer language:lint
```

The CI runs PHPStan on TYPO3 13.4 and 14.3. To run it on 13.4, switch the version and back:

```bash
ddev exec composer update -W --with=typo3/cms-core:^13.4
ddev exec vendor/bin/phpstan
ddev exec composer update -W
```

If the update ends with an error or PHPStan misses a class, repeat the update once. Do not use `ddev composer php:stan` here, it writes the errors into the baseline.

## Tests

```bash
# Unit and functional tests
ddev composer test

# A single suite
ddev composer test:unit
ddev composer test:functional
```

`b13/aim` is optional. To test without it, run `ddev exec composer remove --dev b13/aim`. Afterwards, `git checkout composer.json && ddev exec composer update` installs it again: the repository has no lock file, so restoring `composer.json` alone leaves AiM uninstalled. The CI runs the functional tests in both variants, with AiM on MariaDB 11.8.

## Documentation

RST sources and screenshots live in `Documentation/`. Render them from the repository root:

```bash
docker run --rm -v "$(pwd)":/project \
  ghcr.io/typo3-documentation/render-guides:latest \
  --config=Documentation --no-progress --fail-on-log
```

Every feature chapter has the same order: a first paragraph on what visitors or editors get, without technical terms, then "Requirements", "Set up", "Settings", details if needed, and "Limits". Explain each fact in one place and link to it.

Stage new files before the final `ci:sca` check and inspect the diff after `composer sca`, especially the generated PHPStan baseline.

## Submit a pull request

Thanks for contributing!

Once you have finished your work, please **submit a pull request** and describe
what you've done. Ideally, your PR references an issue describing the problem
you're trying to solve.

All described code quality tools are automatically executed on each pull request.
