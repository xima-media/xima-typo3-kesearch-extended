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
        *   -   :ref:`Keywords <keywords>`
            -   Enable :confval:`setting-boost-keywords-enabled`.
        *   -   :ref:`Autocomplete <autocomplete>`
            -   Enable :confval:`setting-autocomplete-enabled`, enter the
                starting points and add the autocomplete site set.
        *   -   :ref:`Spelling suggestions <spelling>`
            -   Build the vocabulary, add it to the scheduler and enable
                :confval:`setting-spelling-enabled`.

..  _migration-differences:

What changes
============

Ranking, synonyms and pinned results are on by default
    They only change results once there is a ranking factor other than 1, a
    synonym group or a pinned result. All other features are off until you switch them on.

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
    bigger, also while keywords are off. The search statistics get an index
    for frequent search phrases.

One more scheduler task
    Spelling suggestions need the command
    ``kesearch-extended:vocabulary`` after every indexing run, see
    :ref:`spelling-vocabulary`.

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
    Switch off every setting of the site set, see
    :ref:`configuration-site-settings`. ke_search then returns the same results
    with the same scores as without the extension, and all values stay
    stored.

Uninstalling
    #.  Remove the sets :guilabel:`ke_search extended` and
        :guilabel:`ke_search extended: autocomplete script` from the site
        configurations, and the ``kesearchExtended`` settings from their
        :file:`settings.yaml`.
    #.  Delete the scheduler task that runs
        ``kesearch-extended:vocabulary``.
    #.  Remove the package:

        ..  code-block:: bash

            composer remove xima/xima-typo3-kesearch-extended

    #.  Open :guilabel:`Admin Tools > Maintenance > Analyze Database Structure`
        and apply the entries whose names start with
        ``tx_ximatypo3kesearchextended`` or
        ``zzz_deleted_tx_ximatypo3kesearchextended``. The first run deletes
        the indexes and renames the columns and tables, the second one deletes
        them. This deletes the ranking factors, synonym groups, pinned
        results and search expectations: export them first if you may come back.

    ke_search works with the index as it is, a new indexing run is not
    needed.
