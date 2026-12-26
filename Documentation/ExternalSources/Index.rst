..  _external-sources:

================
External sources
================

A search can also find the content of another TYPO3 installation. The other
installation exports the public records of its search index, and an indexer
configuration of type ``kesearch_extended_external`` stores them in the own
index during each full indexing run. They are found, filtered and sorted like
the own records and link to the other installation.

..  _external-sources-export:

Exporting the index of a site
=============================

On the installation that shares its content, switch the export on per site and
name the environment variable with the tokens and the folders of the index:

..  code-block:: yaml
    :caption: config/sites/my-site/settings.yaml

    kesearchExtended:
      export:
        enabled: true
        tokenEnv: KESEARCH_EXPORT_TOKENS
        startingPoints: '20'

..  code-block:: bash
    :caption: .env

    KESEARCH_EXPORT_TOKENS=token-of-the-first-consumer,token-of-the-second-consumer

Give each consuming installation its own long random token, so a single one
can be revoked. See :confval:`setting-export-enabled`,
:confval:`setting-export-token-env` and
:confval:`setting-export-starting-points`.

The export lists only what an anonymous visitor of the site finds:

*   index records in the starting points of the setting, if they lie inside
    the site,
*   in a language of the site or in all languages,
*   without user group (empty or ``0``) and within their start and end time.

The user groups of the request do not count, and the hidden content, the tags
and the user groups of a record are never sent. The export shows the index as
of the last indexing run of the site.

A ``GET`` request with the token as bearer token and the parameter
``tx_ximatypo3kesearchextended_export[after]`` to any page of the site returns
50 records per page. The first page is ``after=0``, each next page continues
after the value of ``next`` of the previous one, the last page has ``null``:

..  code-block:: text

    curl -H 'Authorization: Bearer token-of-the-first-consumer' \
        'https://example.com/?tx_ximatypo3kesearchextended_export[after]=0'

..  code-block:: json

    {
        "total": 120,
        "revision": "5f0c3a9d27e4b1c8f6a2d90e7b3c4a1f8e6d2b70",
        "documents": [
            {
                "id": "page:20:4:0:4:::0",
                "url": "https://example.com/about",
                "title": "About us",
                "content": "Opening hours of the library",
                "abstract": "",
                "locale": "en-US",
                "sortdate": 1776254400,
                "starttime": 0,
                "endtime": 0
            }
        ],
        "next": 3187
    }

``id`` stays the same for a record across indexing runs. ``url`` is the
absolute link of the record in its language, or ``null`` without a link.
``locale`` is the locale of the language of the site, or ``null`` for a record
of all languages. The dates are Unix timestamps. Pages continue after the last
record instead of counting from the start, so records removed by an indexing
run while a consumer reads do not shift the following pages. ``revision``
changes while the site is indexed; a consumer discards a read during which it
changed. A page whose records change while they are read answers with status
503 and ``Retry-After``.

Without a valid token the export answers with status 401. Answers are sent
with ``Cache-Control: no-store``, the parameter is excluded from the cHash.
While the export is switched off, and for other methods than ``GET``, the page
is rendered as usual.

..  _external-sources-import:

Indexing another installation
=============================

On the installation that searches, add an indexer configuration in a YAML file
of ke_search, in ``Configuration/KeSearch/IndexerConfigurations/`` of your
site package:

..  code-block:: yaml
    :caption: EXT:my_sitepackage/Configuration/KeSearch/IndexerConfigurations/partner_site.yaml

    identifier: partner_site
    title: 'Partner site'
    type: kesearch_extended_external
    storagepid: 42
    filteroption: 7
    adapter: typo3
    source_url: 'https://www.example.org/'
    token_env: KESEARCH_PARTNER_SITE_TOKEN

``identifier``
    Lowercase letters, digits, ``_`` and ``-``. The records get the type
    ``external_<identifier>``, for example ``external_partner_site``, one result
    type per source. A changed identifier is a new source.

``storagepid``
    The folder the records are stored in. Add it to the starting points of the
    search plugin.

``filteroption``
    Optional, the uid of a filter option every record gets. Tags of the other
    installation are not taken over.

``adapter``
    ``typo3`` for the export above.

``source_url``
    The URL of the source, an ``http`` or ``https`` URL for every adapter. For
    ``typo3`` the base URL of the exporting site, with ``https``.

``token_env``
    The name of the environment variable with the token. The token is sent in
    the ``Authorization`` header only; redirects are not followed.

``language``
    Optional, ``auto`` by default: a record gets the language of the site of
    the storage folder with the same locale, else the first one with the same
    language code. Records without a matching language are skipped, records of
    all languages stay records of all languages. A language id instead stores
    every other record in that language.

``min_ratio`` and ``max_stale_days``
    Optional, see :ref:`external-sources-errors`.

The records are stored without user group, with the start and end time of the
other installation. Only full indexing runs read the source; incremental runs
skip it and keep its records.

..  _external-sources-errors:

Removed records and errors
==========================

A complete full run stores every record of the source, and the cleanup of
ke_search removes those that the source no longer sends.

A run that is not complete keeps the records of the source and adds an error to
the indexing report and the notification mail of ke_search:

*   an invalid configuration, an unknown adapter or an empty environment
    variable,
*   an unreachable source, any status other than 200, also 401 and 403, a
    redirect, a broken page, a page that does not continue the previous one, an
    export that changed while it was read, a document with missing or mistyped
    fields, a document sent twice, or more or fewer records than the export
    announced,
*   no stored record,
*   fewer stored records than ``min_ratio`` (default ``0.5``) times the records
    of the source before the run,
*   an unexpected error.

Single invalid records are skipped and logged: without id, title or language,
or with a URL that is not ``http`` or ``https``. An own adapter that yields an
id twice gets the second record skipped too.

Records are kept for at most ``max_stale_days`` (default ``7``) after the last
complete run of the source. After that, a failing run lets the cleanup remove
them, so content withdrawn from a failing source does not stay searchable.
``0`` removes them with the first failing run.

..  _external-sources-adapter:

Own adapters
============

An adapter fetches the documents of one kind of source. Implement
``Xima\XimaTypo3KesearchExtended\Integration\External\ExternalSourceAdapterInterface``
in your extension; with autoconfiguration it is registered by its identifier,
the value of the option ``adapter``:

..  code-block:: php
    :caption: EXT:my_extension/Classes/Search/ProductAdapter.php

    use Xima\XimaTypo3KesearchExtended\Integration\External\ExternalDocument;
    use Xima\XimaTypo3KesearchExtended\Integration\External\ExternalSourceAdapterInterface;
    use Xima\XimaTypo3KesearchExtended\Integration\External\SourceConfiguration;

    final class ProductAdapter implements ExternalSourceAdapterInterface
    {
        public static function getIdentifier(): string
        {
            return 'products';
        }

        public function fetch(SourceConfiguration $configuration): iterable
        {
            yield new ExternalDocument(
                id: 'product-1',
                url: 'https://shop.example.org/product-1',
                title: 'Notebook',
                content: 'A notebook for the office desk',
                locale: 'en-US',
            );
        }
    }

``fetch()`` yields only documents an anonymous visitor of the source may see.
It throws ``InvalidSourceConfigurationException`` for a missing or invalid
option of the adapter, read from ``$configuration->options``, and
``SourceUnavailableException`` as soon as the documents would be incomplete.
The adapter never writes to the index: storing, removing and keeping records
is the same for all adapters.
