..  _installation:

============
Installation
============

Requirements
============

*   TYPO3 13.4 or 14.3
*   PHP 8.2 or later, within the range of the TYPO3 version
*   ke_search 7.5 or later
*   The tables of ke_search and of this extension on one database connection,
    because queries combine them

Composer installation
=====================

..  code-block:: bash

    composer require xima/xima-typo3-kesearch-extended
    vendor/bin/typo3 extension:setup

The extension adds columns to :sql:`pages`, :sql:`tt_content`,
:sql:`tx_kesearch_indexerconfig` and :sql:`tx_kesearch_index`. Search results
keep their order until you set a :ref:`ranking factor <ranking>`.

Add the site set ``xima/kesearch-extended`` to switch the ranking factor off per site, see
:ref:`configuration`.

..  _installation-ai:

Optional AI services
====================

AI features need the extension `AiM <https://packagist.org/packages/b13/aim>`__
(``b13/aim`` 0.5.1 or later 0.5), and :ref:`embeddings <embeddings>` also need MariaDB 11.8 or
later. Everything else works without them, and installing AiM does not change
search results.

..  code-block:: bash

    composer require 'b13/aim:^0.5.1'

Without AiM, a feature that needs embeddings fails with a message that names
the missing package.
