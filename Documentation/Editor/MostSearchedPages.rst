..  _most-searched:

===================
Most searched pages
===================

A list of links shows visitors where most searches lead, for example next to the
search field. Editors can put their own links first. The list is the content element
:guilabel:`Most searched pages`.

Requirements
============

*   The :ref:`site set <configuration-site-set>` ``xima/kesearch-extended``, which
    renders the element.
*   The search statistics of ke_search. The search plugin writes them while
    :guilabel:`Count search phrases in statistic tables?` is on, the default.

AiM is not needed: the stored phrases are never sent to an AI provider, also with
:ref:`semantic results <hybrid>` on.

Set up
======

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
named :guilabel:`Most searched pages` for screen readers. To change the markup, see
:ref:`templates-content-elements`.

Settings
========

*   :confval:`setting-most-searched-starting-points`: the pages that hold the index
*   :confval:`setting-most-searched-days`: how far back searches count, 30 days by
    default
*   :confval:`setting-autocomplete-phrases-min-days`: on how many days a phrase has to
    be searched
*   :confval:`setting-most-searched-cache-lifetime`: when the ranking is built again

Which pages are listed
======================

ke_search does not store which result a visitor opened. A search phrase
therefore counts for the best page result the visitor of the element gets for
it in the keyword search of the result list, with synonyms and keywords. A phrase
counts if it

*   found something and was searched on enough days within the period above,
*   was searched on a starting point of the setting inside the site and in the
    language of the page.

Pages rank by the number of days their phrases were searched, then by the
number of searches. Counting days keeps a single visitor who searches again
and again, or pages through the results, from moving a page up. The 50 phrases
searched on the most days count.

..  _most-searched-visibility:

What visitors can see
---------------------

Every listed page, also an editorial link, has to belong to the site and be
visible to the visitor when the list is built:

*   not hidden and within its start and end time,
*   allowed for the user groups of the visitor, including parent pages that extend
    their restrictions to subpages,
*   translated into the language of the page.

Folders, spacers and recyclers are left out, and each page is listed once. Without a
page to link, the element renders nothing.

Limits
======

The list does not follow each search at once. The ranking is cached per site, language
and frontend user groups, one day by default, and the page with the element no longer
than the ranking. Both are built again earlier

*   when a listed page, its translation or one of its parent pages is changed, the
    page with the element also when an editorial link is changed,
*   when one of these pages, or a page in the index, reaches its start or end time,
*   when the frontend caches are cleared.

Pages left out because the visitor may not see them count as listed here, for example
an editorial link whose start time lies in the future.
