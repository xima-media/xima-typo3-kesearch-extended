..  _configuration-as-code-schema:

================
Schema reference
================

A file is a mapping of up to six sections: ``synonyms``, ``pinned_results``,
``expectations``, ``filters``, ``indexer_configurations`` and ``ranking``.
Unknown sections and unknown fields are errors, so a typo never passes
silently. The one exception are the fields of
:ref:`indexer configurations <configuration-as-code-indexer-options>`.
The six sections cover every configuration record of this extension and of
ke_search, see :ref:`what is not configuration <configuration-as-code>`.
A record with ``disabled: true`` is not validated further: values such as the
options of a filter or the fields of an indexer configuration are ignored.
Unknown fields of a synonym group, pinned result, expectation or filter itself are still errors.

Columns such as ``uid``, ``pid``, ``sorting``, ``slug``, ``hidden`` or
``deleted`` cannot be set: they follow from the key, the nesting, the order and
the storage folder.

A *page* is a uid, ``'@root'`` (root page of the site) or ``'@storage'``
(storage folder). Quote the two names.

..  _configuration-as-code-synonyms:

Synonym groups
==============

..  code-block:: yaml

    synonyms:
      laptop:
        terms: [laptop, notebook]

The key, here ``laptop``, identifies the group.

..  confval:: terms
    :name: file-synonym-terms
    :type: list of strings
    :required: true

    At least two different terms, one line each, see :ref:`synonyms`.
    Example: ``[laptop, notebook, 'portable computer']``

..  confval:: mode
    :name: file-synonym-mode
    :type: string
    :default: ``equivalent``

    ``equivalent`` or ``one_way``, where the first term expands to the others.
    Example: ``mode: one_way``

..  confval:: languages
    :name: file-synonym-languages
    :type: list of language codes
    :default: all languages

    Language codes of the site. Use the locale, for example ``de-CH``, to tell
    two languages with the same code apart; the code alone means both. A code
    the site has no language for is skipped with a warning.
    Example: ``[en, de-CH]``

..  confval:: disabled
    :name: file-synonym-disabled
    :type: boolean
    :default: ``false``

    ``true`` hides the group. Example: ``disabled: true``

..  _configuration-as-code-pinned-results:

Pinned results
==============

..  code-block:: yaml

    pinned_results:
      jobs:
        phrases: [jobs, application]
        results: [42, tt_content_7]

The key, here ``jobs``, identifies the :ref:`pinned result <pinned-results>`.

..  confval:: phrases
    :name: file-pinned-phrases
    :type: list of strings
    :required: true

    The search phrases. Quote numbers. Example: ``[jobs, 'job application']``

..  confval:: results
    :name: file-pinned-results
    :type: list of pages and records
    :required: true

    A page, or table and uid of a content element, news record or address, in
    the order they appear. Example: ``['@root', 42, tt_content_7]``

..  confval:: languages
    :name: file-pinned-languages
    :type: list of language codes
    :default: all languages

    As for synonym groups. Example: ``[en, de-CH]``

..  confval:: starttime
    :name: file-pinned-starttime
    :type: date, or date and time, in quotes
    :default: none

    In the time zone of TYPO3 unless it names one.
    Example: ``'2027-01-31'`` or ``'2027-01-31 08:00'``

..  confval:: endtime
    :name: file-pinned-endtime
    :type: date, or date and time, in quotes
    :default: none

    The pinned result applies until this time, a date alone means the start of
    that day. Example: ``'2027-12-31 18:00'``

..  confval:: disabled
    :name: file-pinned-disabled
    :type: boolean
    :default: ``false``

    ``true`` hides the pinned result. Example: ``disabled: true``

..  _configuration-as-code-expectations:

Expectations
============

..  code-block:: yaml

    expectations:
      jobs:
        phrase: jobs
        result: 42
        within: 3
      internal-jobs:
        phrase: 'internal jobs'
        result: 43
        absent: true

The key, here ``jobs``, identifies the :ref:`search expectation <expectations>`.

..  confval:: phrase
    :name: file-expectation-phrase
    :type: string
    :required: true

    The search phrase. Quote a number. Example: ``'job application'``

..  confval:: result
    :name: file-expectation-result
    :type: page or record
    :required: true

    A page, or table and uid of a content element, news record or address.
    Example: ``42`` or ``tt_content_7``

..  confval:: within
    :name: file-expectation-within
    :type: integer
    :default: 10

    The lowest position the result may have. Example: ``within: 3``

..  confval:: absent
    :name: file-expectation-absent
    :type: boolean
    :default: ``false``

    ``true`` if the search must not find the result at any position. Cannot be
    combined with ``within``. Example: ``absent: true``

