# TIMGRAVID AI Assistant Setup

The assistant runs through Laravel and uses a locally hosted Ollama model plus Qdrant. The browser only calls Laravel routes. Keep both AI services on a private interface or Docker network; do not expose their ports publicly.

For a separate VPS deployment folder with pinned service images, required Qdrant authentication, persistent volumes, and conservative CPU defaults, use [`deploy/ai-assistant-vps`](../deploy/ai-assistant-vps/README.md). The manual commands below are a minimal single-host setup; apply the same private-network, API-key, and backup requirements before production use.

## Service layout

For a single Linux host, bind Qdrant to loopback and persist its storage:

```sh
docker volume create timgravid-qdrant
docker run -d --name timgravid-qdrant --restart unless-stopped \
  -p 127.0.0.1:6333:6333 \
  -v timgravid-qdrant:/qdrant/storage \
  qdrant/qdrant
```

Install Ollama on the host and keep its listener private (for example, `OLLAMA_HOST=127.0.0.1:11434`). Pull the configured models:

```sh
ollama pull qwen3:4b-instruct-2507-q4_K_M
ollama pull qwen3-embedding:0.6b
```

If Laravel runs in another container or host, use a private network and configure the service URLs to addresses reachable only from Laravel. Do not publish Ollama or Qdrant ports to the public internet. Configure a Qdrant API key when the deployment topology requires it.

## Laravel configuration

Copy the assistant settings from `.env.example` into the deployment environment. Keep `ASSISTANT_ENABLED=false` until both services are reachable, the knowledge sync completes, and privacy approvals have been reviewed. Values below are the defaults:

| Setting | Default | Purpose |
| --- | --- | --- |
| `ASSISTANT_ENABLED` | `false` | Enables assistant chat and scheduled indexing |
| `ASSISTANT_OLLAMA_URL` | `http://127.0.0.1:11434` | Private Ollama API base URL |
| `ASSISTANT_CHAT_MODEL` | `qwen3:4b-instruct-2507-q4_K_M` | Non-thinking Q4_K_M chat model |
| `ASSISTANT_EMBEDDING_MODEL` | `qwen3-embedding:0.6b` | Local embedding model |
| `ASSISTANT_CONTEXT_SIZE` | `4096` | Ollama context window |
| `ASSISTANT_MAX_OUTPUT_TOKENS` | `500` | Maximum generated answer length |
| `ASSISTANT_TIMEOUT` | `90` | HTTP timeout in seconds |
| `ASSISTANT_KEEP_ALIVE` | `30s` | Ollama model keep-alive period |
| `ASSISTANT_QDRANT_URL` | `http://127.0.0.1:6333` | Private Qdrant API base URL |
| `ASSISTANT_QDRANT_API_KEY` | empty | Optional Qdrant API key |
| `ASSISTANT_QDRANT_PUBLIC_COLLECTION` | `timgravid_public` | Collection for public answers |
| `ASSISTANT_QDRANT_INTERNAL_COLLECTION` | `timgravid_internal` | Collection for staff answers |
| `ASSISTANT_VECTOR_SIZE` | `1024` | Embedding dimension; must match the selected embedding model |
| `ASSISTANT_SCORE_THRESHOLD` | `0.5` | Minimum Qdrant similarity score |
| `ASSISTANT_RESULT_LIMIT` | `5` | Maximum retrieved passages |
| `ASSISTANT_CHUNK_SIZE` | `1600` | Approximate characters per indexed passage |
| `ASSISTANT_CHUNK_OVERLAP` | `200` | Passage overlap in characters |
| `ASSISTANT_PUBLIC_RATE_LIMIT` | `6` | Public requests per minute |
| `ASSISTANT_INTERNAL_RATE_LIMIT` | `20` | Staff requests per minute |

Broad requests to summarize or list historical articles use only currently published articles from the application database. Specific knowledge questions continue to use Qdrant retrieval; both paths validate that cited articles are still published and current before sending them to the model.

After deploying the migrations, create the two Qdrant collections and index current sources:

```sh
php artisan migrate --force
php artisan assistant:sync-knowledge
```

The first sync creates collections using the configured vector size. If the embedding model changes dimension, change `ASSISTANT_VECTOR_SIZE` and recreate the affected collection only after backing up or intentionally rebuilding its contents. Existing collection dimensions are checked and mismatches fail closed.

The Laravel scheduler runs `assistant:sync-knowledge` daily at 02:00 while the assistant is enabled. Configure the host's Laravel scheduler entry (`php artisan schedule:run` once per minute) and monitor its application logs. `withoutOverlapping()` prevents concurrent scheduled syncs.

The sync fingerprints each source and embedding configuration, so unchanged records are not embedded again. Changed, unpublished, deleted, cancelled, or no-longer-approved sources are refreshed or removed. Chat retrieval also checks source publication, approval, and last-update time against MySQL; until a changed source has been reindexed, the assistant abstains instead of using an older passage.

## Data and privacy controls

- Public indexing includes published historical articles and only burial records with `assistant_public_approved=true`, a burial date, and a non-cancelled order status.
- Internal indexing includes published historical articles and non-cancelled burial records with a burial date. It does not index customer records, NIK, phone numbers, email, addresses, emergency contacts, invoices, or payment data.
- Article text and selected record text are redacted for common NIK, email, and phone patterns before embedding. User and model messages are also redacted before persistence by the chat service.
- Do not mark a burial record public until the organization has explicitly approved publication. The approval fields default to false and must be managed by authorized staff.
- Family links are not inferred from the legacy free-text `orders.relationship` field. Only verified links entered by authorized staff may support genealogy or recommendations.
- Chat is read-only. Public chat never queries availability. Staff recommendations query live database state and can return only `available` blocks in a verified family member's location.
- Users can clear their own conversation history. No retention period is assumed; define one with the organization before adding automatic deletion.

## Operations and sizing

The proposal's 4 vCPU / 8 GB VPS is not validated for production inference. Model artifact download size is not the same as runtime memory use. Benchmark the selected models, context, Qdrant corpus, sync duration, and expected concurrency on the actual host before promising response latency. Leave memory for Laravel, MySQL, the operating system, and Qdrant indexing.

Persist and back up Qdrant storage alongside the application's database backups. Test restore procedures, monitor disk/RAM/CPU and sync failures, and keep Ollama/Qdrant private behind the host firewall. Never put service credentials or private service URLs in `VITE_*` variables or browser code.
