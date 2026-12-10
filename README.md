# SiteMint AI

SiteMint AI is a Laravel and MySQL website builder for small businesses. Owners can submit business details, links, PDFs, price lists, and photos; review extracted facts; resolve conflicting information; generate a single-page website; edit it; and publish it at `/site/{slug}`. The guiding rule for real businesses is **do not invent facts**.

The repository also includes an **Any website** mode for prompt-based single-page sites. AI generation uses Gemini when available. If Gemini is unavailable, SiteMint can create an editable structured draft; grocery-store prompts can use the included React and Tailwind storefront template. Its product catalog and checkout are clearly marked as demo content.

## Submission files

- This `README.md`: overview, setup, usage, verification, and limits.
- [`.env.example`](.env.example): safe configuration sample. Copy it to `.env`; never commit the filled file.
- [`DECISIONS.md`](DECISIONS.md): key choices, cuts, tradeoffs, and next steps.

## Implemented workflow

1. **Account and intake:** register or log in, then enter a business name, city, description, URLs, or upload PDF, CSV, TXT, JPG, PNG, or WebP files. Each upload is limited to 10 MB; up to 10 files can be submitted at intake.
2. **Processing and research:** a database queue worker reads accessible public URLs and files, calls Gemini for extraction, and searches through Gemini grounding or Brave Search. Failed or blocked sources remain visible for retry or removal.
3. **Verification:** extracted facts retain evidence and status. The owner confirms or rejects facts, chooses among possible business matches, and resolves conflicting values before business-site generation.
4. **Generation and editing:** Gemini produces a structured draft and audits factual claims. The editor supports copy, cards, section order, colors, media, design briefs, code view, and single-section AI regeneration. When Gemini is unavailable, a structured draft can be built from confirmed information. Grocery-store briefs can produce the included interactive React storefront.
5. **Publishing:** `/site/{slug}` serves a published snapshot. Editing the draft does not change the public version until republishing. Unpublishing removes public access.

Private projects are scoped to their owner with Laravel authorization. Source files are kept in private storage; the public media route only serves images referenced by a published site or requested by the owner. External URL fetching checks addresses and redirects to reduce SSRF risk.

## Stack and architecture

- PHP 8.2+ and Laravel 12; MySQL 8+; Laravel sessions, Storage, and database queues.
- React 19, TypeScript, Vite, Lucide icons. Tailwind CSS is used by the grocery storefront template; the main app also has custom CSS.
- Gemini API for extraction, generation, and factual audits. Gemini Search grounding or optional Brave Search for web research.
- One Laravel repository serves the JSON API, built frontend, private uploads, and public sites.

```mermaid
flowchart LR
  Browser[React editor and public site] --> Laravel[Laravel routes]
  Laravel --> MySQL[(MySQL)]
  Laravel --> Storage[Private files]
  Laravel --> Queue[Database queue]
  Queue --> Gemini[Gemini API]
  Queue --> Research[Validated URLs and web search]
  Laravel --> Snapshot[Published snapshot]
```

```mermaid
erDiagram
  users ||--o{ businesses : owns
  users ||--o{ websites : owns
  businesses ||--o{ sources : has
  businesses ||--o{ business_facts : has
  businesses ||--o{ conflicts : has
  businesses ||--o{ media : has
  businesses ||--o| websites : generates
```

The migration in [`database/migrations`](database/migrations) creates these core tables plus `sessions`, `jobs`, and `failed_jobs`. Website draft and published content are stored separately as JSON. Uploaded binary files live in Laravel Storage, not MySQL.

## Run locally

Use PHP 8.2 or 8.3, Composer, MySQL 8+, Node 20+, and npm. PHP 8.6 currently emits Laravel dependency deprecation notices during commands and tests.

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
```

Set `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, and `GEMINI_API_KEY` in `.env`. Create the MySQL database and user yourself, or run `php scripts/setup-mysql.php` **only if** your local MySQL root account is passwordless through `/tmp/mysql.sock` and you set a nonempty `DB_PASSWORD`.

```bash
php artisan migrate
npm run build
php scripts/check-app.php
bash scripts/start-local.sh
```

