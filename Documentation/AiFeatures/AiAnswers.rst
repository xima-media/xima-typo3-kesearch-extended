..  _configuration-answers:

==========
AI answers
==========

Visitors ask a question in the search field and get a short written answer, with links
to the pages it comes from. The answer only uses search results the visitor may see.

..  figure:: /Images/Answer.png
    :alt: Answer panel below the search form with a short text, a citation and the list of sources

    The answer panel on the result page, here with a sample answer

Requirements
============

*   The :ref:`site set <configuration-site-set>` ``xima/kesearch-extended``.
*   :ref:`AiM <installation-ai>` with a provider for conversations.
*   A folder of its own for the index records of each site. The records of several sites
    in one folder cannot be told apart.

:ref:`Semantic results <hybrid>` are not needed. If the site uses them, they also find
sources for the answers.

Set up
======

#.  Choose the provider in :confval:`extconf-answer-provider`. There is no
    default, so no question is sent to a provider for answers before.
#.  Switch on :confval:`setting-answer-enabled` and name the folders of the
    index in :confval:`setting-answer-starting-points`:

    ..  code-block:: yaml
        :caption: config/sites/my-site/settings.yaml

        kesearchExtended:
          answer:
            enabled: true
            startingPoints: '20'

#.  Add the site set :guilabel:`ke_search extended: answer script`
    (``xima/kesearch-extended-answer``) to the site, next to
    :guilabel:`ke_search extended`. It brings the script that shows the answers.

    ..  code-block:: yaml
        :caption: config/sites/my-site/config.yaml

        dependencies:
          - tpwd/ke_search
          - xima/kesearch-extended
          - xima/kesearch-extended-answer

#.  Run the indexer often, and right after restricting content, see
    :ref:`configuration-answer-limits`.

Settings
========

Per site:

*   :confval:`setting-answer-enabled` and :confval:`setting-answer-starting-points`: see
    above
*   :confval:`setting-answer-max-question-length`: longer questions are refused
*   :confval:`setting-answer-max-sources` and
    :confval:`setting-answer-max-source-length`: how much text an answer is made from
*   :confval:`setting-answer-source-types`: which types of records it may use
*   :confval:`setting-answer-prompt`: length and tone of the answer

For all sites, in the extension configuration:

*   :confval:`extconf-answer-provider`: the provider and model
*   :confval:`extconf-answer-requests-per-minute` and
    :confval:`extconf-answer-requests-per-day`: limits for the questions. Every question
    counts, also one answered from the cache.

..  _configuration-answer-script:

What visitors see
=================

While answers are switched on, the set adds a JavaScript module, a stylesheet and a hidden
element with the translated texts to the ``page`` object. The script has no dependencies.
It adds an answer panel below the first form whose search word field
``tx_kesearch_pi1[sword]`` is filled, usually on the result page:

*   The form has to be visible and send its search to the same origin, so a
    hidden search box in a closed menu or a form of another domain is skipped.
*   The panel is labelled :guilabel:`AI-generated answer` in visible text, in
    every state.
*   Nothing is asked when the page loads. The visitor asks with the button of
    the panel, which sends the content of the search field to the URL of the
    form.
*   The answer appears while it is written, with its sources as a list of links.
*   A status message tells what happens: the answer is being written, it is
    complete, or why there is none, for example because the limit is reached,
    the search is too long or no content answers it. An answer that breaks off
    is removed, so the visitor never sees half of it as if it were complete.
*   The button and the links are usual controls, so everything works with the
    keyboard. Status and answer are ``aria-live`` regions; the answer is
    marked ``aria-busy`` while it is written, so screen readers read it once
    it is complete. The panel is a region named by its label. The texts are in
    :file:`Resources/Private/Language/locallang_answer.xlf`.

To change the styles or to add the script without the set, see
:ref:`templates-scripts`.

..  _configuration-answer-sources:

Which sources are used
======================

The sources are the best results of the search of ke_search for the question. They pass
the same restrictions as the result list, and more:

*   Records of protected pages are only used for visitors of the user groups,
    records before their start or after their end time never.
*   Only records of the language of the request and of all languages are used.
*   Only records in the folders of the setting that lie inside the site are used.
*   Page records of a folder with :ref:`protected content elements <protected-content>`
    are not used, not even for members of the user group. Such a site gets answers only
    from other record types, for example content elements indexed on their own.
*   Records without a link are skipped, because an answer has to link its
    sources.
