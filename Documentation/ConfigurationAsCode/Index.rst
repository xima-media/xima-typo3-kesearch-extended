..  _configuration-as-code:

=====================
Configuration as code
=====================

Keep the search configuration as YAML files in version control. The files are
the source of truth and the database follows them, without a manual step per
deployment. Records that no file ever owned stay as they are. Removing a file
does change the records it owned, those taken over from the backend included,
see :ref:`configuration-as-code-removal`.

What can be kept in files
=========================

Records whose only purpose is to configure the search:

*   :ref:`synonym groups <configuration-as-code-synonyms>`
*   :ref:`pinned results <configuration-as-code-pinned-results>`
*   :ref:`search expectations <configuration-as-code-expectations>`
*   :ref:`filters and filter options <configuration-as-code-filters>`
*   :ref:`indexer configurations <configuration-as-code-indexers>`
*   :ref:`ranking factors of pages <configuration-as-code-ranking>`

Search fields of content, such as page tags, the abstract, the result image,
"no search" on files or the filters assigned to a category, are content and stay
with their record. Filter options that ke_search generates from categories are
never read, written or exported. Settings of the extension, of ke_search and
of the plugins are already code. So :ref:`freshness <ranking-freshness>` belongs
into the :file:`settings.yaml` of the site or of a site set.

Data the search collects or derives is not configuration and stays in the
database: the index, statistics, embeddings, the spelling vocabulary, phrases
dismissed in the :ref:`zero result report <zero-results>` and the phrases
already sent for :ref:`synonym proposals <synonyms>`. A proposed synonym group
is exported like any other once it is visible. Pages and limit of the content
elements :guilabel:`Most searched pages` and :guilabel:`Related pages by content` are
content.

Setting up a site
=================

Set the folder that stores the search index of the site in its
:file:`config/sites/<site>/settings.yaml`:

..  code-block:: yaml

    kesearchExtended:
      storagePid: 20

Records from files are stored in this folder. A site with files needs it, and
two such sites cannot share a folder. Run :bash:`vendor/bin/typo3 extension:setup`
once, so the tables exist.

..  _configuration-as-code-files:

File layout and site sets
=========================

..  code-block:: text

    config/sites/<site>/kesearch/*.yaml
    EXT:<extension>/Configuration/Sets/<Set>/kesearch/*.yaml

The first path holds the files of the project, any number with any split. The
second holds files shipped by a site set, which apply to every site using the
set, also through another set that depends on it.

All files of a site are merged by section and key. The same key in two files of
the project, or in two files of sets, is an error. A key in a project file
replaces the record a set ships under that key as a whole; fields are not merged.
:ref:`Page ranking factors <configuration-as-code-ranking>` are merged page by
page instead.
To drop a record of a set, use ``disabled``:

..  code-block:: yaml

    synonyms:
      laptop:
        disabled: true

Keys of records may contain lowercase letters, digits, ``-`` and ``_``.

Example
=======

A set usually refers to pages as ``@root`` (root page of the site) and
``@storage`` (storage folder), because uids differ between projects:

..  literalinclude:: _Examples/set.yaml
    :language: yaml
    :caption: EXT:my_sitepackage/Configuration/Sets/MySite/kesearch/search.yaml

The project overrides it for one site. Page 42 stands for a page of that site:

..  literalinclude:: _Examples/project.yaml
    :language: yaml
    :caption: config/sites/main/kesearch/search.yaml

A request to the site imports changed files right away. So check them on an
installed CI or staging copy before you deploy them:

..  code-block:: bash

    vendor/bin/typo3 kesearch-extended:config:sync --dry-run

More
====

..  toctree::
    :titlesonly:

    Schema
    Records
    Deployment
    Export
