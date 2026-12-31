# TIMGRAVID AI Assistant Setup

The assistant supports Gemini, the OpenAI Responses API, and OpenAI-compatible chat-completions endpoints such as a local Ollama or llama-server instance. Laravel remains the only browser-facing API and handles authentication, authorization, redaction, source approval, deterministic operational lookups, and conversation storage. Chat history is kept in the TIMGRAVID database.

Knowledge retrieval uses `LIKE` keyword matching over published historical articles and burial records explicitly approved for public use. Results are ranked by how many question words they match, and each article excerpt is taken from the part that best matches the question. Follow-up questions such as "Siapa arsiteknya?" also search with the previous question and its cited source titles. Retrieval runs inside Laravel and the database before any model is called, so it works the same for the primary provider and the Groq fallback.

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

### Optional Groq fallback

`ASSISTANT_PROVIDER` stays the primary provider. If it fails, for example because of a timeout, rate limit, invalid key, or empty answer, Laravel tries the Groq models below in order. Leave `GROQ_API_KEY` empty to disable the fallback.

```dotenv
GROQ_API_KEY=your-server-side-api-key
ASSISTANT_GROQ_MODELS=openai/gpt-oss-120b,qwen/qwen3.8-27b
ASSISTANT_GROQ_TIMEOUT=20
ASSISTANT_GROQ_MAX_OUTPUT_TOKENS=2000
```

The timeout applies to each model, after the primary provider's own timeout. With the defaults, a request can take up to 100 seconds (60 + 20 + 20) before it fails, so keep PHP-FPM and web server timeouts above that or lower these values. Groq's free plan has low daily request limits, so treat it as a backup rather than a primary provider. `qwen/qwen3.8-27b` is a Groq preview model and may be withdrawn. Fallback use is written to the Laravel log as a warning, without message content.

The assistant is disabled by default. Configure the selected provider before enabling it. If Laravel config is cached, refresh it with `php artisan config:clear` or rebuild the deployment config cache. OpenAI and Gemini API charges are separate from ChatGPT or Gemini subscriptions.

For production, verify on the server that `APP_ENV=production` and `APP_DEBUG=false` in the effective environment, then rebuild the configuration cache with `php artisan config:cache`. Debug mode can expose stack traces and file paths on routes outside the chat endpoints. Verify these values in the deployed environment without exposing secrets.

Apply the assistant and article-search migrations:

```sh
php artisan migrate --force
```

MySQL receives a FULLTEXT index for `historical_articles`, but the current search does not use it. Search matches published articles lexically and searches grave records only by names on records approved for public use. The assistant validates that each source is still published or approved and current before using it. This keyword retrieval is lighter to operate than vector search, though it may find fewer paraphrased matches.

## Data sent to the model provider

- The model receives the redacted question, a short validated conversation history, and excerpts from published articles or grave records with explicit public approval.
- Staff-only burial records, NIK, contact details, addresses, emergency contacts, invoices, and payment data are not added as model context.
- Family-link checks and availability suggestions remain deterministic, read-only Laravel queries. Their results are returned by Laravel without calling the model provider.
- Provider credentials are sent only from Laravel to the configured provider endpoint. A missing or invalid key, rate limit, timeout, or upstream failure returns a safe unavailable response. If `GROQ_API_KEY` is set, the same redacted context is first sent to Groq as a fallback; otherwise the app does not switch providers.

Do not approve a burial record for public AI search until the organization has approved its publication. Public assistant responses cannot inspect availability, family relationships, or private transactions.

## Provider routing and retrieval

The `ASSISTANT_PROVIDER` value selects the primary model adapter: `gemini`, `openai`, or `openai_compatible`. Groq is used only as the optional fallback described above. Source retrieval remains inside Laravel and MySQL; it uses keyword matching for published articles and explicitly approved public burial records. Operational checks remain deterministic, read-only Laravel queries. The same grounding and redaction rules apply to every adapter.

The Laravel chat API contract remains documented in [`docs/api/ai-assistant.openapi.yaml`](api/ai-assistant.openapi.yaml). Public chat is rate-limited to 6 requests/minute; staff chat is rate-limited to 20 requests/minute. Keep any provider-side production usage limits in the corresponding billing or service settings as well.

## Kontak yayasan untuk asisten

Setelah yayasan menyetujui kontak untuk publikasi, isi `ASSISTANT_FOUNDATION_ADDRESS`,
`ASSISTANT_FOUNDATION_PHONE`, dan `ASSISTANT_FOUNDATION_EMAIL` di lingkungan aplikasi.
Nilai tersebut dipublikasikan persis seperti yang dikonfigurasi untuk pertanyaan kontak
yayasan atau kantor; jangan masukkan kontak pribadi. Nilai kosong menghasilkan jawaban
bahwa informasi belum tersedia. Muat ulang konfigurasi cache Laravel setelah mengubahnya.
