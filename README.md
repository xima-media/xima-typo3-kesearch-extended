<div align="center">

![Extension icon](Resources/Public/Icons/Extension.svg)

# TYPO3 extension `xima_typo3_kesearch_extended`

[![TER version](https://typo3-badges.dev/badge/xima_typo3_kesearch_extended/version/shields.svg)](https://extensions.typo3.org/extension/xima_typo3_kesearch_extended)
[![TYPO3](https://typo3-badges.dev/badge/xima_typo3_kesearch_extended/typo3/shields.svg)](https://extensions.typo3.org/extension/xima_typo3_kesearch_extended)
[![Coverage](https://codecov.io/gh/xima-media/xima-typo3-kesearch-extended/graph/badge.svg)](https://codecov.io/gh/xima-media/xima-typo3-kesearch-extended)
[![Tests](https://github.com/xima-media/xima-typo3-kesearch-extended/actions/workflows/tests.yml/badge.svg)](https://github.com/xima-media/xima-typo3-kesearch-extended/actions/workflows/tests.yml)
[![CGL](https://github.com/xima-media/xima-typo3-kesearch-extended/actions/workflows/sca.yml/badge.svg)](https://github.com/xima-media/xima-typo3-kesearch-extended/actions/workflows/sca.yml)
[![Documentation](https://github.com/xima-media/xima-typo3-kesearch-extended/actions/workflows/documentation.yml/badge.svg)](https://github.com/xima-media/xima-typo3-kesearch-extended/actions/workflows/documentation.yml)

</div>

This extension adds to [ke_search](https://extensions.typo3.org/extension/ke_search), the faceted search for TYPO3, what editors and visitors often miss: editors put the right result first, connect synonyms and see which searches find nothing; visitors get suggestions, corrected search phrases and, if you want it, results by meaning and AI answers. Every feature can be switched off on its own, and installing the extension does not change any search result.

![Backend module that lists searches without results, with buttons to create a synonym group or add a keyword](Documentation/Images/ZeroResults.png)

## ✨ Features

**[For editors](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/Editor/Index.html)** — Decide in the backend what comes first
* [Ranking](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/Editor/Ranking.html): weight results per indexer configuration or page, and let old results lose weight
* [Synonyms](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/Editor/Synonyms.html): find pages that use another term; AI can propose groups, editors review them
* [Pinned results](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/Editor/PinnedResults.html): put the right page first for a search phrase, marked as recommended
* [Keywords](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/Editor/Keywords.html): find and lift pages and news by their keywords
* [Searches without results](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/Editor/SearchesWithoutResults.html): see in a backend module what visitors do not find
* [Most searched](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/Editor/MostSearchedPages.html) and [related pages](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/Editor/RelatedPages.html): two content elements with links chosen by editors first

**[For the search](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/SearchFeatures/Index.html)** — Help visitors and integrators, without AI
* [Autocomplete](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/SearchFeatures/Autocomplete.html) with an accessible script, and [spelling suggestions](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/SearchFeatures/SpellingSuggestions.html)
* [Word parts](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/SearchFeatures/WordParts.html): "burg" finds "Hamburg"
* [JSON search](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/SearchFeatures/JsonSearch.html): results and facets for headless frontends
* [External sources](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/SearchFeatures/ExternalSources.html): index another TYPO3 installation or the pages of a sitemap
* [Search expectations](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/SearchFeatures/SearchExpectations.html): check in CI that important searches still find their page
* [Configuration as code](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/Configuration/AsCode/Index.html): keep the search configuration as YAML files in version control

**[With AI](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/AiFeatures/Index.html)** — Optional, with a provider of your choice
* [Semantic results](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/AiFeatures/SemanticResults.html): add the records closest in meaning to the keyword results
* [AI answers](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/AiFeatures/AiAnswers.html): answer a question from the search results the visitor may see, with links to the sources

The [introduction](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/Introduction/Index.html#introduction-features) lists what each feature needs.

## 🔥 Installation

### Requirements

* TYPO3 13.4 LTS or 14.3 LTS
* PHP 8.2+, within the range TYPO3 supports
* ke_search 7.5 or a later 7.x release
* Only for AI features: [AiM](https://github.com/b13/aim) (`b13/aim` 0.5.1 or later 0.5 releases). Semantic results, similar records in the autocomplete and similar related pages also need MariaDB 11.8 or later

### Composer

[![Packagist](https://img.shields.io/packagist/v/xima/xima-typo3-kesearch-extended?logo=packagist)](https://packagist.org/packages/xima/xima-typo3-kesearch-extended)

```bash
composer require xima/xima-typo3-kesearch-extended
vendor/bin/typo3 extension:setup
vendor/bin/typo3 cache:flush
```

Run the last two commands after every update as well.

### TER

Download the extension from the [TYPO3 extension repository (TER)](https://extensions.typo3.org/extension/xima_typo3_kesearch_extended).

## 🚀 Quick start

With a search by ke_search in place:

1. Add the set **ke_search extended** to your site, in **Sites → Setup** (**Site Management → Sites** in TYPO3 13).
2. Create a record **Pinned result** in the folder of the search index: enter a search phrase and choose a page that is already in the index.
3. Search for the phrase. The page comes first, marked as recommended.

No search yet? The [quick start in the manual](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/Installation/QuickStart.html) begins with an empty site.

## 📙 Documentation

Read the [extension documentation](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/Index.html). Its RST sources are in [`Documentation/`](Documentation/Index.rst). The [public API](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/Developer/PublicApi.html) stays compatible within a major version.

## 🧑‍💻 Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for DDEV, tests and quality checks.

## 🔒 Security policy

Report security issues according to [SECURITY.md](SECURITY.md).

## ⭐ License

[GNU General Public License 2.0 or later](LICENSE.md).
