..  _configuration-commands:

=========================
Commands to run regularly
=========================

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
        -   :ref:`Synonym proposals <synonym-proposals-setup>`
    *   -   ``kesearch-extended:config:sync``
        -   With every deployment, before the indexer
        -   :ref:`Configuration as code <configuration-as-code-deployment>`
    *   -   ``kesearch-extended:expectations``
        -   In CI and deployments, after the indexer and, if the site uses
            semantic results, after ``kesearch-extended:embeddings``
        -   :ref:`Search expectations <expectations-ci>`

Add those you need as tasks :guilabel:`Execute console commands` in the scheduler
or as cron jobs.
