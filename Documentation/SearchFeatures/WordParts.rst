..  _word-parts:

==========
Word parts
==========

Visitors find words inside other words: "burg" finds "Hamburg", which helps with
compound words. Without this feature, ke_search only finds words that start with the
search word, like "Burgführung".

Requirements
============

The column for the word parts and its full-text index, which
``vendor/bin/typo3 extension:setup`` adds. Until then, word parts are neither stored nor
searched.

Set up
======

#.  Switch on :confval:`extconf-word-parts` in the extension configuration. Word parts
    change the index shared by all sites, so there is no setting per site.
#.  Start a full indexing run right away.

..  important::

    While the setting is on, the search finds records only by their word parts. Records
    indexed before you switched it on are **not found at all** until they are indexed
    again.

    So start a full indexing run as well after every change of the
    :confval:`keywords boost <setting-boost-keywords-enabled>` of a site, after
    moving a storage folder to another site, and after installing or updating
    the extension.

Switched off, the search does not use word parts any more. The next full indexing run
empties the stored ones.

Settings
========

*   :confval:`extconf-word-parts`: switches word parts on for all sites

How the results change
======================

Results that ke_search finds on its own stay above the results found by word
parts, in their own order, if the plugin :ref:`sorts by relevance <ranking-sorting>`.
The :ref:`ranking factor <ranking>` and the :ref:`keywords boost <keywords>` keep
weighting each group.

With :guilabel:`Highlight search word in result preview` of the plugin, the search words
are highlighted inside words as well.

What is stored
==============

Every index record gets a column with its title, content, hidden content and,
where the site of its storage folder has the keywords boost switched on, its
keywords. The column also holds the end of every word with at least four
letters, "amburg", "mburg" and "burg" for "Hamburg".

Limits
======

*   Index table and full-text indexes grow about fivefold, and storing the records takes
    about five times as long. In a measurement with 10,000 records, a search took about
    10 times as long as without word parts, 355 instead of 35 milliseconds.
*   Search words need at least four letters, like the default of ke_search.
*   A search word with a minus excludes the records that contain it inside a
    word too.
*   A search whose site has another keywords boost setting than the site of
    one of its storage folders runs without word parts, and a warning is
    logged. A storage folder outside any site counts as keywords boost off.
*   The highlighting of ke_search at the beginning of a word can keep a search
    word inside the same word from being highlighted.
*   Word parts are only searched together with the default search columns of
    ke_search, with or without the keywords. If another extension changes these
    columns, the search stays as it is and a warning is logged.
