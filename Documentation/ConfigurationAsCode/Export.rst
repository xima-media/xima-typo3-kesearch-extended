..  _configuration-as-code-export:

===================================
Moving an existing setup into files
===================================

Records you created in the backend do not have to be typed again. Set
``kesearchExtended.storagePid`` to the folder of the index, then write the
records of a site into files:

..  code-block:: bash

    vendor/bin/typo3 kesearch-extended:config:export --site=main
    vendor/bin/typo3 kesearch-extended:config:sync --dry-run

The export writes :file:`synonyms.yaml`, :file:`pinned_results.yaml`,
:file:`expectations.yaml`, :file:`filters.yaml`, :file:`indexer_configurations.yaml` and
:file:`ranking.yaml` into
:file:`config/sites/<site>/kesearch/`. Review them and commit them. The next
synchronisation takes the records over with their uid instead of creating new
ones. As for any changed file, that happens on the next request.

It exports the records that no file owns: synonym groups, pinned results,
search expectations, filters with their
options and translations, indexer configurations of the storage folder, and the
ranking factors of the pages of the site. Hidden records and options generated
from categories are left out. Pages are written as ``@root`` or ``@storage``
where they match. The keys of the options are their tags, the other keys come
from the title, the first term or the first phrase.

``--type``
    Only ``synonyms``, ``pinned_results``, ``expectations``, ``filters``,
    ``indexer_configurations`` or ``ranking``.
    Indexer configurations refer to filter options by their tag, so export the
    filters first or together with them.

A file the export does not replace counts as it is: the filter option tags,
keys and ranking factors it defines are taken into account.

``--force``
    Overwrite existing files. A file whose records are already imported is never
    overwritten, as the other records in it would be hidden. That also covers a
    file reached through another path, such as a linked directory, a file that
    cannot be read, and any file while one that records were imported from is missing.
    Restore an unreadable or missing file first. To export records you created
    later, rename the imported file to another ``.yaml`` name in the same
    directory and synchronise first. The same applies to every existing file that
    is, or lies in a directory, outside the project.

A record a file cannot express, such as an option with an invalid tag or in two
filters, or a filter or option that refers to a deleted page, is skipped with a
warning. ``replaces`` is written where a record cannot be recognised without it,
such as a filter with a hidden option. Its uid only fits this database: after the
import, remove it before the files reach another one. If the same filter exists
there and is not recognised without it, set ``replaces`` to its uid in that
database for the first synchronisation and remove it again afterwards.

Nothing is written if the synchronisation would report an error for the files
or would not take over an exported record.