Open <http://127.0.0.1:8000>. `start-local.sh` runs the web server and queue worker together; keep its terminal open. It sets PHP upload limits to match the app's 10 MB per-file validation. If you start Laravel another way, configure PHP's `upload_max_filesize` and `post_max_size` accordingly.

`php scripts/check-gemini.php` is an optional live API check. A working API key does not guarantee available Search grounding quota or model capacity. You can run `php artisan queue:work database --tries=1 --timeout=540` separately when not using the local launcher.

### Environment variables

| Variable | Purpose |
| --- | --- |
| `APP_KEY`, `APP_URL` | Laravel encryption key and base for public links. |
| `DB_*` | MySQL host, port, database, and application credentials. |
| `SESSION_DRIVER`, `QUEUE_CONNECTION`, `CACHE_STORE` | Session, queue, and cache backends. Database sessions and queues are the normal setup. |
| `GEMINI_API_KEY`, `GEMINI_MODEL`, `GEMINI_FALLBACK_MODEL` | Server-side Gemini credentials and model IDs. |
| `SEARCH_PROVIDER`, `SEARCH_API_KEY` | `gemini` grounding or `brave` with a Brave key. |
| `SITE_DOMAIN` | Hostname used by Docker/Caddy deployment. |
| `GOOGLE_PLACES_API_KEY` | Reserved for a future Places integration; not currently used. |

Keep API keys only in `.env` or deployment secrets. `.env` is excluded from Git.

## Try the app

**Business website:** register, provide a name and city with a link or file, let the worker process sources, confirm the correct business and facts, resolve conflicts, generate a draft, edit, then publish. In a private window, open the returned `/site/{slug}` link to verify public access.

**Prompt-based website:** choose **Any website** and describe the site. A grocery prompt such as “Create a grocery storefront named Daily Needs Mart with search, categories, product cards, and a cart” produces the included React and Tailwind demo storefront when the fallback path is used. Its sample products and prices are not real business facts. Edit the catalog in the **Storefront** tab. The cart and checkout preview are frontend demonstrations; no order or payment is submitted.

To demonstrate conflict resolution, enter **fictional test data** in separate sources, such as two different `555` phone numbers. Do not present these fixtures as research results.

## Verification

```bash
php artisan test
npm run build
php scripts/check-app.php
```

The current code passes **24 Laravel feature tests with 135 assertions** and the TypeScript/Vite production build. Tests use in-memory SQLite and mocked external services. A local Chrome check covered desktop and 390 px layouts, search, category filtering, cart count and total, and the cart drawer. Local MySQL health and HTTP routes were checked. A live Gemini JSON request succeeded during development, while Google Search grounding returned a 429 quota error and later generation calls encountered model overload; live AI availability is external to this repository. Docker deployment has not been verified on a public host.

## Deployment

See [`docs/deployment.md`](docs/deployment.md) for Docker Compose with MySQL, PHP-FPM, a queue worker, and Caddy HTTPS. Set production `APP_DEBUG=false`, a real HTTPS `APP_URL`, `SESSION_SECURE_COOKIE=true`, and a persistent queue worker. Back up both MySQL and the app storage volume.

## Known limits

- The current UI uses React/Vite with Laravel JSON routes. The assessment brief's Inertia.js and shadcn/ui preferences are not implemented.
- Google Places is not implemented. Social sites that block scraping require user-supplied screenshots or copied details.
- Gemini capacity and Search grounding quota can block AI work. The offline fallback produces an editable draft, but arbitrary prompt-to-site fidelity depends on Gemini; the grocery storefront is a dedicated template.
- Generated-code drafts run HTML/CSS/JavaScript inside a sandboxed iframe. This differs from the assessment brief's structured-component-only security preference. Section form edits do not rewrite those generated files; use Code view or regenerate the site.
- The demo storefront has local cart and checkout preview state, not inventory, orders, payment processing, or delivery integration.
- Manual copy edits require owner confirmation; automated semantic checking of arbitrary edited prose is limited.

See [`DECISIONS.md`](DECISIONS.md) for why these tradeoffs were made and the next work to prioritize.
