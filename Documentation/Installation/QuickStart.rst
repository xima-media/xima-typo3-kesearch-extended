..  _quick-start:

===========
Quick start
===========

These steps lead from an installed TYPO3 to a search with a recommended result.
They need no AI. The site has to exist and its page template has to show content
elements.

If the site already uses ke_search, follow :ref:`migration` instead, then continue
here with the :ref:`first pinned result <quick-start-result>`.

..  _quick-start-search:

Set up the search
=================

#.  Install the extension, ke_search comes with it:

    ..  code-block:: bash

        composer require xima/xima-typo3-kesearch-extended
        vendor/bin/typo3 extension:setup
        vendor/bin/typo3 cache:flush

#.  Open :guilabel:`Sites > Setup` (:guilabel:`Site Management > Sites` in
    TYPO3 13), edit the site, add :guilabel:`Faceted Search (ke_search)` and
    :guilabel:`ke_search extended` to :guilabel:`Sets for this Site` and save.

    If the root page has a TypoScript record, switch off both boxes of its field
    :guilabel:`Clear`. Otherwise the record removes the TypoScript of the sets,
    and the search stays empty.

#.  Create these below the root page of the site and enable them:

    *   a page "Search",
    *   a folder "Search data", which stores the search index,
    *   a page "Contact" with a text element "Call us or visit our office.", as
        content to find.

#.  Add two content elements to the page "Search", both from the group
    :guilabel:`Faceted Search`:

    :guilabel:`Searchbox`
        Enter "Searchbox" as header. In the tab :guilabel:`Plugin`, choose the
        folder "Search data" as :guilabel:`Startingpoint`.

    :guilabel:`Search resultlist`
        Put it below the search box. In the tab :guilabel:`Plugin`, choose the
        content element "Searchbox" in
        :guilabel:`Load FlexForms config from this search box`.

#.  Open the :guilabel:`Records` module (:guilabel:`List` in TYPO3 13) on the
    folder "Search data" and create a record :guilabel:`Indexer Configuration`:

    *   :guilabel:`Title`: for example "Pages"
    *   :guilabel:`Type`: :guilabel:`Pages`
    *   :guilabel:`Storage`: the folder "Search data"
    *   :guilabel:`Pages/folders recursive`: the root page of the site

#.  Fill the index:

    ..  code-block:: bash

        vendor/bin/typo3 ke_search:indexing

#.  Open the page "Search" in the frontend and search for "office". The
    page "Contact" is found.

..  _quick-start-result:

Pin a result
============

#.  Open the :guilabel:`Records` module (:guilabel:`List` in TYPO3 13) on the
    folder that stores the search index, here "Search data", and create a record
    :guilabel:`Pinned result`.

#.  Enter a phrase that none of your pages contains in
    :guilabel:`Search phrases`, for example "opening hours".

#.  Click :guilabel:`Page` below :guilabel:`Results`, choose the page that answers
    this search, here "Contact", and save. Choose the page and not a content element with the same
    title: only records in the index can be pinned, and an indexer configuration of
    the type :guilabel:`Pages` only adds pages.

#.  Search for the phrase in the frontend. The page is found and marked as
    recommended:

    ..  figure:: /Images/PinnedResult.png
        :alt: Result list with the page "Contact", marked as recommended

        The page "Contact", pinned for "opening hours"

Next steps
==========

*   Run ``ke_search:indexing`` regularly, for example with the scheduler, so that
    the search finds new content.
*   Connect terms that mean the same with :ref:`synonyms <synonyms>`. They work at
    once, like pinned results.
*   Switch on the :ref:`autocomplete <autocomplete-setup>`.
*   Choose more from the :ref:`list of features <introduction-features>`.
