# Deploy SiteMint with MySQL

This deployment uses a server with Docker Compose, a domain name, MySQL, a Laravel app container, a queue worker, and Caddy for HTTPS. The public website URL is `https://YOUR_DOMAIN/site/SLUG` after the owner publishes a site.

1. Point the domain's DNS A or AAAA record at the server. Allow inbound ports 80 and 443.
2. Clone the repository onto the server and create `.env` from `.env.example`. Keep `.env` out of Git. Set `SITE_DOMAIN`, `APP_KEY`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, and `GEMINI_API_KEY`. Use `DB_CONNECTION=mysql`, `QUEUE_CONNECTION=database`, `APP_ENV=production`, and `APP_DEBUG=false`. Set `SEARCH_PROVIDER=brave` and `SEARCH_API_KEY` for Brave Search, or use `SEARCH_PROVIDER=gemini` when Gemini grounding is available. The container configuration sets `DB_HOST=db`, `DB_PORT=3306`, and `APP_URL=https://SITE_DOMAIN`. MySQL generates a random root password internally; the app uses only `DB_USERNAME` and `DB_PASSWORD`.
3. Start MySQL and run migrations:

   ```bash
   docker compose -f compose.prod.yml up -d db
   docker compose -f compose.prod.yml run --rm app php artisan migrate --force
   ```

4. Start the web app and persistent queue worker:

   ```bash
   docker compose -f compose.prod.yml up -d --build app worker web
   docker compose -f compose.prod.yml ps
   ```

5. Open `https://YOUR_DOMAIN`, create a draft, publish it, and open the returned `/site/SLUG` link in a private browser window. Check `docker compose -f compose.prod.yml logs --tail=100 worker` if generation stays queued.

The `mysql_data` and `app_storage` Docker volumes hold the database and uploads across rebuilds. Back up both volumes. To update the app, pull the new code, run migrations, then rebuild `app`, `worker`, and `web` with the command above.
