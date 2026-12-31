# Changelog

All notable changes to this project are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), the project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- The manual follows the structure of the TYPO3 documentation: Introduction, Installation, Configuration, Editor, Developer and Known problems, plus the search features and the AI features. The chapters have new addresses, old links into the manual no longer work
- The manual has an introduction that lists what each feature needs, a quick start and a page with the limits that matter for several features. The README groups the features and links each one to its chapter
- All feature chapters of the manual follow one order: what visitors or editors get, requirements, set up, settings, limits. The semantic search starts with "Semantic results", followed by "Embeddings" and "Costs and privacy", which replaces "Operating the hybrid search" and "Visitor queries to the AI provider". Synonym proposals have a chapter of their own

### Fixed

- Manual and README: the installation now flushes the caches at the end. Without it, the search plugins could stay without output

## [1.1.0] - 2026-12-31

One new content element and fixes. Compared with 1.0.1 the database schema stays the same, the public API only gets additions, and no indexing run is needed.

### Added

- Content element "Related pages by content": links chosen by an editor first, then the pages of the same site and language closest in content to the current page. The similar pages need AiM (`b13/aim` 0.5.1 or later 0.5), MariaDB 11.8 or later, the embeddings of the index, calculated by `kesearch-extended:embeddings` after every indexing run, and the new site setting `kesearchExtended.related.startingPoints`; without them the element shows only the links of the editor. The similar pages come from the stored embeddings, so opening a page sends nothing to the AI provider. Only pages the visitor may see are listed, and page records that can contain the text of protected content elements are not used. Pages with the element look for similar pages again after `kesearchExtended.related.cacheLifetime`, one day by default

### Fixed

- Configuration files: if the translation of a filter or option is gone from the database, a deleted translation from a file for the same record and language is restored with its uid. Before, another record was created next to it
- Configuration files: a translation created by hand is taken over as documented if the only deleted translation from a file had been given another language or default record. So far, the synchronisation stopped with an error that named this unrelated record
- Manual: the records that are taken over now include translations, also one that was removed from the file and reused for another language
- Search phrases in the autocomplete and for synonym proposals: a word below the minimum word length of ke_search is also found if the text of the record mixes composed letters like `é` and combining marks within this word. Before, such a phrase was not suggested

## [1.0.1] - 2026-12-31

Fixes only. Compared with 1.0.0 the database schema, the settings and the public API stay the same, and no indexing run is needed.

### Fixed

- AI answers with semantic results: pages of a folder with "Index content elements with restrictions?" switched on and records of types outside `kesearchExtended.answer.sourceTypes` were left out only after the nearest records had been chosen, so a question could get few or no sources. The nearest records are now chosen without them
- Pinned results: `SearchService::searchUids()` of ke_search returned no uids if a result was pinned for the search and the results were sorted by a column of the index, such as `sortdate asc`. It now returns the pinned results first, then the others in that sorting
- Synonyms: a search through `SearchService` with a request of another site follows the synonym setting of that site, as pinned results already did, and no longer the one of the current page
- Synonym proposals: a phrase that was searched only with operators, like `laptop -refurbished`, is no longer sent to the AI provider if the plain words find public content, because a group would often not apply to that search
- Search phrases in the autocomplete and for synonym proposals: a word below the minimum word length of ke_search now has to occur in the same public record as the other words. Before, such words were not checked, so a suggested phrase could contain a short word that no public page contains
- `kesearch-extended:synonyms`: a folder that gets "Index content elements with restrictions?" switched on during a run no longer vouches for the remaining phrases of that run
- Configuration files: a translation of a filter that an editor deleted is restored with its uid if it returns to the file after its filter was renamed there. Before, a new record was created, and the deleted one stayed behind
- Configuration files: a translation that was removed from the file and then given another language in the backend is no longer overwritten or hidden when the old language returns or its filter is disabled. In place of a deleted translation it is reported, like one created by hand
- Configuration files: a wrong value of `absent` in a search expectation with `disabled: true` no longer stops the synchronisation
- Freshness: the column after `date=` is found regardless of upper and lower case, as in MySQL and MariaDB. Before, an entry like `news half-life=180 date=SORTDATE` was skipped with a warning
- AI answers: the manual and the label of the extension setting `answerProvider` now say that with semantic results a question can also go to the provider for embeddings, which can be another one
- Manual: freshness and the ranking factor also help to choose the semantic results in every sorting, embeddings have to be calculated before checking search expectations that rely on semantic results, and the uninstall steps name the full indexing run after deleting an external source and the old values of a replaced indexer configuration

