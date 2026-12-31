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

The chapters of the autocomplete and the AI answers also explain how to include
their script and stylesheet yourself.

The :ref:`public API <public-api-frontend>` lists what stays compatible.
