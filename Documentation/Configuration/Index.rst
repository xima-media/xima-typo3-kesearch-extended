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

..  confval:: kesearchExtended.synonyms.zeroResultProposals
    :name: setting-synonyms-zero-result-proposals
    :type: bool
    :default: false

    Label :guilabel:`Synonym proposals for searches without results`. The
    command ``kesearch-extended:synonyms`` also sends phrases that found nothing
    to the AI provider. Read the :ref:`rules and their limits
    <synonym-proposals-zero-results>` first: names of people are not recognised.

..  confval:: kesearchExtended.storagePid
    :name: setting-storage-pid
    :type: int
    :default: 0

    Label :guilabel:`Storage folder of the search`. Page ID of the folder with
    the search index of the site, needed for
    :ref:`configuration as code <configuration-as-code>`.

..  confval:: kesearchExtended.pinnedResults.enabled
    :name: setting-pinned-results-enabled
    :type: bool
    :default: true

    Label :guilabel:`Pinned results`. Shows the records first that editors
    :ref:`pinned <pinned-results>` for a search phrase. Without pinned results
    nothing changes.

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

..  confval:: kesearchExtended.freshness.types
    :name: setting-freshness-types
    :type: stringlist
    :default: []

    Label :guilabel:`Freshness`. Lowers the relevance of older results, one
    entry per index type, for example
    ``news half-life=180 minimum=0.25 date=sortdate``, see
    :ref:`ranking-freshness`. Without entries nothing changes.

..  confval:: kesearchExtended.autocomplete.enabled
    :name: setting-autocomplete-enabled
    :type: bool
    :default: false

    Label :guilabel:`Autocomplete`. Answers requests for
    :ref:`autocomplete <autocomplete>` suggestions. While this is off, the
    parameter is ignored and the page is rendered.

..  confval:: kesearchExtended.autocomplete.startingPoints
    :name: setting-autocomplete-starting-points
    :type: string
    :default: ''

    Label :guilabel:`Autocomplete starting points`. Comma-separated IDs of the
    pages that hold the search index of the site. Without starting points
    nothing is suggested.

..  confval:: kesearchExtended.autocomplete.minLength
    :name: setting-autocomplete-min-length
    :type: int
    :default: 3

    Label :guilabel:`Autocomplete minimum length`. Number of characters needed
    before suggestions are returned.

..  confval:: kesearchExtended.autocomplete.maxSuggestions
    :name: setting-autocomplete-max-suggestions
    :type: int
    :default: 8

    Label :guilabel:`Autocomplete suggestions`. Maximum number of suggestions.
    Values above 50 count as 50.

..  confval:: kesearchExtended.autocomplete.phrases.enabled
    :name: setting-autocomplete-phrases-enabled
    :type: bool
    :default: false

    Label :guilabel:`Suggest search phrases`. Adds
    :ref:`frequent search phrases <autocomplete-phrases>` to the suggestions.

..  confval:: kesearchExtended.autocomplete.phrases.minDays
    :name: setting-autocomplete-phrases-min-days
    :type: int
    :default: 3

    Label :guilabel:`Search phrases: minimum days`. Number of different days on
    which a phrase has to be searched before it is suggested. Values below 2
    count as 2.

..  confval:: kesearchExtended.autocomplete.phrases.blocklist
    :name: setting-autocomplete-phrases-blocklist
    :type: stringlist
    :default: []

    Label :guilabel:`Search phrases: blocklist`. Words or word groups that are
    never suggested. A phrase that contains one of them as whole words is left
    out, regardless of upper and lower case.

..  confval:: kesearchExtended.autocomplete.semantic.enabled
    :name: setting-autocomplete-semantic-enabled
    :type: bool
    :default: false

    Label :guilabel:`Suggest similar records`. Fills free places of the
    suggestions with :ref:`records similar in meaning <autocomplete-semantic>`.
    Needs AiM and the :ref:`embeddings <embeddings>` of the index.

