# Ink: project spec for the coding assistant

Ink is a text-first "slow dating" microblogging app. Users post short text entries on a shared timeline, and meet people by reacting to each other's five-sentence profiles instead of photos. This is university coursework (KV6025). **Read sections 1 and 11 before every task.**

---

## 1. Hard rules (breaking any of these can fail the whole assignment)

- Frontend: **JavaScript (not TypeScript)**, React, Vite.
- Styling: **plain CSS and Emotion only** (`@emotion/react`, `@emotion/styled`). No Tailwind, no MUI, no other UI kit.
- Backend: **plain PHP (no framework such as Laravel) with PDO and MariaDB**.
- Both frontend and backend are deployed on the university's **nuwebspace** shared hosting (PHP and static files only, **no Node on the server, no WebSockets**).
- The app must be an **installable PWA** and work on desktop and mobile in **Google Chrome**.
- Secure storage and authentication are required.
- Code must be well organised, commented and consistent.
- The developer must be able to explain every line in a video. **Keep code simple and readable. Do not add clever abstractions, extra libraries or features that were not requested.**
- All UI text, code comments, variable names and documentation are in **English**.

---

## 2. Terminology (use these exact words in UI and code)

| Term | Meaning |
|---|---|
| **Post** | A text entry (max 280 chars) on the timeline |
| **Resonate** | Reaction on a post (like a "like"). Only notifies the author. Does **not** affect matching |
| **Ink Lines** | The 5 sentences on a user's profile |
| **Pick** | In Discover, marking an Ink Line as "this fits me" |
| **Interest** | Created automatically when a user Picks at least `MATCH_THRESHOLD` lines of another user |
| **Match** | Two users have Interest in each other, or a Daily Ink match. Unlocks contact details |
| **Daily Ink** | One random Ink Line drawn per day |

There is **no chat**. A match only reveals the other person's contact text.

## 3. Constants (put in one config file, never hard-code elsewhere)

```
MATCH_THRESHOLD = 2        // Picks needed out of 5
POST_MAX_LENGTH = 280
LINE_MAX_LENGTH = 120
CONTACT_MAX_LENGTH = 100
LINES_PER_PROFILE = 5
MIN_AGE_YEAR_GAP = 19      // currentYear - birthYear must be >= 19 (year-only age check, deliberately conservative)
TIMEZONE = 'Asia/Hong_Kong'
POSTS_PAGE_SIZE = 20
```

---

## 4. Feature rules

### 4.1 Accounts
- Register with **unique username + password** (no email is collected, so there is no password recovery; document this trade-off).
- Username: 3-20 chars, letters, digits, underscore. Password: minimum 8 chars.
- Registration also asks for **birth year** and an "I confirm I am 18 or older" checkbox. Reject if `currentYear - birthYear < MIN_AGE_YEAR_GAP`.
- Login, logout, session check (`/auth/me`).
- All pages except login and register require authentication.

### 4.2 Onboarding / profile completion
After registering, the user must complete the profile before using Discover, Inbox or Daily Ink:
- Exactly 5 Ink Lines (each 1-120 chars).
- A **contact text** (required, max 100 chars, e.g. an Instagram or WhatsApp handle). It is shown **only** to matched users.

A profile is "complete" when it has 5 lines and a non-empty contact. The timeline is usable even before completion.

### 4.3 Timeline and posts
- Timeline shows posts from all users, **newest first**, with **infinite scroll** using cursor pagination (`before_id`, not offset).
- Authenticated users can create, edit and delete **only their own** posts. Ownership is checked on the server.
- Edited posts show an "edited" label. Delete is a hard delete.
- Posts from users who have blocked you or whom you blocked are hidden.
- Resonate: toggle on/off per post. The author gets an in-app notification (once per user per post).

### 4.4 Discover (Ink Lines matching)
- Shows one card at a time: a random other user's nickname and their 5 Ink Lines.
- The viewer Picks any lines they like, then presses **Send** (zero picks is allowed; the button label becomes "Skip" when nothing is picked).
- Record the card as seen so that person is never shown again to this viewer.
- If picks >= `MATCH_THRESHOLD`: create an **Interest** (viewer -> target) and notify the target.
  - If the target already has an Interest in the viewer, create a **Match** immediately.
