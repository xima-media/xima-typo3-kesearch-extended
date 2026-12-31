<div align="center">

![Extension icon](Resources/Public/Icons/Extension.svg)

# TYPO3 extension `xima_typo3_kesearch_extended`

[![TER version](https://typo3-badges.dev/badge/xima_typo3_kesearch_extended/version/shields.svg)](https://extensions.typo3.org/extension/xima_typo3_kesearch_extended)
[![TYPO3](https://typo3-badges.dev/badge/xima_typo3_kesearch_extended/typo3/shields.svg)](https://extensions.typo3.org/extension/xima_typo3_kesearch_extended)
[![Packagist](https://img.shields.io/packagist/v/xima/xima-typo3-kesearch-extended?logo=packagist)](https://packagist.org/packages/xima/xima-typo3-kesearch-extended)
[![Tests](https://github.com/xima-media/xima-typo3-kesearch-extended/actions/workflows/tests.yml/badge.svg)](https://github.com/xima-media/xima-typo3-kesearch-extended/actions/workflows/tests.yml)
[![CGL](https://github.com/xima-media/xima-typo3-kesearch-extended/actions/workflows/sca.yml/badge.svg)](https://github.com/xima-media/xima-typo3-kesearch-extended/actions/workflows/sca.yml)
[![Coverage](https://codecov.io/gh/xima-media/xima-typo3-kesearch-extended/graph/badge.svg)](https://codecov.io/gh/xima-media/xima-typo3-kesearch-extended)
[![Documentation](https://github.com/xima-media/xima-typo3-kesearch-extended/actions/workflows/documentation.yml/badge.svg)](https://github.com/xima-media/xima-typo3-kesearch-extended/actions/workflows/documentation.yml)

</div>

Extends [ke_search](https://extensions.typo3.org/extension/ke_search), the faceted search for TYPO3.

## Features

* **Ranking factor:** weight the relevance of results per indexer configuration or per page. A page passes its factor on to its subpages.
* **Freshness:** let old results lose weight, with a half-life per index type.
* **Pinned results:** put the right page or record first for a search phrase, marked as recommended.
* **Synonyms:** let a search for one term also find the other terms of a synonym group, abbreviations included. AI can propose groups for frequent searches and, if you allow it, for searches without results; editors review them.
* **Configuration as code:** keep synonym groups, pinned results, filters, indexer configurations, page ranking factors and search expectations as YAML files in version control, and export an existing setup into them, see [the manual](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/ConfigurationAsCode/Index.html).
* **Keywords:** lift pages and news for their keywords, which also find them when the text does not contain the term.
* **Autocomplete:** suggest titles with their link and frequent search phrases while visitors type, with an accessible script for the ke_search form.
* **Spelling suggestions:** offer a corrected search phrase when a search finds nothing.
* **Hybrid search:** add the results closest in meaning to the keyword results and to the autocomplete, based on embeddings from an AI provider.
* **AI answers:** answer a visitor's question from the search results they may see, streamed below the search form with links to its sources and labelled as AI-generated.
* **Word parts:** find search words inside words as well, "burg" finds "Hamburg".
* **JSON search:** return the results and facets of a ke_search plugin to headless frontends.
* **External sources:** export the public index records of a site, and index those of another installation or the pages of a sitemap.
* **Search expectations:** name the page a search has to find, or must not find, and check it from the command line in CI and deployments.
* **Related pages:** link the pages closest in content to the current one in a content element, after links chosen by editors. The similar pages come from embeddings, without a request per visitor.
* **Search reports:** list the phrases that found nothing in a backend module, and show the most searched pages in a content element.

## Requirements

| Extension | TYPO3 | ke_search | PHP |
|-----------|-------|-----------|-----|
| 0.1 to 1.0 | 13.4 or 14.3 LTS | ^7.5 | ^8.2, within TYPO3's supported range |

The hybrid search and the similar pages of the related pages also need [AiM](https://github.com/b13/aim) (`b13/aim` 0.5.1 or later 0.5 releases) and MariaDB 11.8 or later. AI answers and synonym proposals need AiM as well. All other features work without them.

## Installation

```bash
composer require xima/xima-typo3-kesearch-extended
vendor/bin/typo3 extension:setup
```

Run `extension:setup` after every update as well, before you flush the caches.

Set a ranking factor in an indexer configuration or in the search tab of a page, then run the indexer. Every factor starts at 1, so results keep their order until you change one.

## Documentation

Read the [extension documentation](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/). The RST sources are in [`Documentation/`](Documentation/Index.rst). The [public API](https://docs.typo3.org/p/xima/xima-typo3-kesearch-extended/main/en-us/PublicApi/Index.html) stays compatible within a major version.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for DDEV, tests and quality checks. Report security issues according to [SECURITY.md](SECURITY.md).

## License

[GNU General Public License 2.0 or later](LICENSE.md).
