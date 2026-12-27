..  _configuration-as-code:

=====================
Configuration as code
=====================

Keep the search configuration as YAML files in version control. The files are
the source of truth and the database follows them, without a manual step per
deployment. Synonym groups, filters and filter options can be kept this way.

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
