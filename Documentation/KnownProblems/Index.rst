..  _known-problems:

==============
Known problems
==============

These limits matter for more than one feature or surprise most often. Each chapter
names the limits of its own feature.

Environment
===========

*   The extension cannot be installed together with ``ke_search_premium``. To switch
    from another add-on, see :ref:`migration-before`.
*   :ref:`Embeddings <embeddings-requirements>` need MariaDB 11.8 or later, MySQL is
    not supported. This also concerns everything built on them: semantic results,
    similar records in the autocomplete and similar pages.
*   Only AiM 0.5 from version 0.5.1 on is supported, see :ref:`installation-ai`.
*   The :ref:`search time with semantic results <hybrid-search-time>` grows with the
    number of index records.
*   :ref:`Word parts <word-parts>` apply to all sites, make the index much bigger and
    searches slower.

Changes that show up later
==========================

*   :ref:`Ranking factors <ranking>` and :ref:`keywords <keywords>` are stored in the
    index and take effect after an indexing run. Ranking factors need a full one.
*   Once :ref:`word parts <word-parts>` are switched on, records are not found at all
    until a full indexing run.
*   The indexer updates neither the vocabulary nor the embeddings. Some
    :ref:`commands <configuration-commands>` have to run after it.
*   Ranking factors, freshness, keywords and word parts change the order only if the
    search plugin :ref:`sorts by relevance <ranking-sorting>`.

..  _protected-content:

Protected content elements
==========================

ke_search can add the text of protected content elements to the public record of a page.
The page indexer does so while its option
:guilabel:`Index content elements with restrictions?` is switched on. The index does not
tell which configuration wrote a record, so these features leave out **all** page records
in the storage folder of such an indexer configuration, for every visitor:

*   :ref:`spelling suggestions <spelling-visibility>`
*   :ref:`search phrases <autocomplete-phrases>` in the autocomplete and
    :ref:`synonym proposals <synonym-proposals>`
*   the :ref:`index export <external-sources-export>` for other installations
*   the sources of :ref:`AI answers <configuration-answer-sources>`
*   similar pages in :ref:`Related pages by content <related-pages>`

When the last such configuration of a folder is switched off, changed, hidden or deleted
in the backend, its records are still in the index. The pages are used again once a full
indexing run has replaced them, an incremental run is not enough. If a save was aborted,
this takes a full run that ends more than an hour later. After a change in a
:ref:`file <configuration-as-code-indexers>`, each page is used again once it is indexed
again.

Personal data and access
========================

*   The command for the embeddings sends the text of **all** index records to the AI
    provider, protected ones included, see :ref:`hybrid-search-data`.
*   The index has the state of the last indexing run. The text of a content element
    that was protected or hidden after it can be
    :ref:`part of an AI answer <configuration-answer-limits>` until the next run.
*   Search phrases are typed by visitors and can contain personal data. No rule
    recognises names of people: read the notes on
    :ref:`search phrases in the autocomplete <autocomplete-phrases>` and on
    :ref:`synonym proposals for searches without results
    <synonym-proposals-zero-results>` before you switch them on.

Several sites and other extensions
==================================

*   Give each site a storage folder of its own.
    :ref:`AI answers <configuration-answers>` cannot tell the records of
    several sites in one folder apart, and two sites with
    :ref:`configuration as code <configuration-as-code>` cannot share a folder.
*   :ref:`Keywords <keywords>` and :ref:`word parts <word-parts>` need the default
    search columns of ke_search. If another extension changes them, a warning is logged.

Search statistics and headless frontends
========================================

*   ke_search stores search phrases without their operators and quotes. A
    :ref:`synonym proposal <synonym-proposals-limits>` can therefore belong to a
    search it would not apply to.
*   The :ref:`JSON search <search-api>` does not support every option of the plugin, and
    its searches are not counted in the statistics.

Reporting a problem
===================

Look into the `open issues
<https://github.com/xima-media/xima-typo3-kesearch-extended/issues>`__ first and
create a new one if yours is missing. Report security issues as described in the
`security policy
<https://github.com/xima-media/xima-typo3-kesearch-extended/blob/main/SECURITY.md>`__.