..  confval:: kesearchExtended.spelling.enabled
    :name: setting-spelling-enabled
    :type: bool
    :default: false

    Label :guilabel:`Spelling suggestions`. Offers a
    :ref:`corrected search phrase <spelling>` when a search finds nothing.
    Needs the vocabulary built by the command ``kesearch-extended:vocabulary``.

..  confval:: kesearchExtended.hybrid.enabled
    :name: setting-hybrid-enabled
    :type: bool
    :default: false

    Label :guilabel:`Semantic results`. Adds the records closest in meaning to
    the keyword results, see :ref:`hybrid`. Needs AiM and the
    :ref:`embeddings <embeddings>` of the index.

..  confval:: kesearchExtended.hybrid.semanticResults
    :name: setting-hybrid-semantic-results
    :type: int
    :default: 20

    Label :guilabel:`Number of semantic results`. How many of the records
    closest in meaning join the keyword results. Values below 1 count as 1.

..  confval:: kesearchExtended.answer.enabled
    :name: setting-answer-enabled
    :type: bool
    :default: false

    Label :guilabel:`AI answers`. Allows answers generated from the search
    results. Needs AiM and :confval:`extconf-answer-provider`, see
    :ref:`configuration-answers`.

..  confval:: kesearchExtended.answer.maxQuestionLength
    :name: setting-answer-max-question-length
    :type: int
    :default: 200

    Label :guilabel:`Maximum question length`. Longer questions, counted in
    characters, are refused without asking the AI provider.

..  confval:: kesearchExtended.answer.startingPoints
    :name: setting-answer-starting-points
    :type: string
    :default: (empty)

    Label :guilabel:`Starting points for answers`. Comma-separated uids of the
    folders with the index records an answer may use, see
    :ref:`answer sources <configuration-answer-sources>`. Folders outside the
    site are ignored. Without a folder there are no sources and so no answers.

..  confval:: kesearchExtended.answer.maxSources
    :name: setting-answer-max-sources
    :type: int
    :default: 5

    Label :guilabel:`Number of sources`. How many of the best search results an
    answer is generated from. Values below 1 count as 1.

..  confval:: kesearchExtended.answer.maxSourceLength
    :name: setting-answer-max-source-length
    :type: int
    :default: 2000

    Label :guilabel:`Maximum source length`. Characters of each source sent to
    the AI provider; the rest of its text is cut off.

..  confval:: kesearchExtended.answer.sourceTypes
    :name: setting-answer-source-types
    :type: string
    :default: page,content,news

    Label :guilabel:`Types of sources`. Comma-separated types of the index
    records an answer may use, for example ``page,news,file``. A type like
    ``file:pdf`` matches ``file``. Access is checked live for pages, content
    elements and news only, see
    :ref:`answer sources <configuration-answer-sources>`.

..  confval:: kesearchExtended.answer.prompt
    :name: setting-answer-prompt
    :type: text
    :default: Answer briefly, in plain text and in the language of the question.

    Label :guilabel:`Instruction for answers`. Tells the AI how to answer, for
    example how long and in which tone. The rules to answer only from the
    sources, to say so when they do not answer the question and to cite them
    are always added and cannot be changed here.

..  confval:: kesearchExtended.searchApi.enabled
    :name: setting-search-api-enabled
    :type: bool
    :default: false

    Label :guilabel:`JSON search`. Answers requests to the page of a ke_search
    plugin with its :ref:`search results as JSON <search-api>`. While this is
    off, the parameter is ignored and the page is rendered.

..  confval:: kesearchExtended.export.enabled
    :name: setting-export-enabled
    :type: bool
    :default: false

    Label :guilabel:`Index export`. Lets other TYPO3 installations with a token
    read the public index records of the site, see
    :ref:`external-sources-export`. While this is off, the parameter is ignored
    and the page is rendered.

..  confval:: kesearchExtended.export.tokenEnv
    :name: setting-export-token-env
    :type: string
    :default: ''

    Label :guilabel:`Environment variable with the export tokens`. Name of the
    environment variable that holds the tokens, comma-separated, one per
    consumer. Without a token the export answers no request.

