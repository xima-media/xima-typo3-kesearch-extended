..  _zero-results:

========================
Searches without results
========================

The backend module :guilabel:`Searches without results` in :guilabel:`Content`
(:guilabel:`Web` in TYPO3 13) lists the search phrases that found nothing,
so editors see where the search fails and can fix it with a synonym group or a
keyword.

..  figure:: /Images/ZeroResults.png
    :alt: Table of phrases with searches, days and last search, and buttons for the actions

    Searches without results of the demo shop

The module reads the search statistics of ke_search, which the search plugin
writes while :guilabel:`Count search phrases in statistic tables?` is on, the
default. It needs no further package, AiM is not involved.

Using the module
================

#.  Select a page of a site in the page tree. The module lists the phrases of
    that site, one language at a time. The buttons above the table switch the
    language.
#.  Choose the action that fits a phrase:

    Create synonym group
        Opens the form of a new :ref:`synonym group <synonyms>` on the starting
        point the phrase was searched on, with the phrase as first term and the
        language of the list. Add the terms that do exist on the site and save.

    Add keyword
        Opens the :guilabel:`Keywords` of the page selected in the page tree,
        or of its translation, with the phrase added at the end. Saving stores
        it; :ref:`keywords <keywords>` take effect after the next indexing run.

    Dismiss
        Hides the phrase, see below.

AI can propose synonym groups for these phrases, see
:ref:`synonym-proposals-zero-results`.

A phrase stays in the list until it is dismissed, also after a synonym group or
keyword has been added: the statistics keep the earlier searches.

Which phrases are listed
========================

*   The search found nothing.
*   It was searched on at least as many different days as the
    :ref:`frequent search phrases <autocomplete-phrases>` of the autocomplete,
    set in :confval:`minDays <setting-autocomplete-phrases-min-days>`, with at
    least 24 hours between the first and the last search. A single visitor
    trying several times does not make a phrase appear.
*   It was searched on a starting point inside the site and in the language of
    the list.

The list shows the 100 phrases searched on the most days for each starting
point, with the number of searches and the date of the last one.

Permissions
===========

Editors need access to the module in their backend user group. On top, a
phrase is only listed if the editor may open both pages ke_search stored it
with: the first starting point of the search plugin and the page of the plugin,
and both belong to the selected site. Phrases searched with a plugin in an area
the editor cannot open, for example a members area with its own search page,
stay hidden. Searches whose words ke_search did not store, for example when
every word is shorter than the minimum length, are never listed, because their
search page is unknown. Phrases of a language the editor has no access to are
not listed either.

The actions are only offered when the editor may use them:

Create synonym group
    :confval:`Synonyms <setting-synonyms-enabled>` are on for the site, the
    editor may modify synonym groups and edit content on the starting point,
    and for another language than the default one may set the language of a
    synonym group.

Add keyword
    :confval:`Keywords <setting-boost-keywords-enabled>` are on for the site,
    the selected page is no folder, spacer or recycler, the editor may edit it
    and its :guilabel:`Keywords` field, and for another language a translation
    of the page exists.

Dismiss
    The editor may edit content on the starting point. Only phrases listed for
    the editor can be dismissed.

Dismissed phrases
=================

A dismissed phrase is hidden for everyone for the number of days in
:confval:`dismissDays <setting-zero-results-dismiss-days>`, 90 by default.
After that it is listed again only if visitors searched for it after the
dismissal on enough days; earlier searches no longer count. Dismissals are
stored per starting point, language and phrase.
