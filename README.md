# Ink

Ink is a text-first microblogging PWA built for KV6025. Open [the deployed app](https://w26049443.nuwebspace.co.uk/ink/) in Chrome. Use the trailing slash for the university host.

## Try the app

Register, sign in, and publish a short post. The timeline shows newest posts first. The author can edit or delete a post. Other signed-in readers can Resonate or open its safety options. Load older posts by scrolling or using the paging button.

Under Profile, save five Ink Lines and a contact text to use Discover and Inbox. Picking at least two lines sends an Interest. A reciprocal Interest creates a Match; the Matches page then shows the other account's contact. Unmatching or blocking removes this access. Daily Ink is a separate, voluntary pool. Joining allows an eligible draw recipient to match directly. Reports are stored for later review. Login uses a username without email recovery.

## Build and run

Use Node and npm on the development machine. In `frontend`, run `npm ci`, `npm run lint`, `npm run format:check` and `npm run build`. The deployable site is written to `frontend/dist`. React and Emotion run in the browser. The Vite PWA build generates the service worker with Workbox.

The API requires PHP 8.1 or newer, PDO MySQL and MariaDB. For a new installation, import `backend/database/schema.sql` into an empty database. Copy `backend/api/config/config.example.php` to the private `config.php` alongside it and configure the database connection. Serve the frontend at `/ink/` and the PHP API at `/ink/api/` on the same HTTPS origin with the supplied Apache rewrite rules. The live coursework database already contains the tables.

The authenticated app keeps its session and CSRF token on the server. API responses use `no-store`. The service worker caches public assets and serves an offline page when navigation fails. Reading the timeline requires a connection because its contents depend on the account and block list.

## Verification and delivery

- [API reference](docs/api.md) and [implementation and verification log](docs/PROGRESS.md).
- [Deployment](docs/DEPLOY.md) and [video rehearsal sequence](docs/DEMO.md).
- `tests/` contains the PHP service checks and local HTTP tests. The matching, daily and social checks target dedicated local databases over a socket. Never point them at a production database.
- Run `python3 tools/package-source.py` from the project directory to recreate the two Blackboard source ZIPs in `submission/`. The frontend archive includes the React source, package lock and assets; the backend archive includes the API source and an example configuration. Build output, database passwords, database rows and installed dependencies are excluded.