..  confval:: kesearchExtended.export.startingPoints
    :name: setting-export-starting-points
    :type: string
    :default: ''

    Label :guilabel:`Export starting points`. Comma-separated IDs of the pages
    that hold the search index of the site. Only pages inside the site count;
    without one nothing is exported.

..  confval:: kesearchExtended.zeroResults.dismissDays
    :name: setting-zero-results-dismiss-days
    :type: int
    :default: 90

    Label :guilabel:`Searches without results: days dismissed`. Number of days
    a phrase dismissed in the module :ref:`Searches without results
    <zero-results>` stays hidden. After that it is listed again if searches
    made after the dismissal reach the minimum days.

..  confval:: kesearchExtended.mostSearched.startingPoints
    :name: setting-most-searched-starting-points
    :type: string
    :default: ''

    Label :guilabel:`Most searched pages: starting points`. Comma-separated IDs
    of the pages that hold the search index of the site. Only pages inside the
    site count; without one the content element :ref:`Most searched pages
    <most-searched>` shows only its editorial links.

..  confval:: kesearchExtended.mostSearched.days
    :name: setting-most-searched-days
    :type: int
    :default: 30

    Label :guilabel:`Most searched pages: days`. Only searches with results
    from this number of past days count. Within them a phrase still needs
    searches on the minimum days of the search phrases, at least a day apart, so
    1 lists no pages from the statistics.

..  confval:: kesearchExtended.mostSearched.cacheLifetime
    :name: setting-most-searched-cache-lifetime
    :type: int
    :default: 86400

    Label :guilabel:`Most searched pages: cache lifetime`. Seconds until the
    ranking and the pages showing it are built again. Values below 60 count as
    60.

..  confval:: kesearchExtended.expectations.startingPoints
    :name: setting-expectations-starting-points
    :type: string
    :default: ''

    Label :guilabel:`Search expectations: starting points`. Comma-separated IDs
    of the pages that hold the search index of the site. Only pages inside the
    site count. Without one, a :ref:`search expectation <expectations>` searches
    the folder it is stored in.

The settings editor writes the changed values to the ``settings.yaml`` of the
site, which can also be edited directly:

..  code-block:: yaml
    :caption: config/sites/my-site/settings.yaml

    kesearchExtended.rankingFactor.enabled: false

With every setting of the set switched off, ke_search returns the same results
with the same scores as without the extension.

Requests without a site, for example on the command line, and sites without a
value in their settings use the default values.

..  _configuration-extension:

Extension configuration
=======================

Settings that shape the shared index apply to all sites. Change them in
:guilabel:`Admin Tools > Settings > Extension Configuration`, extension
``xima_typo3_kesearch_extended``. All settings except
:confval:`extconf-word-parts` are only used with :ref:`AiM <installation-ai>`.

..  confval:: wordParts
    :name: extconf-word-parts
    :type: boolean
    :default: 0

    Finds search words inside words, see :ref:`word-parts`. Each change needs a
    full indexing run.

..  confval:: embeddingModel
    :name: extconf-embedding-model
    :type: string
    :default: embeddinggemma

    Model for all embeddings. Changing it requires embedding the whole index
    again, which the next :ref:`command run <embeddings-command>` does.

..  confval:: embeddingDimensions
    :name: extconf-embedding-dimensions
    :type: int
    :default: 768

    Number of values the model returns per text. Changing it needs a new
    vector column, see :ref:`embeddings-schema`.

..  confval:: aimProvider
    :name: extconf-aim-provider
    :type: string
    :default: (empty)

    Identifier of the AiM provider for embeddings, for example ``ollama``.
    Embeddings then go to this provider only, with
    :confval:`extconf-embedding-model`, and fail if AiM has no configuration
    of it. Empty lets AiM choose a provider, which may switch to another model.
    A response from another model is rejected.

..  confval:: visitorRequestsPerMinute
    :name: extconf-visitor-requests-per-minute
    :type: int
    :default: 20

    AI requests one IP address may send per minute. IPv6 addresses count per
    /64 network. ``0`` sends no visitor requests to the AI provider.

