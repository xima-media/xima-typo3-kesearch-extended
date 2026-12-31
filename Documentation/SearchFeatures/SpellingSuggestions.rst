..  _spelling:

====================
Spelling suggestions
====================

When a search finds nothing because of a typing error, visitors get a link with the
corrected words, for example :samp:`Did you mean Notebook?` for :samp:`Notebok`. One
click searches again.

..  figure:: /Images/Spelling.png
    :alt: Result page without results that offers a corrected search phrase as a link

    A corrected search phrase in the demo shop

Requirements
============

*   The :ref:`site set <configuration-site-set>` ``xima/kesearch-extended``.
*   A vocabulary, the list of the words in the search index. A command builds it after
    every indexing run.

..  _spelling-setup:

Set up
======

#.  :ref:`Build the vocabulary <spelling-vocabulary>`.
#.  Switch the suggestions on in the :ref:`site settings <configuration-site-settings>`:

    ..  code-block:: yaml
        :caption: config/sites/my-site/settings.yaml

        kesearchExtended:
          spelling:
            enabled: true

The suggestion is added to the text for no results. Its text is in
:file:`Resources/Private/Language/locallang_spelling.xlf`, its CSS class in
:ref:`templates`.

..  _spelling-vocabulary:

Building the vocabulary
-----------------------

..  code-block:: bash

    vendor/bin/typo3 kesearch-extended:vocabulary

Run it :ref:`after every indexing run <configuration-commands>`. Each run replaces the
whole vocabulary in one database transaction, so words of deleted content disappear, and
searches never see a half-built vocabulary.

The vocabulary holds the words of the title, the content and the hidden content
of each index record, the fields ke_search searches, per storage folder and
language.

Settings
========

*   :confval:`setting-spelling-enabled`: switches the suggestions on for a site

..  _spelling-matching:

How words are corrected
=======================

The result list looks words up in the starting points of its plugin and in the
language of the page. Only words that are not in the vocabulary are replaced, each by
the closest word: one inserted, deleted, replaced or swapped letter for words up to five
letters, two for longer words. Among equally close words, the one found in more records
wins. The first letter keeps the case the visitor typed.

..  _spelling-visibility:

Only public words
=================

A suggestion must not reveal content a visitor may not see. The command
therefore only takes records an anonymous visitor may find at that moment:

*   Records with a user group are left out, also for logged-in visitors.
*   Records whose start time lies in the future are left out until a run after
    that time.
*   Expired records are left out. A word keeps the latest end time of its
    records and is no longer suggested after it, even before the next run.
*   Page records of a folder with :ref:`protected content elements <protected-content>`
    are left out. Their words return with the first run of the command after these pages
    are used again.

Limits
======

*   The first letter has to be right or swapped with the second one, which keeps the
    lookup fast.
*   Words shorter than the minimum search word length of ke_search are not in the
    vocabulary.
*   A phrase of more than ten words gets no suggestion.
*   The corrected phrase is not searched in advance, so in rare cases a phrase of several
    words still finds nothing.

..  _spelling-performance:

Run time
--------

Measured in DDEV with TYPO3 14.3, PHP 8.3 and MariaDB 10.11 on a VPS with four
cores, three runs each. The index records were generated, each with 300 words
from a pool of 30,000 words per language:

..  list-table::
    :header-rows: 1

    *   -   Index records
        -   Words in the vocabulary
        -   Command run time
        -   Peak memory
    *   -   10,000
        -   60,135
        -   7 to 8 seconds
        -   44 MB
    *   -   50,000
        -   60,135
        -   20 to 21 seconds
        -   44 MB

The run time grows with the number of index records, the memory with the
number of different words. The command prints its run time, so it can be
checked on the real index.

Correcting one word against this vocabulary took 8 ms in the median and at most
39 ms. This only happens when a search finds nothing.