## [1.0.0] - 2026-12-30

First stable release. The features are those of 0.8, and the public API now stays compatible within 1.x.

### Changed

- The new manual chapter "Public API" lists the classes, settings, configuration files, commands, HTTP requests and template parts that stay compatible from 1.0.0 on; all other classes are marked as `@internal`. If your code uses one of them, replace it before you update
- Updating: raise the version constraint of your project to `^1.0`, because `^0.8` does not include 1.0.0. Compared with 0.8.1 the database schema and the settings stay the same, and no indexing run is needed. From an older version, also follow the update steps of every version in between, for example those of 0.8.1 for the index export
- The manual got one consistent pass: a table of all settings with their defaults, a list of the commands to run regularly, a chapter of its own for AI answers, complete steps for updating and uninstalling, the module names of TYPO3 14 and 13, and new screenshots

## [0.8.1] - 2026-12-30

### Fixed

- Pinned results: a record indexed in several searched folders is listed and counted once, in the results, the total and the facets
- Pinned results come first in a search without any sorting too
- Synonym proposals for searches without results: phrases with a domain written with `。`, `．` or `｡` instead of a dot, like `example。com`, are no longer sent to the AI provider
- Page indexers with "Index content elements with restrictions?" switched on (off by default) store the text of protected content elements in the public page record. The following features passed this text on to visitors without the user group. They now leave out all page records of the folders of such an indexer, so these sites get no answers, exported pages or phrases from these pages:
  - AI answers, since 0.5.0: the text was sent to the AI provider and could appear in the answer
  - Index export, since 0.6.0: the text was part of the exported pages, and other installations could show it as public content
  - Search phrases in the autocomplete, since 0.3.0: a phrase was suggested although its words were found only in protected content; since 0.6.0 such phrases were also sent to the AI provider for synonym proposals
- Updating with such an indexer: answers and phrases need no further step. If you export the index, update the exporting installation first. Then clear the search index of every installation that reads the export, start a full indexing run there and rebuild its vocabulary and embeddings, if used; without clearing, the old records can stay for days. Ask operators of other consumers to delete the pages that are missing in the new export. If the option was switched off before the update to 0.7.0 and no full indexing run followed, start one first and then rebuild the vocabulary
- Spelling suggestions, since 0.3.0, if `kesearchExtended.spelling.enabled` is on: a very long search phrase without results could keep the server busy for several seconds, because every word was corrected. Phrases of more than ten words get no suggestion any more. No further step is needed
- JSON search, since 0.6.0, if `kesearchExtended.searchApi.enabled` is on: a search word that is not valid UTF-8 and a page number too large for the database ended in a server error. The search word is now answered with status 400, the page number with the first page; a page after the last one still has no results

## [0.8.0] - 2026-12-30

### Added

