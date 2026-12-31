..  _synonym-proposals:

=================
Synonym proposals
=================

Editors do not have to think of every synonym themselves: AI proposes
:ref:`synonym groups <synonyms>` for what visitors often search for. Editors check
each proposal, and none has an effect before they activate it.

Requirements
============

*   :ref:`AiM <installation-ai>` with a provider for conversations.
*   The search statistics of ke_search. The search plugin writes them while
    :guilabel:`Count search phrases in statistic tables?` is on, the default.
*   The :confval:`starting points <setting-autocomplete-starting-points>` of the
    autocomplete. The autocomplete itself can stay off.

..  _synonym-proposals-setup:

Set up
======

#.  Choose a provider that may process what visitors search for, see
    :ref:`synonym-proposals-data`, and set it in :confval:`extconf-synonym-provider`, for
    example ``ollama:llama3.2``.
#.  See what the command would propose. The provider is asked, but nothing is stored:

    ..  code-block:: bash

        vendor/bin/typo3 kesearch-extended:synonyms --dry-run

#.  Add a scheduler task :guilabel:`Execute console commands`, choose
    ``kesearch-extended:synonyms`` and a weekly frequency.

The command has these options:

``--site``
    Identifier of a site. Without it, every site with starting points.

``--language``
    Language ID. Without it, every enabled language of the site.

``--limit``
    Maximum number of phrases sent to the provider per run, 20 by default.

``--dry-run``
    Only print the proposals and store nothing. The requests count against the budgets
    of AiM.

A normal run prints only counts, so search phrases do not end up in cron or
scheduler logs; add ``-v`` to list the proposals. A run stops with an error while
another one is still working, and after three failures in a row.

Reviewing the proposals
-----------------------

New hidden groups appear in the folder of the search index, each on a starting point
the phrase was searched on. Their title ends with "AI proposal for" and the search phrase
and model, and the tab :guilabel:`AI proposal` of the record shows both. Title and tab
also say if the phrase was a search without results.

*   To accept a proposal, check its terms, change them if needed, and unhide the group.
*   To reject it, delete it. The phrase is not proposed again.

Settings
========

*   :confval:`extconf-synonym-provider`: the provider and model
*   :confval:`setting-synonyms-zero-result-proposals`: also asks for searches without
    results
*   :confval:`setting-autocomplete-phrases-min-days` and
    :confval:`setting-autocomplete-phrases-blocklist`: which phrases may be sent

Which phrases are sent
======================

The command asks for the phrases the autocomplete could suggest: searched on enough days,
not blocked, and with public content an anonymous visitor finds. The
:ref:`complete rules <autocomplete-phrases>` are in the chapter on the autocomplete.

These phrases are skipped:

*   phrases that are already a term of a group, hidden or not,
*   phrases the provider already answered, also if it knew no synonym. They are stored in
    the table ``tx_ximatypo3kesearchextended_asked_phrase`` and never sent again,
*   phrases searched only with operators like ``-`` or ``+`` or only in quotes, because a
    group often does not apply to such a search, see the :ref:`limits
    <synonym-proposals-limits>`.

To have a phrase proposed again, delete its rows of that language on the site's starting
points in this table, one row per starting point, and remove the phrase from any group
there that still contains it.

..  _synonym-proposals-zero-results:

Searches without results
------------------------

With :confval:`setting-synonyms-zero-result-proposals` the same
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
Without one, the phrase still counts as answered and is not sent again.

..  _synonym-proposals-data:

Data sent to the provider
=========================

*   A fixed instruction, the language code and one phrase per request. Search
    phrases are typed by visitors and can contain personal data: choose the
    provider accordingly and use the blocklist.
*   Phrases go to the configured provider only; there is no default, rerouting or
    fallback.
*   AiM logs these requests without their content. Budgets of AiM apply; its request rate
    limit does not apply on the command line.

..  _synonym-proposals-limits:

Limits
======

*   ke_search stores phrases without their operators and quotes, so the command recognises
    searches with operators by their results: all searches found nothing, although the
    plain words find public content now. Searches with a selected filter that found
    nothing do not count. This also skips phrases whose content is newer than their
    searches, until a search finds something.
*   Two cases of such searches cannot be recognised: the plain words find nothing either,
    or they find content only in another folder than the first starting point of the search
    plugin, because ke_search stores no other.
*   If a site has several search plugins with different starting points, the content found
    for a search without results can be in a folder that the plugin of the original search
    does not cover, so check the proposal there. The check reads the index as of the last
    indexing run.
