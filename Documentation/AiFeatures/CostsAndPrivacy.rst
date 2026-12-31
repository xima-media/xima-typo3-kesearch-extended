..  _hybrid-search:

=================
Costs and privacy
=================

The semantic search sends texts to an AI provider: the content of your index and what
visitors search for. This chapter helps you to choose the provider, to estimate the
costs and to inform your visitors.

It applies to the :ref:`embeddings <embeddings>` and everything that uses them.
:ref:`AI answers <configuration-answer-data>` and :ref:`synonym proposals
<synonym-proposals-data>` have rules of their own. With semantic results on, the question
for an AI answer can also be sent to the provider for embeddings, as a visitor query.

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
    result.

Which provider receives the data is set in AiM and, with
:confval:`extconf-aim-provider`, in the extension configuration.

..  _hybrid-search-privacy:

Privacy
=======

*   Requests of the command follow the privacy level of the AiM configuration,
    which may log the indexed text. With :confval:`extconf-aim-provider` empty,
    AiM may also ask its fallback providers.
*   ke_search stores search words in its own statistics, with or without this
    extension.
*   With an external provider, check whether a data processing agreement is
    needed and mention the provider in the privacy policy.

..  _configuration-visitor-queries:

Protection of visitor queries
-----------------------------

Visitor queries are the requests for embeddings that searches, the autocomplete and the
search for the sources of an AI answer send for visitors. AiM's budgets and rate limits apply to backend users only, so this
extension protects them:

*   Limits per IP address and per day cap the requests, see
    :confval:`extconf-visitor-requests-per-minute` and
    :confval:`extconf-visitor-requests-per-day`. IP addresses are only stored as a keyed
    hash.
*   AiM logs the requests with the privacy level *reduced*, or stricter if the AiM
    configuration says so: tokens, costs and duration, never the search words.
*   They go to one provider only: the one set in :confval:`extconf-aim-provider`
    or, if that is empty, AiM's default provider for embeddings. AiM's fallback
    chain is not used, because AiM logs the errors of fallback providers.
*   Failures are logged by their error code only, because provider messages can
    quote the input.
*   AiM adds no system prompt to embedding requests.

At a limit, without AiM or when the provider fails, the search answers with the keyword
search alone.

Listeners of AiM's own events receive the search words; check that such
listeners log no request content.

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
    *   -   AI answer on a site with semantic results
        -   One per question, to find the sources, also if the answer comes from the
            cache
    *   -   :ref:`Search expectations <expectations>`
        -   At most one per phrase and run. They do not count against the visitor
            limits, but a limit of ``0`` stops them too.

No request is made while no embeddings exist for the starting points, language
and configured model of the site, for example before the first run of the command.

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
these chunks:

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
those that pass its conditions, such as starting points, language, filters,
user groups, start and end time.

..  _hybrid-search-measuring:

Measuring with your provider
============================

Search times and matches of a model depend on its provider and hardware. Measure them
with the provider you plan to use, with relevant and irrelevant searches of your own
content. This also shows a good value for :confval:`extconf-semantic-max-distance`.

The `repository <https://github.com/xima-media/xima-typo3-kesearch-extended>`__
contains files to do this with neutral texts in its DDEV demo. They are not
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
and of the searches without a match show where a maximum distance could separate them
for this model. ``--hash-provider`` replaces the provider with vectors from a hash: it
only checks that the script works, its distances and matches mean nothing.

The search times above need no provider:

..  code-block:: bash

    ddev exec php Tests/Measurement/measure-hybrid-search.php scale --records=1000,10000,50000
