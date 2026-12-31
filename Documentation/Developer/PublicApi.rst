..  _public-api:

==========
Public API
==========

Your project can rely on everything listed on this page. From version 1.0.0 on,
it is removed or changed in an incompatible way only in a new major version.
Everything else is internal and can change in every release, also if another
chapter mentions it.

Minor versions may add to the API: classes, optional constructor arguments at
the end, settings, fields, options and keys of JSON answers. So ignore keys you
do not know. The order of search results and their scores are not part of the
API.

..  _public-api-classes:

PHP classes
===========

All other classes are marked as ``@internal``. In a public class, methods marked
as ``@internal`` are not part of the API either.

:php:`\Xima\XimaTypo3KesearchExtended\Query\ScoreModifierInterface`
    Implement it to change the relevance score, see
    :ref:`developer-score-modifiers`.

:php:`\Xima\XimaTypo3KesearchExtended\Integration\External\ExternalSourceAdapterInterface`
    Implement it to index another kind of source, see
    :ref:`external-sources-adapter`.

Registering your class is public too: autoconfiguration finds both kinds of
classes. The order of score modifiers by their priority, with the priorities of
the modifiers in this extension, and the identifier that selects an adapter work
as described in the linked chapters.

An adapter uses these classes:

*   :php:`\Xima\XimaTypo3KesearchExtended\Integration\External\ExternalDocument`
*   :php:`\Xima\XimaTypo3KesearchExtended\Integration\External\FailedDocument`
*   :php:`\Xima\XimaTypo3KesearchExtended\Integration\External\SourceConfiguration`
*   :php:`\Xima\XimaTypo3KesearchExtended\Integration\External\InvalidSourceConfigurationException`
*   :php:`\Xima\XimaTypo3KesearchExtended\Integration\External\SourceUnavailableException`

..  _public-api-events:

Events
======

The extension dispatches no events of its own. The hooks and events of ke_search
stay available, but this extension uses them too and can change the data they
carry, for example the columns a search matches. Its own hooks and listeners are
internal.

..  _public-api-settings:

Sets and settings
=================

*   The site sets ``xima/kesearch-extended``,
    ``xima/kesearch-extended-autocomplete`` and ``xima/kesearch-extended-answer``
*   Every :ref:`site setting <configuration-site-settings>`
    ``kesearchExtended.*`` with its name, type, default and meaning
*   Every option of the :ref:`extension configuration <configuration-extension>`

..  _public-api-files:

Configuration files
===================

The YAML format of the :ref:`configuration as code <configuration-as-code>`:

*   The locations :file:`config/sites/<site>/kesearch/*.yaml`, in an installation
    without Composer :file:`typo3conf/sites/<site>/kesearch/*.yaml`, and
    :file:`Configuration/Sets/<Set>/kesearch/*.yaml` of an extension, and how their files
    are :ref:`merged <configuration-as-code-files>`
*   The sections ``synonyms``, ``pinned_results``, ``expectations``, ``filters``,
    ``indexer_configurations`` and ``ranking`` with the fields of the
    :ref:`schema reference <configuration-as-code-schema>`, including
    ``disabled`` and ``replaces``. ke_search defines what its own fields do.
*   The page names ``@root`` and ``@storage``
*   The site setting :confval:`setting-storage-pid`

The indexer type ``kesearch_extended_external`` with its
:ref:`options <external-sources-import>`, the adapters ``typo3`` and ``sitemap``
and the record type ``external_<identifier>`` are public too.

..  _public-api-commands:

Commands
========

The names, options and exit codes of these commands. Their text output is
internal.

*   ``kesearch-extended:config:sync``, see :ref:`configuration-as-code-deployment`
*   ``kesearch-extended:config:export``, see :ref:`configuration-as-code-export`
*   ``kesearch-extended:expectations``, see :ref:`expectations`, with the report
    of ``--format=json``
*   ``kesearch-extended:vocabulary``, see :ref:`spelling-vocabulary`
*   ``kesearch-extended:synonyms``, see :ref:`synonym-proposals-setup`
*   ``kesearch-extended:embeddings``, see :ref:`embeddings-command`

..  _public-api-http:

HTTP requests
=============

The parameters, status codes and answers as described in these chapters. Texts
in an ``error`` key are internal, and so is how the values of ``id`` and
``revision`` in the index export are built.

*   ``tx_ximatypo3kesearchextended_search``, see :ref:`search-api`
*   ``tx_ximatypo3kesearchextended_autocomplete``, see :ref:`autocomplete-request`
*   ``tx_ximatypo3kesearchextended_answer``, see
    :ref:`configuration-answer-endpoint`
*   ``tx_ximatypo3kesearchextended_export``, see :ref:`external-sources-export`

..  _public-api-frontend:

Templates, styles and scripts
=============================

*   The content element ``ximatypo3kesearchextended_mostsearched`` with its
    template :file:`MostSearchedPages.html` and the variables ``data`` and
    ``pages``, see :ref:`templates-content-elements`
*   The content element ``ximatypo3kesearchextended_related`` with its template
    :file:`RelatedPages.html` and the variables ``data`` and ``pages``, see
    :ref:`templates-content-elements`
*   ``{resultrow.pinned}`` in the :file:`ResultRow` template of ke_search, see
    :ref:`pinned-results`
*   The CSS classes ``tx-ximatypo3kesearchextended-pinned``,
    ``tx-ximatypo3kesearchextended-spelling`` and those starting with
    ``tx-ximatypo3kesearchextended-autocomplete`` or
    ``tx-ximatypo3kesearchextended-answer``
*   The files :file:`autocomplete.js` and :file:`answer.js` in
    :file:`Resources/Public/JavaScript/` and :file:`autocomplete.css` and
    :file:`answer.css` in :file:`Resources/Public/Css/` to include, and the
    hidden elements the scripts read, with their attributes and labels, see
    :ref:`autocomplete-script` and :ref:`configuration-answer-script`. The code
    inside the scripts is internal.

..  _public-api-internal:

Not part of the API
===================

Among others, these are internal:

*   Database tables and columns. Create records in the backend or with
    configuration files.
*   Service, middleware, cache and event listener identifiers
*   The interfaces for AI providers. Connect a provider with
    :ref:`AiM <installation-ai>` instead.
