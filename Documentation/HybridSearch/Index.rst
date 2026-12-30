..  _hybrid-search:

===========================
Operating the hybrid search
===========================

The hybrid search consists of the :ref:`embeddings <embeddings>` of the index,
the :ref:`semantic results <hybrid>` and the
:ref:`records similar in meaning <autocomplete-semantic>` in the autocomplete.
This chapter explains what they cost, which data leaves the server, how to
change the model and how to go back to the keyword search.

..  _hybrid-search-cost:

Costs
=====

..  _hybrid-search-requests:

Requests to the AI provider
---------------------------

..  list-table::
    :header-rows: 1
    :widths: 30 70

    *   -   Trigger
        -   Requests
    *   -   Command ``kesearch-extended:embeddings``
        -   One per new or changed index record, with up to 32 chunks. Unchanged
            records cost nothing, ``--all`` sends every record again.
    *   -   Search with semantic results
        -   One per search request, so also one per further result page or
            filter option a visitor clicks.
    *   -   Autocomplete with similar records
        -   One per typed text that leaves places free for them.

No request is made while no embeddings exist for the starting points, language
and configured model of the site: until then the keyword search answers alone
and the autocomplete suggests title matches only.

The :ref:`visitor limits <configuration-visitor-queries>` cap the requests made
for visitors, the command is not limited.

Providers usually charge by tokens. How many tokens a text has depends on the
model, so only the characters are given here: the
:ref:`neutral corpus <hybrid-search-measuring>` with 24 records, two of them
long, becomes 26 chunks with 12,278 characters and needs 24 requests. Every
chunk repeats the title of its record.

..  _hybrid-search-storage:

Storage
-------

Every chunk stores one vector of four bytes per dimension, 3,072 bytes with the
default of 768 dimensions. MariaDB keeps the vector index in a table of its
own, which comes on top. The size of both on disk:

..  code-block:: sql

    SELECT NAME, ALLOCATED_SIZE
    FROM information_schema.INNODB_SYS_TABLESPACES
    WHERE NAME LIKE CONCAT(DATABASE(), '/tx\_ximatypo3kesearchextended\_embedding%');

..  _hybrid-search-time:

Search time
-----------

Each search waits for the provider to embed the search word, which depends on
the provider and is not measured here. The database then compares the search
with every chunk the visitor may find, because MariaDB's vector index cannot be
combined with the conditions of ke_search. The time grows with the number of
permitted chunks:

..  list-table:: Finding the nearest records, median of 20 searches
    :header-rows: 1

    *   -   Chunks
        -   Time
    *   -   1,000
        -   6 ms
    *   -   10,000
        -   48 ms
    *   -   50,000
        -   222 ms

Measured with the :ref:`script <hybrid-search-measuring>` and random vectors of
768 dimensions, in the DDEV demo with MariaDB 11.8 on four cores of an AMD EPYC
server. The measurement compares all of its chunks; a real search only compares
the chunks that pass its conditions, such as starting points, language, filters,
user groups, start and end time, so the number of chunks a visitor may find is
what counts.

..  _hybrid-search-data:

Data sent to the provider
=========================

*   **Index content:** the command sends the title and text of every index
    record, including records restricted to user groups, page records with the
    text of protected content elements and records whose start time lies in the
    future. Choose a provider that may process all indexed content, for example
    a local model.
*   **Search words:** every search with semantic results sends the search word
    as typed, the autocomplete sends the typed text. Search words can be
    personal data.
*   This extension sends nothing else: no IP address, no user group and no
    result. IP addresses are only kept on the server, as a keyed hash for the
    :confval:`limit per IP address <extconf-visitor-requests-per-minute>`.

Which provider receives the data is set in AiM and, with
:confval:`extconf-aim-provider`, in the extension configuration.

..  _hybrid-search-privacy:

Privacy
=======

*   Requests made for visitors are logged by AiM without their text, use no
    fallback provider and are logged by error code only when they fail, see
    :ref:`configuration-visitor-queries`.
*   Requests of the command follow the privacy level of the AiM configuration,
    which may log the indexed text. With :confval:`extconf-aim-provider` empty,
    AiM may also ask its fallback providers.
*   ke_search stores search words in its own statistics, with or without this
    extension.
*   With an external provider, check whether a data processing agreement is
    needed and mention the provider in the privacy policy.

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
    :confval:`extconf-embedding-dimensions` and remove the vector column, see
    :ref:`embeddings-schema`.
#.  Run ``kesearch-extended:embeddings``. It removes the embeddings of the old
    model and embeds the whole index again.
#.  Distances differ between models: measure
    :confval:`extconf-semantic-max-distance` again with your own searches or
    the :ref:`script <hybrid-search-measuring>` before switching the features
    on.

The same model name with another provider can return other vectors. In that
case run the command with ``--all``.

..  _hybrid-search-off:

Going back to the keyword search
================================

*   **Per site:** switch off :confval:`setting-hybrid-enabled` and
    :confval:`setting-autocomplete-semantic-enabled`. The next search sends
    nothing to the provider and returns the keyword results only, the
    embeddings stay.
*   **For all visitors at once:** set
    :confval:`extconf-visitor-requests-per-day` to ``0``.
*   **No more embeddings:** remove the scheduler task of
    ``kesearch-extended:embeddings``.
*   **Delete the embeddings:** remove the vector column, which also frees the
    vector index, and empty the table:

    ..  code-block:: sql

        ALTER TABLE tx_ximatypo3kesearchextended_embedding DROP COLUMN embedding;
        TRUNCATE TABLE tx_ximatypo3kesearchextended_embedding;

*   **Remove AiM:** ``composer remove b13/aim``. All other features keep
    working, the status report names the missing package.

..  _hybrid-search-measuring:

Measuring
=========

The `repository <https://github.com/xima-media/xima-typo3-kesearch-extended>`__
contains the files to repeat the measurements in its DDEV demo. They are not
part of the extension package.

``Tests/Measurement/corpus.csv``
    24 neutral records about the services of a town, two of them long enough
    for several chunks.

``Tests/Measurement/queries.csv``
    24 searches that describe one of the records in other words, so that the
    keyword search cannot find it (a unit test checks this), and three searches
    without a matching record.

``Tests/Measurement/measure-hybrid-search.php``
    The script. It adds rows of the type ``measurement`` to the index, removes
    them afterwards and refuses to run outside DDEV.

Start the demo with ``ddev start && ddev init-typo3``, set up an AiM provider
for embeddings and the :ref:`extension configuration <configuration-extension>`,
then run:

..  code-block:: bash

    ddev exec php Tests/Measurement/measure-hybrid-search.php corpus

It embeds the corpus with the configured provider and prints the requests,
the characters sent and the time the provider needed, and for every search the
rank and distance of the expected record. The distances of the expected records
and of the searches without a match show where
:confval:`extconf-semantic-max-distance` could separate them for this model.
``--hash-provider`` replaces the provider with vectors from a hash: it only
checks that the script works, its distances and matches mean nothing.

The search times above need no provider:

..  code-block:: bash

    ddev exec php Tests/Measurement/measure-hybrid-search.php scale --records=1000,10000,50000

Search times and matches of a model depend on its provider and hardware, so
this documentation gives none. Measure them with the provider you plan to use.
