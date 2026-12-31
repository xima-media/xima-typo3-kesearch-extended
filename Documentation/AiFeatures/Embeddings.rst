..  _embeddings:

==========
Embeddings
==========

Visitors find content by its meaning because the server knows what each page is about.

For this, every record of the search index gets an embedding, a list of numbers
calculated by an AI model from its text. A command stores the embeddings and only
calculates what changed.

These features use them:

*   :ref:`Semantic results <hybrid>`, the chapter to read first
*   :ref:`Records similar in meaning <autocomplete-semantic>` in the autocomplete
*   :ref:`Related pages by content <related-pages>`

..  _embeddings-requirements:

Requirements
============

*   :ref:`AiM <installation-ai>` with a provider that offers embeddings.
*   MariaDB 11.8 or later, for its ``VECTOR`` type. MySQL is not supported.

Without them, nothing is stored and all other features work as before.

Set up
======

#.  Set the model and its dimensions in the
    :ref:`extension configuration <configuration-extension>`. The command sends the text
    of all records to the provider, :ref:`protected content included <hybrid-search-data>`.
#.  Run the command below, now and :ref:`after every indexing run
    <configuration-commands>`.
#.  Check the :ref:`status <embeddings-status>`.

..  _embeddings-command:

Calculating embeddings
----------------------

..  code-block:: bash

    vendor/bin/typo3 kesearch-extended:embeddings

The command

*   adds the vector column on its first run,
*   removes embeddings of deleted index records and of another model,
*   sends new and changed records to the AI provider; a record counts as changed
    when its title or content changed,
*   stops after five failures in a row and exits with an error when a record
    failed. The next run tries failed records again.

``--all`` calculates unchanged records too, for example after switching to
another provider that uses a model with the same name.

Long records are cut into chunks of at most 1,800 characters that overlap by
200 characters. Each chunk starts with the title of the record.

..  _embeddings-status:

Status
------

With ``typo3/cms-reports`` installed, the :guilabel:`Status Report` in
:guilabel:`Administration > Reports` (:guilabel:`System > Reports` in TYPO3 13)
shows whether every index record with text has an embedding of the
configured model, and names a missing package, an unsupported database or a
missing vector column.

Settings
========

All in the extension configuration:

*   :confval:`extconf-aim-provider`: the provider for embeddings
*   :confval:`extconf-embedding-model`: its model
*   :confval:`extconf-embedding-dimensions`: how many numbers the model returns

..  _hybrid-search-model:

Changing the model
==================

#.  Switch off :confval:`setting-hybrid-enabled` and
    :confval:`setting-autocomplete-semantic-enabled` on all sites. Search words
    are embedded with the new model right away, so until the command has run,
    they would only find the records already embedded with it.
#.  Set :confval:`extconf-embedding-model`, and :confval:`extconf-aim-provider`
    if the provider changes as well.
#.  If the model returns another number of dimensions, set
    :confval:`extconf-embedding-dimensions` and remove the vector column:

    ..  code-block:: sql

        ALTER TABLE tx_ximatypo3kesearchextended_embedding DROP COLUMN embedding;

#.  Run ``kesearch-extended:embeddings``. It removes the embeddings of the old
    model and embeds the whole index again.
#.  Distances differ between models: :ref:`measure <hybrid-search-measuring>`
    :confval:`extconf-semantic-max-distance` again before switching the features on.

The same model name with another provider can return other vectors. In that
case run the command with ``--all``.

..  _embeddings-delete:

Deleting the embeddings
=======================

Remove the scheduler task of the command first. Then remove the vector column, which
also frees the vector index, and empty the table:

..  code-block:: sql

    ALTER TABLE tx_ximatypo3kesearchextended_embedding DROP COLUMN embedding;
    TRUNCATE TABLE tx_ximatypo3kesearchextended_embedding;

..  _embeddings-schema:

Database schema
===============

TYPO3 cannot declare a ``VECTOR`` column, so the table
``tx_ximatypo3kesearchextended_embedding`` comes from the schema update and the
command adds the column ``embedding`` with its vector index. The database
analyser of the install tool works with it and proposes nothing to add or
change.

..  warning::

    Under :guilabel:`Remove unused fields (rename with prefix)` the database analyser
    lists the column ``embedding`` and its index. Do not select them, because removing
    them deletes all embeddings.

Limits
======

*   The indexer does not update the embeddings. Until the command has run, new records
    are only found by the keyword search, and changed ones by their old meaning.
*   A changed model or number of dimensions means that the whole index is embedded again.