..  confval:: user_groups
    :name: file-expectation-user-groups
    :type: list of uids
    :default: none, an anonymous visitor

    Frontend user groups of the visitor. Example: ``[1, 4]``

..  confval:: languages
    :name: file-expectation-languages
    :type: list of language codes
    :default: all languages

    As for synonym groups. Example: ``[en, de-CH]``

..  confval:: disabled
    :name: file-expectation-disabled
    :type: boolean
    :default: ``false``

    ``true`` hides the expectation. Example: ``disabled: true``

..  _configuration-as-code-filters:

Filters
=======

..  code-block:: yaml

    filters:
      content_type:
        title: 'Content type'
        options:
          news:
            title: 'News'

The key follows the rule of all record keys. The fields have the names of the
ke_search records, and a field you leave out has the default of the ke_search
backend form.

..  confval:: title
    :name: file-filter-title
    :type: string, at most 255 bytes
    :required: true

    Title of the filter. Example: ``'Content type'``

..  confval:: rendertype
    :name: file-filter-rendertype
    :type: string
    :default: ``select``

    ``select``, ``list``, ``checkbox`` or ``dateRange``.
    Example: ``rendertype: checkbox``

..  confval:: markAllCheckboxes
    :name: file-filter-mark-all-checkboxes
    :type: boolean
    :default: ``false``

    Offer to check all boxes of a checkbox filter.
    Example: ``markAllCheckboxes: true``

..  confval:: shownumberofresults
    :name: file-filter-shownumberofresults
    :type: boolean
    :default: ``true``

    Show the number of results per option.
    Example: ``shownumberofresults: false``

..  confval:: alphabeticalsorting
    :name: file-filter-alphabeticalsorting
    :type: boolean
    :default: ``true``

    Sort the options by title. Switch it off to show them in the order of the
    file. Example: ``alphabeticalsorting: false``

..  confval:: amount
    :name: file-filter-amount
    :type: integer, at least 0
    :default: ``10``

    The "amount" field of the ke_search filter. Example: ``amount: 20``

..  confval:: target_pid
    :name: file-filter-target-pid
    :type: page
    :default: none

    The target page field of the ke_search filter. Example: ``target_pid: 42``

..  confval:: options
    :name: file-filter-options
    :type: mapping of tags to options
    :default: ``{}``

    The :ref:`options <configuration-as-code-options>` of the filter in their
    order. Example: ``options: { news: { title: 'News' } }``

..  confval:: translations
    :name: file-filter-translations
    :type: mapping of language codes to ``title``
    :default: ``{}``

    The translated title by language code or locale (``de``, ``de-CH``). The
    locale wins over the code. A language the site does not have, or its default
    language, is skipped with a warning.
    Example: ``translations: { de: { title: 'Inhaltstyp' } }``

..  confval:: replaces
    :name: file-filter-replaces
    :type: integer
    :default: none

    The uid of a filter in the storage folder that this definition takes over,
    see :ref:`configuration-as-code-adoption`. Example: ``replaces: 7``

..  confval:: disabled
    :name: file-filter-disabled
    :type: boolean
    :default: ``false``

    ``true`` hides the filter and its options. Example: ``disabled: true``

..  _configuration-as-code-options:

Filter options
--------------

The key of an option is its tag: letters and digits only, without ``-`` or
``_``, at least as long as the minimal search word length of ke_search, unique in
the site regardless of case and not starting with ``syscat``. To remove an
option, remove it from the file.

..  confval:: title
    :name: file-option-title
    :type: string, at most 255 bytes
    :required: true

    Title of the option. Example: ``'News'``

..  confval:: automated_tagging
    :name: file-option-automated-tagging
    :type: list of at most 99 pages
    :default: ``[]``

    These pages and their subpages get the tag. Example: ``['@root', 42]``

..  confval:: automated_tagging_exclude
    :name: file-option-automated-tagging-exclude
    :type: list of at most 99 pages
    :default: ``[]``

    Pages left out of the automated tagging. Example: ``[43]``

..  confval:: translations
    :name: file-option-translations
    :type: mapping of language codes to ``title``
    :default: ``{}``

    As for filters.
    Example: ``translations: { de: { title: 'Neuigkeiten' } }``

As after a translation in the backend, a translated filter lists translated
options. An option without a title in the file for such a language gets the
default title once, which editors can change. A filter with options can have one
translation per language, hidden ones included: two would list the same options,
so the synchronisation reports an error.

..  _configuration-as-code-indexers:

