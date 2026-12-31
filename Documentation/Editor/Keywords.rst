..  _keywords:

========
Keywords
========

Visitors find a page by a word that its text does not contain, and it moves up in
the results. Editors only enter the word as a keyword of the page or news record.

Requirements
============

*   For news records, the extension news (EXT:news).
*   To move results up, the search plugin has to
    :ref:`sort by relevance <ranking-sorting>`.

Set up
======

#.  Check the keywords your pages already have. Many sites have some from search
    engine optimisation, and they count as soon as the feature is on.
#.  Switch the feature on for the site with
    :confval:`setting-boost-keywords-enabled`. It is off by default.
#.  Enter the keywords, separated by commas:

    Pages
        :guilabel:`Keywords` in the metadata tab of a page. Each translation uses
        the keywords of its own page translation, a translation without keywords
        has none.

    News
        :guilabel:`Keywords` of a news record. ke_search already adds them to the
        text of the news, so here they lift the news as well.

#.  Start the indexer. Keywords are stored in the index, so each change takes effect
    after the next indexing run.

A keyword matches like a word of the text: regardless of case, and a keyword with
several words also matches a search for one of them.

Settings
========

*   :confval:`setting-boost-keywords-enabled`: switches keywords on for a site
*   :confval:`setting-boost-keywords-weight`: how much a keyword counts

The relevance of the search word in the keywords is multiplied with this weight and
added to the score, before the :ref:`ranking factor <ranking>` applies.

Limits
======

*   Two full-text indexes for the keywords make the index table of ke_search bigger,
    also while the feature is off.
*   Keywords are only found together with the default search columns of ke_search
    (title, content and hidden content). If another extension changes these columns,
    keywords still lift results, but do not find them on their own, and a warning is
    logged.
*   Until the database schema is updated with ``vendor/bin/typo3 extension:setup``,
    keywords do not find results and, as long as their column is missing, do not lift
    them either. The search itself works like ke_search, and a warning is logged.
