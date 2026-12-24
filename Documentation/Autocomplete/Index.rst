..  _autocomplete:

============
Autocomplete
============

While visitors type into the search field, the autocomplete endpoint suggests
titles of indexed content together with their link. It uses only the search
index of ke_search and needs no further package.

..  _autocomplete-setup:

Switching it on
===============

Autocomplete is off by default. Switch it on per site in the
:ref:`site settings <configuration-site-settings>` and enter the pages that
hold the search index of the site, usually the storage folders of the indexer
configurations:

..  code-block:: yaml
    :caption: config/sites/my-site/settings.yaml

    kesearchExtended:
      autocomplete:
        enabled: true
        startingPoints: '20'

Without starting points the endpoint answers with an empty list.

..  _autocomplete-request:

Requesting suggestions
======================

Add the parameter ``tx_ximatypo3kesearchextended_autocomplete`` with the typed
text to any page URL of the site, for example to the search page:

..  code-block:: text

    https://example.com/search?tx_ximatypo3kesearchextended_autocomplete=note

The answer is JSON:

..  code-block:: json

    {
        "records": [
            {
                "title": "Notebook fair",
                "type": "page",
                "url": "https://example.com/news/fair"
            },
            {
                "title": "Travel notebook",
                "type": "page",
                "url": "https://example.com/products/notebook"
            }
        ],
        "phrases": []
    }

The URL of the page decides the site and the language. ``type`` is the type of
the index record, for example ``page``, ``news`` or ``file:pdf``. ``url`` is
the link of the result list of ke_search. ``phrases`` lists
:ref:`frequent search phrases <autocomplete-phrases>` and stays empty while
they are switched off.

The parameter is excluded from the cHash, so the request also works with
``[FE][cacheHash][enforceValidation]``. While autocomplete is switched off, the
page is rendered as usual.

..  _autocomplete-matching:

Which titles are suggested
==========================

A title is suggested if it starts with the typed text, or if the text follows a
space in the title. Shorter titles come first, and a title appears only once.

Suggestions follow the same rules as the search of ke_search: only index
records in the starting points and in the language of the request or in all
languages, and only while they are within their start and end time. Records
for a user group are suggested only to logged-in members of that group.
Answers are sent with ``Cache-Control: no-store``.

The typed text has to be at least
:confval:`kesearchExtended.autocomplete.minLength <setting-autocomplete-min-length>`
and at most 100 characters long. Longer input gets an empty list.

..  _autocomplete-phrases:

Frequent search phrases
=======================

The endpoint can also suggest what other visitors searched for. Activating such
a phrase fills the search field instead of opening a page. Search phrases can
contain personal data, and the search statistics of ke_search do not know the
user group of a visitor. That is why this is off by default and a phrase has
to pass every check below:

*   It starts with the typed text.
*   It was searched on at least as many different days as set in
    :confval:`minDays <setting-autocomplete-phrases-min-days>`,
    and never on just one. ke_search records a search for every
    result page, so the number of searches alone would let a single visitor
    reach the minimum by browsing the results. The first and the last search
    also have to lie at least one day less than that apart, so a visit around
    midnight does not count twice.
*   It was searched in the language of the request with a search plugin whose
    first starting point is one of the autocomplete starting points. ke_search
    stores that page with each search.
*   An anonymous visitor finds at least one index record in the starting points
    and in the language of the request whose title or content contains every
    word of the phrase. Words shorter than the minimum word length of ke_search
    are ignored, like in its search. Records for a user group or outside their
    start and end time do not count.
*   It contains no entry of the
    :confval:`blocklist <setting-autocomplete-phrases-blocklist>`.

Phrases searched on more days come first. The search plugin collects the
phrases only with :guilabel:`Count search phrases in statistic tables?`
switched on. The extension adds an index to the statistics table, so update the
database schema after installing it.

..  code-block:: yaml
    :caption: config/sites/my-site/settings.yaml

    kesearchExtended:
      autocomplete:
        enabled: true
        startingPoints: '20'
        phrases:
          enabled: true
          minDays: 5
          blocklist:
            - 'example word'

..  code-block:: json

    {
        "records": [],
        "phrases": ["notebook fair", "notebook repair"]
    }
