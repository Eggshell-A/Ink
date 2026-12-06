# API

## GET /ink/api/health

Checks that the PHP API can respond. No authentication or request body is needed.

- `200 OK`: `{"status":"ok"}`
- `405 Method Not Allowed`: `{"error":"Method not allowed"}` for other methods on this path; the response includes `Allow: GET`.
- `404 Not Found`: `{"error":"Not found"}` for unknown API paths.

Responses are JSON encoded as UTF-8 and include `X-Content-Type-Options: nosniff`.

## GET /ink/api/auth/me

Starts or resumes a session and returns its CSRF token. Before login the response is `200 OK` with `{"user":null,"csrf_token":"<token>"}`. Authentication responses use `Cache-Control: no-store`. After login, user contains the account id and username.

## POST /ink/api/auth/register

Requires a session cookie and the token returned by `/auth/me` in the `X-CSRF-Token` header. JSON body: `{"username":"example","password":"example password","birth_year":1990,"adult_confirmed":true}`. Passwords must contain at least eight characters and no more than 72 UTF-8 bytes.

- `201 Created`: `{"user":{"id":1,"username":"example"}}`. Registration does not sign the user in.
- `403 Forbidden`: `{"error":"Invalid CSRF token"}`.
- `409 Conflict`: `{"error":"Username is already in use."}`.
- `422 Unprocessable Entity`: `{"error":"Invalid registration details."}`.
- `500 Internal Server Error`: `{"error":"An unexpected error occurred."}`; internal details are not returned.

Other methods return `405 Method Not Allowed` with an `Allow` header. These endpoints are implemented and tested locally but have not yet been deployed.

## POST /ink/api/auth/login

Send JSON with username and password and the current session CSRF header.
Success returns 200 with the same user and csrf_token fields as /auth/me. Use
the replacement session cookie and token for subsequent requests. Incorrect
credentials return 401 with {"error":"Invalid credentials."}. Five failures for
a username within 15 minutes cause subsequent attempts to return 429 with
{"error":"Too many login attempts."}. Invalid CSRF returns 403 as for register.

## POST /ink/api/auth/logout

Send the current CSRF header. No request body is required. Success destroys the
session, expires its cookie and returns 200 with {"user":null}. Invalid CSRF
returns 403. Fetch /auth/me to start a new anonymous session.

## POST /ink/api/posts

Send a session cookie, the current X-CSRF-Token and JSON with a body string.
The server trims surrounding whitespace and accepts 1–280 Unicode code points.
It records the signed-in account as author.

- 201 returns `{"post":{"id":1,"body":"Hello"}}`.
- 401 returns `{"error":"Sign in to publish a post."}`.
- 403 returns `{"error":"Invalid CSRF token"}`.
- 422 returns `{"error":"Write a post of 1 to 280 characters."}`.

## GET /ink/api/posts

Requires a signed-in session. Results use descending post IDs. The optional before_id excludes that ID and all newer posts. The optional limit accepts 1–20 and defaults to 20. Both directions of blocking are respected before pagination.

- 200 returns `{"posts":[{"id":12,"username":"example","body":"Hello","created_at":"2026-12-05 12:30:00","updated_at":null}],"next_before_id":null}`. Dates use Hong Kong time. Pass a non-null next_before_id as before_id for the next request.
- 401 returns `{"error":"Sign in to view the timeline."}`.
- 422 returns `{"error":"Invalid timeline pagination."}`.

## PUT and DELETE /ink/api/posts/{id}

Both operations require the author's session and CSRF token. PUT accepts the same body as POST and returns 200 with the updated post id and body. DELETE returns 200 with `{"deleted":12}`. Both return 404 with `{"error":"Post not found."}` for a missing post or different owner. The collection's 401, 403 and input-validation responses also apply.

## GET /ink/api/profile and PUT /ink/api/profile/lines

Both routes require a signed-in account. GET returns `{"lines":[]}` for a new account or the saved strings in position order. PUT requires the session CSRF token and accepts `{"lines":["One","Two","Three","Four","Five"]}`. It trims each string and requires 1–120 Unicode code points per line. Success returns the five saved strings in the same shape. The owner comes from the session. Guest access returns 401, invalid CSRF returns 403, and invalid line input returns 422. A failed save preserves the prior five lines.

GET /ink/api/profile and successful profile updates return the owner's lines, contact string and boolean complete flag. PUT /ink/api/profile accepts a contact string of at most 100 Unicode code points. An empty string clears it. Completion requires five saved lines and nonempty contact. Both update endpoints require CSRF. The timeline response contains no contact field.

## Discover, Inbox and Matches

All community endpoints require a signed-in session. Writes require its CSRF header. Invalid inputs return 422, an unavailable object returns 404, and an unavailable or stale action returns 409. GET responses and private contact data use no-store.

| Request | Result |
| --- | --- |
| GET /ink/api/discover/next | card or null, and threshold. A card includes id, username and five lines with id and body. |
| POST /ink/api/discover/respond | Send target_id and picked_line_ids. Returns outcome skipped, interest or match. Also handles Inbox responses. |
| GET /ink/api/inbox | cards, own_lines and threshold. Incoming cards include picked_lines from the viewer's own profile. |
| GET /ink/api/matches | matches containing id, user_id, username, lines and contact (nullable). |
| DELETE /ink/api/matches/{id} | removed is true. |

## Daily Ink

GET /ink/api/daily returns enabled, complete, the Hong Kong date and status. A pending draw also includes one anonymous line. PUT /ink/api/daily/settings accepts a boolean enabled. POST /ink/api/daily/draw, /match and /pass under the daily prefix return the updated state. The UI supplies the date when acting on a draw. Status may be ready, pending, passed, matched, unavailable, empty, disabled or incomplete.

## Activity and safety

| Request | Result |
| --- | --- |
| POST or DELETE /ink/api/posts/{id}/resonate | Returns resonated and resonance_count. These fields and user_id are also available in timeline rows. |
| GET /ink/api/notifications | notifications (id, type, actor_id, username, ref_id, is_read and created_at) and unread_count. |
| POST /ink/api/notifications/read | Optional through_id marks notifications up to that ID read. Returns ok. |
| GET /ink/api/blocks | blocks with user_id and username. |
| POST /ink/api/blocks | target_user_id blocks the account and removes shared relationships. Returns ok. |
| DELETE /ink/api/blocks/{user_id} | Unblocks the account. Returns ok. |
| POST /ink/api/reports | target_user_id, reason (1–255 characters) and optional post_id. Returns ok. |
