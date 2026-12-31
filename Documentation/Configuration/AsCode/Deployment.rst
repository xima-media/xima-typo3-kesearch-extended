..  _configuration-as-code-deployment:

==========================
Synchronisation and deploy
==========================

Automatic import
================

The first request or command after a file or site setting changed imports the
files, as does the first one after the caches were flushed. A change in the
backend alone does not start an import.

A changed file is detected by its modification time and size. A deployment that
can keep both has to run ``:sync``, as below.

A file with an error is never imported in part: nothing of that site is written
and the database keeps its last state. Other sites are imported. Requests do not
fail, the error is logged. Errors that depend on the database, like a missing
page, are tried again after five minutes.

The command
===========

..  code-block:: bash

    vendor/bin/typo3 kesearch-extended:config:sync --dry-run
    vendor/bin/typo3 kesearch-extended:config:sync

The command always imports and reports what it changed. It prints every error
with file and position and then ends with exit code 1.

``--dry-run``
    Only report what would change.

In CI and deployments
=====================

Run the command after the database schema is up to date, so that a broken file
stops the deployment:

..  code-block:: bash

    vendor/bin/typo3 extension:setup &&
    vendor/bin/typo3 cache:flush &&
    vendor/bin/typo3 kesearch-extended:config:sync &&
    vendor/bin/typo3 ke_search:indexing

To stop a deployment also when an important search got worse, check the
:ref:`search expectations <expectations-ci>` afterwards.

An earlier command may already have imported the files, then ``:sync`` reports
"Nothing to change."

``--dry-run`` needs an installed TYPO3 with the pages the files refer to, for
example a copy of the production database.

..  _configuration-as-code-indexing:

What needs an indexing run
==========================

Changed tags, automated tagging, indexer fields and ranking factors reach the
index only with a full indexing run, the default of
:bash:`ke_search:indexing`. Synonym groups apply to the next search.

..  _configuration-as-code-errors:

Validation errors
=================

Each error names the site, the file and the position in it, on one line (wrapped
here):

..  code-block:: text

    main: config/sites/main/kesearch/search.yaml:
        synonyms.laptop.mdoe: Unknown field.
    main: config/sites/main/kesearch/search.yaml:
        synonyms.laptop.terms: Expected a list of at least two different terms.
    main: config/sites/main/kesearch/search.yaml:
        indexer_configurations.pages.startingpoints_recursive: Page 42 does not exist.

A file that is not valid YAML is reported with the message of the parser, and a
site with files but without :confval:`setting-storage-pid`, or with the storage
folder of another site, is reported as ``site <identifier>``. Warnings, such as a
language the site does not have, do not fail the command.
