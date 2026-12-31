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
    number of index records, because MariaDB's vector index cannot be used.
*   :ref:`Word parts <word-parts>` apply to all sites. They make the index about
    five times as big and searches slower.

Changes that show up later
==========================

*   :ref:`Ranking factors <ranking>` and :ref:`keywords <keywords>` are stored in the
    index. They take effect after the next full indexing run, like every change of
    the :ref:`word parts <word-parts>`.
*   The indexer updates neither the :ref:`vocabulary <spelling-vocabulary>` nor the
    :ref:`embeddings <embeddings-command>`. Run their commands after every indexing
    run.
*   Ranking factors, keywords, word parts and :ref:`freshness <ranking-freshness>`
    change the order only if the search plugin sorts by relevance. With
    :ref:`semantic results <hybrid>`, the ranking factor and freshness also help to
    choose the added records, in every sorting.

Protected content
=================

*   If a page indexer has :guilabel:`Index content elements with restrictions?`
    switched on, ke_search stores the text of protected content elements in the
    public record of the page. Several features therefore leave out the pages of
    such a folder: :ref:`spelling suggestions <spelling-visibility>`,
    :ref:`search phrases <autocomplete-phrases>` in the autocomplete,
    :ref:`synonym proposals <synonym-proposals-setup>`, the
    :ref:`index export <external-sources-export>`,
    :ref:`AI answers <configuration-answer-sources>` and similar
    :ref:`related pages <related-pages>`.
*   The command for the embeddings sends the text of **all** index records to the AI
    provider, protected ones included, see :ref:`hybrid-search-data`.
*   The index has the state of the last indexing run. The text of a content element
    that was protected or hidden after it can be
    :ref:`part of an AI answer <configuration-answer-sources>` until the next run.
*   Search phrases are typed by visitors and can contain personal data. No rule
    recognises names of people: read the notes on
    :ref:`search phrases in the autocomplete <autocomplete-phrases>` and on
    :ref:`synonym proposals for searches without results
    <synonym-proposals-zero-results>` before you switch them on.

Several sites and other extensions
==================================

*   Give each site a storage folder of its own.
    :ref:`AI answers <configuration-answer-sources>` cannot tell the records of
    several sites in one folder apart, and two sites with
    :ref:`configuration as code <configuration-as-code>` cannot share a folder.
*   If another extension changes the columns ke_search searches,
    :ref:`keywords <keywords>` no longer find results on their own and
    :ref:`word parts <word-parts>` are not searched. A warning is logged.

Search statistics and headless frontends
========================================

*   ke_search stores search phrases without their operators and quotes. A
    :ref:`synonym proposal <synonym-proposals-setup>` can therefore belong to a
    search it would not apply to.
*   The :ref:`JSON search <search-api-plugin>` supports no date range filters, no
    sorting chosen by the visitor and no TypoScript overrides of the plugin. Its
    searches are not counted in the statistics.

Reporting a problem
===================

Look into the `open issues
<https://github.com/xima-media/xima-typo3-kesearch-extended/issues>`__ first and
create a new one if yours is missing. Report security issues as described in the
`security policy
<https://github.com/xima-media/xima-typo3-kesearch-extended/blob/main/SECURITY.md>`__.
