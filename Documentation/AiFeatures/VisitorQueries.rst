..  _configuration-visitor-queries:

==================================
Visitor queries to the AI provider
==================================

This page covers the requests for embeddings that searches and the autocomplete
send for visitors. :ref:`AI answers <configuration-answer-data>` have a provider and
limits of their own. With semantic results on, a question can go to both providers.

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
