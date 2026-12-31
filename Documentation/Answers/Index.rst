..  _configuration-answers:

==========
AI answers
==========

A visitor's question gets an answer written by an AI model from the search
results the visitor may see, with links to its sources.

..  figure:: /Images/Answer.png
    :alt: Answer panel below the search form with a short text, a citation and the list of sources

    The answer panel on the result page, here with a sample answer

Switching it on
===============

#.  Install :ref:`AiM <installation-ai>` and set up a provider for
    conversations in it.
#.  Choose this provider in :confval:`extconf-answer-provider`. There is no
    default, so no question leaves the site before.
#.  Switch on :confval:`setting-answer-enabled` and name the folders of the
    index in :confval:`setting-answer-starting-points`:

    ..  code-block:: yaml
        :caption: config/sites/my-site/settings.yaml

        kesearchExtended:
          answer:
            enabled: true
            startingPoints: '20'

#.  Add the :ref:`script <configuration-answer-script>` that shows the answers.

..  _configuration-answer-data:

Limits and data sent to the provider
====================================

Before a question reaches the provider:

*   The site has to allow answers.
*   The question must not be empty or longer than
    :confval:`setting-answer-max-question-length`.
*   :confval:`extconf-answer-requests-per-minute` and
    :confval:`extconf-answer-requests-per-day` limit the questions. They are
    counted apart from the visitor queries of the search.

When a question is sent:

*   The answer is requested from the chosen provider only. AiM may not reroute
    the question to another configuration, and its fallback chain is not used.
*   With :ref:`semantic results <hybrid>` switched on, the search for the sources
    can send the question to the provider for embeddings first, which can be
    another one, as soon as there are embeddings to compare it with. The
    :ref:`rules for visitor queries <configuration-visitor-queries>` apply. It can
    also be sent if no source is found or the answer is in the cache.
*   AiM logs it with the privacy level *reduced*: no question, no sources and
    no answer. AiM adds no system prompt of its own.
*   Every source and the question are marked as data with a random marker,
    and the model is told never to follow instructions inside them.

..  _configuration-answer-sources:

Sources
=======

The sources are the best results of the search of ke_search for the question,
with the :ref:`semantic results <hybrid>` if the site uses them. The semantic
results are chosen without the page records and record types that an answer may
not use, see below. All sources pass the same restrictions as the result list:

*   Records of protected pages are only used for visitors of the user groups,
    records before their start or after their end time never.
*   Only records of the language of the request and of all languages are used.
*   Only records in the folders of :confval:`setting-answer-starting-points`
    that lie inside the site are used. Index records of several sites in one
    folder cannot be told apart, so give each site a folder of its own.
*   Page records of a folder are not used while a page indexer of that folder
    has :guilabel:`Index content elements with restrictions?` switched on, not
    even for members of the user group: these records can contain the text of
    protected content elements. Such a site gets no answers from these pages,
    only from other record types, for example content elements indexed on their
    own. The pages are used again under the same conditions as for the
    :ref:`spelling suggestions <spelling-visibility>`.
*   Records without a link are skipped, because an answer has to link its
    sources.
*   Only records of the types in :confval:`setting-answer-source-types` are
    used, by default pages, content elements indexed on their own and news.
    Their access is checked live, so a record protected, hidden, deleted,
    scheduled or expired since the last indexing run is no source:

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

..  important::
    The text of a source is the text of the last indexing run. A page record
    contains the text of its content elements, so a content element protected,
    hidden or expired after that run on a public page can still be sent to the
    AI provider with the text of the page and appear in an answer until the
    next run. Run the indexer often, and right after restricting content.

The answer is escaped before a visitor sees it. Links are only created for
citations like ``[1]`` and point to the URL of that source. Links and URLs
written by the model itself are removed.

Answers are cached for an hour, separately for each site, language,
combination of frontend user groups, instruction and set of sources. The
sources are searched for every question, so an answer from a source that has
expired or was restricted since is not reused. The cache identifier contains
the question as a keyed hash only. Flushing the frontend caches empties it, so
flush them after changing :confval:`extconf-answer-provider`.
Every question counts towards the limits, also one answered from the cache.

..  _configuration-answer-endpoint:

Asking a question
=================

Send the question as form field ``tx_ximatypo3kesearchextended_answer`` in a
``POST`` request to any page of the site. Other requests are rendered as usual,
so prefetching and crawlers do not use up the limits.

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

With :confval:`setting-answer-enabled` off the page is rendered as if the field
was not sent.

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

..  _configuration-answer-script:

Showing answers
===============

The extension ships a small script without dependencies that shows answers on
the result page of ke_search. Add the site set
:guilabel:`ke_search extended: answer script`
(``xima/kesearch-extended-answer``) to the site, next to
:guilabel:`ke_search extended`:

..  code-block:: yaml
    :caption: config/sites/my-site/config.yaml

    dependencies:
      - tpwd/ke_search
      - xima/kesearch-extended
      - xima/kesearch-extended-answer

While :confval:`setting-answer-enabled` is on, the set adds a JavaScript
module, a stylesheet and a hidden element with the translated texts to the
``page`` object. The script adds an answer panel below the first form whose
search word field ``tx_kesearch_pi1[sword]`` is filled, usually on the result
page:

*   The form has to be visible and send its search to the same origin, so a
    hidden search box in a closed menu or a form of another domain is skipped.
*   The panel is labelled :guilabel:`AI-generated answer` in visible text, in
    every state.
*   Nothing is asked when the page loads. The visitor asks with the button of
    the panel, which sends the content of the search field to the URL of the
    form. Every question counts towards the limits and is sent to the AI
    provider, so the visitor decides.
*   The answer appears while it is written, with its sources as a list of
    links. Only citations of these sources become links, everything else
    stays text.
*   A status message tells what happens: the answer is being written, it is
    complete, or why there is none, for example because the limit is reached,
    the search is too long or no content answers it. An answer that breaks off
    is removed, so the visitor never sees half of it as if it were complete.
*   The button and the links are usual controls, so everything works with the
    keyboard. Status and answer are ``aria-live`` regions; the answer is
    marked ``aria-busy`` while it is written, so screen readers read it once
    it is complete. The panel is a region named by its label. The texts are in
    :file:`Resources/Private/Language/locallang_answer.xlf`.
*   The script and the stylesheet are files, so it works with a strict
    Content Security Policy without inline scripts or styles.

The stylesheet only adds a frame and uses system colors. Override the classes
starting with ``tx-ximatypo3kesearchextended-answer`` to match the site. If
your page object is not called ``page``, include
:file:`EXT:xima_typo3_kesearch_extended/Resources/Public/JavaScript/answer.js`
as ``type="module"`` and the stylesheet yourself, and copy the hidden element
from :file:`Configuration/Sets/Answer/setup.typoscript`.