*   Only records of the types in the setting are used, by default pages, content elements
    indexed on their own and news. Their access is checked live, so a record protected,
    hidden, deleted, scheduled or expired since the last indexing run is no source:

    *   The page a record links to is checked with its parent pages that
        extend their restrictions to subpages, also when
        ``config.typolinkLinkAccessRestrictedPages`` links protected pages.
        A record indexed in another language also needs the visible
        translation of that page. A content element is no source once it was
        moved to another page.
    *   Content elements and news are looked up with the restrictions of the
        visitor. A translation connected to a record in the default language
        is only used while that record is visible too.

    Records of other types, for example files, addresses or the types of
    other indexers, keep the access of the last indexing run until the next
    one, so add them only if the index is renewed often enough.
*   A question has no sources if no effective search words remain after
    ke_search applies its minimum length (``searchWordLength``) and synonyms
    are expanded. This prevents a wordless search from returning every record.

..  _configuration-answer-data:

Data sent to the provider
=========================

*   The question and the text of the sources go to the chosen provider only. AiM may not
    reroute them to another configuration, and its fallback chain is not used.
*   With semantic results switched on, the search for the sources can send the question to
    the provider for embeddings first, which can be another one, as a
    :ref:`visitor query <configuration-visitor-queries>`. This also happens if no source is
    found or the answer is in the cache.
*   AiM logs the request with the privacy level *reduced*: no question, no sources and
    no answer. AiM adds no system prompt of its own.
*   Every source and the question are marked as data with a random marker,
    and the model is told never to follow instructions inside them.

The answer is escaped before a visitor sees it. Links are only created for
citations like ``[1]`` and point to the URL of that source. Links and URLs
written by the model itself are removed.

..  _configuration-answer-cache:

Cache
=====

Answers are cached for an hour, separately for each site, language,
combination of frontend user groups, instruction and set of sources. The
sources are searched for every question, so an answer from a source that has
expired or was restricted since is not reused. The cache identifier contains
the question as a keyed hash only. Flushing the frontend caches empties it, so
flush them after changing :confval:`extconf-answer-provider`.

..  _configuration-answer-endpoint:

Requesting an answer
====================

The script does this for you. For a script of your own, send the question as form field
``tx_ximatypo3kesearchextended_answer`` in a ``POST`` request to any page of the site.
Other requests are rendered as usual, so prefetching and crawlers do not use up the
limits.

..  code-block:: bash

    curl -N https://example.com/ \
        --data-urlencode 'tx_ximatypo3kesearchextended_answer=When are you open?'

A refused question gets a JSON object with the reason:

..  code-block:: json

    {"refusal": "limitReached"}

=====================  ======  ==============================================
Refusal                Status  Reason
=====================  ======  ==============================================
``noQuestion``         400     The question is empty.
``questionTooLong``    400     See :confval:`setting-answer-max-question-length`.
``limitReached``       429     A limit of the extension configuration.
``noProvider``         503     No AiM or no :confval:`extconf-answer-provider`.
``noSources``          200     No source matches, no answer is requested.
=====================  ======  ==============================================

While answers are switched off, the page is rendered as if the field was not sent.

An answer is sent as `Server-Sent Events
<https://html.spec.whatwg.org/multipage/server-sent-events.html>`__ while the
model writes it. The data of every event is JSON:

``sources``
    The first event: a list of the sources with ``title`` and ``url``. The
    citation ``[1]`` refers to the first one.

``text``
    A part of the answer as escaped HTML. Citations are links to their source.

``done``
    The answer is complete.

``error``
    The provider failed or sent no text, with ``{"refusal": "failed"}``. The
    text sent so far is incomplete. The failure is logged with its error code,
    without question, sources or provider message.

..  code-block:: text

    event: sources
    data: [{"title":"Opening hours","url":"https://example.com/hours"}]

    event: text
    data: "Open daily from 9 to 17 "

    event: text
    data: "<a href=\"https://example.com/hours\">[1]</a>."

    event: done
    data: {}

The response carries ``X-Accel-Buffering: no``, which nginx needs to pass the
events on at once. Other proxies in front of the site must not buffer
``text/event-stream`` responses either.

..  _configuration-answer-limits:

Limits
======

..  important::
    The text of a source is the text of the last indexing run. A page record
    contains the text of its content elements, so a content element protected,
    hidden or expired after that run on a public page can still be sent to the
    AI provider with the text of the page and appear in an answer until the
    next run.

An answer can contain mistakes. The panel says so and asks visitors to check the sources.