Indexer configurations
======================

..  code-block:: yaml

    indexer_configurations:
      pages:
        title: 'Pages'
        type: page
        startingpoints_recursive: ['@root']

The identifier is ``<site>.<key>``, here ``main.pages`` for a site ``main``, so
the records of an :ref:`external source <external-sources>` with the key
``docs`` have the type ``external_main.docs``.

No record is created: ke_search reads these configurations from the last
successful import and shows them with its "YAML" badge in its backend module
:guilabel:`Faceted Search`. A broken file therefore never removes a configuration from
an indexing run, which would delete its index records.

A change that ends ``index_content_with_restrictions`` for a storage folder,
also by replacing a backend configuration that has it, is an error while the
indexer is running: the running indexer would still write protected content.
Synchronise again afterwards. An indexer that starts while such a change is
written waits for it. The page words of that folder stay out of the
:ref:`spelling vocabulary <spelling-vocabulary>` until it is indexed again. If
an editor uses such a configuration in the backend again and then hides, changes
or deletes it, they stay out until a full indexing run.

Fields of this extension
------------------------

..  confval:: title
    :name: file-indexer-title
    :type: string, at most 90 bytes
    :required: true

    Example: ``'Pages'``

..  confval:: type
    :name: file-indexer-type
    :type: string
    :required: true

    The indexer type of ke_search, of this extension or of your own indexer.
    Example: ``page``

..  confval:: storagepid
    :name: file-indexer-storagepid
    :type: page
    :default: the storage folder of the site

    Leave it out: any other folder is an error. Example: ``'@storage'``

..  confval:: filteroption
    :name: file-indexer-filteroption
    :type: tag
    :default: none

    The tag, not the uid, of a filter option that the files of the site define.
    Example: ``filteroption: news``

..  confval:: ranking_factor
    :name: file-indexer-ranking-factor
    :type: number from 0.1 to 10
    :default: ``1.0``

    The :ref:`ranking factor <ranking>` of the records.
    Example: ``ranking_factor: 1.5``

..  confval:: ranking_files
    :name: file-indexer-ranking-files
    :type: boolean
    :default: ``false``

    Apply the factor to indexed files too. Example: ``ranking_files: true``

..  confval:: replaces
    :name: file-indexer-replaces
    :type: integer
    :default: none

    The uid of an indexer configuration that this one takes over, see
    :ref:`configuration-as-code-adoption`. Example: ``replaces: 3``

..  confval:: disabled
    :name: file-indexer-disabled
    :type: boolean
    :default: ``false``

    ``true`` drops the configuration. Example: ``disabled: true``

Fields of ke_search
-------------------

The other fields are those of the YAML indexer configurations of ke_search,
see its manual for what they do. Which of them an indexer reads depends on its
type. A *list* is a YAML list or a comma separated text.

..  confval:: startingpoints_recursive
    :name: file-indexer-startingpoints-recursive
    :type: list of pages
    :default: ``''``

    Example: ``['@root']``

..  confval:: single_pages
    :name: file-indexer-single-pages
    :type: list of pages
    :default: ``''``

    Example: ``[42, 43]``

..  confval:: sysfolder
    :name: file-indexer-sysfolder
    :type: list of pages
    :default: ``''``

    Example: ``[50]``

..  confval:: targetpid
    :name: file-indexer-targetpid
    :type: page
    :default: ``0``

    Example: ``'@root'``

..  confval:: index_content_with_restrictions
    :name: file-indexer-index-content-with-restrictions
    :type: boolean, or ``'yes'`` or ``'no'``
    :default: ``'no'``

    Example: ``false``

..  confval:: index_page_doctypes
    :name: file-indexer-index-page-doctypes
    :type: list
    :default: ``'1'``

    Example: ``[1, 4]``

..  confval:: contenttypes
    :name: file-indexer-contenttypes
    :type: list
    :default: the content types of the ke_search backend form

    Example: ``[text, textmedia]``

..  confval:: content_fields
    :name: file-indexer-content-fields
    :type: list
    :default: ``'bodytext,subheader,header_link'``

    Example: ``[bodytext, subheader]``

..  confval:: page_fields
    :name: file-indexer-page-fields
    :type: list
    :default: ``''``

    Example: ``[abstract]``

..  confval:: page_fields_hidden
    :name: file-indexer-page-fields-hidden
    :type: list
    :default: ``''``

    Example: ``[keywords]``

..  confval:: file_reference_fields
    :name: file-indexer-file-reference-fields
    :type: list
    :default: ``'media'``

    Example: ``[media, image]``

