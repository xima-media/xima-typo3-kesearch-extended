..  _configuration-as-code:

=====================
Configuration as code
=====================

Keep the search configuration as YAML files in version control. The files are
the source of truth and the database follows them, without a manual step per
deployment. Synonym groups, filters, filter options, indexer configurations and
the ranking factors of pages can be kept this way.

Without files nothing changes: records created in the backend stay as they are.

Setting up a site
=================

Set the folder that stores the search index of the site in its
:file:`config/sites/<site>/settings.yaml`:

..  code-block:: yaml

    kesearchExtended:
      storagePid: 20

Records from files are stored in this folder. Sites with files need it, and two
of them cannot share a folder.

File layout
===========

..  code-block:: text

    config/sites/<site>/kesearch/*.yaml
    EXT:<extension>/Configuration/Sets/<Set>/kesearch/*.yaml

The first path holds the files of the project, any number with any split. The
second holds files shipped by a site set, which apply to every site using the
set.

All files of a site are merged by section and key. The same key in two files of
the project, or in two files of sets, is an error. A key in a project file
replaces the record a set ships under that key as a whole. To hide a record of
a set, use:

..  code-block:: yaml

    synonyms:
      laptop:
        disabled: true

Synonyms
========

..  code-block:: yaml

    synonyms:
      laptop:
        terms: [laptop, notebook, 'portable computer']
      cycling:
        terms: [cycling, bicycle]
        mode: one_way
        languages: [en]

The key, here ``laptop``, identifies the group. It may contain lowercase
letters, digits, ``-`` and ``_``.

``terms``
    At least two terms, see :ref:`synonyms`.

``mode``
    ``equivalent`` (default) or ``one_way``.

``languages``
    Language codes of the site, for example ``de``. Use the locale, for example
    ``de-CH``, to tell two languages with the same code apart; the code alone
    means both. Without this field the group applies to all languages. A code the
    site has no language for is skipped with a warning.

``disabled``
    ``true`` hides the group.

Filters
=======

..  code-block:: yaml

    filters:
      content_type:
        title: 'Content type'
        rendertype: checkbox
        translations:
          de: { title: 'Inhaltstyp' }
        options:
          news:
            title: 'News'
            automated_tagging: ['@root']
            translations:
              de: { title: 'Neuigkeiten' }
          events:
            title: 'Events'

The key of a filter follows the same rule as the key of a synonym group. The
fields have the names of the ke_search records:

``title``
    Required.

``rendertype``
    ``select`` (default), ``list``, ``checkbox`` or ``dateRange``.

``markAllCheckboxes``, ``shownumberofresults``, ``alphabeticalsorting``
    ``true`` or ``false``. ``alphabeticalsorting`` is on by default: switch it
    off to show the options in the order of the file.

``amount``, ``target_pid``
    A number and a page.

``options``
    The options of the filter in their order. The key of an option is its tag:
    letters and digits, at least as long as the minimal search word length of
    ke_search, unique in the site regardless of case and not starting with
    ``syscat``. An option has a ``title``, ``automated_tagging``,
    ``automated_tagging_exclude`` (lists of pages) and ``translations``.

``translations``
    The translated ``title`` by language code or locale (``de``, ``de-CH``). A
    language the site does not have, or its default language, is skipped with a
    warning.

    As after a translation in the backend, a translated filter lists translated
    options. An option without a title in the file for such a language gets the
    default title once, which editors can change. A filter with options can have
    one translation per language, hidden ones included: two would list the same
    options, so the synchronisation reports an error.

``replaces``
    The uid of a filter in the storage folder that this definition takes over.

``disabled``
    ``true`` hides the filter and its options.

A field you leave out has the default of the ke_search backend form. Pages are
given as uid, ``@root`` (root page of the site) or ``@storage`` (storage
folder).

Existing filters
----------------

A filter you created by hand in the storage folder is taken over if the tags of
its options are exactly those of the file. It keeps its uid, so search plugins
keep working, and its options keep their uid and slug, so filter URLs keep
working. A filter without options also needs the same title and type.

If the options differ, name the filter with ``replaces``. Options of this
filter that the file does not define stay assigned and are left as they are. A
tag that belongs to an option outside the adopted filter is an error.

A filter created from a file in an empty database has a new uid: select it in
the search plugin once.

Options that ke_search generates from categories are never changed. Changed
tags and automated tagging reach the search results with the next full indexing
run.

.. _configuration-as-code-indexers:

Indexer configurations
======================

..  code-block:: yaml

    indexer_configurations:
      pages:
        title: 'Pages'
        type: page
        startingpoints_recursive: '@root'
        filteroption: news
        ranking_factor: 1.5
        ranking_files: true
      docs:
        title: 'Documentation'
        type: kesearch_extended_external
        adapter: sitemap
        source_url: 'https://docs.example.org/sitemap.xml'

The keys are those of the YAML indexer configurations of ke_search. The
identifier is ``<site>.<key>``, here ``main.pages`` for a site ``main``, so the
records of the external source ``docs`` have the type ``external_main.docs``.

``title``, ``type``
    Required.

``storagepid``
    Always the storage folder of the site: leave it out.

``startingpoints_recursive``, ``single_pages``, ``sysfolder``, ``targetpid``
    Pages as uid, ``@root`` or ``@storage``.

``filteroption``
    The tag of a filter option that the files of the site define, not a uid.

``ranking_factor``, ``ranking_files``
    The :ref:`ranking factor <ranking>` from 0.1 to 10 and whether it applies to
    files.

``replaces``, ``disabled``
    As for filters.

Other fields with a single value are passed to the indexer, as options of
:ref:`external sources <external-sources>` or of your own indexers. A typo in
such a name is therefore not reported. ``uid``, ``pid``, ``identifier``,
``source``, ``sourceFile``, ``extensionKey``, ``hidden``, ``deleted`` and the
database columns of the ranking factor are reserved.

No record is created: ke_search reads these configurations from the last
successful import and shows them with its "YAML" badge in the backend module
"Search (ke_search)". A broken file therefore never removes a configuration from
an indexing run, which would delete its index records. Run a full indexing after
a change.

A change that ends ``index_content_with_restrictions`` for a storage folder is
an error while the indexer is running: the running indexer would still write
protected content. Synchronise again afterwards. An indexer that starts while
such a change is written waits for it. The page words of that folder
stay out of the :ref:`spelling vocabulary <spelling-vocabulary>` until it is
indexed again.

Existing indexer configurations
-------------------------------

A configuration created in the backend with exactly the same values is hidden
and linked to the file, so nothing is indexed twice. All columns except the
title count, and a field the file leaves out has to be empty or have the default
of ke_search.

A visible configuration of the storage folder with the same type and the same
starting points, single pages, record folders, directories and file storage, but
other values, is an error that names its uid. Name it with ``replaces``, which
hides it without changing it, or remove it.

A definition that disappears takes its configuration with it, and the next full
indexing run removes its index records. A hidden record stays hidden.

.. _configuration-as-code-ranking:

Page ranking factors
====================

..  code-block:: yaml

    ranking:
      pages:
        '@root': 1.0
        42: 2.0

Each entry sets the :ref:`ranking factor <ranking>` of a page, from 0.1 to 10,
for the page and its subpages. The page is given as uid, ``@root`` or
``@storage`` and has to be a page of the default language. Quote ``'@root'``
and ``'@storage'``.

On a page, the factor of a file wins over :guilabel:`Search ranking factor` in
the page properties. A subpage with a factor of its own, from a file or from its
page properties, wins over its parents. Without the entry the page properties
apply again.

Files never write to the pages: the factor is kept with the last successful
import and reaches the search results with the next full indexing run.

Entries are merged page by page: a project file replaces what a set says about a
page, also if one of them says ``@root`` and the other the uid. To drop the
factor a set ships:

..  code-block:: yaml

    ranking:
      pages:
        '@root': { disabled: true }

The same page twice in the files of the project, or in those of sets, is an
error, as is a page whose factor the files of another site set.

What editors see
================

..  figure:: /Images/ManagedRecords.png
    :alt: List module with the badges "Managed in file" and "Out of sync" on records from files

    File-managed records in the list module

The list module marks the records of the files with a badge:

Managed in file
    The record belongs to a file. The tooltip names it.

Out of sync
    The record was changed since the last import, for example by SQL, a script or
    a button of the list module. The next synchronisation restores it, and
    :bash:`--dry-run` shows what it changes.

File removed
    The definition is gone and the record is hidden. It is an ordinary record
    again, see :ref:`configuration-as-code-records`.

The edit form of a record from a file names the file above the fields, and the
fields the file manages are read-only. The filter options of a filter stay
editable, as a filter can hold options no file defines; options from files are
read-only themselves. An indexer configuration that a file replaced is read-only
as a whole. Records that no file owns are not marked and stay editable.

In the page properties, :guilabel:`Search ranking factor` is read-only and shows
:guilabel:`Set in file` with the factor where a file sets it.

ke_search shows indexer configurations from files with its "YAML" badge in the
backend module "Search (ke_search)".

.. _configuration-as-code-records:

What happens to the records
===========================

*   A new key creates a record, a changed one updates it.
*   A group you created by hand in the storage folder, with the same language and
    the same terms in any order, is taken over instead of creating a second one.
    Two such groups are an error: delete one of them.
*   A record whose definition disappears is hidden, never deleted.
*   A record from a file that was edited, hidden, moved or deleted in the backend
    is restored with the next synchronisation.
*   Records that no file defines are not touched. Only translations of a filter
    or option from a file get the values that are not translated.

.. _configuration-as-code-export:

Moving an existing setup into files
===================================

Records you created in the backend do not have to be typed again. Set
``kesearchExtended.storagePid`` to the folder of the index, then write the
records of a site into files:

..  code-block:: bash

    vendor/bin/typo3 kesearch-extended:config:export --site=main
    vendor/bin/typo3 kesearch-extended:config:sync --dry-run

The export writes :file:`synonyms.yaml`, :file:`filters.yaml`,
:file:`indexer_configurations.yaml` and :file:`ranking.yaml` into
:file:`config/sites/<site>/kesearch/`. Review them and commit them. The next
synchronisation takes the records over with their uid instead of creating new
ones. As for any changed file, that happens on the next request.

It exports the records that no file owns: synonym groups, filters with their
options and translations, indexer configurations of the storage folder, and the
ranking factors of the pages of the site. Hidden records and options generated
from categories are left out. Pages are written as ``@root`` or ``@storage``
where they match. The keys of the options are their tags, the other keys come
from the title or the first term.

``--type``
    Only ``synonyms``, ``filters``, ``indexer_configurations`` or ``ranking``.
    Indexer configurations refer to filter options by their tag, so export the
    filters first or together with them.

A file the export does not replace counts as it is: the filter option tags,
keys and ranking factors it defines are taken into account.

``--force``
    Overwrite existing files. A file whose records are already imported is never
    overwritten, as the other records in it would be hidden. That also covers a
    file reached through another path, such as a linked directory, a file that
    cannot be read, and any file while one that records were imported from is missing.
    To export records you created later, rename that file and synchronise
    first. The same applies to every existing file that is, or lies in a
    directory, outside the project.

A record a file cannot express, such as an option with an invalid tag or in two
filters, or a filter or option that refers to a deleted page, is skipped with a
warning. ``replaces`` is written where a record
cannot be recognised without it, such as a filter with a hidden option. Its uid
only fits this database: after the import, remove it before the files reach
another one.

Nothing is written if the synchronisation would report an error for the files
or would not take over an exported record.

Synchronisation
===============

The first request or command after a file or site setting changed imports the
files, as does the first one after the caches were flushed. A change in the
backend alone does not start an import.

A file with an error is never imported in part: nothing of that site is written
and the database keeps its last state. Requests do not fail, the error is logged.
Errors that depend on the database, like a missing storage folder, are tried
again after five minutes.

..  code-block:: bash

    vendor/bin/typo3 kesearch-extended:config:sync --dry-run
    vendor/bin/typo3 kesearch-extended:config:sync

The command always imports and reports what it changed. It prints every error
with file and position and then ends with exit code 1, so a deployment can stop.

``--dry-run``
    Only report what would change.
