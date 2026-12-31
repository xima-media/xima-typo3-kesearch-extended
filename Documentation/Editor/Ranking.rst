..  _ranking:

=======
Ranking
=======

Some results matter more than others: a product page should come before an old
news item about the same product. Editors give such pages more weight, and older
results can lose weight on their own.

..  _ranking-sorting:

Requirements
============

The search plugin has to sort by relevance (:guilabel:`score desc`). Everything on
this page changes the relevance score, and only this sorting uses it. Without a
search word there is no score, and ke_search uses the sorting configured for
searches without a search word.

The ranking factor is on by default. Nothing changes until you set one.

Set up
======

The ranking factor multiplies the relevance score of a result. It is a number
between 0.1 and 10: 1 is neutral, values below 1 move results down. A much better
match still beats a result with a higher factor.

#.  Set the factor in one of these places:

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
        The factors of pages can be kept in version control, see
        :ref:`configuration-as-code-ranking`. On the same page, the file wins over
        the page properties.

#.  Start a full indexing run. The factor is stored in the index and has no effect
    before.

Files stay neutral. With :guilabel:`Apply ranking factor to files` switched on in
the indexer configuration, they rank like the page they are on.

..  _ranking-freshness:

Freshness
---------

With freshness, results lose weight with their age. Add an entry for each index
type of ke_search that should age to :confval:`setting-freshness-types`:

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
kind and wins over ``file``. Types without an entry and results without a date
keep their score. A changed entry takes effect immediately, no indexing run is
needed.

Settings
========

*   :confval:`setting-ranking-factor-enabled`: switches the ranking factor off for a
    site
*   :confval:`setting-freshness-types`: the index types that age, empty by default

How the score is calculated
===========================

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

Together with other features:

*   :ref:`Pinned results <pinned-results>` stay first, whatever their weight or age.
*   With :ref:`word parts <word-parts>`, results that ke_search finds on its own
    stay above those found inside words. Both groups are sorted by their score.
*   :ref:`Semantic results <hybrid-order>` use the ranking factor and freshness in
    every sorting, to choose the added records.
*   Other extensions can change the score as well, see
    :ref:`developer-score-modifiers`.

Limits
======

*   A page has one factor for all its translations, the value of the default
    language.
*   The keyword search finds the same results as before, only their order changes.
    So the number of results and the facets stay the same. With semantic results
    both can change, because other records can be added.
*   A freshness entry with an unknown option, a value out of range or a column that
    does not exist is skipped, and a warning is logged.