..  confval:: fileext
    :name: file-indexer-fileext
    :type: list
    :default: ``'pdf,ppt,doc,xls,docx,xlsx,pptx'``

    Example: ``[pdf, docx]``

..  confval:: additional_tables
    :name: file-indexer-additional-tables
    :type: text or mapping of tables
    :default: the tables of the ke_search backend form

    Example:

    ..  code-block:: yaml

        additional_tables:
          accordion:
            table: tx_my_item
            referenceFieldName: tt_content
            fields: [header, bodytext]

..  confval:: directories
    :name: file-indexer-directories
    :type: list of paths, or one path per line
    :default: ``''``

    Example: ``['fileadmin/downloads/']``

..  confval:: fal_storage
    :name: file-indexer-fal-storage
    :type: integer
    :default: ``0``

    Uid of a file storage, ``0`` to not use FAL. Example: ``1``

..  confval:: file_collections
    :name: file-indexer-file-collections
    :type: list
    :default: ``''``

    Uids of file collections. Example: ``[1, 2]``

..  confval:: index_use_page_tags
    :name: file-indexer-index-use-page-tags
    :type: boolean
    :default: ``false``

    Example: ``true``

..  confval:: index_use_page_tags_for_files
    :name: file-indexer-index-use-page-tags-for-files
    :type: boolean
    :default: ``false``

    Example: ``true``

..  confval:: index_news_category_mode
    :name: file-indexer-index-news-category-mode
    :type: ``1`` or ``2``
    :default: ``1``, or ``2`` if categories are selected

    Example: ``2``

..  confval:: index_news_category_selection
    :name: file-indexer-index-news-category-selection
    :type: list of category uids or titles
    :default: ``[]``

    Example: ``[3, 'Press']``

..  confval:: index_extnews_category_selection
    :name: file-indexer-index-extnews-category-selection
    :type: list of category uids or titles
    :default: ``[]``

    As ``index_news_category_selection``, and wins over it. Example: ``[3]``

..  confval:: category_selection
    :name: file-indexer-category-selection
    :type: list of category uids or titles
    :default: ``[]``

    Short name ke_search accepts for the same selection. Example: ``[3]``

..  confval:: index_news_archived
    :name: file-indexer-index-news-archived
    :type: ``0``, ``1`` or ``2``
    :default: ``0``

    Example: ``1``

..  confval:: index_news_files_mode
    :name: file-indexer-index-news-files-mode
    :type: ``0`` or ``1``
    :default: ``0``

    Example: ``1``

..  confval:: index_news_useHRDatesSingle
    :name: file-indexer-index-news-use-hr-dates-single
    :type: ``0`` or ``1``
    :default: ``0``

    Example: ``1``

..  confval:: index_news_useHRDatesSingleWithoutDay
    :name: file-indexer-index-news-use-hr-dates-single-without-day
    :type: ``0`` or ``1``
    :default: ``0``

    Example: ``1``

..  _configuration-as-code-indexer-options:

Options of indexers
-------------------

Other fields with a single value are passed to the indexer, as options of
:ref:`external sources <external-sources>` or of your own indexers, for example
``adapter: sitemap``. They have no type or default here, and a typo in such a
name is not reported. A nested value is an error.

``uid``, ``pid``, ``identifier``, ``source``, ``sourceFile``, ``extensionKey``,
``hidden``, ``deleted``, ``tx_ximatypo3kesearchextended_ranking`` and
``tx_ximatypo3kesearchextended_ranking_files`` are reserved.

..  _configuration-as-code-ranking:

Page ranking factors
====================

..  code-block:: yaml

    ranking:
      pages:
        '@root': 1.0
        42: 2.0

..  confval:: pages
    :name: file-ranking-pages
    :type: mapping of pages to numbers from 0.1 to 10
    :default: ``{}``

    Sets the :ref:`ranking factor <ranking>` of a page and its subpages. It has
    to be a page of the default language. Example: ``42: 2.0``

..  confval:: disabled
    :name: file-ranking-disabled
    :type: ``{ disabled: true }`` instead of the number
    :default: none

    Drops the factor a set ships. Example: ``'@root': { disabled: true }``

On a page, the factor of a file wins over :guilabel:`Search ranking factor` in
the page properties. A subpage with a factor of its own, from a file or from its
page properties, wins over its parents. Without the entry the page properties
apply again.

Entries are merged page by page: a project file replaces what a set says about a
page, also if one of them says ``@root`` and the other the uid. The same page
twice in the files of the project, or in those of sets, is an error, as is a
page whose factor the files of another site set.

Files never write to the pages: the factor is kept with the last successful
import.