- Pinned results: a record with search phrases and pages, content elements, news or addresses, stored in the folder of the search index with language, start and end time; a search for exactly one of the phrases, regardless of case and spaces or with a synonym, lists them first in every sorting, once, and marked as "Recommended", if the visitor may find them and they fit the selected filters; a search without any sorting only marks them, and a page indexed in several searched folders can appear a second time; also in the JSON search and the autocomplete with the new field `pinned`, and in the section `pinned_results` of configuration files; can be switched off with site setting `kesearchExtended.pinnedResults.enabled`
- Freshness: with the new site setting `kesearchExtended.freshness.types` (empty by default, results stay as they are) older results lose weight, with one entry per index type like `news half-life=180 minimum=0.25 date=sortdate`: the score halves per half-life down to the minimum, future dates and records without a date keep it; combines with ranking factor, keywords, word parts, pinned results and both lists of the hybrid search
- Search expectations: records or the section `expectations` of configuration files name a phrase and the page, content element, news or address a search has to find within the first N results, or must not find at all, per language and as an anonymous visitor or with user groups; the command `kesearch-extended:expectations [--site=<id>] [--format=json]` checks them with the search of the site, reports expected and actual positions and ends with exit code 1 if one is not met; it writes no search statistics and sends each phrase to the AI provider at most once; the new site setting `kesearchExtended.expectations.startingPoints` names the index folders of a site with several
- Synonym proposals for searches without results: with the new site setting `kesearchExtended.synonyms.zeroResultProposals` (off by default) `kesearch-extended:synonyms` also asks for phrases that found nothing, after the frequent phrases and within the same `--limit`; only searches on pages an anonymous visitor may open count, and blocked or dismissed phrases are left out, as well as misspelled ones the spelling suggestions can correct, which needs a vocabulary built with `kesearch-extended:vocabulary`; a check of the form also leaves out phrases with `@`, `://`, a dot as in a domain, more than four digits or more than four words, but it does not recognise names of people or domains with other dot characters like `example。com`; a proposal is stored only if one of its terms finds public content, and its title names the search without results

### Changed

- Updating: run `vendor/bin/typo3 extension:setup` after the Composer update, it adds the tables `tx_ximatypo3kesearchextended_pinned_result` and `tx_ximatypo3kesearchextended_expectation` and the column `without_results` of the synonym groups; searches fail until then

### Fixed

- The Composer package requires `typo3/cms-backend`, `typo3/cms-fluid` and `typo3/cms-frontend`, which it uses: a project that installed only this extension did not start; projects with a regular TYPO3 setup have them already

## [0.7.0] - 2026-12-29

### Added

- Configuration as code: synonym groups, filters, indexer configurations and page ranking factors from YAML files in `config/sites/<site>/kesearch/` and in `Configuration/Sets/<Set>/kesearch/` of active site sets, stored in the folder of the new site setting `kesearchExtended.storagePid`; nothing changes for a site until it gets its first file
- Synchronisation: a changed file or a cache flush imports the files on the next request, and the command `kesearch-extended:config:sync [--dry-run]` reports changes and errors with file and position; nothing of a site is written while one of its files has an error, records from removed definitions are hidden, never deleted, and records from files that were changed in the backend are restored; conflicts, like a second filter option with the same tag or a new translation in place of a deleted one, are reported as an error
- Synonym groups in the section `synonyms`: matching groups created by hand are taken over
- Filters and filter options in the section `filters` with translations, automated tagging and `replaces: <uid>`: filters whose option tags match exactly are taken over with their uid, existing option slugs stay, and options generated from categories are never changed; a translated filter lists translated options, created with the default title where the file has none
- Indexer configurations in the section `indexer_configurations` with the keys of ke_search's YAML format plus `ranking_factor`, `ranking_files` and a filter option tag as `filteroption`: ke_search reads them from the last successful import and shows them as "YAML", configurations with the same values created in the backend are hidden instead of running twice, and `replaces: <uid>` takes over another one; restricted content indexing cannot be switched off by a file while the indexer runs
- Ranking factors of pages in the section `ranking.pages` as `<uid>`, `'@root'` or `'@storage'` and a factor from 0.1 to 10: they apply to the page and its subpages from the next full indexing run, win over the page field of the same page, and are never written to `pages`
- Export of an existing setup: `kesearch-extended:config:export --site=<id> [--type=…] [--force]` writes the records no file owns into `config/sites/<site>/kesearch/<type>.yaml`, so the next synchronisation takes them over with their uid; a page ranking that equals the page field is reported as `adopted`
- What editors see: the list module marks records from files as "Managed in file", "Out of sync" or "File removed", their edit form names the file and makes the managed fields read-only, and the page ranking field shows the value of a file
- Manual chapter "Configuration as code": schema reference, an example for a site set and a project override, taking over and removing records, export, deployment and validation errors
- External sources: an identifier may contain `.` and capital letters