- If picks < threshold: nothing is sent and the target is not told.
- Who can appear in Discover: profile complete, not self, not blocked in either direction, not already matched, not already seen by this viewer, and **no pending incoming Interest** (those people appear in Inbox instead).

### 4.5 Inbox
- Lists people who have an Interest in the current user and whom the user has not yet responded to.
- Opening one shows that person's 5 lines, with the lines they picked from **your** lines highlighted.
- Responding uses the same Pick/Send flow as Discover. Reaching the threshold creates a Match. Responding with fewer picks just dismisses the card.

### 4.6 Daily Ink (gacha)
- Only users with `in_daily_pool = 1` can **draw** and can **be drawn**. Joining the pool is a voluntary toggle in Settings, which is how the target consents to a direct match. Explain this clearly in the UI.
- One draw per user per day (Hong Kong time, resets at 00:00). The result is stored so refreshing the page cannot re-roll.
- The draw shows **one random Ink Line only** (no nickname yet) from an eligible user.
- Eligible: in the pool, profile complete, not self, not blocked either way, not already matched, never drawn by this user before.
- Buttons: **Match** (creates a Match directly, reveals the other profile and contact) or **Pass**. Either way the day's draw is used.
- If nobody is eligible, show "Nobody to draw today, come back tomorrow."

### 4.7 Matches
- Matches page lists matched users with their nickname, Ink Lines, and **contact text**.
- **Unmatch** removes the match and hides the contact.
- Contact text must be returned **only** by the matches endpoint after verifying a match row exists. It must never appear in any other response.

### 4.8 Blocking and reporting
- Block a user from a post, a card, or a match. Blocking removes any match and Interest between the two users and hides both users from each other everywhere.
- Report a user or post with a short reason. Reports are only stored (no admin UI; mention moderation as future work).

### 4.9 Notifications
- In-app only (no push). A bell with unread count, and a simple list page. Types: `post_resonance`, `interest`, `match`.
- Refresh on page load and every 60 seconds while the app is open.

---

## 5. Project structure

```
ink/
  AGENTS.md
  frontend/
    index.html
    vite.config.js          // base path, vite-plugin-pwa
    package.json
    public/                 // icons (192, 512, maskable), favicon
    src/
      main.jsx
      App.jsx               // routes
      theme/                // theme.js (colours, fonts, spacing), GlobalStyles.jsx
      api/                  // client.js (fetch wrapper, CSRF header), one file per resource
      context/              // AuthContext.jsx
      hooks/                // useInfiniteScroll.js, etc.
      components/           // PostCard, PostForm, InkLineCard, Seal, NavBar, ...
      pages/                // Login, Register, Onboarding, Timeline, Discover, Inbox, DailyInk, Matches, Profile, Settings, Notifications
      utils/
  backend/
    api/
      index.php             // front controller
      .htaccess             // rewrite to index.php, block direct access to src/ and config/
      config/
        config.example.php  // committed. Real config.php is NOT committed or zipped
        constants.php
      src/
        Router.php
        Database.php        // PDO singleton
        Session.php         // secure session setup, CSRF
        Response.php        // json helpers
        Validator.php
        Controllers/        // AuthController, PostController, ProfileController, DiscoverController, DailyController, MatchController, BlockController, NotificationController
        Models/             // thin DB access classes
    database/
      schema.sql
      seed.sql              // a few test users (never real data)
```

## 6. Database (MariaDB, InnoDB, utf8mb4)

