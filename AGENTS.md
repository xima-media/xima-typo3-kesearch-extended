# Working on xima_typo3_kesearch_extended

Adds features to [ke_search](https://github.com/tpwd/ke_search) for TYPO3 13.4 and 14.3. Every feature can be switched
off on its own, and installing the extension must not change any search result.

## Commands

All PHP tooling runs in DDEV.

```bash
ddev start && ddev composer install
ddev init-typo3 && ddev restart   # demo with two sites, destroys the local database
ddev composer sca                 # fix and check
ddev composer ci:sca              # check only, like the CI
ddev composer test
ddev exec vendor/bin/typo3 ke_search:indexing
```

Test the other TYPO3 version with
`ddev exec composer update -W --with=typo3/cms-core:^13.4`, then run
`ddev init-typo3` again. If a class is missing afterwards, repeat the update once.

## Rules

- One issue per branch and pull request. Work that belongs to another issue stays out.
- Write a test that fails without the change. Run unit and functional tests on 13.4 and 14.3.
- Own implementation only: never copy or paraphrase code, labels or names from other search add-ons, and do not quote
  them in commits, issues, pull requests or tests.
- No customer names, ticket numbers, internal hosts or real search logs. Extend the neutral demo in `Tests/Fixtures/`.
- Use the hooks and events of ke_search. No XCLASS: describe the missing extension point in the issue instead.
- Settings per site belong into site settings, settings that shape the shared index into the extension configuration.
- Mark new classes as `@internal`. A class projects need belongs into `Documentation/Developer/PublicApi.rst` instead, and so does
  every other addition to the public API.
- Update `Documentation/`, `CHANGELOG.md` and both language files (`locallang*.xlf`, `de.locallang*.xlf`).
- Conventional Commits. Tag or release only when the job says so.

## How ke_search behaves

- `Db::getQueryParts()` returns SQL fragments. The facet query reuses only `FROM` and `WHERE`, so never add a join and
  never use a `SELECT` alias in `WHERE`.
- An alias in `ORDER BY` has to exist in the `SELECT`. `SearchService::searchUids()` replaces the `SELECT`; use
  `search()` whenever there is a search word.
- Search words can be changed in two places: `modifySearchWords` for the plugins and
  `modifySearchWordsInSearchExecutionContext` for `SearchService`. Words below `searchWordLength` are already removed.
- `sword` and `swords` feed the statistics. Change `wordsAgainst` and `scoreAgainst` instead.
- `MatchColumnsEvent` changes the `WHERE` and the score, and MySQL needs a FULLTEXT index on exactly these columns.
- Hooks are created with `GeneralUtility::makeInstance()`: a hook with dependencies has to be a public service.
- No hook runs after the indexer has finished. `cleanup` runs before old rows are deleted, and only in full mode.
- The index table is MyISAM. A word found in at least half of the rows scores 0, so fixtures need enough other rows.

## Content that must not leak

Everything shown to a visitor has to respect starting points, language, `fe_group`, start and end time. That includes
suggestions and corrections. The search statistics do not know user groups.
