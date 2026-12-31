..  _autocomplete:

============
Autocomplete
============

While visitors type into the search field, they see the titles of matching pages and
open one with a click, without a detour over the result list.

..  figure:: /Images/Autocomplete.png
    :alt: Search field with a list of two suggested page titles for the typed text "note"

    Suggestions below the search field

Requirements
============

The :ref:`site set <configuration-site-set>` ``xima/kesearch-extended`` and the search
index of ke_search. Two options need more:

*   :ref:`Frequent search phrases <autocomplete-phrases>` need the search statistics of
    ke_search. The search plugin writes them while
    :guilabel:`Count search phrases in statistic tables?` is on, the default.
*   :ref:`Records similar in meaning <autocomplete-semantic>` need AiM and the
    :ref:`embeddings <embeddings>` of the index.

..  _autocomplete-setup:

Set up
======

#.  Switch autocomplete on in the :ref:`site settings <configuration-site-settings>` and
    enter the pages that hold the search index of the site, usually the storage folders
    of the indexer configurations. Without them nothing is suggested.

    ..  code-block:: yaml
        :caption: config/sites/my-site/settings.yaml

        kesearchExtended:
          autocomplete:
            enabled: true
            startingPoints: '20'

#.  Add the site set :guilabel:`ke_search extended: autocomplete script`
    (``xima/kesearch-extended-autocomplete``) to the site, next to
    :guilabel:`ke_search extended`. It brings the script that shows the suggestions.

    ..  code-block:: yaml
        :caption: config/sites/my-site/config.yaml

        dependencies:
          - tpwd/ke_search
          - xima/kesearch-extended
          - xima/kesearch-extended-autocomplete

Settings
========

*   :confval:`setting-autocomplete-enabled` and
    :confval:`setting-autocomplete-starting-points`: see above
*   :confval:`setting-autocomplete-min-length`: characters needed for suggestions
*   :confval:`setting-autocomplete-max-suggestions`: number of suggestions
*   :confval:`setting-autocomplete-phrases-enabled`,
    :confval:`setting-autocomplete-phrases-min-days` and
    :confval:`setting-autocomplete-phrases-blocklist`: frequent search phrases
*   :confval:`setting-autocomplete-semantic-enabled` and
    :confval:`extconf-semantic-max-distance`: records similar in meaning

..  _autocomplete-matching:

Which titles are suggested
==========================

A title is suggested if it starts with the typed text, or if the text follows a
space in the title. Shorter titles come first, and a title appears only once.
If the typed text is a phrase with :ref:`pinned results <pinned-results>`, they
come before all others, marked as recommended.

Suggestions follow the same rules as the search of ke_search: only index
records in the starting points and in the language of the request or in all
languages, and only while they are within their start and end time. Records
for a user group are suggested only to logged-in members of that group.

..  _autocomplete-phrases:

Frequent search phrases
=======================

The list can also suggest what other visitors searched for. Such a phrase fills the
search field instead of opening a page. Switch it on with:

..  code-block:: yaml
    :caption: config/sites/my-site/settings.yaml

    kesearchExtended:
      autocomplete:
        enabled: true
        startingPoints: '20'
        phrases:
          enabled: true
          minDays: 5
          blocklist:
            - 'example word'

Search phrases can contain personal data, and the search statistics of ke_search do not
know the user group of a visitor. That is why this is off by default and a phrase has
to pass every check below:

*   It starts with the typed text.
*   It was searched on enough different days, see
    :confval:`minDays <setting-autocomplete-phrases-min-days>`.
*   It was searched in the language of the request with a search plugin whose
    first starting point is one of the autocomplete starting points. ke_search
    stores that page with each search.
*   An anonymous visitor finds at least one index record in the starting points
    and in the language of the request whose title or content contains every
    word of the phrase. A word shorter than the minimum word length of ke_search
    has to occur in the same record as a whole word, so "of" is not found in
    "office". A phrase of short words only is never suggested. Records for a
    user group or outside their start and end time do not count.
