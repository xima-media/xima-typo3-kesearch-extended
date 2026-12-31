..  _start:

==================
ke_search extended
==================

:Extension key:
    xima_typo3_kesearch_extended
:Package name:
    xima/xima-typo3-kesearch-extended
:Version:
    |release|
:Language:
    en
:Author:
    XIMA MEDIA GmbH & Contributors
:License:
    GPL-2.0-or-later
:Rendered:
    |today|

Extends ke_search, the faceted search for TYPO3, with weighted ranking,
freshness, synonym groups, pinned results, keywords, autocomplete, spelling
suggestions, word parts, hybrid semantic search, AI answers with sources, a JSON
search, external sources, search reports, related pages, search expectations and
configuration as code.

..  card-grid::
    :columns: 1
    :columns-md: 2
    :gap: 4
    :card-height: 100

    ..  card:: :ref:`Installation <installation>`

        Requirements and Composer installation.

    ..  card:: :ref:`Migration <migration>`

        Switch an existing ke_search site and go back if needed.

    ..  card:: :ref:`Configuration <configuration>`

        All settings with their defaults, and the commands to run regularly.

    ..  card:: :ref:`Ranking <ranking>`

        Weight results per indexer configuration and page, and by their age.

    ..  card:: :ref:`Synonyms <synonyms>`

        Find pages that use another term for the search word.

    ..  card:: :ref:`Pinned results <pinned-results>`

        Put the right result first for a search phrase.

    ..  card:: :ref:`Configuration as code <configuration-as-code>`

        Keep synonyms, pinned results, filters, indexers, page rankings and search
        expectations as YAML files.

    ..  card:: :ref:`Keywords <keywords>`

        Lift pages and news for the keywords chosen by editors.

    ..  card:: :ref:`Word parts <word-parts>`

        Find search words inside compound words.

    ..  card:: :ref:`Autocomplete <autocomplete>`

        Suggest titles with their link while visitors type.

    ..  card:: :ref:`JSON search <search-api>`

        Search results, facets and pages of a plugin for headless frontends.

    ..  card:: :ref:`External sources <external-sources>`

        Find the content of another TYPO3 installation or of a sitemap in the search.

    ..  card:: :ref:`Spelling suggestions <spelling>`

        Offer a corrected search phrase when a search finds nothing.

    ..  card:: :ref:`Searches without results <zero-results>`

        See which phrases find nothing and fix them with synonyms or keywords.

    ..  card:: :ref:`Most searched pages <most-searched>`

        Link the pages that searches lead to most often, after editorial links.

    ..  card:: :ref:`Related pages <related-pages>`

        Link the pages closest in content to the current one, after editorial links.

    ..  card:: :ref:`Search expectations <expectations>`

        Check from the command line that important searches still find their page.

    ..  card:: :ref:`Embeddings <embeddings>`

        Store embeddings of the index records for semantic search.

    ..  card:: :ref:`Semantic results <hybrid>`

        Add the records closest in meaning to the keyword results.

    ..  card:: :ref:`Operating the hybrid search <hybrid-search>`

        Costs, data sent to the provider, changing the model and the way back.

    ..  card:: :ref:`AI answers <configuration-answers>`

        Answer questions from the permitted search results, with sources.

    ..  card:: :ref:`Developer <developer>`

        Change the relevance score from your own extension.

    ..  card:: :ref:`Public API <public-api>`

        The classes, settings, files and commands your project can rely on.

..  toctree::
    :maxdepth: 2
    :titlesonly:
    :hidden:

    Installation/Index
    Migration/Index
    Configuration/Index
    Ranking/Index
    Synonyms/Index
    PinnedResults/Index
    ConfigurationAsCode/Index
    Keywords/Index
    WordParts/Index
    Autocomplete/Index
    SearchApi/Index
    ExternalSources/Index
    Spelling/Index
    ZeroResults/Index
    MostSearched/Index
    RelatedPages/Index
    Expectations/Index
    Embeddings/Index
    Hybrid/Index
    HybridSearch/Index
    Answers/Index
    Developer/Index
    PublicApi/Index