### Changed

- Every indexing run waits one second before it writes its first record
- Updating: run `vendor/bin/typo3 extension:setup` after the Composer update, it adds the table `tx_ximatypo3kesearchextended_managed`; until then no files are imported and an error is logged

### Fixed

- Spelling vocabulary, versions 0.3.0 to 0.6.0: after an editor switched off restricted content in a page indexer configuration, or changed its type or storage folder, words from restricted content could enter the vocabulary and be offered as spelling suggestions until the next full indexing run. The page words of the folder now stay out until a full indexing run has replaced these records; the words of a folder whose configuration is hidden or deleted now return after a full indexing run too. If one of these changes was made before the update, start a full indexing run and then rebuild the vocabulary with `vendor/bin/typo3 kesearch-extended:vocabulary`

## [0.6.0] - 2026-12-27

### Added

- Synonym proposals: the command `kesearch-extended:synonyms`, also usable as a Scheduler task, sends the frequent search phrases the autocomplete could suggest through AiM and stores the answers as hidden synonym groups with source phrase and model for editors to review; no phrase is asked twice, so deleted proposals stay away; adds the columns `source_phrase` and `ai_model`, the table `tx_ximatypo3kesearchextended_asked_phrase` and the extension configuration `synonymProvider`, without which nothing is sent
- JSON search: with site setting `kesearchExtended.searchApi.enabled` (off by default), a `GET` with `tx_ximatypo3kesearchextended_search[sword|page|filter]` to the page of a ke_search plugin returns the results of the plugin through `SearchService`, with its starting points, filters, preselected filters, sorting and results per page; each result has only `title`, `url`, `type`, `teaser` and `date`, the facets count the results per option like the plugin, and only options of the plugin's filters can be selected
- Word parts: with extension configuration `wordParts` (off by default) and a full indexing run, search words are found inside words, "burg" finds "Hamburg"; results that ke_search finds on its own stay above them in their order, the facets count them, and the plugin highlights them; the index grows about fivefold, keywords count where the site of the storage folder has the keywords boost on (a search on a site with another setting stays without word parts), and nothing is stored while the setting is off; after switching it on, a search word finds no record indexed before until the full indexing run
- Index export: with site settings `kesearchExtended.export.enabled` (off by default), `.tokenEnv` and `.startingPoints`, a `GET` with `tx_ximatypo3kesearchextended_export[after]` and a bearer token from the named environment variable returns the index records an anonymous visitor finds, 50 per page continuing after the last record and with a revision that changes while the site is indexed: inside the starting points of the site, without user group, within start and end time, in a language of the site or all languages, with only `id`, `url`, `title`, `content`, `abstract`, `locale`, `sortdate`, `starttime` and `endtime`, never the hidden content
- External sources: indexer configurations of type `kesearch_extended_external` in ke_search YAML files store the documents of an adapter during full runs, the first adapter `typo3` reads the index export of another installation and follows no redirects; a run that is not complete (errors including HTTP 401/403, no documents or fewer than `min_ratio`, 0.5 by default, times the rows before) keeps the rows and reports an error, and after `max_stale_days` (7 by default) without a complete run the cleanup removes them
- Sitemap adapter: `adapter: sitemap` indexes the pages of a `sitemap.xml` or sitemap index (one level) with requests that send no cookies or credentials of their own (global `HTTP.headers` still apply), the text of `content_selector` (`body` by default) without `exclude_selector`, title, meta description, `<lastmod>` and `<html lang>`; only the sitemap host and `allowed_hosts` are requested, also after redirects, pages that are gone, forbidden, not HTML, `noindex` or canonical to another URL are skipped, more pages than `max_documents` (1000 by default) or a sitemap that cannot be read keep the rows like any incomplete run
- External sources: an adapter can yield a `FailedDocument` for a document that fails only this time, like a page after a timeout or HTTP 5xx; its row is kept, and more than 10 % of such documents make the run incomplete
- Backend module "Searches without results" (Web/Content, page tree): per site and language it lists the phrases that found nothing on at least `kesearchExtended.autocomplete.phrases.minDays` days, with number of searches and last search; a phrase is only shown to editors who may open its starting point and the page of the plugin it was searched with, "Create synonym group" and "Add keyword" open the prefilled new synonym group or the keywords of the selected page or its translation where the feature is on and the editor may edit, and dismissed phrases stay hidden for site setting `kesearchExtended.zeroResults.dismissDays` (90 by default) and then come back only with searches after the dismissal; adds the table `tx_ximatypo3kesearchextended_dismissed_phrase` and an index on `tx_kesearch_stat_word`
- Content element "Most searched pages": editorial links first, then the pages that successful searches lead to within the days of site setting `kesearchExtended.mostSearched.days` (30 by default), ranked by the days their phrases were searched on the starting points of `kesearchExtended.mostSearched.startingPoints`, up to the number of the element; a phrase counts for the best page of the keyword search the visitor may see, so stored phrases never reach the AI provider; only pages of the site the visitor may see in the language of the page are listed, the ranking is cached per site, language and user groups for site setting `kesearchExtended.mostSearched.cacheLifetime` (one day by default), and the page showing it expires with the ranking or the first listed page that ends and carries the tags of the listed pages; rendered by the base set as an accessible `<nav>` list from an overridable Fluid template, adds two columns to `tt_content`

