..  _introduction:

============
Introduction
============

What does it do?
================

`ke_search <https://extensions.typo3.org/extension/ke_search>`__ is a faceted
search for TYPO3. This extension adds what editors and visitors often miss in it:

*   Editors put the right result first, connect terms that mean the same and see
    which searches find nothing.
*   Visitors get suggestions while they type, corrected search phrases and, if you
    want it, results by meaning and answers from an AI model.
*   Integrators keep the search configuration in version control and check
    important searches with every deployment.

Plugins, indexers and filters stay those of ke_search. Installing the extension
does not change any search result, and every feature can be switched off on its
own.

..  _introduction-features:

Features and what they need
===========================

"Nothing extra" means: TYPO3, ke_search and this extension are enough, see the
:ref:`requirements <installation>`. `AiM <https://packagist.org/packages/b13/aim>`__
is an extension that connects TYPO3 with AI providers, see :ref:`installation-ai`.

For editors
-----------

..  list-table::
    :header-rows: 1
    :widths: 25 50 25

    *   -   Feature
        -   What it does
        -   Needs
    *   -   :ref:`Ranking factor <ranking>`
        -   Weights results per indexer configuration, page and subpages
        -   Nothing extra
    *   -   :ref:`Freshness <ranking-freshness>`
        -   Lets old results lose weight, per index type
        -   Nothing extra
    *   -   :ref:`Synonyms <synonyms>`
        -   Finds pages that use another term for the search word
        -   Nothing extra
    *   -   :ref:`Synonym proposals <synonym-proposals>`
        -   Lets AI propose synonym groups, editors review them
        -   AiM
    *   -   :ref:`Pinned results <pinned-results>`
        -   Puts the right result first for a search phrase
        -   Nothing extra
    *   -   :ref:`Keywords <keywords>`
        -   Finds and lifts pages and news by their keywords
        -   Nothing extra
    *   -   :ref:`Most searched pages <most-searched>`
        -   Links the pages searches lead to most often
        -   Nothing extra
    *   -   :ref:`Related pages <related-pages>`
        -   Links pages chosen by editors, then those closest in content
        -   Nothing extra for editorial links. AiM, MariaDB 11.8 and the
            :ref:`embeddings <embeddings-command>` for similar pages
    *   -   :ref:`Searches without results <zero-results>`
        -   Lists the phrases that found nothing in a backend module
        -   Nothing extra

For the search
--------------

..  list-table::
    :header-rows: 1
    :widths: 25 50 25

    *   -   Feature
        -   What it does
        -   Needs
    *   -   :ref:`Autocomplete <autocomplete>`
        -   Suggests titles and frequent search phrases while visitors type
        -   Nothing extra. AiM, MariaDB 11.8 and the
            :ref:`embeddings <embeddings-command>` for :ref:`records similar in
            meaning <autocomplete-semantic>`
    *   -   :ref:`Spelling suggestions <spelling>`
        -   Offers a corrected search phrase when a search finds nothing
        -   No other package, but the :ref:`vocabulary <spelling-vocabulary>`, built
            by a command after every indexing run
    *   -   :ref:`Word parts <word-parts>`
        -   Finds search words inside words, "burg" finds "Hamburg"
        -   No other package, but a full indexing run after switching it on
    *   -   :ref:`JSON search <search-api>`
        -   Returns results and facets of a plugin to headless frontends
        -   Nothing extra
    *   -   :ref:`External sources <external-sources>`
        -   Indexes another TYPO3 installation or the pages of a sitemap
        -   Nothing extra, this extension also on the other TYPO3 installation
    *   -   :ref:`Search expectations <expectations>`
        -   Checks that important searches still find their page
        -   Nothing extra
    *   -   :ref:`Configuration as code <configuration-as-code>`
        -   Keeps the search configuration as YAML files
        -   Nothing extra

With AI
-------

..  list-table::
    :header-rows: 1
    :widths: 25 50 25

    *   -   Feature
        -   What it does
        -   Needs
    *   -   :ref:`Semantic results <hybrid>`
        -   Adds the records closest in meaning to the keyword results
        -   AiM and MariaDB 11.8, and the :ref:`embeddings <embeddings-command>`,
            calculated by a command after every indexing run
    *   -   :ref:`AI answers <configuration-answers>`
        -   Answers a question from the search results, with links to the sources
        -   AiM

MariaDB 11.8 stands for this version or a later one.

Screenshots
===========

..  figure:: /Images/PinnedResult.png
    :alt: Result list with the page "Contact", marked as recommended

    A :ref:`pinned result <pinned-results>`: the page does not contain the
    searched words

..  figure:: /Images/Autocomplete.png
    :alt: Search field with a list of two suggested page titles for the typed text "note"

    The :ref:`autocomplete <autocomplete>` below the search field

..  figure:: /Images/ZeroResults.png
    :alt: Table of phrases with searches, days and last search, and buttons for the actions

    The backend module :ref:`Searches without results <zero-results>`

Where to start
==============

The :ref:`quick start <quick-start>` leads to a first visible result. If the site
already uses ke_search, follow :ref:`migration`.
