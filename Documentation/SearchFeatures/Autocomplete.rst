..  _autocomplete:

============
Autocomplete
============

While visitors type into the search field, the autocomplete endpoint suggests
titles of indexed content together with their link. It uses only the search
index of ke_search and needs no further package.

..  _autocomplete-setup:

Switching it on
===============

..  figure:: /Images/Autocomplete.png
    :alt: Search field with a list of two suggested page titles for the typed text "note"

    Suggestions below the search field

Autocomplete is off by default. Switch it on per site in the
:ref:`site settings <configuration-site-settings>` and enter the pages that
hold the search index of the site, usually the storage folders of the indexer
configurations:

..  code-block:: yaml
    :caption: config/sites/my-site/settings.yaml

    kesearchExtended:
      autocomplete:
        enabled: true
        startingPoints: '20'

Without starting points the endpoint answers with an empty list.

..  _autocomplete-script:

Adding the script
=================

The extension ships a small script without dependencies that shows the
suggestions below the search field of ke_search. Add the site set
:guilabel:`ke_search extended: autocomplete script`
(``xima/kesearch-extended-autocomplete``) to the site, next to
:guilabel:`ke_search extended`:

..  code-block:: yaml
    :caption: config/sites/my-site/config.yaml

    dependencies:
      - tpwd/ke_search
      - xima/kesearch-extended
      - xima/kesearch-extended-autocomplete

While autocomplete is switched on, the set adds a JavaScript module, a
stylesheet and a hidden element with the texts for screen readers to the
``page`` object. The script then enhances every search word field
``tx_kesearch_pi1[sword]`` in a form and asks the URL of that form for
suggestions, so the page the form sends its search to decides site and
language. Suggestions are requested from
:confval:`kesearchExtended.autocomplete.minLength <setting-autocomplete-min-length>`
characters on.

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
*   The script and the stylesheet are files, so it works with a strict
    Content Security Policy without inline scripts or styles.
*   Without JavaScript, or while the URL answers with the page instead of
    suggestions, the search form works as before.

The stylesheet only positions the list and uses system colors. Override the
classes starting with ``tx-ximatypo3kesearchextended-autocomplete`` to match
the site. If your page object is not called ``page``, include
:file:`EXT:xima_typo3_kesearch_extended/Resources/Public/JavaScript/autocomplete.js`
as ``type="module"`` and the stylesheet yourself, and copy the hidden element
from :file:`Configuration/Sets/Autocomplete/setup.typoscript`.

..  _autocomplete-request:

Requesting suggestions
======================

Add the parameter ``tx_ximatypo3kesearchextended_autocomplete`` with the typed
text to any page URL of the site, for example to the search page:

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
        "phrases": []
    }

The URL of the page decides the site and the language. ``type`` is the type of
the index record, for example ``page``, ``news`` or ``file:pdf``. ``url`` is
the link of the result list of ke_search. ``pinned`` is ``true`` for a
:ref:`pinned result <pinned-results>`. ``phrases`` lists
:ref:`frequent search phrases <autocomplete-phrases>` and stays empty while
they are switched off.

The parameter is excluded from the cHash, so the request also works with
``[FE][cacheHash][enforceValidation]``. While autocomplete is switched off, the
page is rendered as usual.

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
Answers are sent with ``Cache-Control: no-store``.

The typed text has to be at least
:confval:`kesearchExtended.autocomplete.minLength <setting-autocomplete-min-length>`
and at most 100 characters long. Longer input gets an empty list.

..  _autocomplete-semantic:

Records similar in meaning
==========================

With :ref:`AiM <installation-ai>` and the :ref:`embeddings <embeddings>` of the
index, the endpoint can also suggest records whose content is close in meaning
to the typed text, for example "laptop" for a page titled "Notebook fair".
Switch it on with
:confval:`kesearchExtended.autocomplete.semantic.enabled <setting-autocomplete-semantic-enabled>`:

..  code-block:: yaml
    :caption: config/sites/my-site/settings.yaml

    kesearchExtended:
      autocomplete:
        enabled: true
        startingPoints: '20'
        semantic:
          enabled: true

*   These records only fill the places the matching titles leave free, after
    them and without repeating a title. If the titles already fill
    :confval:`maxSuggestions <setting-autocomplete-max-suggestions>`, the AI
    provider is not asked.
*   They follow the same rules as the matching titles: starting points,
    language, user groups, start and end time.
*   The typed text is sent to the AI provider as a
    :ref:`visitor query <configuration-visitor-queries>`, with the same request
    limits and without being logged. The script asks for suggestions while
    visitors type, so every typed text that leaves free places costs one
    request, as long as embeddings exist for the starting points, the language
    and the configured model.
*   :confval:`semanticMaxDistance <extconf-semantic-max-distance>` applies
    too.
*   Without AiM, without embeddings, at a request limit or when the provider
    fails, only the matching titles are suggested.

..  _autocomplete-phrases:

Frequent search phrases
=======================

The endpoint can also suggest what other visitors searched for. Activating such
a phrase fills the search field instead of opening a page. Search phrases can
contain personal data, and the search statistics of ke_search do not know the
user group of a visitor. That is why this is off by default and a phrase has
to pass every check below:

*   It starts with the typed text.
*   It was searched on at least as many different days as set in
    :confval:`minDays <setting-autocomplete-phrases-min-days>`,
    and never on just one. ke_search records a search for every
    result page, so the number of searches alone would let a single visitor
    reach the minimum by browsing the results. The first and the last search
    also have to lie at least 24 hours apart, so a visit around midnight does
    not count twice.
*   It was searched in the language of the request with a search plugin whose
    first starting point is one of the autocomplete starting points. ke_search
    stores that page with each search.
*   An anonymous visitor finds at least one index record in the starting points
    and in the language of the request whose title or content contains every
    word of the phrase. A word shorter than the minimum word length of ke_search
    has to occur in the same record as a whole word, so "of" is not found in
    "office". A phrase of short words only is never suggested. Records for a
    user group or outside their start and end time do not count.
*   That record is no page record of a folder whose page indexer has
    :guilabel:`Index content elements with restrictions?` switched on, because
    these records can contain the text of protected content elements. The pages
    of such a folder allow no phrase. They count again under the same conditions
    as for the :ref:`spelling suggestions <spelling-visibility>`.
*   It contains no entry of the
    :confval:`blocklist <setting-autocomplete-phrases-blocklist>`.

Phrases searched on more days come first. The search plugin collects the
phrases only with :guilabel:`Count search phrases in statistic tables?`
switched on. The extension adds an index to the statistics table, so update the
database schema after installing it.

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

..  code-block:: json

    {
        "records": [],
        "phrases": ["notebook fair", "notebook repair"]
    }
