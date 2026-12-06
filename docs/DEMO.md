# Ink demonstration rehearsal

Use two test accounts and fictional posts. Keep the database configuration and passwords off screen. Practise explaining these decisions in your own words.

| Time | Action or code to show | Question to answer |
| --- | --- | --- |
| 00:00–01:00 | Open the deployed app in Chrome, register and sign in. | What does the user need to create an account? |
| 01:00–03:00 | Publish a recognisable post, refresh, edit it, then sign in as the second user. | Can another reader see it? Which controls are available to the author? |
| 03:00–05:00 | Return to the author account, delete the test post, and demonstrate the installed app and offline page. | What can a user do when connectivity is lost? |
| 05:00–07:00 | Trace one post from PostComposer.jsx through api/index.php into MariaDB. | Who supplies the author ID? How does the API validate the text? |
| 07:00–09:00 | Follow registration and login through AuthService.php and Session.php. | How are passwords stored, and why are the session ID and CSRF token rotated? |
| 09:00–11:00 | Show the prepared update/delete queries and the owner check, then Timeline.php. | What happens if another user requests a change? Why use a before_id cursor? |
| 11:00–13:00 | Show the web manifest, service worker configuration in vite.config.js and the offline page. | Why are static files cached while the viewer-specific timeline requires the network? |
| 13:00–15:00 | Compare the original and repeat Lighthouse reports, and explain one remaining limitation. | What caused the layout shift, what changed, and what was measured? |

## Code checkpoints for rehearsal

- [PostComposer](../frontend/src/PostComposer.jsx#L19) sends text and the CSRF header. Follow the request to the [insert](../backend/api/index.php#L184). Explain why the signed-in session supplies the author.
- Compare the [login lock](../backend/api/src/AuthService.php#L57) and the [session rotation](../backend/api/src/Session.php#L26). A shared proxy can make several visitors appear at one address. The login throttle uses both the username and the address. Show how failed attempts and password verification are handled.
- Show the [owner check](../backend/api/index.php#L170) and the [timeline query](../backend/api/src/Timeline.php#L6). Explain how a new post arriving between page requests affects the ID cursor. Demonstrate the second account seeing the edit without gaining an Edit button.
- In [Workbox settings](../frontend/vite.config.js), locate the API rule and offline navigation fallback. In Chrome DevTools, switch offline and reload. Restore the network before retrying. Explain why storing a personalised response could show the wrong user's timeline on a shared device.
- The [mobile baseline](lighthouse/mobile.html) and [repeat audit](lighthouse/mobile-retest.html) measured the earlier login release. Identify the page and version when quoting the scores. Use the live release for the browser demonstration.
