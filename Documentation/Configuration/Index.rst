..  _configuration:

=============
Configuration
=============

Features that change search results can be switched off per site. Add the site set
:guilabel:`ke_search extended` (``xima/kesearch-extended``) to the site, then
change the settings in :guilabel:`Site Management > Settings`.

..  code-block:: yaml
    :caption: config/sites/my-site/config.yaml

    dependencies:
      - tpwd/ke_search
      - xima/kesearch-extended

..  confval:: kesearchExtended.rankingFactor.enabled
    :name: setting-ranking-factor-enabled
    :type: bool
    :default: true

    Weights the relevance of results with the :ref:`ranking factor <ranking>`.
    The factor is still stored in the index while this is off.

..  code-block:: yaml
    :caption: config/sites/my-site/settings.yaml

    kesearchExtended:
      rankingFactor:
        enabled: false

With every setting of the set switched off, ke_search returns the same results
with the same scores as without the extension.

Requests without a site, for example on the command line, and sites without a
value in their settings use the default values.
