# Phase 0 deployment guide

## Hosting details

- Website: `https://w26049443.nuwebspace.co.uk/ink/`
- API: `https://w26049443.nuwebspace.co.uk/ink/api/`
- Cyberduck uses SFTP through the user's SSH tunnel: `ssh -L 2222:localhost:22 nuwebspace`.
- Remote project directory: `/home/w26049443/public_html/ink/`.
- Database host: `nuwebspace_db`, port `3306`, username `w26049443`. Database name: `w26049443`, confirmed via SHOW DATABASES. The credentials page supplied `nuwebspace_db`; phpMyAdmin displays `numyspace_db`. Verify the application hostname when testing PDO from the web host. Phase 0 does not use the database.

Do not modify or delete files outside the `ink` directory. The existing `public_html` directory contains other projects.

## Build locally

From the project directory:

```sh
cd frontend
npm ci
npm run lint
npm run format:check
npm run build
```

The build writes static files to `frontend/dist/` with the `/ink/` base path. Node is needed only on the development computer. `npm ci` uses the versions in the lockfile.

## Upload with Cyberduck

1. Start the SSH tunnel in a terminal and connect with the existing Cyberduck SFTP connection on `localhost:2222`.
2. Open `/home/w26049443/public_html/ink/`. Show hidden files in Cyberduck so `.htaccess` is visible.
3. Upload the **contents** of `frontend/dist/` into `ink/`: `index.html`, `assets/` and `.htaccess`. Cyberduck may upload the `dist` folder itself if the folder is selected; if so, move its contents into `ink/` without touching files outside `ink/`.
4. Upload `backend/api/` as the `api/` directory inside `ink/`, including its `.htaccess` and `index.php`. Verify both hidden configuration files were uploaded.
5. Do not upload `node_modules`, development documents or real database credentials.

## Verify

- Open the website and confirm the welcome page renders.
- Open `/ink/api/health` and expect `{"status":"ok"}`.
- Open `/ink/api/missing` and expect HTTP 404 with `{"error":"Not found"}`.
- Open and refresh `/ink/phase0-check`; the React Router test route should render the welcome page.
- Verify direct access to private API directories is denied before storing configuration or source files in them.
- Record results and unresolved issues in `docs/PROGRESS.md`.

## Current Part 2 release

The existing production schema supports the community features. For an update, run `sh tools/deploy-auth.sh` on the Mac. It packages the compiled frontend and PHP source, retains the existing private configuration, checks authentication and guest restrictions, then publishes the entry page and worker and compares public assets with the build. An available SSH control session at `~/.ssh/ink-part2-%C` is reused. The success line is `Verified Ink PWA release.`.
