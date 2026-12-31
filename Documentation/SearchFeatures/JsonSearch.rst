..  _search-api:

===========
JSON search
===========

Visitors of an app or a separate frontend get the same search as on the website: the
same results in the same order, with the same filters and pages. Editors still configure
the search in one place, the plugin on the search page.

For this, the search page answers with JSON instead of HTML.

Requirements
============

*   The :ref:`site set <configuration-site-set>` ``xima/kesearch-extended``.
*   A page with a ke_search plugin that has a record storage page.

..  _search-api-setup:

Set up
======

The JSON search is off by default. Switch it on per site:

..  code-block:: yaml
    :caption: config/sites/my-site/settings.yaml

    kesearchExtended:
      searchApi:
        enabled: true

Settings
========

*   :confval:`setting-search-api-enabled`: switches the JSON search on for a site

Everything else comes from the :ref:`plugin on the page <search-api-plugin>`.

..  _search-api-request:

Requesting results
==================

Send a ``GET`` request with the parameter ``tx_ximatypo3kesearchextended_search``
to the page that holds the search plugin:

..  code-block:: text

    https://example.com/search?tx_ximatypo3kesearchextended_search[sword]=notebook

The parameter takes these keys:

``sword``
    The search word, as typed into the search field of ke_search, in UTF-8.
    Another encoding is answered with status 400.

``page``
    The page of the results, starting at 1. Anything else than a usable page
    number is the first page.

``filter``
    Selected filter options by filter uid, given by their tags, for example
    ``[filter][1][]=product``. Several tags of one filter find records with
    any of them, tags of different filters records with all of them. Tags that
    are no option of the plugin's filters are ignored.

The answer is JSON:

..  code-block:: json

    {
        "searchWord": "notebook",
        "total": 5,
        "page": 2,
        "pages": 2,
        "results": [
            {
                "title": "Office notebook",
                "url": "https://example.com/products/office-notebook",
                "type": "page",
                "teaser": "A notebook for the office desk",
                "date": "2026-04-15T14:00:00+02:00",
                "pinned": false
            }
        ],
        "facets": [
            {
                "uid": 1,
                "title": "Type",
                "options": [
                    {
                        "tag": "product",
                        "title": "Product",
                        "results": 3,
                        "selected": true
                    }
                ]
            }
        ]
    }

``searchWord``
    The search word ke_search searched for, without words that are too short.

``total`` and ``pages``
    The number of results and of result pages, with the results per page of
    the plugin.

``results``
    The results of the requested page. ``title`` and ``teaser`` are plain
    text, the teaser is cut like in the result list. ``url`` is the absolute
    link of the result list, or ``null`` for a record without one. ``type`` is
    the type of the index record without its file extension, for example
    ``page``, ``news`` or ``file``. ``date`` is the sorting date in ISO 8601,
    or ``null``. ``pinned`` is ``true`` for a
    :ref:`pinned result <pinned-results>`. No other column of the index is sent.

``facets``
    The filters the plugin shows, without its hidden filters, with the options
    it offers: the options with results, and once an option of a filter is
    selected only the selected ones. With :guilabel:`Availability check for
    filter options` set to :guilabel:`no check` in the plugin every option is
    listed. ``results`` counts the results that have the option.

Answers are sent with ``Cache-Control: no-store``. The parameter is excluded
from the cHash. While the endpoint is switched off, and for other methods than
``GET``, the page is rendered as usual. A page without a ke_search plugin, or
whose plugin has no record storage page, answers with status 404.

..  _search-api-plugin:

Which plugin configures the search
==================================

The endpoint uses the first ke_search plugin on the page that the visitor may
see, in the language of the request. A result list that loads its
configuration from a search box takes it from there, like the plugin does.

These options of the plugin apply: the record storage page with its recursion,
the filters, hidden filters and preselected filter options, the sorting,
including the sorting by relevance once there is a search word when visitors
may sort, the results per page and the teaser options.

..  _search-api-access:

Access
======

The page is resolved by TYPO3 first, so a page for a user group answers only
its members, and hidden or scheduled pages are not found. The search follows
the rules of ke_search: only index records in the starting points of the
plugin and in the language of the request or in all languages, only while they
are within their start and end time, and records for a user group only for
logged-in members of that group.

The features of this extension, for example synonyms, pinned results, keywords,
the ranking factor and the semantic results, apply as in the plugin.

Limits
======

*   Date range filters, sorting chosen by the visitor and TypoScript overrides of the
    plugin configuration are not supported yet.
*   Search words are not highlighted, because the answer is plain text.
*   The search statistics of ke_search do not count these searches.