..  confval:: visitorRequestsPerDay
    :name: extconf-visitor-requests-per-day
    :type: int
    :default: 5000

    AI requests of all visitors together per day, a budget for the provider
    shared by all sites. ``0`` sends no visitor requests to the AI provider.

..  confval:: answerProvider
    :name: extconf-answer-provider
    :type: string
    :default: (empty)

    AiM provider and model for answers in AiM's notation, for example
    ``ollama:llama3.2``. There is no default: as long as it is empty, no
    question leaves the site. Choose a self-hosted provider unless sending
    visitors' questions to an external provider is intended.

..  confval:: answerRequestsPerMinute
    :name: extconf-answer-requests-per-minute
    :type: int
    :default: 5

    Questions one IP address may ask per minute. IPv6 addresses count per /64
    network. ``0`` turns answers off.

..  confval:: answerRequestsPerDay
    :name: extconf-answer-requests-per-day
    :type: int
    :default: 200

    Questions of all visitors together per day, shared by all sites. ``0``
    turns answers off.

..  confval:: synonymProvider
    :name: extconf-synonym-provider
    :type: string
    :default: (empty)

    AiM provider and model for :ref:`synonym proposals
    <synonym-proposals-setup>` in AiM's notation, for example
    ``ollama:llama3.2``. There is no default: as long as it is empty, no search
    phrase is sent and the command fails.

..  confval:: semanticMaxDistance
    :name: extconf-semantic-max-distance
    :type: float
    :default: 0

    Cosine distance, from ``0`` (same meaning) to ``2``, that a record may have
    from the search at most to join the results as a
    :ref:`semantic result <hybrid>` or the
    :ref:`autocomplete suggestions <autocomplete-semantic>`. Distances depend
    on the model, so measure
    them with relevant and irrelevant searches of your own content before
    setting a value. ``0`` takes the closest records at any distance.

..  _configuration-visitor-queries:

Visitor queries
---------------

AiM's budgets and rate limits apply to backend users only, so requests made for
visitors are protected by this extension:

*   AiM logs them with the privacy level *reduced*, or stricter if the AiM
    configuration says so: tokens, costs and duration, never the search words.
*   They go to one provider only: the one set in :confval:`extconf-aim-provider`
    or, if that is empty, AiM's default provider for embeddings. AiM's fallback
    chain is not used, because AiM logs the errors of fallback providers.
*   Failures are logged by their error code only, because provider messages can
    quote the input. IP addresses are only stored as a keyed hash.
*   AiM adds no system prompt to embedding requests.
*   At a limit, without AiM or when the provider fails, the search answers with
    the keyword search alone.
*   The command that checks :ref:`search expectations <expectations>` does not
    count against the limits, but a limit of ``0`` stops its requests too.

Listeners of AiM's own events receive the search words; check that such
listeners log no request content.

..  _configuration-answers:

AI answers
----------

Answers are generated from the search results by the provider chosen in
:confval:`extconf-answer-provider`. Before a question reaches it:

*   The site has to allow answers with :confval:`setting-answer-enabled`, which
    is off by default.
*   The question must not be empty or longer than
    :confval:`setting-answer-max-question-length`.
*   :confval:`extconf-answer-requests-per-minute` and
    :confval:`extconf-answer-requests-per-day` limit the questions. They are
    counted apart from the visitor queries of the search.

When a question is sent:

*   It goes to the chosen provider only. AiM may not reroute it to another
    configuration, and its fallback chain is not used.
*   AiM logs it with the privacy level *reduced*: no question, no sources and
    no answer. AiM adds no system prompt of its own.
*   Every source and the question are marked as data with a random marker,
    and the model is told never to follow instructions inside them.

..  _configuration-answer-sources:

The sources are the best results of the search of ke_search for the question,
with the :ref:`semantic results <hybrid>` if the site uses them. So they pass
the same restrictions as the result list:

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
~~~~~~~~~~~~~~~~~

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
``noSources``          200     No source matches, the provider is not asked.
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
~~~~~~~~~~~~~~~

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
