..  _configuration-as-code-records:

===========================
What happens to the records
===========================

*   A new key creates a record, and changed fields under a key update it.
*   A renamed synonym group, pinned result, expectation or filter keeps its record if it is
    :ref:`recognised <configuration-as-code-adoption>`, by the same terms,
    phrases, result or option tags. Otherwise the old record is hidden and a new one is created, so
    search plugins still select the old filter. A changed option key is a new tag
    and therefore a new option, unless only its case changed.
*   A renamed indexer configuration has a new identifier. The records of an
    external source get a new type, and the next full indexing run removes those
    of the old one.
*   A record from a file that was edited, hidden, moved or deleted in the backend
    is restored with the next synchronisation, a translation also if its filter
    was renamed in the file. An indexer configuration that a file replaced is
    left alone once it was moved to another storage folder.
*   Two changes by hand are reported as an error instead, and nothing of the
    site is written: another option with the tag of an option from a file in the
    same filter, unless the file moves that option, and a new translation in
    place of a deleted translation from a file. Delete the new record. A
    translation that got another language or default record after it was removed
    from the file does not count as deleted here.
*   Records that no file defines are not touched. Only translations of a filter
    or option from a file get the values that are not translated.
*   Uids, slugs of existing filter options and index records are never changed by
    a synchronisation.

..  _configuration-as-code-adoption:

Taking over existing records
============================

A record you created by hand is taken over instead of creating a second one, if
it is in the storage folder, no file owns it yet and it is recognised:

Synonym group
    Same language and the same terms, in any order and case. The mode of the
    file is written. Two such groups are an error: delete one of them.

Pinned result
    Same language and the same phrases, in any order and case. The results and
    times of the file are written. Two such records are an error.

Search expectation
    Same language, result and user groups and the same phrase in any case. The
    position of the file is written. Two such records are an error.

Filter
    Its options have exactly the tags of the file. It keeps its uid, so search
    plugins keep working, and its options keep their uid and slug, so filter URLs
    keep working. A filter without options also needs the same title and type.

Filter option
    Only as part of its filter.

Translation of a filter or option
    Same default record and language, whatever its title is. The title of the
    file is written. This includes a translation that was removed from the file
    and that you then gave another language and title, if the file later defines
    that language. :bash:`--dry-run` lists it as ``adopted with changes`` before
    anything is written. To keep your title, enter it in the file. Two
    translations of the same record and language are an error.

Indexer configuration
    All columns except the title have the values of the file, and a field the
    file leaves out is empty or has the default of ke_search. The record is
    hidden and linked to the file, so nothing is indexed twice.

Page ranking
    Reported as ``adopted`` if the page properties already hold the same factor.

``replaces`` names a filter or an indexer configuration explicitly, for example
when the options differ:

..  code-block:: yaml

    filters:
      content_type:
        title: 'Content type'
        replaces: 7
        options:
          news:
            title: 'News'

A replaced filter is overwritten with the values of the file. Options of this
filter that no file ever defined stay assigned and are left as they are; one you
remove from the file later is hidden. A
replaced indexer configuration is only hidden. The uid has to name a record of
the storage folder that no file owns. A tag that belongs to an option outside
the adopted filter is an error, as is a visible indexer configuration of the
storage folder with the same type, starting points, single pages, record folders,
directories and file storage but other values: name it with ``replaces`` or
remove it.

..  _configuration-as-code-removal:

Removed definitions and files
=============================

A record whose definition or file disappears, also because the site stops using
a set, is **hidden**, never deleted, and marked "File removed". Delete it, or
define it again to take it over. An indexer configuration from a file simply
disappears, and the next full indexing run removes its index records; a record
it replaced stays hidden. A page without its entry has the factor of its page
properties again or, if those set none, the one it inherits from a parent page,
which may come from a file.

What editors see
================

..  figure:: /Images/ManagedRecords.png
    :alt: Records module with the badges "Managed in file" and "Out of sync" on records from files

    File-managed records in the backend module

The module :guilabel:`Records` (:guilabel:`List` in TYPO3 13) marks the records
of the files with a badge:

Managed in file
    The record belongs to a file. The tooltip names it.

Out of sync
    The record was changed since the last import, for example by SQL, a script or
    a button of this module. The next synchronisation restores it, and
    :bash:`--dry-run` shows what it changes.

File removed
    The definition is gone and the record is hidden. It is an ordinary record
    again.

The edit form of a record from a file names the file above the fields, and the
fields the file manages are read-only. The filter options of a filter stay
editable, as a filter can hold options no file defines; options from files are
read-only themselves. An indexer configuration that a file replaced is read-only
as a whole. Records that no file owns are not marked and stay editable.

In the page properties, :guilabel:`Search ranking factor` is read-only and shows
:guilabel:`Set in file` with the factor where a file sets it.

ke_search shows indexer configurations from files with its "YAML" badge in its
backend module :guilabel:`Faceted Search`.

Workspaces and translations
===========================

The records of the search configuration have no workspaces, so files always
write live records. Page versions of a workspace are not affected, as files never
write to pages.

Translations of filters and options are records of the site languages the files
name, connected to the default record. Fields that are not translated, such as
``automated_tagging``, are copied from it. Synonym groups, pinned results
and expectations have no translations: each lists its ``languages``.

Limits
======

*   Search plugins select filters by uid. A filter that a file creates in an
    empty database has a new uid: select it in the search plugin once. A filter
    that is taken over keeps its uid.
*   A site has one storage folder for its index and its records from files.
*   Changed tags, automated tagging, indexer fields and ranking factors reach the
    search results with the next full indexing run.
