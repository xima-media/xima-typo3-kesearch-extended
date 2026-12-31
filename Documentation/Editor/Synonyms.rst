..  _synonyms:

========
Synonyms
========

Visitors find pages that use another word than they do. A search for "laptop" also
finds pages that only say "notebook", once an editor has put both terms into a
synonym group.

Requirements
============

None. Synonyms are on by default, and without synonym groups nothing changes.

Set up
======

#.  Open the :guilabel:`Records` module (:guilabel:`List` in TYPO3 13) on the
    folder that stores the search index, the starting point of the search
    plugin.
#.  Create a record :guilabel:`Synonym group`.
#.  Enter one term per line in :guilabel:`Terms`. A term may have several words,
    for example "portable computer".
#.  Choose the :guilabel:`Mode`:

    Equivalent
        Every term also finds the other terms.

    One-way
        Only the first term also finds the other terms. A group "cycling",
        "bicycle" lets "cycling" find bicycles, but a search for "bicycle" stays
        as it is.

..  figure:: /Images/SynonymGroup.png
    :alt: Backend form of a synonym group with three terms and the mode "Equivalent"

    A synonym group of the demo shop

Groups take effect immediately, no indexing run is needed.

Groups can also be kept in files, see :ref:`configuration-as-code-synonyms`. AI can
propose groups that editors only have to review, see :ref:`synonym-proposals`.

Settings
========

*   :confval:`setting-synonyms-enabled`: switches synonyms off for a site

Which groups apply
==================

Starting points
    A group applies to searches whose starting points contain the page the group
    is stored on. Each site therefore uses its own groups.

Language
    A group applies only to searches in its language. Groups for
    :guilabel:`All languages` apply to every language. Translations of a group
    are groups of their own; a language without a translation has no group.

Hidden groups
    Hidden groups do not apply.

How a search changes
====================

ke_search processes the search word as before, the groups only add the other
terms:

*   A term matches regardless of case. A term with several words matches when
    these words are typed in this order or as a phrase.
*   With :guilabel:`enableExplicitAnd`, every typed word has to match. A group
    counts as one word: one of its terms is enough.
*   A leading ``-`` excludes all terms of the group, a leading ``+`` requires one
    of them.
*   Terms with characters other than letters, digits and underscores, for example
    "e-mail", are searched as a phrase.
*   Results that contain another term of the group get a relevance score as
    well.

The search statistics keep the search word as typed. A search for abbreviations
only is recorded with these abbreviations, which ke_search would otherwise drop.

Limits
======

Abbreviations shorter than the minimum search word length of ke_search
(:guilabel:`searchWordLength`, 4 by default) work as terms as well. They find the
longer terms of their group, but are not searched for themselves, because the
full-text index does not contain words that short.
