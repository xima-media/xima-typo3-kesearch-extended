..  _expectations:

===================
Search expectations
===================

You learn that an important search got worse before your visitors do. Editors name a
phrase and the page that has to be among the first results.

A command checks them all, for example after ranking factors, synonyms or keywords were
changed. It fails if one is not met, so it can stop a deployment.

Requirements
============

An installed TYPO3 with a current search index. Nothing has to be switched on.

Set up
======

First add an expectation, then :ref:`run the checks <expectations-command>`.

#.  Open the :guilabel:`Records` module (:guilabel:`List` in TYPO3 13) on the
    folder that stores the search index.
#.  Create a record :guilabel:`Search expectation`.
#.  Enter the :guilabel:`Search phrase` as a visitor types it.
#.  Choose the :guilabel:`Result`: a page, content element, news record
    (EXT:news) or address (EXT:tt_address), in the default language.
#.  Enter the lowest position it may have in :guilabel:`Within the first
    results`, 10 by default, or switch on :guilabel:`Must not be found`. Such a result fails at
    any position, which suits pages only some visitors may find.
#.  Optionally choose :guilabel:`User groups` to search as a visitor who is
    logged in with them. Their subgroups count too. Without a group, the search
    runs as an anonymous visitor.
#.  Choose the language. :guilabel:`All languages` checks every enabled
    language of the site.

Expectations can also be kept in files, next to the configuration they protect,
see :ref:`configuration-as-code-expectations`.

..  _expectations-command:

Running the checks
------------------

..  code-block:: bash

    vendor/bin/typo3 kesearch-extended:expectations

..  code-block:: text

    +--------+------+----------+--------+---------------+----------+-----------------+------------+
    |        | Site | Language | Groups | Phrase        | Result   | Expected        | Actual     |
    +--------+------+----------+--------+---------------+----------+-----------------+------------+
    | OK     | main | en-US    |        | notebook      | pages_4  | position 1 to 3 | position 2 |
    | FAILED | main | en-US    |        | opening hours | pages_12 | position 1      | position 4 |
    | OK     | main | en-US    |        | discount      | pages_10 | not found       | not found  |
    +--------+------+----------+--------+---------------+----------+-----------------+------------+
    3 checked, 1 failed.

``--site``
    Only the expectations of the site with this identifier.

``--format``
    ``text`` (default) or ``json``.

The exit code is 0 if all expectations are met, 1 if one fails and 2 for an
invalid option. An expectation that cannot be checked fails as well, for example
because its page or user group was deleted.

The JSON report lists every check. ``within`` is ``null`` for a result that must
not be found, ``position`` is ``null`` for one that was not found:

..  code-block:: json

    {
        "total": 1,
        "failed": 1,
        "expectations": [
            {
                "uid": 3,
                "site": "main",
                "language": "en-US",
                "userGroups": [],
                "phrase": "opening hours",
                "result": "pages_12",
                "absent": false,
                "within": 1,
                "position": 4,
                "met": false,
                "error": ""
            }
        ]
    }

..  _expectations-ci:

In CI and deployments
---------------------

Run the checks after the indexer. If a site uses semantic results, calculate the
:ref:`embeddings <embeddings-command>` in between. Without them, new pages are
found by the keyword search only, and an expectation that needs their meaning
fails. The command needs AiM, so leave it out on sites without semantic
results.

This job of a GitHub workflow uses a project that sets up its database
with DDEV:

..  code-block:: yaml

    search-expectations:
      runs-on: ubuntu-latest
      steps:
        - uses: actions/checkout@v7
        - uses: ddev/github-action-setup-ddev@v1
        - run: ddev composer install
        - run: ddev import-db --file=.ddev/ci.sql.gz
        - run: ddev exec vendor/bin/typo3 extension:setup
        - run: ddev exec vendor/bin/typo3 cache:flush
        - run: ddev exec vendor/bin/typo3 kesearch-extended:config:sync
        - run: ddev exec vendor/bin/typo3 ke_search:indexing
        # With semantic results, enable this step:
        # - run: ddev exec vendor/bin/typo3 kesearch-extended:embeddings
        - run: ddev exec vendor/bin/typo3 kesearch-extended:expectations

In a deployment, the same commands run on the target system:

..  code-block:: bash

    vendor/bin/typo3 ke_search:indexing &&
    vendor/bin/typo3 kesearch-extended:expectations --format=json > search-expectations.json

With semantic results:

..  code-block:: bash

    vendor/bin/typo3 ke_search:indexing &&
    vendor/bin/typo3 kesearch-extended:embeddings &&
    vendor/bin/typo3 kesearch-extended:expectations --format=json > search-expectations.json

Settings
========

*   :confval:`setting-expectations-starting-points`: the folders of the index, if it is
    spread over several
*   :confval:`setting-storage-pid`: which site a folder outside of all sites belongs to

What is searched
================

*   The folder that stores the expectation, with the site it lies in, or the folders of
    the setting.
*   All features of the site apply, as does the TypoScript of its root page, which
    can change the configuration of ke_search.
*   The search statistics of ke_search do not count these searches.
*   With :ref:`semantic results <hybrid>`, the phrases are sent to the AI provider, see
    :ref:`hybrid-search-requests`. If the provider fails, the keyword results are
    checked alone, as visitors would see them.

Limits
======

*   Results are sorted by relevance, without filters. A search plugin with
    another sorting or preselected filters can show another order.
*   A result that is not among the first ones is searched for in the whole list,
    so checks of phrases with very many results take longer.
