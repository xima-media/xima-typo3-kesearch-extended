..  _hybrid:

================
Semantic results
================

Visitors also find pages that describe the same thing in other words. A search for
"laptop" then lists a page that only speaks of portable computers, without a synonym
group. The results by word all stay in the list.

This is the first chapter on the semantic search. The others are about the
:ref:`embeddings <embeddings>` it needs and about its :ref:`costs and privacy
<hybrid-search>`.

..  _hybrid-requirements:

Requirements
============

*   The :ref:`site set <configuration-site-set>` ``xima/kesearch-extended``.
*   :ref:`AiM <installation-ai>` with a provider that offers embeddings, for example a
    local model. An embedding is a list of numbers that stands for the meaning of a text.
*   MariaDB 11.8 or later. MySQL is not supported.

..  _hybrid-setup:

Set up
======

#.  Choose a provider that may process your indexed content and what visitors search
    for, see :ref:`hybrid-search-data`.
#.  Enter its model in the :ref:`extension configuration <configuration-extension>`:
    :confval:`extconf-aim-provider`, :confval:`extconf-embedding-model` and
    :confval:`extconf-embedding-dimensions`.
#.  :ref:`Calculate the embeddings <embeddings-command>`, now and after every indexing
    run.
#.  Switch the semantic results on:

    ..  code-block:: yaml
        :caption: config/sites/my-site/settings.yaml

        kesearchExtended:
          hybrid:
            enabled: true

#.  Search for something your pages describe in other words. If records without any
    relation appear, :ref:`measure <hybrid-search-measuring>` a maximum distance.

Settings
========

*   :confval:`setting-hybrid-enabled`: switches semantic results on for a site
*   :confval:`setting-hybrid-semantic-results`: how many records are added at most
*   :confval:`extconf-semantic-max-distance`: how far a record may be from the search
*   :confval:`extconf-visitor-requests-per-minute` and
    :confval:`extconf-visitor-requests-per-day`: limits for the requests of visitors

..  _hybrid-results:

Which records are added
=======================

Every search also asks the AI provider for the embedding of the search word. The records
closest to it are added. They are chosen with the same conditions as the keyword results:
starting points, language, preselected filter options, the date filter, the user groups
of the visitor and start and end time. Records the visitor may not see are never
added, even if their embedding is the closest.

Filter options the visitor selects narrow the added records like the keyword
results, but do not choose others: the count of a filter option shows the
number of results a click on it returns. The number of results and the counts of
the filter options include the added records.

..  _hybrid-order:

Order
=====

Sorted by relevance, both lists are merged by rank (reciprocal rank fusion): a
record found by the keyword search and by meaning comes first, then the best
of either list. The keyword list is ranked by its score including the
:ref:`ranking factor <ranking>`, :ref:`keywords <keywords>` and
:ref:`freshness <ranking-freshness>`. Keyword results below the 200 best follow by
score.

Any other sorting, for example by date, stays as chosen and includes the added
records.

The ranking factor and freshness also weight the similarity by which the records are
chosen, in every sorting. Freshness leaves a negative similarity as it is.

..  _hybrid-search-off:

Going back to the keyword search
================================

*   **Per site:** switch off :confval:`setting-hybrid-enabled` and
    :confval:`setting-autocomplete-semantic-enabled`. The next search sends
    nothing to the provider and returns the keyword results only, the
    embeddings stay.
*   **For all visitors at once:** set
    :confval:`extconf-visitor-requests-per-day` to ``0``.
*   **No more embeddings:** remove the scheduler task of
    ``kesearch-extended:embeddings``. To delete the stored ones, see
    :ref:`embeddings-delete`.
*   **Remove AiM:** ``composer remove b13/aim``. All other features keep
    working, the status report names the missing package.

Limits
======

*   The keyword results answer alone while there are no embeddings, when a
    :ref:`visitor limit <configuration-visitor-queries>` is reached or the provider
    fails.
*   Each search waits for the provider, and the
    :ref:`search time <hybrid-search-time>` grows with the size of the index.
*   The added records contain no search word in most cases, so ke_search highlights
    nothing in their teaser.
