# Changelog

All notable changes to this project are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), the project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Ranking factor for indexer configurations and pages, inherited by subpages and optionally applied to files
- Translated ke_search filters and filter options in site languages with the fallback type "free"
- `ScoreModifierInterface` to change the relevance score in a fixed order, also when other extensions add columns to the search query
- Warning in the log when the search query has an unknown structure, which then stays unchanged
- Site set `xima/kesearch-extended` with site settings to switch the ranking factor off per site