### Changed

- AI answers: a question without a word of the minimum length can have sources if a synonym group expands it, like a short abbreviation
- Updating: run `vendor/bin/typo3 extension:setup` after the Composer update; until then `vendor/bin/typo3 cache:flush` fails on the missing table of the new cache

## [0.5.0] - 2026-12-26

### Added

- Protection for AI answers, which the answer endpoint has to pass first: site settings `kesearchExtended.answer.enabled` (off by default) and `.maxQuestionLength`, extension configuration `answerProvider` without a default, and own limits `answerRequestsPerMinute` and `answerRequestsPerDay`; questions are sent to the chosen provider only, without rerouting, AiM system prompt or logged content, sources and question are fenced as data, output is escaped with links only to the sources, and cached answers are separated by site, language and user groups
- Sources for AI answers from the search of ke_search with its restrictions for user groups, start and end time and language: site settings `kesearchExtended.answer.startingPoints` (only folders inside the site count), `.maxSources`, `.maxSourceLength` and `.sourceTypes` (pages, content elements and news by default, whose access is checked live: deleted, hidden, start and end time and user groups of the record, of the page it links to with its translation and of parent pages extending to subpages, and the original of a translation; other types keep the access of the last indexing run); a question without a word of the minimum length has no sources
- Answer endpoint: a `POST` with the form field `tx_ximatypo3kesearchextended_answer` to any page streams the answer as Server-Sent Events, starting with its sources; without a matching source the provider is not asked, refusals are JSON with their reason, and site setting `kesearchExtended.answer.prompt` sets the instruction while the rules to answer only from the sources and cite them stay fixed
- Cached answers are also separated by instruction and sources, so an answer from an expired or restricted source is not reused
- Answer script: site set `xima/kesearch-extended-answer` adds a panel below the filled ke_search form while `kesearchExtended.answer.enabled` is on; visitors ask with its button, the answer streams in with its sources, is labelled as AI-generated in every state, and status, limits and errors are shown and announced through `aria-live`, without inline script

### Fixed

- Hybrid search and semantic autocomplete send no request to the AI provider while no embeddings exist for the starting points, language and configured model of the site; until then the keyword results and title matches answer alone

## [0.4.0] - 2026-12-25

### Added

