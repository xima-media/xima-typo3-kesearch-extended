..  _templates:

====================
Templates and styles
====================

..  _templates-content-elements:

Content elements
================

The content elements :ref:`Most searched pages <most-searched>` and
:ref:`Related pages by content <related-pages>` render a :html:`<nav>` landmark
named by its heading with a list of links. Override their Fluid templates with a
root path of higher priority:

..  code-block:: typoscript
    :caption: EXT:my_sitepackage/Configuration/Sets/MySite/setup.typoscript

    tt_content.ximatypo3kesearchextended_mostsearched {
      templateRootPaths.10 = EXT:my_sitepackage/Resources/Private/Templates/ContentElements/
    }

    tt_content.ximatypo3kesearchextended_related {
      templateRootPaths.10 = EXT:my_sitepackage/Resources/Private/Templates/ContentElements/
    }

The templates are :file:`MostSearchedPages.html` and :file:`RelatedPages.html`.
Both receive the record of the element as ``data`` and the pages as ``pages``,
each a page record in the language of the page.

Result list
===========

The result list uses the templates of ke_search. In your own :file:`ResultRow`
template, ``{resultrow.pinned}`` tells whether a result is
:ref:`pinned <pinned-results>`.

..  _templates-scripts:

Scripts and stylesheets
=======================

The sets for the :ref:`autocomplete <autocomplete-script>` and the
:ref:`AI answers <configuration-answer-script>` add their files to the page object
``page``. If yours has another name, or to add them without the set:

#.  Include the script from
    :file:`EXT:xima_typo3_kesearch_extended/Resources/Public/JavaScript/` as
    ``type="module"``: :file:`autocomplete.js` or :file:`answer.js`.
#.  Include the stylesheet from
    :file:`EXT:xima_typo3_kesearch_extended/Resources/Public/Css/`:
    :file:`autocomplete.css` or :file:`answer.css`.
#.  Copy the hidden element with the texts from
    :file:`Configuration/Sets/Autocomplete/setup.typoscript` or
    :file:`Configuration/Sets/Answer/setup.typoscript`.

Scripts and stylesheets are files, so they work with a strict Content Security Policy
without inline scripts or styles. The stylesheets use system colors: the one of the
autocomplete only positions the list, the one of the answers only adds a frame. Override
the classes below to match the site.

CSS classes
===========

:ref:`Pinned results <pinned-results>`
    ``tx-ximatypo3kesearchextended-pinned``

:ref:`Spelling suggestions <spelling-setup>`
    ``tx-ximatypo3kesearchextended-spelling``

:ref:`Autocomplete <autocomplete-script>`
    Classes starting with ``tx-ximatypo3kesearchextended-autocomplete``

:ref:`AI answers <configuration-answer-script>`
    Classes starting with ``tx-ximatypo3kesearchextended-answer``

The :ref:`public API <public-api-frontend>` lists what stays compatible.
