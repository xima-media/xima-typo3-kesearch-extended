..  _zero-results:

========================
Searches without results
========================

Editors see which searches of their visitors find nothing, and fix them with a
synonym group or a keyword. The list is the backend module
:guilabel:`Searches without results` in :guilabel:`Content` (:guilabel:`Web` in
TYPO3 13).

..  figure:: /Images/ZeroResults.png
    :alt: Table of phrases with searches, days and last search, and buttons for the actions

    Searches without results of the demo shop

Requirements
============

*   The search statistics of ke_search. The search plugin writes them while
    :guilabel:`Count search phrases in statistic tables?` is on, the default.
*   Editors need access to the module in their backend user group.

AiM is not needed. With it, AI can propose synonym groups for these phrases, see
:ref:`synonym-proposals-zero-results`.

Set up
======

The module works after the installation, nothing has to be switched on.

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
        Hides the phrase for everyone. After some time it is listed again, but only if
        visitors searched for it on enough days after the dismissal.

A phrase stays in the list until it is dismissed, also after a synonym group or
keyword has been added: the statistics keep the earlier searches.

Settings
========

*   :confval:`setting-zero-results-dismiss-days`: how long a dismissed phrase stays
    hidden, 90 days by default
*   :confval:`setting-autocomplete-phrases-min-days`: on how many days a phrase has to
    be searched

Which phrases are listed
========================

*   The search found nothing.
*   It was searched on enough days, so a single visitor trying several times does not
    make a phrase appear.
*   It was searched on a starting point inside the site and in the language of
    the list.

The list shows the 100 phrases searched on the most days for each starting
point, with the number of searches and the date of the last one. Dismissals are
stored per starting point, language and phrase.

Permissions
===========

A phrase is only listed if the editor may open both pages ke_search stored it
with: the first starting point of the search plugin and the page of the plugin.
Both have to belong to the selected site. Phrases searched with a plugin in an area
the editor cannot open, for example a members area with its own search page,
stay hidden. Phrases of a language the editor has no access to are not listed either.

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

Limits
======

Searches whose words ke_search did not store are never listed, because their search
page is unknown. This happens, for example, when every word is shorter than the
minimum length.
