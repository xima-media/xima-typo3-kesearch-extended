..  _word-parts:

==========
Word parts
==========

ke_search finds a search word where a word starts with it: "burg" finds
"Burgführung", but not "Hamburg". With word parts, it also finds words that
contain the search word, which helps with compound words.

Results that ke_search finds on its own stay above the results found by word
parts, in their own order. The :ref:`ranking factor <ranking>` and the
:ref:`keywords boost <keywords>` keep weighting each group. The score only
changes the order when the plugin sorts by relevance (:guilabel:`score desc`).

With :guilabel:`Highlight search word in result preview` of the plugin, the search words are
highlighted inside words as well.

Switching word parts on
=======================

Word parts change the index shared by all sites, so they are switched on in the
extension configuration with :confval:`extconf-word-parts`. Then run a full
indexing run: records indexed before are not found until they are indexed
again.

..  important::

    The search finds records only by their word parts while the setting is on.
    Run a full indexing run after every change of the setting, of the
    :confval:`keywords boost <setting-boost-keywords-enabled>` of a site, after
    moving a storage folder to another site, and after installing or updating
    the extension.

Switched off, no word parts are stored. A full indexing run after switching off
empties the stored ones, until then they stay unused.

What is stored
==============

Every index record gets a column with its title, content, hidden content and,
where the site of its storage folder has the keywords boost switched on, its
keywords. The column also holds the end of every word with at least four
letters, "amburg", "mburg" and "burg" for "Hamburg". Search words need at least
four letters as well, like the default of ke_search.

The column has a full-text index of its own. Index table and full-text indexes
grow about fivefold, and storing the records takes about five times as long. In
a measurement with 10 000 records, a search took about 10 times as long as
without word parts, 355 instead of 35 milliseconds.

Limits
======

*   A search word with a minus excludes the records that contain it inside a
    word too.
*   Keywords count where the site of the storage folder of an index record has
    the :confval:`keywords boost <setting-boost-keywords-enabled>` switched on.
    A search whose site has another keywords boost setting than the site of
    one of its storage folders runs without word parts, and a warning is
    logged. A storage folder outside any site counts as keywords boost off.
*   The highlighting of ke_search at the beginning of a word can keep a search
    word inside the same word from being highlighted.
*   Word parts are only searched together with the default search columns of
    ke_search, with or without the keywords. If another extension changes these
    columns, the search stays as it is and a warning is logged.
*   The column and its full-text index are added by
    ``vendor/bin/typo3 extension:setup``. Until then, word parts are neither
    stored nor searched.
