..  _migration:

=========
Migration
=========

This page describes how an existing site with ke_search switches to this
extension, what changes for editors and how to go back. Plugins, indexer
configurations, filters and the search statistics of ke_search stay as they
are.

..  _migration-before:

Before you start
================

*   Check the :ref:`requirements <installation>`.
*   If the site uses another add-on for ke_search, nothing is imported from
    it. Write down its ranking values and synonym lists, they are
    :ref:`set up again <migration-values>` after the switch. Uninstall the
    add-on before you install this extension, so that only one extension
    changes the search query.
*   Note a few typical search words and their results. They show after the
    switch that nothing has changed.

..  _migration-steps:

Steps
=====

Each step keeps the search results unchanged. Step 5 changes them feature by
feature.

#.  Install the extension and update the database schema:

    ..  code-block:: bash

        composer require xima/xima-typo3-kesearch-extended
        vendor/bin/typo3 extension:setup
        vendor/bin/typo3 cache:flush

    ``extension:setup`` adds the new columns and full-text indexes to the
    tables of ke_search and creates the tables of the extension.

#.  Add the site set :guilabel:`ke_search extended` to every site with a
    search, see :ref:`configuration-site-set`. The set brings the
    :ref:`site settings <configuration-site-settings>` that switch the
    features on and off.

#.  Run a full indexing run:

    ..  code-block:: bash

        vendor/bin/typo3 ke_search:indexing

    The run stores the ranking factor and the keywords in the index. An
    incremental run only updates changed records.

#.  Search for the words you noted. The results and their order are the same
    as before.

#.  Switch the features on one by one and check the results after each one:

    ..  list-table::
        :header-rows: 1

        *   -   Feature
            -   What to do
        *   -   :ref:`Ranking <ranking>`
            -   Set ranking factors, then run a full indexing run.
        *   -   :ref:`Synonyms <synonyms>`
            -   Create synonym groups in the storage folder of the index.
                They apply at once.
        *   -   :ref:`Pinned results <pinned-results>`
            -   Create them in the storage folder of the index. They apply at
                once.
        *   -   :ref:`Keywords <keywords>`
            -   Enable :confval:`setting-boost-keywords-enabled`.
        *   -   :ref:`Freshness <ranking-freshness>`
            -   Add an entry per index type to
                :confval:`setting-freshness-types`. It applies at once.
        *   -   :ref:`Word parts <word-parts>`
            -   Enable :confval:`extconf-word-parts` for all sites, then run a
                full indexing run.
        *   -   :ref:`Autocomplete <autocomplete>`
            -   Enable :confval:`setting-autocomplete-enabled`, enter the
                starting points and add the autocomplete site set.
        *   -   :ref:`Spelling suggestions <spelling>`
            -   Build the vocabulary, add it to the scheduler and enable
                :confval:`setting-spelling-enabled`.
        *   -   :ref:`Semantic results <hybrid>`
            -   Install AiM, calculate the :ref:`embeddings <embeddings>` and
                enable :confval:`setting-hybrid-enabled`.

    The other features do not change the result list, their chapters describe how
    to set them up. To keep the result, name the searches you noted as
    :ref:`search expectations <expectations>`.

..  _migration-differences:

What changes
============

Ranking, synonyms and pinned results are on by default
    They only change results once there is a ranking factor other than 1, a
    synonym group or a pinned result. All other features are off until you
    switch them on.

A new backend module
    :ref:`Searches without results <zero-results>` reads the statistics ke_search
    already has. Administrators see it at once, editors need access to it.

Keywords of pages count
    Many sites already have keywords from search engine optimisation. With
    :ref:`keywords <keywords>` on, they find and lift pages, which can change
    the order of results noticeably. Check them before you switch the feature
    on.

Values are stored in the index
    Changes to ranking factors and keywords take effect after the next full
    indexing run, synonym groups at once.

Bigger index table
    The two full-text indexes for keywords make the index table of ke_search
    bigger, also while keywords are off. :ref:`Word parts <word-parts>` make it
    about five times as big. The search statistics get an index for frequent
    search phrases.

More scheduler tasks
    Some features need a command after every indexing run, see
    :ref:`configuration-commands`.

..  _migration-values:

Ranking values and synonyms from another add-on
===============================================

There is no import. Values of other add-ons follow their own rules and cannot
be converted reliably:

*   A :ref:`ranking factor <ranking>` multiplies the relevance score and lies
    between 0.1 and 10, 1 is neutral. Start with few factors on indexer
    configurations or on the pages of whole sections, and compare the results
    with the values you noted.
*   Enter each synonym list as a :ref:`synonym group <synonyms>` in the
    storage folder of the index, per language. Choose :guilabel:`One-way`
    where a term should only find the others in one direction.

..  _migration-back:

Going back
==========

Per site
    Switch off every feature of the site set, see
    :ref:`configuration-site-settings`. If :ref:`word parts <word-parts>` are off
    as well, ke_search then returns the same results with the same scores as
    without the extension, from the same index: records of
    :ref:`external sources <external-sources>` are found until you delete their
    indexer configurations and run a full indexing run. Word
    parts cannot be switched off for a single site, only for all sites in the
    extension configuration. All values stay stored.

Uninstalling
    #.  Pause the scheduler task or cron job of the indexer, and delete those that
        run a ``kesearch-extended:`` command.
    #.  If you may come back, back up the database, the site configurations and the
        :file:`kesearch` folders. An export into files is not enough, it leaves
        out hidden records such as synonym proposals.
    #.  Delete the content elements
        :ref:`Most searched pages <most-searched>` and
        :ref:`Related pages by content <related-pages>`.
    #.  Remove the sets :guilabel:`ke_search extended`,
        :guilabel:`ke_search extended: autocomplete script` and
        :guilabel:`ke_search extended: answer script` from the site
        configurations and from site sets of your own, and the
        ``kesearchExtended`` settings from their :file:`settings.yaml`.
    #.  Remove the package:

        ..  code-block:: bash

            composer remove xima/xima-typo3-kesearch-extended

    #.  If you used :ref:`configuration as code <configuration-as-code>`:
        ke_search no longer reads the indexer configurations of these files, and
        a full indexing run removes the index records of a configuration that is
        gone. Create the indexer configurations of the files in the backend, or
        unhide the record a file replaced. Such a record still has its old values,
        because the files never update it: before you unhide it, compare it with
        the file and copy the values that differ, for example the starting points.
        Otherwise the full indexing run uses the old ones. Filters from files stay
        as ordinary records. Then delete the :file:`kesearch` folders.
    #.  Delete the indexer configurations of
        :ref:`external sources <external-sources>`.
    #.  Open :guilabel:`System > Maintenance > Analyze Database Structure` in
        TYPO3 14, :guilabel:`Admin Tools > Maintenance > Analyze Database
        Structure` in TYPO3 13, and apply the entries whose names start with
        ``tx_ximatypo3kesearchextended`` or
        ``cache_xima_typo3_kesearch_extended``, also with ``zzz_deleted_`` in
        front. The first run deletes the indexes and renames the columns and
        tables, the second one deletes them. This deletes the ranking factors,
        synonym groups, pinned results and search expectations.
    #.  If you changed indexer configurations in these steps, start a full
        indexing run. It removes the records of external sources:

        ..  code-block:: bash

            vendor/bin/typo3 ke_search:indexing

    #.  Start the scheduler task or cron job of the indexer again.

    Without changed indexer configurations, ke_search works with the index as it
    is.
