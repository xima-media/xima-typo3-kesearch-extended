..  _synonyms:

========
Synonyms
========

A synonym group lets a search for one term also find the other terms of the
group. A search for "laptop" then finds pages that only say "notebook".

Adding a synonym group
======================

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

Groups can also be kept in files, see :ref:`configuration-as-code`.

..  _synonym-proposals:

Reviewing AI proposals
======================

If an integrator has set up :ref:`synonym proposals
<synonym-proposals-setup>`, new hidden groups appear in the folder. Their title
ends with "AI proposal for" and the search phrase and model, and the tab
:guilabel:`AI proposal` of the record shows both. Title and tab also say if the
phrase was a search without results.

A proposal has no effect while it is hidden. Check its terms, change them if
needed, and unhide the group to activate it. Delete it to reject it; the phrase
is not proposed again.

..  _synonym-proposals-setup:

Setting up AI proposals
=======================

The command asks an AI model for synonyms of frequent search phrases. It needs
`AiM <https://github.com/b13/aim>`__ (``composer require 'b13/aim:^0.5.1'``) with a
provider for conversations.

The phrases are those the :ref:`autocomplete <autocomplete>` could suggest, also
if the autocomplete itself is switched off. They need its
:confval:`starting points <setting-autocomplete-starting-points>` and follow its
:confval:`minimum days <setting-autocomplete-phrases-min-days>` and
:confval:`blocklist <setting-autocomplete-phrases-blocklist>`: a phrase
was searched on several days, finds public content and is not blocked. Pages of
a folder whose page indexer includes restricted content do not count as public
content, see :ref:`autocomplete-phrases`.

Phrases searched only with operators like ``-`` or ``+`` are skipped, because a
group often does not apply to such a search. ke_search stores phrases without
their operators and quotes, so the command recognises them by their results: all
searches found nothing, although the plain words find public content now. This
also skips phrases searched only in quotes, and phrases whose content is newer
than their searches, until a search finds something. Searches with a selected
filter that found nothing do not count. Two cases cannot be recognised: the plain
words find nothing either, or they find content only in another folder than the
first starting point of the search plugin, because ke_search stores no other.

..  code-block:: bash

    vendor/bin/typo3 kesearch-extended:synonyms --dry-run
    vendor/bin/typo3 kesearch-extended:synonyms --site=main --language=0 --limit=10

``--site``
    Identifier of a site. Without it, every site with starting points.

``--language``
    Language ID. Without it, every enabled language of the site.

``--limit``
    Maximum number of phrases sent to the provider per run, 20 by default.

``--dry-run``
    Only print the proposals and store nothing. The provider is still asked, and
    the requests count against the budgets of AiM.

A normal run prints only counts, so search phrases do not end up in cron or
scheduler logs; add ``-v`` to list the proposals. A run stops with an error while
another one is still working.

To run it regularly, add a scheduler task :guilabel:`Execute console commands`,
choose ``kesearch-extended:synonyms`` and a weekly frequency.

Each group is stored on a starting point the phrase was searched on.

What is sent to the provider
    A fixed instruction, the language code and one phrase per request. Search
    phrases are typed by visitors and can contain personal data: choose the
    provider accordingly and use the blocklist. AiM logs these requests without
    their content.

Provider and limits
    Set the extension configuration :confval:`extconf-synonym-provider`, for
    example to ``ollama:llama3.2``. Phrases go to this provider only; there is
    no default, rerouting or fallback. Budgets of AiM apply; its request rate
    limit does not apply on the command line. The run stops after three failures
    in a row.

Rejected and answered phrases
    Every phrase the provider answered is stored in the table
    ``tx_ximatypo3kesearchextended_asked_phrase``, also if it knew no synonym,
    and is never sent again. Deleting a proposal therefore rejects it for good.
    Phrases that are
    already a term of a group, hidden or not, are skipped as well. A phrase has
    one row per starting point: to have it proposed again, delete its rows of
    that language on the site's starting points, and remove the phrase from any
    group there that still contains it.

..  _synonym-proposals-zero-results:

Proposals for searches without results
--------------------------------------

With the site setting :confval:`setting-synonyms-zero-result-proposals` the same
command also asks for phrases that found nothing, after the frequent phrases of
each language and within the same ``--limit``. It is off by default, because no
public content vouches for these phrases: they contain more typing errors and
may contain personal data.

A phrase is sent only if all of these rules allow it:

*   It follows the rules of the report :ref:`Searches without results
    <zero-results>`: it was searched on enough days and is not dismissed. The
    report lists only 100 phrases per starting point, the command has no such
    limit.
*   Its starting point is one of the
    :confval:`autocomplete starting points <setting-autocomplete-starting-points>`.
*   Only searches on pages of the site count that an anonymous visitor may open
    now, in the language of the search.
*   It contains no entry of the
    :confval:`blocklist <setting-autocomplete-phrases-blocklist>`.
*   It contains no ``@``, also written as ``(at)``, ``[at]`` or ``%40``.
*   It contains no ``://`` and no dot between a letter or digit and two letters.
    This leaves out URLs, domains and names like ``first.last``, but also
    "node.js". The dot characters ``。``, ``．`` and ``｡`` count like ``.``.
*   It has at most four digits altogether. This leaves out phone and account
    numbers, dates of birth and postcodes.
*   It has at most four words.
*   The :ref:`spelling suggestion <spelling>` corrects none of its words, also
    if the suggestion is switched off for the site. This needs the vocabulary:
    without a run of ``kesearch-extended:vocabulary``, misspelled phrases are
    sent.

These rules are for phrases without public content. A phrase whose words all
occur in one public record is a frequent phrase, as with the setting off, even
if its own search found nothing, for example because of a selected filter.

..  warning::
    The rules look at the form of a phrase only. They do not recognise names of
    people, short numbers or health and other sensitive topics. They also do not
    know who searched: searches of logged-in visitors on a public page count,
    and so do searches made while a page that is public now was still protected.
    Leave the setting off if such phrases must not reach the provider, or add
    the words to the blocklist.

A proposal is stored only if the search finds public content for at least one of
the proposed terms on the starting points of the site and in the language.
Without one, the phrase still counts as answered and is not sent again. If a
site has several search plugins with different starting points, the content can
be in a folder that the plugin of the original search does not cover, so check
the proposal there. The check reads the index as of the last indexing run.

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