```sql
CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(20) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  birth_year SMALLINT UNSIGNED NOT NULL,
  contact VARCHAR(100) NULL,
  in_daily_pool TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ink_lines (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  position TINYINT UNSIGNED NOT NULL,
  body VARCHAR(120) NOT NULL,
  UNIQUE KEY uq_user_position (user_id, position),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  body VARCHAR(280) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  INDEX idx_posts_timeline (id DESC),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE post_resonances (
  user_id INT UNSIGNED NOT NULL,
  post_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, post_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
);

CREATE TABLE discover_views (          -- a card the viewer has already responded to
  viewer_id INT UNSIGNED NOT NULL,
  target_id INT UNSIGNED NOT NULL,
  picked_count TINYINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (viewer_id, target_id),
  FOREIGN KEY (viewer_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (target_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE line_picks (               -- which lines were picked
  viewer_id INT UNSIGNED NOT NULL,
  line_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (viewer_id, line_id),
  FOREIGN KEY (viewer_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (line_id) REFERENCES ink_lines(id) ON DELETE CASCADE
);

CREATE TABLE interests (                -- from_user reached the threshold on to_user's lines
  from_user_id INT UNSIGNED NOT NULL,
  to_user_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (from_user_id, to_user_id),
  FOREIGN KEY (from_user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (to_user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE matches (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_a_id INT UNSIGNED NOT NULL,      -- always the smaller id
  user_b_id INT UNSIGNED NOT NULL,
  source ENUM('discover','daily') NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pair (user_a_id, user_b_id),
  CHECK (user_a_id < user_b_id),
  FOREIGN KEY (user_a_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (user_b_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE daily_draws (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  draw_date DATE NOT NULL,              -- Hong Kong date
  line_id INT UNSIGNED NOT NULL,
  target_user_id INT UNSIGNED NOT NULL,
  status ENUM('pending','matched','passed') NOT NULL DEFAULT 'pending',
  UNIQUE KEY uq_user_day (user_id, draw_date),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (line_id) REFERENCES ink_lines(id) ON DELETE CASCADE,
  FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE blocks (
  blocker_id INT UNSIGNED NOT NULL,
  blocked_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (blocker_id, blocked_id),
  FOREIGN KEY (blocker_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (blocked_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE reports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reporter_id INT UNSIGNED NOT NULL,
  target_user_id INT UNSIGNED NOT NULL,
  post_id INT UNSIGNED NULL,
  reason VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  type ENUM('post_resonance','interest','match') NOT NULL,
  actor_id INT UNSIGNED NOT NULL,
  ref_id INT UNSIGNED NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user_unread (user_id, is_read),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(20) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_attempts (username, attempted_at)
);
```

Set `date_default_timezone_set('Asia/Hong_Kong')` in PHP and `SET time_zone = '+08:00'` on every connection.

## 7. API (JSON, base path `/api`)

All state-changing requests need the `X-CSRF-Token` header. Errors return `{ "error": "message" }` with a proper HTTP status (400, 401, 403, 404, 409, 422, 429).

| Method and path | Purpose |
|---|---|
| POST `/auth/register`, `/auth/login`, `/auth/logout` | Account |
| GET `/auth/me` | Current user and CSRF token |
| GET `/profile`, PUT `/profile` | Own profile, contact, `in_daily_pool` |
| PUT `/profile/lines` | Replace all 5 Ink Lines at once |
| GET `/posts?before_id=&limit=` | Timeline page |
| POST `/posts`, PUT `/posts/{id}`, DELETE `/posts/{id}` | Post CRUD (owner only) |
| POST `/posts/{id}/resonate`, DELETE `/posts/{id}/resonate` | Resonate toggle |
| GET `/discover/next` | Next card (or empty) |
| POST `/discover/respond` | Body: `target_id`, `picked_line_ids[]` |
| GET `/inbox` | Pending incoming Interests with cards |
| GET `/daily` | Today's state: not drawn, pending line, or finished |
| POST `/daily/draw`, `/daily/match`, `/daily/pass` | Daily Ink actions |
| GET `/matches`, DELETE `/matches/{id}` | Matches (with contact), unmatch |
| POST `/blocks`, DELETE `/blocks/{user_id}` | Block, unblock |
| POST `/reports` | Report |
| GET `/notifications`, POST `/notifications/read` | Notifications |

## 8. Security checklist (implement all)

