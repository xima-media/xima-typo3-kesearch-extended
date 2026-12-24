# Changelog

All notable changes to this project are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), the project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Synonym groups per language: a search also finds the other terms of a group, including abbreviations below the minimum search word length, in the plugins and in `SearchService`
- Site setting `kesearchExtended.synonyms.enabled` to switch synonyms off per site
- Keywords of pages and news lift results and find them without the term in their text, each translation with its own keywords
- Site settings `kesearchExtended.boostKeywords.enabled` (off by default) and `kesearchExtended.boostKeywords.weight`

## [0.1.0] - 2026-12-24

### Added

- Ranking factor for indexer configurations and pages, inherited by subpages and optionally applied to files
- `ScoreModifierInterface` to change the relevance score in a fixed order, also when other extensions add columns to the search query
- Warning in the log when the search query has an unknown structure, which then stays unchanged
- Site set `xima/kesearch-extended` with site settings to switch the ranking factor off per site
- Documentation for installation, configuration, ranking and developers
