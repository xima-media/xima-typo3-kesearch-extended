..  _embeddings:

==========
Embeddings
==========

Semantic search compares the meaning of a search with the meaning of the
indexed content. For this, every record of the ke_search index needs an
embedding, a vector calculated by an AI model. A command stores them and only
calculates what changed. :ref:`Semantic results <hybrid>` use them to extend
the keyword search, and a content element links
:ref:`related pages <related-pages>` with them.

..  _embeddings-requirements:

Requirements
============

*   `AiM <https://packagist.org/packages/b13/aim>`__ (``b13/aim`` 0.5.1 or later 0.5) with a
    provider that offers embeddings, see :ref:`installation-ai`.
*   MariaDB 11.8 or later, for its ``VECTOR`` type. MySQL is not supported.
*   The model and its dimensions in the
    :ref:`extension configuration <configuration-extension>`.

Without them, nothing is stored and all other features work as before.

..  _embeddings-command:

Calculating embeddings
======================

..  code-block:: bash

    vendor/bin/typo3 kesearch-extended:embeddings

Run it after every indexing run, for example as a second task
:guilabel:`Execute console commands` in the scheduler right after the indexer
task. The command

*   adds the vector column on its first run,
*   removes embeddings of deleted index records and of another model,
*   sends new and changed records to the AI provider; a record counts as changed
    when its title or content changed,
*   stops after five failures in a row and exits with an error when a record
    failed. The next run tries failed records again.

``--all`` calculates unchanged records too, for example after switching to
another provider that uses a model with the same name.

Long records are cut into chunks of at most 1,800 characters that overlap by
200 characters. Each chunk starts with the title of the record. The text of all
records goes to the provider, including protected content. Choose a provider
that may process it, for example a local model.

..  _embeddings-status:

Status
======

With ``typo3/cms-reports`` installed, the :guilabel:`Status Report` in
:guilabel:`Administration > Reports` (:guilabel:`System > Reports` in TYPO3 13)
shows whether every index record with text has an embedding of the
configured model, and names a missing package, an unsupported database or a
missing vector column.

..  _embeddings-schema:

Database schema
===============

TYPO3 cannot declare a ``VECTOR`` column, so the table
``tx_ximatypo3kesearchextended_embedding`` comes from the schema update and the
command adds the column ``embedding`` with its vector index. The database
analyser of the install tool works with it and proposes nothing to add or
change. Under :guilabel:`Remove unused fields (rename with prefix)` it lists the column
``embedding`` and its index: do not select them, because removing them deletes
all embeddings.

Changing the dimensions needs a new column. Remove it and run the command,
which calculates all embeddings again:

..  code-block:: sql

    ALTER TABLE tx_ximatypo3kesearchextended_embedding DROP COLUMN embedding;
