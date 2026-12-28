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

The factor can be switched off per site with
:confval:`setting-ranking-factor-enabled`.

Other extensions can change the score as well, see
:ref:`developer-score-modifiers`.
