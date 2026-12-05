// Publish one text post using the current session.
import { useState } from 'react';

/** Keep the draft available when the server cannot publish it. */
export default function PostComposer({ csrfToken, onPublished }) {
  const [draft, setDraft] = useState('');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const body = draft.trim();
  const count = Array.from(body).length;

  /** Send only the text. The server gets the author from the session. */
  async function publish(event) {
    event.preventDefault();
    if (busy || count < 1 || count > 280) return;
    setBusy(true);
    setMessage('');
    try {
      const response = await globalThis.fetch('/ink/api/posts', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken,
        },
        body: JSON.stringify({ body }),
      });
      const result = await response.json();
      if (response.status === 201) {
        onPublished();
        setDraft('');
        setMessage('Post published.');
      } else {
        setMessage(result.error || 'Could not publish your post.');
      }
    } catch {
      setMessage('Could not confirm publication. Check your connection.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <form onSubmit={publish}>
      <label>
        Write a post
        <textarea
          rows={4}
          required
          value={draft}
          readOnly={busy}
          onChange={(event) => setDraft(event.target.value)}
          aria-describedby="post-length"
        />
      </label>
      <small id="post-length">{count} / 280 characters</small>
      <button disabled={busy || count < 1 || count > 280}>Publish</button>
      <p role="status">{message}</p>
    </form>
  );
}
