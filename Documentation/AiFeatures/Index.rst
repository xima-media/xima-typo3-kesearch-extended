..  _ai-features:

===========
AI features
===========

These features need :ref:`AiM <installation-ai>` with an AI provider. Embeddings
and everything built on them also need MariaDB 11.8 or later. Nothing is sent to a
provider until you set a feature up.

Start with the :ref:`embeddings <embeddings>` for semantic results, or go
straight to the :ref:`AI answers <configuration-answers>`, which also work with
the keyword search alone.

..  card-grid::
    :columns: 1
    :columns-md: 2
    :gap: 4
    :card-height: 100

    ..  card:: :ref:`Embeddings <embeddings>`

        Store embeddings of the index records for semantic search.

    ..  card:: :ref:`Semantic results <hybrid>`

        Add the records closest in meaning to the keyword results.

    ..  card:: :ref:`Operating the hybrid search <hybrid-search>`

        Costs, data sent to the provider, changing the model and the way back.

    ..  card:: :ref:`Visitor queries <configuration-visitor-queries>`

        How requests for embeddings made for visitors are protected and logged.

    ..  card:: :ref:`AI answers <configuration-answers>`

        Answer questions from the permitted search results, with sources.

Other chapters use AI as an option:

*   :ref:`Synonym proposals <synonym-proposals>` need AiM.
*   :ref:`Records similar in meaning <autocomplete-semantic>` in the autocomplete
    and the similar pages of :ref:`related pages <related-pages>` need the
    embeddings.

..  toctree::
    :titlesonly:
    :hidden:

    Embeddings
    SemanticResults
    OperatingHybridSearch
    VisitorQueries
    AiAnswers