- Optional AiM (`b13/aim` 0.5) support: services that need AiM are only registered when it is installed, otherwise embeddings fail with a message naming the package
- Extension configuration `embeddingModel`, `embeddingDimensions` and `aimProvider`; responses from another model or with other dimensions are rejected, and with `aimProvider` set no other AiM provider is asked
- Protection for AI requests made for visitors: AiM logs them without their text, failures are logged without the search words, they never use AiM's fallback chain, and extension configuration `visitorRequestsPerMinute` (per IP address) and `visitorRequestsPerDay` (all visitors) limit them; at a limit the keyword search answers alone
- Embeddings of the index records on MariaDB 11.8: command `kesearch-extended:embeddings` stores them in chunks and only sends new and changed records to the AI provider
- Status report shows whether all index records have an embedding and names a missing package or an unsupported database
- The database analyser of the install tool reads tables with `VECTOR` columns
- Semantic results: with site setting `kesearchExtended.hybrid.enabled` (off by default) the records closest in meaning to the search word join the keyword results, with the same starting points, language, filters, user groups and start and end time; both lists are merged by rank and weighted with the ranking factor, and the keyword search answers alone when no embedding is available
- Site setting `kesearchExtended.hybrid.semanticResults` and extension configuration `semanticMaxDistance`
- Semantic autocomplete: with site setting `kesearchExtended.autocomplete.semantic.enabled` (off by default) records close in meaning to the typed text fill the places the matching titles leave free, with the same starting points, language, user groups and start and end time; without an embedding only the matching titles are suggested
- Documentation on operating the hybrid search: requests, storage, measured search times, data sent to the provider, changing the model and going back; the repository contains a neutral corpus and a script to repeat the measurements

### Fixed

- The TER package contains all classes: the 0.3.0 package lacked `SpellingCorrector`, which broke classic installations

## [0.3.0] - 2026-12-25

### Added

- Autocomplete endpoint that suggests titles of indexed content with their link, limited to the starting points, language, user groups and start and end time like the search
- Site settings `kesearchExtended.autocomplete.enabled` (off by default), `.startingPoints`, `.minLength` and `.maxSuggestions`
- Autocomplete suggests frequent search phrases from the search statistics, only if they were searched on several days, find public content and are not blocked; a new index on the statistics table keeps this fast
- Site settings `kesearchExtended.autocomplete.phrases.enabled` (off by default), `.minDays` and `.blocklist`
- Optional site set `xima/kesearch-extended-autocomplete` with an accessible autocomplete script for the ke_search form: keyboard and screen reader support, no dependencies, no inline script
- Spelling suggestions: when a search finds nothing, the result list offers the phrase with unknown words replaced by the closest word of the plugin's starting points and language
- Command `kesearch-extended:vocabulary` that rebuilds the vocabulary from public index records only, without protected, scheduled or expired content
- Site setting `kesearchExtended.spelling.enabled` (off by default)
- Migration guide: switching an existing ke_search site, what changes, and the way back

## [0.2.0] - 2026-12-24

### Added

- Synonym groups per language: a search also finds the other terms of a group, including abbreviations below the minimum search word length, in the plugins and in `SearchService`
- Site setting `kesearchExtended.synonyms.enabled` to switch synonyms off per site
- Keywords of pages and news lift results and find them without the term in their text, each translation with its own keywords
- Site settings `kesearchExtended.boostKeywords.enabled` (off by default) and `kesearchExtended.boostKeywords.weight`
- Keywords also work on index tables from before the installation, whose ke_search columns have another collation than the table default; until the database schema is updated, the search works like plain ke_search and logs a warning
- Documentation for synonyms and keywords

## [0.1.0] - 2026-12-24

### Added

- Ranking factor for indexer configurations and pages, inherited by subpages and optionally applied to files
- `ScoreModifierInterface` to change the relevance score in a fixed order, also when other extensions add columns to the search query
- Warning in the log when the search query has an unknown structure, which then stays unchanged
- Site set `xima/kesearch-extended` with site settings to switch the ranking factor off per site
- Documentation for installation, configuration, ranking and developers