*   That record is no page record of a folder with
    :ref:`protected content elements <protected-content>`.
*   It contains no entry of the
    :confval:`blocklist <setting-autocomplete-phrases-blocklist>`.

Phrases searched on more days come first.

..  _autocomplete-semantic:

Records similar in meaning
==========================

The list can also suggest records whose content is close in meaning to the typed text,
for example a page titled "Notebook fair" for "laptop". Switch it on with:

..  code-block:: yaml
    :caption: config/sites/my-site/settings.yaml

    kesearchExtended:
      autocomplete:
        enabled: true
        startingPoints: '20'
        semantic:
          enabled: true

*   These records only fill the places the matching titles leave free, after
    them and without repeating a title. They follow the same rules as the titles.
*   If there are free places, the typed text is sent to the AI provider, again and again
    while the visitor types. Read about the :ref:`costs <hybrid-search-requests>` and
    the :ref:`protection of visitor queries <configuration-visitor-queries>` first.
*   Without AiM, without embeddings, at a request limit or when the provider
    fails, only the matching titles are suggested.

..  _autocomplete-script:

How the script works
====================

The script has no dependencies. While autocomplete is switched on, the set adds a
JavaScript module, a stylesheet and a hidden element with the texts for screen readers
to the ``page`` object. The script enhances every search word field
``tx_kesearch_pi1[sword]`` in a form and asks the URL of that form for
suggestions, so the page the form sends its search to decides site and
language.

*   :kbd:`Down` and :kbd:`Up` move through the suggestions, :kbd:`Enter`
    chooses one, :kbd:`Escape` closes the list. Without a chosen suggestion,
    :kbd:`Enter` sends the form as usual.
*   A title opens its page. A search phrase fills the search field and sends
    the form.
*   The field follows the combobox pattern of WAI-ARIA, and a status message
    tells screen reader users how many suggestions there are. Search phrases
    and titles are announced as two named groups. The list takes its name from
    the label of the search field, or from a translated text if the field has
    no label. The texts are in
    :file:`Resources/Private/Language/locallang_autocomplete.xlf`.
*   Without JavaScript, or while the URL answers with the page instead of
    suggestions, the search form works as before.

To change the styles or to add the script without the set, see
:ref:`templates-scripts`.

..  _autocomplete-request:

Requesting suggestions
======================

The script does this for you. For a script of your own, add the parameter
``tx_ximatypo3kesearchextended_autocomplete`` with the typed text to any page URL of the
site, for example to the search page:

..  code-block:: text

    https://example.com/search?tx_ximatypo3kesearchextended_autocomplete=note

The answer is JSON:

..  code-block:: json

    {
        "records": [
            {
                "title": "Notebook fair",
                "type": "page",
                "url": "https://example.com/news/fair",
                "pinned": false
            },
            {
                "title": "Travel notebook",
                "type": "page",
                "url": "https://example.com/products/notebook",
                "pinned": false
            }
        ],
        "phrases": ["notebook fair", "notebook repair"]
    }

The URL of the page decides the site and the language. ``type`` is the type of
the index record, for example ``page``, ``news`` or ``file:pdf``. ``url`` is
the link of the result list of ke_search. ``pinned`` is ``true`` for a
:ref:`pinned result <pinned-results>`. ``phrases`` lists frequent search phrases and
stays empty while they are switched off.

Answers are sent with ``Cache-Control: no-store``. The parameter is excluded from the
cHash, so the request also works with ``[FE][cacheHash][enforceValidation]``. While
autocomplete is switched off, the page is rendered as usual.

Limits
======

*   The typed text may have at most 100 characters. Longer input gets an empty list, as
    does input below the minimum length.
*   The checks for search phrases do not recognise names of people. Use the blocklist, or
    leave the phrases off.
