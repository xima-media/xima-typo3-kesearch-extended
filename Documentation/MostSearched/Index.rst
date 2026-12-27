..  _most-searched:

===================
Most searched pages
===================

The content element :guilabel:`Most searched pages` links the pages that
searches on the site lead to most often, for example next to the search field
or on the search page. Editors can put their own links first.

It reads the search statistics of ke_search, which the search plugin writes
while :guilabel:`Count search phrases in statistic tables?` is on, the
default. It needs no further package, AiM is not involved.

Adding the element
==================

#.  Add the :ref:`site set <configuration-site-set>` ``xima/kesearch-extended``
    to the site; it renders the element.
#.  Set :confval:`startingPoints <setting-most-searched-starting-points>` to the
    pages that hold the search index of the site. Without them the element shows
    only its editorial links.
#.  Add the content element :guilabel:`Most searched pages` from the group
    :guilabel:`Menu` of the new content element wizard and fill its fields:

    Editorial links
        Pages listed first, in this order.

    Number of links
        Editorial links and most searched pages together, at most 20. 5 by
        default, also when the field is empty or 0.

The header of the element is the heading of the list; without one, the list is
named :guilabel:`Most searched pages` for screen readers. Without a page to
link the element renders nothing.

Which pages are listed
======================

ke_search does not store which result a visitor opened. A search phrase
therefore counts for the best page result the visitor of the element gets for
it in the keyword search of the result list, with synonyms and keywords. A phrase
counts if:

*   its searches found something in the last
    :confval:`days <setting-most-searched-days>`, 30 by default; only these
    searches count,
*   it was searched on at least as many different days as the
    :ref:`frequent search phrases <autocomplete-phrases>` of the autocomplete,
    set in :confval:`minDays <setting-autocomplete-phrases-min-days>`, with at
    least 24 hours between the first and the last search,
*   it was searched on a starting point of the setting inside the site and in
    the language of the page.

Pages rank by the number of days their phrases were searched, then by the
number of searches. Counting days keeps a single visitor who searches again
and again, or pages through the results, from moving a page up. The 50 phrases
searched on the most days count.

Every listed page, also an editorial link, has to belong to the site and be
visible to the visitor: not hidden, within its start and end time, allowed for
the user groups of the visitor, including parent pages that extend their
restrictions to subpages, and translated into the language of the page. Folders,
spacers and recyclers are left out, and each page is listed once. Pages of a
members area only appear for members of its group.

Cache behaviour
===============

The ranking is cached per site, language and frontend user groups, and the
page with the element is cached by TYPO3 as usual, so a page view runs no
query. The ranking expires after
:confval:`cacheLifetime <setting-most-searched-cache-lifetime>`, one day by
default, and the page with it no later. Both expire earlier when a listed page,
its translation or a parent page reaches its end time, and both are cleared
when a listed page, its translation or one of its parent pages is changed; the
page with the element also when an editorial link is changed. Scheduled editorial links bound
the page cache to their upcoming start time, including their translation and
restricting parents, even without automatic links. The ranking also expires at
the next start or end of a page index row in its scope. Clearing the frontend caches
clears the ranking too.

Only the keyword search ranks the phrases: with :ref:`semantic results
<hybrid>` on, the stored phrases are not sent to the AI provider.

Changing the markup
===================

The element renders a :html:`<nav>` landmark named by its heading with a list
of links. Override the Fluid template ``MostSearchedPages.html`` with a root
path of higher priority:

..  code-block:: typoscript
    :caption: EXT:my_sitepackage/Configuration/Sets/MySite/setup.typoscript

    tt_content.ximatypo3kesearchextended_mostsearched {
      templateRootPaths.10 = EXT:my_sitepackage/Resources/Private/Templates/ContentElements/
    }

The template receives the record of the element as ``data`` and the pages as
``pages``, each a page record in the language of the page.
