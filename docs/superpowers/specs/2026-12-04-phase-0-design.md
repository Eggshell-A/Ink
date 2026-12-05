# Ink Phase 0 Design

## Purpose and scope

Establish a small, readable foundation for the coursework and verify that the university hosting can serve both the React frontend and a PHP API over HTTPS. The assessment brief takes priority if another document conflicts with it.

Phase 0 includes a themed hello page, a JSON health endpoint, deployment configuration and instructions. Accounts, the database, posts, matching and the installable PWA belong to later phases.

## Constraints

- Use JavaScript, React, Vite, CSS and Emotion for the frontend, and plain PHP for the backend.
- Keep the code simple, consistently formatted and explained in English.
- Host the built frontend and PHP backend on nuwebspace; no server-side Node process is required.
- Do not include real credentials in source files or submission archives.

## Deployment approach

Two locations were considered: the website root and an `/ink/` subdirectory. The root is the chosen working assumption because it keeps the frontend and API paths simple. Confirm the remote destination and existing files before uploading, so existing content is not overwritten inadvertently.

The frontend is intended for `https://w26049443.nuwebspace.co.uk/` and the API for `/api/`. Vite builds static files locally. Cyberduck can upload the build and PHP files. Apache rewrite rules should provide frontend deep-link fallback and route API requests to the PHP front controller, subject to verification on nuwebspace.

## Components and checks

- A React hello page uses the agreed Ink colours and Emotion theme.
- `GET /api/health` returns a small JSON status response; unknown API routes return a JSON 404.
- A root `.htaccess` supports frontend routes without intercepting API requests; the API `.htaccess` routes API requests and blocks access to private implementation and configuration files.
- ESLint and Prettier provide consistent frontend style. Deployment, API behaviour and progress are documented.
- Check the frontend build and lint locally, PHP syntax and endpoint responses locally, and then the HTTPS homepage, health endpoint and a deep link on nuwebspace.

## Open hosting details

The remote upload directory, transfer protocol and credentials, server PHP version, database name and rewrite behaviour still require confirmation. The database host `nuwebspace_db`, port `3306` and username `w26049443` have been supplied; the database is not needed in Phase 0. Never record the password in project documentation.
