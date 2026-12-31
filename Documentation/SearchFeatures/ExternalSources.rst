..  _external-sources:

================
External sources
================

Visitors also find the content of another website in your search: of another TYPO3
installation or of any website with a sitemap. These results are found, filtered and
sorted like your own and link to their source.

Requirements
============

*   For another TYPO3 installation: this extension on both installations and a token
    they share. It exports the public records of its search index.
*   For any other website: a ``sitemap.xml``. The website is read page by page.
*   Full indexing runs. Only they read the source; incremental runs skip it and keep
    its records.

Set up
======

For another TYPO3 installation, first :ref:`export its index
<external-sources-export>`, then :ref:`index it <external-sources-import>`. For a
website, :ref:`index its sitemap <external-sources-sitemap>`. In both cases an indexer
configuration of the type ``kesearch_extended_external`` stores the records in your own
index during each full indexing run.

..  _external-sources-export:

Exporting the index of a site
-----------------------------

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
can be revoked.

The export lists only what an anonymous visitor of the site finds:

*   index records in the starting points of the setting, if they lie inside
    the site,
*   in a language of the site or in all languages,
*   without user group (empty or ``0``) and within their start and end time,
*   no page records of a folder with
    :ref:`protected content elements <protected-content>`.

The user groups of the request do not count, and the hidden content, the tags
and the user groups of a record are never sent.

..  _external-sources-import:

Indexing another installation
-----------------------------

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
    Letters, digits, ``_``, ``-`` and ``.``. The records get the type
    ``external_<identifier>``, for example ``external_partner_site``, one result
    type per source. A changed identifier is a new source.

``storagepid``
    The folder the records are stored in. Add it to the starting points of the
    search plugin.

``filteroption``
    Optional, the uid of a filter option every record gets. Tags of the other
    installation are not taken over.

``adapter``
    ``typo3`` for the export above, ``sitemap`` for a website, see
    :ref:`external-sources-sitemap`.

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
other installation.

The source can also be kept with the search configuration of a site, see
:ref:`configuration-as-code-indexers`.

..  _external-sources-sitemap:

Indexing a website by its sitemap
---------------------------------

The adapter ``sitemap`` reads the pages listed in a sitemap, or in the sitemaps
of a sitemap index, one level deep. Each page becomes a record with the text of
its main content:

..  code-block:: yaml
    :caption: EXT:my_sitepackage/Configuration/KeSearch/IndexerConfigurations/docs_site.yaml

    identifier: docs_site
    title: 'Documentation'
    type: kesearch_extended_external
    storagepid: 42
    filteroption: 8
    adapter: sitemap
    source_url: 'https://docs.example.org/sitemap.xml'
    content_selector: 'main'
    exclude_selector: 'nav, footer, .cookie-banner'
    allowed_hosts: 'www.example.org, cdn.example.org'
    max_documents: 2000

``source_url``
    The URL of the sitemap or sitemap index. Gzip compressed sitemaps work too.

``content_selector``
    Optional, ``body`` by default: the elements whose text is indexed. A page
    without such an element is skipped.

``exclude_selector``
    Optional: elements inside the content that are not indexed, like the
    navigation. ``script``, ``style``, ``noscript``, ``template`` and ``svg``
    are never indexed.

``allowed_hosts``
    Optional, comma separated: hosts besides the host of the sitemap whose
    pages and sitemaps are read. Every other URL is never requested, also when
    a page or sitemap redirects to it. Neither is a URL with a user name or
    password.

``max_documents``
    Optional, ``1000`` by default: a sitemap with more pages makes the source
    unavailable before a page is read.

``identifier``, ``storagepid``, ``filteroption``, ``language``, ``min_ratio``
and ``max_stale_days`` work as above.

The selectors support element names and ``*``, ``#id``, ``.class``,
``[attribute]`` and ``[attribute="value"]``, the descendant combinator (a
space), the child combinator ``>`` and lists separated by commas. Other
selectors are an invalid configuration.

Every request is sent without a cookie jar or credentials of its own and
verifies TLS as configured in ``$GLOBALS['TYPO3_CONF_VARS']['HTTP']['verify']``
(on by default). Headers set in ``$GLOBALS['TYPO3_CONF_VARS']['HTTP']['headers']``
are sent too, so don't put credentials such as ``Authorization`` or ``Cookie``
there when you index foreign websites. Up to 5 redirects are followed if they
stay on an allowed host; the record links to the URL that answered. A record
gets:

*   the ``<title>`` as title, the meta description as abstract,
*   the ``<lastmod>`` of the sitemap as date,
*   the language of the site of the storage folder that matches
    ``<html lang>``, see ``language`` above. A page without ``lang`` is skipped
    with ``language: auto`` and gets the configured language otherwise.

A page is skipped and removed from the index with the next full run if it

*   answers with 404, 410, 401, 403 or another status of 400 to 499 but 429,
*   is no HTML (``text/html`` or ``application/xhtml+xml``) or larger than
    2 MB,
*   is marked ``noindex`` or ``none`` by a robots meta tag or an
    ``X-Robots-Tag`` header,
*   has a canonical link to another URL; differences in the case of scheme
    and host, a fragment and a trailing slash do not count,
*   redirects to a host that is not allowed or more than 5 times.

A page that answers with a timeout, a connection error, 429 or a status of 500
and more keeps its record from the last run. If that happens to more than 10 %
of the pages, the source counts as unavailable, see below.

Settings
========

*   :confval:`setting-export-enabled`: switches the export on for a site
*   :confval:`setting-export-token-env`: the environment variable with the tokens
*   :confval:`setting-export-starting-points`: the folders of the index to export

The options of a source are fields of its indexer configuration, see above.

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
*   a sitemap that cannot be read completely: any status other than 200, a
    redirect to a host that is not allowed, no XML, no sitemap, a sitemap index
    inside a sitemap index, or more pages than ``max_documents``,
*   no stored record,
*   more than 10 % of the documents failing for now, like pages after a
    timeout,
*   fewer stored records, plus failed records kept from the last run, than
    ``min_ratio`` (default ``0.5``) times the records of the source before the
    run,
*   an unexpected error.

Single invalid records are skipped and logged: without id, title or language,
or with a URL that is not ``http`` or ``https``. An own adapter that yields an
id twice gets the second record skipped too.

Records are kept for at most ``max_stale_days`` (default ``7``) after the last
complete run of the source. After that, a failing run lets the cleanup remove
them, so content withdrawn from a failing source does not stay searchable.
``0`` removes them with the first failing run.

..  _external-sources-request:

Requesting the export
=====================

The adapter ``typo3`` does this for you. Read on if another system reads the export.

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
A document that fails only this time, like a page after a timeout, is yielded
as ``FailedDocument`` with its id and a reason: its record from the last run
is kept. The adapter never writes to the index: storing, removing and keeping
records is the same for all adapters.

Limits
======

*   The export shows the index as of the last indexing run of the other site. In your
    index, the records of a source are as old as your last full run.
*   Tags of the other installation are not taken over.
*   Sitemaps of a sitemap index are read one level deep.
*   If a source fails, its last records stay in the search for a while, see
    :ref:`external-sources-errors`.
