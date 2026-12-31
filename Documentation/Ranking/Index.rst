..  _ranking:

=======
Ranking
=======

A ranking factor multiplies the relevance score of a result. Results of one kind
can rank above others, for example product pages above news. A much better match
still beats a result with a higher factor.

The factor is a number between 0.1 and 10. 1 is neutral, values below 1 move
results down.

Setting the factor
==================

Indexer configuration
    :guilabel:`Ranking factor` applies to every result of the configuration.

    ..  figure:: /Images/IndexerConfigurationRanking.png
        :alt: Ranking fields of an indexer configuration in the backend form

        The ranking fields of an indexer configuration

Pages
    :guilabel:`Search ranking factor` in the search tab replaces the factor of
    the indexer configuration for the page and its subpages. Without a value
    (:guilabel:`Set value` unchecked), the page inherits the value of its parent
    pages.

Configuration files
    The factors of pages can be kept in version control instead, see
    :ref:`configuration-as-code-ranking`. On the same page, the file wins over
    the page properties.

Files
    Files stay neutral. With :guilabel:`Apply ranking factor to files` enabled in
    the indexer configuration, they rank like the page they are on.

The value of the default language applies to all translations of a page.

..  important::

    The factor is stored in the index. Changes take effect after the next
    indexing run.

When the factor applies
=======================

The factor changes the score, so the plugin has to sort by relevance
(:guilabel:`score desc`). Without a search word there is no score, and ke_search
uses the sorting configured for searches without a search word.

With :ref:`semantic results <hybrid>`, the factor also helps to choose which
records are added to the keyword results, in every sorting.

The factor can be switched off per site with
:confval:`setting-ranking-factor-enabled`.

..  _ranking-freshness:

Freshness
=========

Old news and past events can rank as high as current ones. With
:confval:`setting-freshness-types`, results lose weight with their age. The
setting is empty by default, which leaves every score as it is.

Each entry names an index type of ke_search and how fast its results age:

..  code-block:: yaml
    :caption: config/sites/my-site/settings.yaml

    kesearchExtended.freshness.types:
      - 'news half-life=180'
      - 'file half-life=730 minimum=0.5'
      - 'event half-life=30 minimum=0.1 date=event_start'

``half-life``
    Days after which a result has half its weight, from 1 to 99999. Required.

``minimum``
    The factor that old results never fall below, from 0 to 1. By default 0.25.

``date``
    The column of the index table with the date as a timestamp. By default
    ``sortdate``, which ke_search fills with the date of a news record, the last
    change of a page or the modification time of a file. An indexer of your own
    can fill another column of the type ``INT`` or ``BIGINT``, for example with
    the start of an event.

``file`` applies to files of every kind. An entry like ``file:pdf`` applies to one
kind and wins over ``file``. Types without an entry keep their score.

Formula
-------

..  code-block:: text

    age     = days since the date, 0 if the date is in the future
    factor  = max(minimum, 0.5 ^ (age / half-life))
    score   = (score of ke_search + keywords) * ranking factor * factor

With ``half-life=180 minimum=0.25``:

=====================  ======
Age                    Factor
=====================  ======
today or in future     1
90 days                0.71
180 days               0.5
360 days and older     0.25
=====================  ======

A result without a date keeps its score.

With other features
-------------------

*   The factor changes the order only in the sorting by relevance, like the
    ranking factor.
*   :ref:`Pinned results <pinned-results>` stay first, however old they are.
*   With :ref:`word parts <word-parts>`, results that ke_search finds on its own
    stay above those found inside words. Both groups are sorted by freshness.
*   With :ref:`semantic results <hybrid>`, the factor has two effects. In every
    sorting it helps to choose which records are added, because the nearest ones
    are chosen by their weighted similarity. In the sorting by relevance it also
    weights both lists before they are merged.
*   The keyword search finds the same results, so their number and the facets stay
    the same. With semantic results both can change, because other records can be
    added.

An entry with an unknown option, a value out of range or a column that does not
exist is skipped, and a warning is logged. The change of a setting takes effect
immediately, no indexing run is needed.

Other extensions
================

Other extensions can change the score as well, see
:ref:`developer-score-modifiers`.
