..  _configuration:

=============
Configuration
=============

Features that change search results can be switched off per site with the
settings of the site set :guilabel:`ke_search extended`
(``xima/kesearch-extended``).

..  _configuration-site-set:

Adding the site set
===================

#.  Open the site configuration: :guilabel:`Sites > Setup` in TYPO3 14,
    :guilabel:`Site Management > Sites` in TYPO3 13.
#.  Edit the site and add :guilabel:`ke_search extended` to
    :guilabel:`Sets for this Site`.
#.  Save.

The site configuration then lists the set as a dependency:

..  code-block:: yaml
    :caption: config/sites/my-site/config.yaml

    dependencies:
      - tpwd/ke_search
      - xima/kesearch-extended

..  _configuration-site-settings:

Site settings
=============

Change the settings with :guilabel:`Edit site settings` next to the site in the
site configuration module, category :guilabel:`ke_search extended`.

..  confval:: kesearchExtended.rankingFactor.enabled
    :name: setting-ranking-factor-enabled
    :type: bool
    :default: true

    Label :guilabel:`Ranking factor`. Weights the relevance of results with the
    :ref:`ranking factor <ranking>`. The factor is still stored in the index
    while this is off.

..  confval:: kesearchExtended.synonyms.enabled
    :name: setting-synonyms-enabled
    :type: bool
    :default: true

    Label :guilabel:`Synonyms`. Searches also find the other terms of a
    :ref:`synonym group <synonyms>`. Without synonym groups nothing changes.

..  confval:: kesearchExtended.boostKeywords.enabled
    :name: setting-boost-keywords-enabled
    :type: bool
    :default: false

    Label :guilabel:`Keywords`. Searches find pages and news by their
    :ref:`keywords <keywords>`, which lift them in the results. The keywords are
    still stored in the index while this is off.

..  confval:: kesearchExtended.boostKeywords.weight
    :name: setting-boost-keywords-weight
    :type: number
    :default: 2

    Label :guilabel:`Keyword weight`. Multiplies the relevance of the search
    word in the keywords before it is added to the score. With 0, keywords still
    find results and count like a word of their text.

The settings editor writes the changed values to the ``settings.yaml`` of the
site, which can also be edited directly:

..  code-block:: yaml
    :caption: config/sites/my-site/settings.yaml

    kesearchExtended.rankingFactor.enabled: false

With every setting of the set switched off, ke_search returns the same results
with the same scores as without the extension.

Requests without a site, for example on the command line, and sites without a
value in their settings use the default values.
