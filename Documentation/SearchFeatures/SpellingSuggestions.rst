..  _spelling:

====================
Spelling suggestions
====================

When a search finds nothing, the result list offers the search phrase with
misspelled words corrected, for example :samp:`Did you mean Notebook?` for
:samp:`Notebok`. The link searches again for the corrected phrase. The words come
from a vocabulary built from the search index of ke_search.

..  figure:: /Images/Spelling.png
    :alt: Result page without results that offers a corrected search phrase as a link

    A corrected search phrase in the demo shop

..  _spelling-setup:

Switching it on
===============

#.  Build the vocabulary after the indexer, see below.
#.  Switch the suggestions on per site in the
    :ref:`site settings <configuration-site-settings>`:

    ..  code-block:: yaml
        :caption: config/sites/my-site/settings.yaml

        kesearchExtended:
          spelling:
            enabled: true

The result list looks words up in the starting points of its plugin and in the
language of the page. The suggestion is added to the text for no results, in
an element with the class ``tx-ximatypo3kesearchextended-spelling``. The text
is in :file:`Resources/Private/Language/locallang_spelling.xlf`.

..  _spelling-vocabulary:

Building the vocabulary
=======================

ke_search has no hook at the end of indexing, so a command of its own builds
the vocabulary:

..  code-block:: bash

    vendor/bin/typo3 kesearch-extended:vocabulary

Run it after every indexing run, for example as a second task
:guilabel:`Execute console commands` in the scheduler right after the indexer
task. Each run replaces the whole vocabulary in one database transaction, so it
can run as often as needed, words of deleted content disappear, and searches
never see a half-built vocabulary.

The vocabulary holds the words of the title, the content and the hidden content
of each index record, the fields ke_search searches, per storage folder and
language. Words shorter than the minimum search word length of ke_search are
left out.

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
*   The page indexer of ke_search can add the text of protected content
    elements to the public record of the page (option
    :guilabel:`Index content elements with restrictions?`). Page records in the
    storage folder of such an indexer configuration are left out completely,
    because the index does not tell which configuration wrote a record. When
    an editor switches off, changes, hides or deletes the last such
    configuration of a folder, its records are still in the index. The words of
    the folder return once a full indexing run has replaced them and the
    vocabulary is rebuilt, an incremental run is not enough. If a save was
    aborted, this takes a full run that ends more than an hour later. After a
    change in a :ref:`file <configuration-as-code-indexers>`, the words of each
    page return once it is indexed again.

..  _spelling-matching:

How words are corrected
=======================

Only words that are not in the vocabulary are replaced, each by the closest
word: one inserted, deleted, replaced or swapped letter for words up to five
letters, two for longer words. The first letter has to be right or swapped with
the second one, which keeps the lookup fast. Among equally close words, the one
found in more records wins. The first letter keeps the case the visitor typed.
If no word changes, nothing is suggested, and neither for a phrase of more than
ten words. The corrected phrase is not searched in advance, so in rare cases a
phrase of several words still finds nothing.

..  _spelling-performance:

Run time
========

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
