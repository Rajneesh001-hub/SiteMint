# SiteMint AI

SiteMint AI is a Laravel and MySQL application that turns a business owner's own information into a single page website. The assessment asks for a business name and city, social and Google Business links, PDF files, price lists and photos; real web research; AI generation; an editor with section regeneration; and public publishing. Its governing rule is to never invent facts.

## What is implemented

- Account registration, login and logout using Laravel sessions; user owned projects and authorization policy.
- Business intake with text, URLs and private PDF, CSV and image uploads.
- Queue based source processing, Gemini multimodal extraction and Gemini Google Search grounding. Research failures remain visible to the owner. A safe URL reader rejects private addresses and validates each redirect.
- Source statuses, citations and evidence; structured facts; normalized conflict detection; business identity selection; owner confirmation and omission.
- JSON website generation with a second factual audit, structured validation, React website rendering, editable sections and themes, and single section AI regeneration.
- Publication at `/site/{slug}` with a separate published snapshot. Draft edits do not alter the live version until publication. Public media access is limited to media referenced by the published snapshot.
- Responsive landing page, dashboard, verification view and editor. Visual inspiration: [10Web AI Website Builder](https://10web.io/ai-website-builder/); SiteMint has original branding and layout.

## Architecture

```mermaid
flowchart LR
  Browser[React UI] --> Laravel[Laravel routes and controllers]
  Laravel --> MySQL[(MySQL)]
  Laravel --> Storage[Private file storage]
  Laravel --> Queue[Database queue]
  Queue --> Gemini[Gemini API and Search grounding]
  Queue --> Web[Validated public URLs]
  Laravel --> Public[Published snapshot at /site/slug]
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
 websites ||--o{ media : uses
```

Business facts store original values, normalized values, evidence and status. A fact is `CONFIRMED` only after owner action. `EXTRACTED` means a source contained it, not that it is verified. Website content is structured JSON; no AI supplied HTML or code is executed.

## Setup

Requires PHP 8.2+, Composer, MySQL 8+, Node 20+, npm, and a Gemini API key. Web research uses Gemini grounding or a configured Brave Search API key. Automated feature tests use an in-memory SQLite database; verify MySQL and Gemini against the configured deployment before recording a live demo.

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
# Edit DB_USERNAME, DB_PASSWORD, GEMINI_API_KEY and APP_URL in .env
# For a passwordless local MySQL root account:
php scripts/setup-mysql.php
php artisan migrate
php scripts/check-gemini.php
npm run build
php scripts/check-app.php
php artisan serve
# In another terminal:
php artisan queue:work database --tries=1 --timeout=540
```

Set `APP_DEBUG=false` in production. Point the web server at `public/`, serve HTTPS, set the production `APP_URL`, run `php artisan migrate --force`, build assets, and keep a queue worker running. Set `SESSION_SECURE_COOKIE=true` under HTTPS. Uploaded files are stored privately in `storage/app/private`.

For a public Docker deployment with MySQL, a worker, and HTTPS, see [docs/deployment.md](docs/deployment.md).

### Environment

`DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`: MySQL connection. `QUEUE_CONNECTION=database`: persistent processing. `GEMINI_API_KEY`: server only credential. `GEMINI_MODEL`: primary model ID. `GEMINI_FALLBACK_MODEL`: text generation fallback used only when the primary model returns a temporary 502/503/504 error; set it to an empty value to disable fallback. `APP_URL`: published link base. `SEARCH_PROVIDER=gemini` uses Gemini Search grounding. With `SEARCH_PROVIDER=brave`, set `SEARCH_API_KEY` to a Brave Search API token; when that key is empty, research attempts Gemini grounding and reports a clear error if its quota is unavailable. `GOOGLE_PLACES_API_KEY` is reserved for a future Places integration. Never commit `.env`.

## Demo walkthrough

1. Register, enter a business name, city and details, then add a link or file.
2. Run the queue worker and watch source status on the project page.
3. Select the correct business when research presents candidates. Review sources and confirm or reject extracted facts. Resolve conflicting values explicitly.
4. Generate a website. Select sections in the editor, change copy, colors and layout, and save.
5. Regenerate one section and apply or discard the proposal. Publish and open `/site/{slug}` in a private window.
6. Edit the draft, save and republish; the public snapshot changes only at publication.

For a conflict demo, use **fictional fixtures entered by you**, such as a PDF listing `+1 555 0101` and a separate input with `+1 555 0102`. These are test inputs, never research results.

## Verification and limitations

`npm run build`, PHP syntax checks, Composer platform checks and a temporary SQLite migration passed. Ten Laravel feature tests passed with 41 assertions, covering landing page rendering with database sessions, registration and ownership, design brief separation and correction of existing projects, conflicting phone resolution, continuing with owner supplied sources, cited Brave Search results, and published snapshot separation. MySQL migration, live Gemini calls, web research and browser testing could not run in the current environment. The installed PHP 8.6 emits one Laravel deprecation notice during PHPUnit. The current frontend uses React with Vite and Laravel JSON routes rather than Inertia; the company's mandatory stack is Laravel/MySQL, and the PDF's more detailed Inertia preference remains unmet. Google Places is not implemented; Gemini grounding and Brave Search are supported. Source removal also removes facts supported only by that source. The editor requires the owner to confirm factual claims they manually add; automated semantic validation of arbitrary free text remains limited to the Gemini generation audit.

## Design briefs and factual content

Choose **Business website** for a fact-grounded business workflow or **Any website** for a prompt-only, responsive single-page site. The general mode supports hero, about, services, products, gallery, hours, contact, calls to action, features, portfolio, FAQ, team, pricing and blog sections with editable cards. It is for informational sites; complex commerce and multi-page applications remain outside this MVP. A prompt such as “create a warm coffee shop website” is saved as design direction, not a business description. Design reference URLs guide visual choices only; their products, prices and contact details are not copied. In an existing project, open **Design brief**, edit the prompt and choose **Regenerate website**. Add confirmed category, menu items, hours, address, contact details and business photos in **Facts** and **Media** before regenerating if those sections are needed.
