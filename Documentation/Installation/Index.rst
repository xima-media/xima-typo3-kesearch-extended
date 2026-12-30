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
:sql:`tx_kesearch_indexerconfig` and :sql:`tx_kesearch_index`, an index to the
search statistics of ke_search, and tables of its own. Search results stay as
they are until you use a feature.

Next steps
==========

#.  Add the site set ``xima/kesearch-extended`` to every site with a search, see
    :ref:`configuration-site-set`.
#.  Choose the features and switch them on, see :ref:`configuration`.
#.  Add the :ref:`commands <configuration-commands>` they need to the scheduler.

If the site already uses ke_search, follow :ref:`migration` instead.

Updating
========

Read the `changelog
<https://github.com/xima-media/xima-typo3-kesearch-extended/blob/main/CHANGELOG.md>`__,
then update the database schema before you flush the caches. Searches can fail
until then:

..  code-block:: bash

    composer update xima/xima-typo3-kesearch-extended
    vendor/bin/typo3 extension:setup
    vendor/bin/typo3 cache:flush

``composer update`` stays within the version constraint of your project. For a new
major version, replace the first command and raise the constraint, for example:

..  code-block:: bash

    composer require 'xima/xima-typo3-kesearch-extended:^1.0' --with-all-dependencies

With :ref:`word parts <word-parts>` switched on, run a full indexing run as well.

..  _installation-ai:

Optional AI services
====================

AI features need the extension `AiM <https://packagist.org/packages/b13/aim>`__
(``b13/aim`` 0.5.1 or later 0.5), and :ref:`embeddings <embeddings>` also need MariaDB 11.8 or
later. Everything else works without them, and installing AiM does not change
search results.

..  code-block:: bash

    composer require 'b13/aim:^0.5.1'

Without AiM, the commands that need it fail with a message that names the missing
package, and searches answer without the AI features.
