# Engineering decisions

This file records the implementation choices for the SiteMint AI assessment, the scope left out, and the next work. It describes the repository as submitted, including known gaps from the original brief.

## Key choices

| Choice | Reason | Tradeoff |
| --- | --- | --- |
| Laravel 12, MySQL, and database-backed queues in one repository | Keeps authentication, persistence, uploads, background processing, and public routes together. | The queue worker must run continuously for research and AI generation. |
| React, TypeScript, Vite, and Laravel JSON endpoints | Allowed rapid delivery of a responsive editor and live preview using the existing project structure. | Inertia.js and shadcn/ui from the detailed assessment prompt were not adopted. |
| Fact statuses and owner confirmation | Source extraction is evidence, not verification. Conflicts block business-site generation until resolved. | Adds a deliberate review step before a site can be generated. |
| Gemini grounding or Brave Search with source citations | Web research must use actual search results rather than model memory. | Search can be unavailable because of provider quota, access restrictions, or blocked social pages. |
| A private draft plus a separate published JSON snapshot | Owners can edit safely without changing a live site until republishing. | Draft and live content must be handled separately in the editor and media route. |
| Structured React renderer plus an AI-generated code path | Structured sections make fact-based editing practical; the code path supports more varied prompt-only sites. | The generated HTML/CSS/JavaScript path conflicts with the brief's preference to avoid executable AI output. It is isolated in a sandboxed iframe, but this remains a security and editing limitation. |
| Deterministic draft fallback when Gemini is unavailable | An overload or quota error should not leave a user with no editable website. The fallback uses confirmed facts for real businesses. | Fallback design quality and arbitrary-prompt coverage are narrower than a healthy AI path. |
| React/Tailwind grocery storefront template | Implements the Daily Needs Mart-style prompt with responsive categories, search, product cards, a cart, and a demo checkout preview. | Sample catalog data and prices are demonstrations; no commerce backend is present. |
| Private uploads and guarded URL fetching | Limits access to owner files and rejects private network targets and unsafe redirects. | Some public sites and social platforms will still block automated reading. |

## Scope cut for this MVP

- Inertia.js, shadcn/ui, Google Places integration, and a full OAuth/social API ingestion flow.
- Orders, payments, inventory, delivery operations, custom domains, multi-page sites, and analytics.
- A general offline prompt-to-code model. Offline generation uses structured content and a dedicated grocery template; arbitrary prompts still depend on Gemini.
- Robust two-way synchronization between section form edits and AI-generated code files. Code-based sites are edited in Code view or regenerated.
- Production deployment validation on a public domain and a full browser end-to-end suite.

## Next steps, in priority order

1. **Unify generation and editing.** Generate only validated component data, or provide a safe, editable code pipeline with strict isolation and consistent section/code synchronization. This resolves the main gap against the original brief.
2. **Harden factual validation.** Validate claims after manual edits, keep product prices and media tied to evidence, and provide clearer source citations in the editor.
3. **Improve provider resilience.** Add bounded exponential backoff, quota-aware messaging, and an alternate search provider configuration; keep failed jobs recoverable.
4. **Complete source coverage.** Add a configured Google Places flow, clearer handling for inaccessible social pages, and more precise partial-extraction statuses.
5. **Expand testing and deployment proof.** Add browser tests for authentication, upload, generation, editing, cart interactions, and publication; test Docker/MySQL migrations and HTTPS deployment on a real host.
6. **If commerce becomes in scope,** replace demo cart state with authenticated inventory, orders, and payment flows before accepting real purchases.

## Verification at submission

`php artisan test` passed 24 feature tests with 135 assertions, and `npm run build` passed TypeScript and Vite. The tests mock external services and use SQLite. Local MySQL and HTTP routes were checked; a live Gemini JSON request succeeded at one point, while later model overload and Search grounding quota errors were observed. No public production deployment has been claimed.
