..  _pinned-results:

==============
Pinned results
==============

For some phrases editors know the one right result. A pinned result puts it
first: a search for "application" then starts with the careers page, also if that
page does not contain the word.

Pinning a result
================

#.  Open the :guilabel:`List` module on the folder that stores the search index,
    the starting point of the search plugin.
#.  Create a record :guilabel:`Pinned result`.
#.  Enter one phrase per line in :guilabel:`Search phrases`.
#.  Choose the :guilabel:`Results` in the order they should appear: pages,
    content elements, news (EXT:news) and addresses (EXT:tt_address). Choose the
    records of the default language, their translations are found by themselves.
#.  Optionally choose a language and, in the tab :guilabel:`Access`, a start and
    end time.

Pinned results take effect immediately, no indexing run is needed. The records
have to be in the search index: a content element, for example, only if the
indexer configuration indexes content elements separately.

Pinned results can also be kept in files, see
:ref:`configuration-as-code-pinned-results`.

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
    As for synonym groups, a pinned result applies to searches whose starting
    points contain the page it is stored on, in its language or, with
    :guilabel:`All languages`, in every language. Each site uses its own ones.

How the results change
======================

*   Pinned results come before all others, in every sorting, and are listed
    once, apart from the :ref:`known limits <pinned-results-limits>`. The other
    results keep their order.
*   They are filtered like any other result: visitors only see records they may
    find in the search, in the language of the page, and within their start and
    end time. A pinned result that does not fit a selected filter is not shown.
*   They count in the number of results, the pages and the facets.
*   The result list marks them with "Recommended" after the title, in an element
    with the class ``tx-ximatypo3kesearchextended-pinned``. In your own
    :file:`ResultRow` template, ``{resultrow.pinned}`` tells whether a result is pinned.
*   The :ref:`JSON search <search-api>` returns them with ``"pinned": true``.
*   The :ref:`autocomplete <autocomplete>` suggests them first once the whole
    phrase is typed.
*   :ref:`Most searched pages <most-searched>` counts a phrase for the page
    pinned for it.

Pinned results can be switched off per site with
:confval:`setting-pinned-results-enabled`.

..  note::

    A search with a pinned result runs one more query, which reads the uids of
    all its results. Searches without one only look up the pinned results.

..  _pinned-results-limits:

Known limits
============

*   A search without any sorting marks pinned results, but does not list them
    first.
*   If a pinned page is indexed in several folders that are searched together,
    only one of its entries is pinned. The others can appear below it and count
    in the number of results and the facets.
