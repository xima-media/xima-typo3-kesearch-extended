..  _pinned-results:

==============
Pinned results
==============

For some searches editors know the one right result. A pinned result puts it
first: a search for "application" then starts with the careers page, also if that
page does not contain the word.

..  figure:: /Images/PinnedResult.png
    :alt: Result list with the page "Contact", marked as recommended

    The page pinned for "opening hours", which does not contain these words

Requirements
============

The pinned records have to be in the search index. A content element, for example,
is only there if the indexer configuration indexes content elements separately.

Set up
======

#.  Open the :guilabel:`Records` module (:guilabel:`List` in TYPO3 13) on the
    folder that stores the search index, the starting point of the search
    plugin.
#.  Create a record :guilabel:`Pinned result`.
#.  Enter one phrase per line in :guilabel:`Search phrases`.
#.  Choose the :guilabel:`Results` in the order they should appear: pages,
    content elements, news (EXT:news) and addresses (EXT:tt_address). Choose the
    records of the default language, their translations are found by themselves.
#.  Optionally choose a language and, in the tab :guilabel:`Access`, a start and
    end time.

Pinned results take effect immediately, no indexing run is needed.

They can also be kept in files, see :ref:`configuration-as-code-pinned-results`.

Settings
========

*   :confval:`setting-pinned-results-enabled`: switches pinned results off for a site.
    They are on by default.

Which searches match
====================

Phrase
    The search has to be the whole phrase. Case, additional spaces, quotes, a
    leading ``+`` and a trailing ``*`` do not matter. "job application" does not
    match the phrase "application", and neither does a search that excludes a
    word with ``-``.

Synonyms
    If :ref:`synonyms <synonyms>` are on, a search also matches with a term of a
    synonym group in place of another. Results pinned for the phrase as typed
    come first.

Short words
    A phrase can be shorter than the minimum search word length of ke_search
    (:guilabel:`searchWordLength`, 4 by default). Such a search shows only the
    pinned results, unless a synonym of the phrase finds more.

Starting points and language
    A pinned result applies to searches whose starting points contain the page it is
    stored on, so each site uses its own ones. It applies in its language or, with
    :guilabel:`All languages`, in every language.

How the results change
======================

*   Pinned results come before all others, in every sorting, and are listed
    once, also if several of the searched folders index them. The other results
    keep their order.
*   They count in the number of results, the pages and the facets.
*   The result list marks them with "Recommended" after the title. To change this,
    see :ref:`templates`.
*   The :ref:`JSON search <search-api>` returns them with ``"pinned": true``.
*   The :ref:`autocomplete <autocomplete>` suggests them first once the whole
    phrase is typed.
*   :ref:`Most searched pages <most-searched>` counts a phrase for the page
    pinned for it.

Limits
======

*   Pinned results are filtered like any other result: visitors only see records they
    may find in the search, in the language of the page, and within their start and
    end time. A pinned result that does not fit a selected filter is not shown.
*   A search with a pinned result runs one more query, which reads the uids of
    all its results. Searches without one only look up the pinned results.
