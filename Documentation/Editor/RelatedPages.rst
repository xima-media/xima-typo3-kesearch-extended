..  _related-pages:

=============
Related pages
=============

At the end of a page, visitors find links to pages about the same topic. Editors can
put their own links first, the rest is found automatically. The list is the content
element :guilabel:`Related pages by content`.

..  figure:: /Images/RelatedPages.png
    :alt: Page about a travel notebook, below it "You may also like" with links to four pages

    One editorial link, followed by three similar pages

Requirements
============

*   The :ref:`site set <configuration-site-set>` ``xima/kesearch-extended``, which
    renders the element. This is enough for editorial links.
*   For similar pages, the :ref:`embeddings <embeddings>` of the search index, which
    need AiM and MariaDB 11.8 or later.

Set up
======

#.  For similar pages, set
    :confval:`startingPoints <setting-related-starting-points>` to the pages that
    hold the search index of the site, and :ref:`calculate the embeddings
    <embeddings-command>` after every indexing run.
#.  Add the content element :guilabel:`Related pages by content` from the group
    :guilabel:`Menu` of the new content element wizard and fill its fields:

    Editorial links
        Pages listed first, in this order.

    Number of links
        Editorial links and similar pages together, at most 20. 5 by default,
        also when the field is empty or 0.

..  figure:: /Images/RelatedPagesForm.png
    :alt: Form of the content element with the fields Header, Editorial links and Number of links

    The element in TYPO3 14

The header of the element is the heading of the list; without one, the list is
named :guilabel:`Related pages` for screen readers. To change the markup, see
:ref:`templates-content-elements`.

Showing the list on every page
------------------------------

A site package can render the element in its page template, without a content
element on every page. The list then has five links and no heading:

..  code-block:: typoscript
    :caption: EXT:my_sitepackage/Configuration/Sets/MySite/setup.typoscript

    lib.relatedPages < tt_content.ximatypo3kesearchextended_related

..  code-block:: html
    :caption: EXT:my_sitepackage/Resources/Private/Templates/Default.html

    <f:cObject typoscriptObjectPath="lib.relatedPages" />

Load the set of this extension before your own, as a dependency of your set.

Settings
========

*   :confval:`setting-related-starting-points`: the pages that hold the index
*   :confval:`setting-related-cache-lifetime`: when the list is built again
*   :confval:`extconf-semantic-max-distance`: leaves out weak matches, also in the
    search

Which pages are listed
======================

The element compares the stored embeddings of the current page with those of the
other pages in the index and lists the closest ones first. The
:ref:`ranking factor <ranking>` and :ref:`freshness <ranking-freshness>` count as
in the :ref:`semantic results <hybrid>`. No request goes to the AI provider when a
visitor opens a page.

The list is filled up to the number of links, also with pages that have little in
common. With a maximum distance, the list can be shorter or empty.

Visitors only get links to pages they may see, by the
:ref:`same rules as for the most searched pages <most-searched-visibility>`. Titles
come from the page, not from the index.

Text that a visitor may not read does not choose the links:

*   Pages of a folder with :ref:`protected content elements <protected-content>` are
    not listed as similar, and on them only editorial links appear.
*   An embedding counts only while it belongs to the current text of its index
    record. A page changed by an indexing run takes part again after the next run
    of ``kesearch-extended:embeddings``.

Limits
======

*   Only pages are compared and listed, no news, files or records of external sources.
    On a detail page, for example of a news record, the element compares the page and
    not the record.
*   Without embeddings there are no similar pages. We compared them with the word
    index of ke_search on two sets of neutral pages: in German, 81 % of the pages got a
    related page as the first link with embeddings, and 19 % with the word index, which
    mostly linked long general pages.
*   A content element that was protected or hidden after the last indexing run is
    still part of the index until the next one.
*   New pages and changed texts appear once they are indexed, have embeddings and the
    list is built again. The list is part of the page cache of TYPO3. It is built again
    after one day by default, and earlier when a listed page, its translation or one of
    its parent pages is changed, or when one of these pages, or a page in the index,
    reaches its start or end time. Pages left out because the visitor may not see them
    count as listed here.
*   Building the list took about 0.15 seconds with 10,000 pages in the index, measured
    in the DDEV demo with MariaDB 11.8. After clearing all caches, every page with
    the element needs this time once.
*   TYPO3 has a content element :guilabel:`Related pages` of its own. It compares the
    keywords entered in the page properties and is independent of this one.
