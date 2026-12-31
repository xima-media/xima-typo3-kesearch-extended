..  _hybrid:

================
Semantic results
================

A keyword search misses pages that describe the same thing in other words.
With :confval:`setting-hybrid-enabled`, every search also asks the AI provider
for the embedding of the search word and adds the records closest in meaning
to the keyword results.

..  _hybrid-requirements:

Requirements
============

*   The :ref:`embeddings <embeddings>` of the index, calculated by the command
    ``kesearch-extended:embeddings`` after every indexing run.
*   The site set of this extension with :confval:`setting-hybrid-enabled`
    switched on.

Without them, or when a :ref:`visitor limit <configuration-visitor-queries>` is
reached or the provider fails, the search answers with the keyword results
alone.

..  _hybrid-results:

Which records are added
=======================

The :confval:`setting-hybrid-semantic-results` records closest in meaning are
added, optionally only up to :confval:`extconf-semantic-max-distance`. They are
chosen with the same conditions as the keyword results: starting points,
language, preselected filter options, the date filter, the user groups of the
visitor and start and end time. Records the visitor may not see are never
added, even if their embedding is the closest.

The :ref:`ranking factor <ranking>` and :ref:`freshness <ranking-freshness>`
weight the similarity by which these records are chosen, also when the results
are not sorted by relevance.

Filter options the visitor selects narrow the added records like the keyword
results, but do not choose others: the count of a filter option shows the
number of results a click on it returns.

Every keyword result stays in the list. The number of results and the counts of
the filter options include the added records.

..  _hybrid-order:

Order
=====

Sorted by relevance, both lists are merged by rank (reciprocal rank fusion): a
record found by the keyword search and by meaning comes first, then the best
of either list. The keyword list is ranked by its score including the
:ref:`ranking factor <ranking>`, :ref:`keywords <keywords>` and
:ref:`freshness <ranking-freshness>`, the semantic list by its similarity times
the ranking factor and the freshness factor. Freshness leaves a negative
similarity as it is. Keyword results below the 200 best follow by score.

Any other sorting, for example by date, stays as chosen and includes the added
records.

The added records contain no search word in most cases, so ke_search highlights
nothing in their teaser.

..  _hybrid-operation:

Operation
=========

*   Each search sends the search word to the AI provider once, as typed, but only
    while there are embeddings for the starting points, the language and the
    configured model of the site. Before the first run of the command, after a
    model change or when the site's pages are not embedded, no request is made and
    the keyword results answer alone. Choose a provider that may process what
    visitors search for.
*   The added records are found by comparing the search with every permitted
    chunk, because MariaDB's vector index cannot be combined with the conditions
    of the search. The time this takes grows with the number of index records.
*   Switching :confval:`setting-hybrid-enabled` off returns to the keyword
    search immediately; the stored embeddings stay.

Costs, measured search times and the way back are described in
:ref:`hybrid-search`.
