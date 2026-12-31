..  _ai-features:

===========
AI features
===========

With AI, visitors find pages that describe their topic in other words, and get answers
written from the search results. These features are optional: nothing is sent to an AI
provider until you set one up, and the search works as before without them.

All of them need :ref:`AiM <installation-ai>`, the extension that connects TYPO3 with AI
providers.

Semantic search
===============

It adds results by meaning to the results by word. Read the chapters in this order:

#.  :ref:`Semantic results <hybrid>`: what visitors get and how to set it up
#.  :ref:`Embeddings <embeddings>`: the stored data the semantic search compares, how to
    calculate it and how to change the model
#.  :ref:`Costs and privacy <hybrid-search>`: what it costs, which data leaves the server
    and how visitor queries are protected

The embeddings are also used by :ref:`records similar in meaning
<autocomplete-semantic>` in the autocomplete and by the similar pages of the content
element :ref:`Related pages by content <related-pages>`.

More with AI
============

These two work without embeddings:

*   :ref:`AI answers <configuration-answers>`: answers to the questions of visitors, with
    links to the sources
*   :ref:`Synonym proposals <synonym-proposals>`: synonym groups for editors to review

..  toctree::
    :titlesonly:
    :hidden:

    SemanticResults
    Embeddings
    CostsAndPrivacy
    AiAnswers
    SynonymProposals
