..  _developer:

=========
Developer
=========

..  _developer-score-modifiers:

Changing the score
==================

The extension registers one ``getQueryParts`` hook in ke_search. It takes the
score expression that ke_search builds for a search word and passes it to all
score modifiers. Other hooks may add columns to the query, the score is still
found.

A score modifier implements
:php:`\Xima\XimaTypo3KesearchExtended\Query\ScoreModifierInterface` and wraps
the expression it receives:

..  code-block:: php
    :caption: EXT:my_extension/Classes/Search/NewTodayModifier.php

    <?php

    declare(strict_types=1);

    namespace MyVendor\MyExtension\Search;

    use Xima\XimaTypo3KesearchExtended\Query\ScoreModifierInterface;

    final class NewTodayModifier implements ScoreModifierInterface
    {
        public function modifyScore(string $scoreExpression, string $searchwordQuoted): string
        {
            return '(' . $scoreExpression . ')'
                . ' + (tx_kesearch_index.sortdate > UNIX_TIMESTAMP() - 86400)';
        }

        public static function getDefaultPriority(): int
        {
            return 200;
        }
    }

Register the class as a service with autoconfiguration, which adds the tag for
score modifiers:

..  code-block:: yaml
    :caption: EXT:my_extension/Configuration/Services.yaml

    services:
      _defaults:
        autowire: true
        autoconfigure: true
        public: false

      MyVendor\MyExtension\:
        resource: '../Classes/*'

Order
-----

Modifiers with a higher priority run first. Each one receives the expression
returned by the one before.

..  list-table::
    :header-rows: 1

    *   -   Priority
        -   Modifier
        -   Effect
    *   -   200
        -   Keywords
        -   Adds the relevance of the search word in the keywords
    *   -   100
        -   Ranking factor
        -   Multiplies the score with the factor of the result
    *   -   50
        -   Freshness
        -   Multiplies the score with a factor for the age of the result

A modifier with a priority above 100 adds to the score before the factor
weights it. A modifier below 100 changes the weighted score.

Rules
-----

*   Use only columns of ``tx_kesearch_index``. The query has no joins, and the
    facet query of ke_search reuses only ``FROM`` and ``WHERE``.
*   Searches without a search word have no score, modifiers do not run.
*   If the query does not contain the score expression of ke_search, for
    example because another extension replaced it, the score stays unchanged
    and a warning is logged once per request.
*   With :ref:`semantic results <hybrid>`, the modified score ranks the keyword
    list before both lists are merged.
