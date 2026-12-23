..  _translated-filters:

==================
Translated filters
==================

Site languages with the fallback type ``free`` do not overlay records. ke_search
therefore shows its filters in the default language, even where translations
exist.

The extension switches overlays on for :sql:`tx_kesearch_filters` and
:sql:`tx_kesearch_filteroptions` in these languages. Translated filters show
their translation, all others keep the default language. Languages with the
fallback type ``strict`` or ``fallback`` do not change.

There is nothing to configure.
