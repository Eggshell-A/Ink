// Manage edits and confirmed deletions for the signed-in author's post.
import { useState } from 'react';

/** Keep edits local until the API confirms the change. */
export default function PostActions({ post, csrfToken, onEdit, onDelete }) {
  const [editing, setEditing] = useState(false);
  const [draft, setDraft] = useState(post.body);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const length = Array.from(draft.trim()).length;

  /** Submit an owner-scoped change and update the corresponding timeline entry. */
  async function change(method) {
    if (
      busy ||
      (method === 'DELETE' &&
        !globalThis.confirm('Delete this post permanently?'))
    )
      return;
    setBusy(true);
    setError('');
    try {
      const response = await globalThis.fetch('/ink/api/posts/' + post.id, {
        method,
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken,
        },
        body:
          method === 'PUT' ? JSON.stringify({ body: draft.trim() }) : undefined,
      });
      const result = await response.json();
      if (!response.ok) {
        setError(result.error || 'Could not change the post.');
        return;
      }
      if (method === 'DELETE') onDelete();
      else {
        onEdit(result.post.body);
        setEditing(false);
      }
    } catch {
      setError('Could not confirm the change. Refresh to check your post.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <>
      {editing ? (
        <form
          onSubmit={(event) => {
            event.preventDefault();
            if (length && length <= 280) change('PUT');
          }}
        >
          <label>
            Edit post
            <textarea
              value={draft}
              readOnly={busy}
              onChange={(event) => setDraft(event.target.value)}
            />
          </label>
          <small>{length} / 280 characters</small>
          <button disabled={busy || length < 1 || length > 280}>Save</button>
          <button
            type="button"
            disabled={busy}
            onClick={() => {
              setEditing(false);
              setError('');
            }}
          >
            Cancel
          </button>
        </form>
      ) : (
        <>
          <button
            disabled={busy}
            onClick={() => {
              setDraft(post.body);
              setEditing(true);
              setError('');
            }}
          >
            Edit
          </button>{' '}
          <button disabled={busy} onClick={() => change('DELETE')}>
            Delete
          </button>
        </>
      )}
      {error && <p role="alert">{error}</p>}
    </>
  );
}
