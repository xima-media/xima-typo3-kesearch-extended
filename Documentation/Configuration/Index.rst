..  _configuration:

=============
Configuration
=============

Most features are switched on and off per site, with the settings of the site set
:guilabel:`ke_search extended` (``xima/kesearch-extended``). What applies to all
sites is in the :ref:`extension configuration <configuration-extension>`.

..  _configuration-overview:

All settings and their defaults
===============================

Names starting with ``kesearchExtended.`` are
:ref:`site settings <configuration-site-settings>`, the others belong to the
:ref:`extension configuration <configuration-extension>`.

..  confval-menu::
    :name: settings-overview
    :display: table
    :type:
    :default:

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

..  figure:: /Images/SiteSettings.png
    :alt: Site settings editor with the first settings of the category "ke_search extended"

    The settings of the site set in the settings editor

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
    :ref:`configuration as code <configuration-as-code>`. It also tells which site
    the :ref:`search expectations <expectations>` of a folder outside of all sites
    belong to.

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
    :default: 2.0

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
    :default: ''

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

..  confval:: kesearchExtended.related.startingPoints
    :name: setting-related-starting-points
    :type: string
    :default: ''

    Label :guilabel:`Related pages: starting points`. Comma-separated IDs of the
    pages that hold the search index of the site. Only pages inside the site
    count; without one the content element :ref:`Related pages by content
    <related-pages>` shows only its editorial links. Similar pages also need the
    :ref:`embeddings <embeddings>` of the index.

..  confval:: kesearchExtended.related.cacheLifetime
    :name: setting-related-cache-lifetime
    :type: int
    :default: 86400

    Label :guilabel:`Related pages: cache lifetime`. Seconds until pages with the
    element look for similar pages again. Values below 60 count as 60.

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

With every feature of the set and the :ref:`word parts <word-parts>` switched off,
ke_search returns the same results with the same scores as without the extension
from the same index. Records of :ref:`external sources <external-sources>` stay in
it until their indexer configurations are deleted and a full indexing run has
removed them.

Requests without a site, for example on the command line, and sites without a
value in their settings use the default values.

..  _configuration-extension:

Extension configuration
=======================

Settings of the shared index and of the AI providers apply to all sites. Change
them in :guilabel:`System > Settings > Extension Configuration` in TYPO3 14,
:guilabel:`Admin Tools > Settings > Extension Configuration` in TYPO3 13,
extension ``xima_typo3_kesearch_extended``. All settings except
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
    :default: ''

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
    :default: ''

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
    :default: ''

    AiM provider and model for :ref:`synonym proposals
    <synonym-proposals-setup>` in AiM's notation, for example
    ``ollama:llama3.2``. There is no default: as long as it is empty, no search
    phrase is sent and the command fails.

..  confval:: semanticMaxDistance
    :name: extconf-semantic-max-distance
    :type: string
    :default: 0

    A number: the cosine distance, from ``0`` (same meaning) to ``2``, that a record may have
    from the search at most to join the results as a
    :ref:`semantic result <hybrid>` or the
    :ref:`autocomplete suggestions <autocomplete-semantic>`. It also limits how
    far a :ref:`related page <related-pages>` may be from the current page.
    Distances depend on the model, so measure
    them with relevant and irrelevant searches of your own content before
    setting a value. ``0`` takes the closest records at any distance.

..  _configuration-commands:

Commands to run regularly
=========================

..  list-table::
    :header-rows: 1
    :widths: 40 30 30

    *   -   Command
        -   When
        -   Needed for
    *   -   ``kesearch-extended:vocabulary``
        -   After every indexing run
        -   :ref:`Spelling suggestions <spelling-vocabulary>`, and to leave
            misspelled phrases out of the synonym proposals
    *   -   ``kesearch-extended:embeddings``
        -   After every indexing run
        -   :ref:`Semantic results <hybrid>`,
            :ref:`similar records <autocomplete-semantic>` in the autocomplete and
            :ref:`related pages <related-pages>`
    *   -   ``kesearch-extended:synonyms``
        -   For example weekly
        -   :ref:`Synonym proposals <synonym-proposals-setup>`
    *   -   ``kesearch-extended:config:sync``
        -   With every deployment, before the indexer
        -   :ref:`Configuration as code <configuration-as-code-deployment>`
    *   -   ``kesearch-extended:expectations``
        -   In CI and deployments, after the indexer and, if the site uses
            semantic results, after ``kesearch-extended:embeddings``
        -   :ref:`Search expectations <expectations-ci>`

Add those you need as tasks :guilabel:`Execute console commands` in the scheduler
or as cron jobs.

..  _configuration-visitor-queries:

Visitor queries to the AI provider
==================================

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

AI answers
==========

..  Plain HTML anchors, not labels: they keep links to the former sections working.

..  container::
    :name: configuration-answers

    AI answers have a :ref:`chapter of their own <configuration-answers>`.

..  container::
    :name: configuration-answer-sources

    *   :ref:`Sources of an answer <configuration-answer-sources>`

..  container::
    :name: configuration-answer-endpoint

    *   :ref:`Asking a question <configuration-answer-endpoint>`

..  container::
    :name: configuration-answer-script

    *   :ref:`Showing answers <configuration-answer-script>`