- `password_hash(PASSWORD_DEFAULT)` and `password_verify`. Never return or log hashes.
- **PDO prepared statements only**, `ATTR_EMULATE_PREPARES = false`, exceptions on error. No string-built SQL.
- Validate and trim every input on the **server** (lengths, types, ranges). Do not trust the frontend.
- Session cookie: `HttpOnly`, `Secure`, `SameSite=Lax`; call `session_regenerate_id(true)` on login; destroy session on logout.
- CSRF token stored in session, sent via header on non-GET requests and checked on the server.
- Login rate limiting through `login_attempts` (for example 5 failures per 15 minutes per username and IP, then 429).
- Authorization on the server for every route: ownership of posts, match membership before returning contact, profile completion checks.
- React escapes output by default. **Never use `dangerouslySetInnerHTML`.**
- Send `X-Content-Type-Options: nosniff` and `Content-Type: application/json; charset=utf-8`.
- Database credentials only in `config/config.php`, which is blocked by `.htaccess` and **excluded from the submitted zip** (provide `config.example.php`).
- Collect minimum personal data: username, birth year, contact text.

## 9. PWA requirements

- `vite-plugin-pwa` with a web manifest: name "Ink", short_name "Ink", `display: standalone`, `theme_color #1F2A3A`, `background_color #F5EFE3`, icons 192, 512 and a maskable icon.
- Service worker strategy: precache the app shell; **NetworkFirst** for `GET /api/posts`; **NetworkOnly** for `/api/auth/*`, `/api/matches` and anything with contact data (never cache private data); an offline fallback page.
- Must be served over HTTPS. Verify with Chrome Lighthouse (installable, no PWA errors).
- Configure Vite `base`, manifest `scope` and `start_url` for the nuwebspace path (TODO: confirm the real deployed URL structure). Add an `.htaccess` fallback so React Router deep links work.

## 10. Visual style

Concept: reading and writing letters. No photos or avatars anywhere. Users are shown as a **Seal**: a circle with a thin red border and the first letter of the username in italic serif.

| Token | Hex | Use |
|---|---|---|
| paper | #F5EFE3 | Page background |
| ink | #1F2A3A | Text, primary buttons |
| seal | #9C2F3E | Accent, Resonate, key actions |
| sepia | #7A6A58 | Secondary text |
| moss | #6F8A6B | Match success |
| wash | #D9D2C3 | Borders and dividers |

- Fonts: **Lora** (serif) for headings and post text, **Inter** (sans) for UI controls, with `Georgia` and `system-ui` fallbacks.
- Keep colours, fonts, spacing and radii in `src/theme/theme.js` and read them through the Emotion theme. No hard-coded colours in components.
- Responsive: mobile first, single column up to about 720px, centred reading column (max-width about 640px) on desktop, bottom navigation on mobile and top navigation on desktop. Tap targets at least 44px. Meet WCAG AA contrast.
- Logo: red seal with an italic "I", wordmark "Ink" in serif, tagline "Read the words first."
- Dark mode is optional and comes last.

## 11. Working rules for the assistant

1. Work in **small steps**: one feature or file group at a time. After each step list what changed and how to test it. Do not generate the whole app at once.
2. Follow section 1 strictly. If something seems to need another library, framework or TypeScript, **stop and ask**.
3. Comment code in plain English: a short header comment per file, a doc comment per function, and comments on non-obvious logic (especially match logic and security checks).
4. Keep a consistent style: ESLint and Prettier on the frontend, PSR-12 style on the backend.
5. Never invent features. If a rule is unclear, ask instead of guessing.
6. Write every API response shape down in a short `docs/api.md` as you go.
7. Never commit real credentials. Use `config.example.php`.
8. Build order:
   - **Phase 0:** skeleton and a "hello" React page plus a PHP endpoint, **deployed to nuwebspace** to prove the hosting works.
   - **Phase 1:** database, register, login, logout, session, CSRF.
   - **Phase 2:** posts CRUD, timeline, infinite scroll.
   - **Phase 3:** PWA, responsive layout, security hardening, Lighthouse check.
   - **Phase 4:** onboarding, Ink Lines, contact, settings.
   - **Phase 5:** Discover, Inbox, Match, Matches page.
   - **Phase 6:** Daily Ink.
   - **Phase 7:** Resonate, notifications, blocking, reporting.
   - **Phase 8:** cleanup, comments, README, test with seed users, prepare the submission zips.
   - If time runs short, cut from the end of this list (Phase 7 first, then Phase 6). Phases 0-3 are the graded core and must be finished first.
