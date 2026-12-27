..  _configuration-as-code:

=====================
Configuration as code
=====================

Keep the search configuration as YAML files in version control. The files are
the source of truth and the database follows them, without a manual step per
deployment. Synonym groups are the first records that can be kept this way.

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

What happens to the records
===========================

*   A new key creates a group, a changed one updates it.
*   A group you created by hand in the storage folder, with the same language and
    the same terms in any order, is taken over instead of creating a second one.
    Two such groups are an error: delete one of them.
*   A group whose definition disappears is hidden, never deleted.
*   A group from a file that was edited, hidden, moved or deleted in the backend
    is restored with the next synchronisation.
*   Groups that no file defines are not touched.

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
