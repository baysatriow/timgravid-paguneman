# TIMGRAVID AI Assistant Setup

The active assistant uses the OpenAI API model `gpt-6-luna` for both public and staff chat. Laravel remains the only browser-facing API and handles authentication, authorization, redaction, source approval, deterministic operational lookups, and conversation storage. Chat history is kept in the TIMGRAVID database; requests use the OpenAI Responses API with `store=false`.

Knowledge retrieval uses MySQL FULLTEXT over published historical articles and a bounded lookup over burial records explicitly approved for public use. Retrieval runs inside Laravel and MySQL, with no separate model or vector-search service to deploy. SQLite and other non-MySQL test databases use a `LIKE` fallback.

## Configure the OpenAI API

Set these values in the server-side `.env` or secret manager. Never put the API key in browser code, `VITE_*` variables, or Git:

```dotenv
ASSISTANT_ENABLED=true
OPENAI_API_KEY=your-server-side-api-key
ASSISTANT_OPENAI_MODEL=gpt-6-luna
ASSISTANT_OPENAI_TIMEOUT=60
ASSISTANT_OPENAI_MAX_OUTPUT_TOKENS=500
ASSISTANT_SEARCH_RESULT_LIMIT=5
```

The assistant is disabled by default. Configure the key before enabling it. If Laravel config is cached, refresh it with `php artisan config:clear` or rebuild the deployment config cache. OpenAI API charges are separate from a ChatGPT subscription.

Apply the assistant and article-search migrations:

```sh
php artisan migrate --force
```

MySQL receives a FULLTEXT index for `historical_articles`. Search matches published articles lexically and searches grave records only by names on records approved for public use. The assistant validates that each source is still published or approved and current before using it. This keyword retrieval is lighter to operate than vector search, though it may find fewer paraphrased matches.

## Data sent to OpenAI

- The model receives the redacted question, a short validated conversation history, and excerpts from published articles or grave records with explicit public approval.
- Staff-only burial records, NIK, contact details, addresses, emergency contacts, invoices, and payment data are not added as model context.
- Family-link checks and availability suggestions remain deterministic, read-only Laravel queries. Their results are returned by Laravel without calling OpenAI.
- The API key is sent only from Laravel to `api.openai.com`. A missing or invalid key, rate limit, timeout, or upstream failure returns a safe unavailable response; the app does not switch providers automatically.

Do not approve a burial record for public AI search until the organization has approved its publication. Public assistant responses cannot inspect availability, family relationships, or private transactions.

## Active provider and retrieval

This branch uses the OpenAI API for model responses. Source retrieval remains inside Laravel and MySQL; it uses MySQL FULLTEXT for published articles and a bounded lookup for explicitly approved public burial records. It does not use a local model or a vector database. Operational checks remain deterministic, read-only Laravel queries.

The Laravel chat API contract remains documented in [`docs/api/ai-assistant.openapi.yaml`](api/ai-assistant.openapi.yaml). Public chat is rate-limited to 6 requests/minute; staff chat is rate-limited to 20 requests/minute. Keep any production usage limits in the OpenAI project billing settings as well.
