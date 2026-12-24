..  _keywords:

========
Keywords
========

Keywords lift a result for the terms an editor has chosen. A search for a
keyword also finds the page or news when the term is not part of its text.

The feature is off by default, because many sites already have keywords from
search engine optimisation. Switch it on per site with
:confval:`setting-boost-keywords-enabled`.

Which keywords are used
=======================

Pages
    :guilabel:`Keywords` in the metadata tab of a page. Each translation uses
    the keywords of its own page translation, a translation without keywords has
    none.

News
    :guilabel:`Keywords` of a news record of the news extension, if it is
    installed. ke_search adds them to the text of the news already, so they lift
    the news here as well.

Several keywords are separated by commas. A keyword matches like a word of the
text: regardless of case, and a keyword with several words also matches a
search for one of them.

..  important::

    The keywords are stored in the index. Changes take effect after the next
    indexing run.

The extension adds two full-text indexes for the keywords to the index table of
ke_search, which make the table bigger, also while the feature is off.

How a keyword changes the score
===============================

The relevance of the search word in the keywords is multiplied with
:confval:`setting-boost-keywords-weight` and added to the score, the same way
ke_search adds the relevance in the title. The :ref:`ranking factor <ranking>`
then multiplies the boosted score.

The score only changes the order when the plugin sorts by relevance
(:guilabel:`score desc`).

Keywords are only found together with the default search columns of ke_search
(title, content and hidden content). If another extension changes these columns,
keywords still lift results, but do not find them on their own, and a warning is
logged.

Index tables from before the installation
=========================================

The keywords column gets the collation of the ke_search columns, also when it is
added to an existing index table, so the full-text index over all of them can be
created. Run ``vendor/bin/typo3 extension:setup`` after installing or updating
the extension, see :ref:`installation`.

Until the database schema has been updated, keywords do not find results and,
as long as their column is missing, do not lift them either. The search itself
works like ke_search, and a warning is logged.
