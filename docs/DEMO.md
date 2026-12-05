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
