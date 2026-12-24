..  _synonyms:

========
Synonyms
========

A synonym group lets a search for one term also find the other terms of the
group. A search for "laptop" then finds pages that only say "notebook".

Adding a synonym group
======================

#.  Open the :guilabel:`List` module on the folder that stores the search index,
    the starting point of the search plugin.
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

Groups take effect immediately, no indexing run is needed.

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
*   Abbreviations shorter than the minimum search word length of ke_search
    (:guilabel:`searchWordLength`, 4 by default) work as terms as well. They
    find the longer terms of their group, but are not searched for themselves,
    because the full-text index does not contain words that short.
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

Synonyms can be switched off per site with :confval:`setting-synonyms-enabled`.
