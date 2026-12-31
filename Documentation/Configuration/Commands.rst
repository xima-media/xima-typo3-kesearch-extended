..  _configuration-commands:

=========================
Commands to run regularly
=========================

The indexer of ke_search does not start these commands itself, because it has no hook at
the end of a run. Add those you need as tasks :guilabel:`Execute console commands` in the
scheduler or as cron jobs, for example right after the task of the indexer.

..  list-table::
    :header-rows: 1
    :widths: 40 30 30

    *   -   Command
        -   When
        -   Needed for
    *   -   ``kesearch-extended:vocabulary``
        -   After every indexing run
        -   :ref:`Spelling suggestions <spelling-vocabulary>`, and to leave
            misspelled phrases out of the synonym proposals
    *   -   ``kesearch-extended:embeddings``
        -   After every indexing run
        -   :ref:`Semantic results <hybrid>`,
            :ref:`similar records <autocomplete-semantic>` in the autocomplete and
            :ref:`related pages <related-pages>`
    *   -   ``kesearch-extended:synonyms``
        -   For example weekly
        -   :ref:`Synonym proposals <synonym-proposals>`
    *   -   ``kesearch-extended:config:sync``
        -   With every deployment, before the indexer
        -   :ref:`Configuration as code <configuration-as-code-deployment>`
    *   -   ``kesearch-extended:expectations``
        -   In CI and deployments, after the indexer and, if the site uses
            semantic results, after ``kesearch-extended:embeddings``
        -   :ref:`Search expectations <expectations-ci>`
