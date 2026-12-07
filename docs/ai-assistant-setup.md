# TIMGRAVID AI Assistant Setup

The assistant supports Gemini, the OpenAI Responses API, and OpenAI-compatible chat-completions endpoints such as a local Ollama or llama-server instance. Laravel remains the only browser-facing API and handles authentication, authorization, redaction, source approval, deterministic operational lookups, and conversation storage. Chat history is kept in the TIMGRAVID database.

Knowledge retrieval uses MySQL FULLTEXT over published historical articles and a bounded lookup over burial records explicitly approved for public use. Retrieval runs inside Laravel and MySQL, with no separate model or vector-search service to deploy. SQLite and other non-MySQL test databases use a `LIKE` fallback.

For sourced knowledge answers, the model is instructed to answer English questions in English and Indonesian questions in Indonesian. Questions in other languages, including Sundanese, receive answers in Indonesian. Deterministic responses and retrieval limitations remain separate from this model language policy.

## Configure a provider

Set these values in the server-side `.env` or secret manager. Never put an API key in browser code, `VITE_*` variables, or Git.

For OpenAI:

```dotenv
ASSISTANT_ENABLED=true
ASSISTANT_PROVIDER=openai
OPENAI_API_KEY=your-server-side-api-key
ASSISTANT_OPENAI_MODEL=gpt-6-luna
ASSISTANT_OPENAI_TIMEOUT=60
ASSISTANT_OPENAI_MAX_OUTPUT_TOKENS=500
ASSISTANT_SEARCH_RESULT_LIMIT=5
```

For Gemini:

```dotenv
ASSISTANT_ENABLED=true
ASSISTANT_PROVIDER=gemini
GEMINI_API_KEY=your-server-side-api-key
ASSISTANT_GEMINI_MODEL=gemini-flash-lite-latest
```

For a local or third-party OpenAI-compatible endpoint:

```dotenv
ASSISTANT_ENABLED=true
ASSISTANT_PROVIDER=openai_compatible
ASSISTANT_COMPATIBLE_URL=http://127.0.0.1:11434/v1
ASSISTANT_COMPATIBLE_KEY=
ASSISTANT_COMPATIBLE_MODEL=qwen2.5:3b
ASSISTANT_COMPATIBLE_TIMEOUT=60
ASSISTANT_COMPATIBLE_MAX_OUTPUT_TOKENS=500
ASSISTANT_COMPATIBLE_TEMPERATURE=0.3
```

The compatible adapter posts to `/chat/completions`. The base URL and model vary by provider. The API key is optional for local servers but should be configured when the compatible endpoint requires authentication. Ollama must be reachable from the Laravel host; `127.0.0.1` means the same machine or container as Laravel.

The assistant is disabled by default. Configure the selected provider before enabling it. If Laravel config is cached, refresh it with `php artisan config:clear` or rebuild the deployment config cache. OpenAI and Gemini API charges are separate from ChatGPT or Gemini subscriptions.

For production, verify on the server that `APP_ENV=production` and `APP_DEBUG=false` in the effective environment, then rebuild the configuration cache with `php artisan config:cache`. Debug mode can expose stack traces and file paths on routes outside the chat endpoints. Verify these values in the deployed environment without exposing secrets.

Apply the assistant and article-search migrations:

```sh
php artisan migrate --force
```

MySQL receives a FULLTEXT index for `historical_articles`. Search matches published articles lexically and searches grave records only by names on records approved for public use. The assistant validates that each source is still published or approved and current before using it. This keyword retrieval is lighter to operate than vector search, though it may find fewer paraphrased matches.

## Data sent to the model provider

- The model receives the redacted question, a short validated conversation history, and excerpts from published articles or grave records with explicit public approval.
- Staff-only burial records, NIK, contact details, addresses, emergency contacts, invoices, and payment data are not added as model context.
- Family-link checks and availability suggestions remain deterministic, read-only Laravel queries. Their results are returned by Laravel without calling the model provider.
- Provider credentials are sent only from Laravel to the configured provider endpoint. A missing or invalid key, rate limit, timeout, or upstream failure returns a safe unavailable response; the app does not switch providers automatically.

Do not approve a burial record for public AI search until the organization has approved its publication. Public assistant responses cannot inspect availability, family relationships, or private transactions.

## Provider routing and retrieval

The `ASSISTANT_PROVIDER` value selects one model adapter: `gemini`, `openai`, or `openai_compatible`. Source retrieval remains inside Laravel and MySQL; it uses MySQL FULLTEXT for published articles and a bounded lookup for explicitly approved public burial records. Operational checks remain deterministic, read-only Laravel queries. The same grounding and redaction rules apply to every adapter.

The Laravel chat API contract remains documented in [`docs/api/ai-assistant.openapi.yaml`](api/ai-assistant.openapi.yaml). Public chat is rate-limited to 6 requests/minute; staff chat is rate-limited to 20 requests/minute. Keep any provider-side production usage limits in the corresponding billing or service settings as well.

## Kontak yayasan untuk asisten

Setelah yayasan menyetujui kontak untuk publikasi, isi `ASSISTANT_FOUNDATION_ADDRESS`,
`ASSISTANT_FOUNDATION_PHONE`, dan `ASSISTANT_FOUNDATION_EMAIL` di lingkungan aplikasi.
Nilai tersebut dipublikasikan persis seperti yang dikonfigurasi untuk pertanyaan kontak
yayasan atau kantor; jangan masukkan kontak pribadi. Nilai kosong menghasilkan jawaban
bahwa informasi belum tersedia. Muat ulang konfigurasi cache Laravel setelah mengubahnya.
