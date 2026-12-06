# Ink demonstration rehearsal

Use two test accounts and fictional posts. Keep the database configuration and passwords off screen. Practise explaining these decisions in your own words.

[Open the bilingual rehearsal guide](Ink-15min.html) locally in a browser for the timed English commentary, Chinese instructions and source line numbers.

| Time | Screen or code |
| --- | --- |
| 00:00–05:00 | Two accounts, post lifecycle, mobile navigation, sign-out and offline recovery |
| 05:00–08:00 | React components, POST request, server validation and insert |
| 08:00–11:00 | Registration, password verification, login throttling, session and CSRF |
| 11:00–13:00 | Ownership checks, transactions and timeline pagination |
| 13:00–15:00 | Manifest, responsive navigation and Workbox caching |

## Code checkpoints for rehearsal

- [PostComposer](../frontend/src/PostComposer.jsx#L19) sends text and the CSRF header. Follow the request to the [insert](../backend/api/index.php#L184). Explain why the signed-in session supplies the author.
- Compare the [login lock](../backend/api/src/AuthService.php#L57) and the [session rotation](../backend/api/src/Session.php#L26). A shared proxy can make several visitors appear at one address. The [production route](../backend/api/index.php#L192) passes the constant account in place of a visitor IP, so failures are counted per username. Show how failed attempts and password verification are handled.
- Show the [owner check](../backend/api/index.php#L170) and the [timeline query](../backend/api/src/Timeline.php#L6). Explain how a new post arriving between page requests affects the ID cursor. Demonstrate the second account seeing the edit without gaining an Edit button.
- In [Workbox settings](../frontend/vite.config.js), locate the API rule and offline navigation fallback. In Chrome DevTools, switch offline and reload. Restore the network before retrying. Explain why storing a personalised response could show the wrong user's timeline on a shared device.
- The [mobile baseline](lighthouse/mobile.html) and [repeat audit](lighthouse/mobile-retest.html) measured the earlier login release. Identify the page and version when quoting the scores. Use the live release for the browser demonstration.
