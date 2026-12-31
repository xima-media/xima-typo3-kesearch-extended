..  _related-pages:

=============
Related pages
=============

The content element :guilabel:`Related pages by content` links the pages of the
site that are closest in content to the current one, for example at the end of a
page. Editors can put their own links first.

..  figure:: /Images/RelatedPages.png
    :alt: Page about a travel notebook, below it "You may also like" with links to four pages

    One editorial link, followed by three similar pages

The similar pages come from the :ref:`embeddings <embeddings>` of the search
index. Without them the element shows its editorial links only.

Adding the element
==================

#.  Add the :ref:`site set <configuration-site-set>` ``xima/kesearch-extended``
    to the site; it renders the element.
#.  For similar pages, set
    :confval:`startingPoints <setting-related-starting-points>` to the pages that
    hold the search index of the site, and :ref:`calculate the embeddings
    <embeddings-command>` after every indexing run. This needs AiM and MariaDB
    11.8 or later.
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
named :guilabel:`Related pages` for screen readers. Without a page to link the
element renders nothing.

TYPO3 has a content element :guilabel:`Related pages` of its own. It compares the
keywords entered in the page properties and is independent of this one.

Which pages are listed
======================

The element compares the stored embeddings of the current page with those of the
other pages in the index and lists the closest ones first. The
:ref:`ranking factor <ranking>` and :ref:`freshness <ranking-freshness>` count as
in the :ref:`semantic results <hybrid>`. Only pages are compared and listed, no
news, files or records of external sources. On a detail page, for example of a
news record, the element compares the page and not the record.

The list is filled up to the number of links, also with pages that have little in
common. To leave out weak matches, set
:confval:`extconf-semantic-max-distance`; the list can then be shorter or empty.
This setting also applies to the search.

Why are there no similar pages without embeddings? We compared them with the
word index of ke_search on two sets of neutral pages. In German, 81 % of the
pages got a related page as the first link with embeddings, and 19 % with the
word index, which mostly linked long general pages.

What visitors can see
=====================

Every listed page, also an editorial link, has to belong to the site and be
visible to the visitor when the page is rendered: not hidden, within its start
and end time, allowed for the user groups of the visitor, including parent pages
that extend their restrictions to subpages, and translated into the language of
the page. Titles come from the page, not from the index. Folders, spacers and
recyclers are left out.

Text that a visitor may not read does not choose the links:

*   Page records of a folder whose page indexer has
    :guilabel:`Index content elements with restrictions?` switched on are not
    used, because they can contain the text of protected content elements. Such
    pages are not listed as similar, and on them only editorial links appear.
*   An embedding counts only while it belongs to the current text of its index
    record. A page changed by an indexing run takes part again after the next run
    of ``kesearch-extended:embeddings``.

A content element that was protected or hidden after the last indexing run is
still part of the index until the next one.

No request goes to the AI provider when a visitor opens a page.

Cache behaviour
===============

The list is part of the page cache of TYPO3, which is separate for every page,
language and combination of user groups. It is built again

*   when a listed page, its translation or one of its parent pages is changed;
    the same applies to more similar pages that were left out because the visitor
    may not see them,
*   when one of these pages, or a page in the index, reaches its start or end
    time,
*   after :confval:`cacheLifetime <setting-related-cache-lifetime>`, one day by
    default. New pages and changed texts appear then at the latest, once they are
    indexed and have embeddings.

Building the list took about 0.12 seconds with 10,000 pages in the index, measured
in the DDEV demo with MariaDB 11.8. After clearing all caches, every page with
the element needs this time once.

Showing the list on every page
==============================

A site package can render the element in its page template, without a content
element on every page. The list then has five links and no heading:

..  code-block:: typoscript
    :caption: EXT:my_sitepackage/Configuration/Sets/MySite/setup.typoscript

    lib.relatedPages < tt_content.ximatypo3kesearchextended_related

..  code-block:: html
    :caption: EXT:my_sitepackage/Resources/Private/Templates/Default.html

    <f:cObject typoscriptObjectPath="lib.relatedPages" />

Load the set of this extension before your own, as a dependency of your set.

Changing the markup
===================

The element renders a :html:`<nav>` landmark named by its heading with a list
of links. Override the Fluid template ``RelatedPages.html`` with a root path of
higher priority:

..  code-block:: typoscript
    :caption: EXT:my_sitepackage/Configuration/Sets/MySite/setup.typoscript

    tt_content.ximatypo3kesearchextended_related {
      templateRootPaths.10 = EXT:my_sitepackage/Resources/Private/Templates/ContentElements/
    }

The template receives the record of the element as ``data`` and the pages as
``pages``, each a page record in the language of the page.
