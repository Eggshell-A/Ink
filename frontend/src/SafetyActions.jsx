// Shared block and report controls for posts, profiles and matches.
import { useState } from 'react';
import { api } from './api.js';

/** Keep safety actions available wherever another user's identity is visible. */
export default function SafetyActions({ userId, postId, session, onChange }) {
  const [reporting, setReporting] = useState(false);
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const length = Array.from(reason.trim()).length;
  if (Number(userId) === Number(session.user.id)) return null;

  /** Hide the blocked user's content immediately after confirmation by the API. */
  async function block() {
    if (
      busy ||
      !globalThis.confirm(
        'Block this user? This removes any Match and Interest between you.',
      )
    )
      return;
    setBusy(true);
    setMessage('');
    try {
      await api('/blocks', {
        method: 'POST',
        token: session.csrf_token,
        body: { target_user_id: Number(userId) },
      });
      onChange?.(Number(userId));
    } catch (error) {
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  /** Send the report only after the user supplies a short reason. */
  async function report(event) {
    event.preventDefault();
    if (busy || length < 1 || length > 255) return;
    setBusy(true);
    setMessage('');
    try {
      const body = { target_user_id: Number(userId), reason: reason.trim() };
      if (postId != null) body.post_id = Number(postId);
      await api('/reports', {
        method: 'POST',
        token: session.csrf_token,
        body,
      });
      setReporting(false);
      setReason('');
      setMessage('Report submitted.');
    } catch (error) {
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <details>
      <summary>Safety options</summary>
      <button type="button" onClick={block} disabled={busy}>
        Block user
      </button>{' '}
      {!reporting && (
        <button
          type="button"
          onClick={() => {
            setMessage('');
            setReporting(true);
          }}
        >
          {postId != null ? 'Report post' : 'Report user'}
        </button>
      )}
      {reporting && (
        <form onSubmit={report}>
          <label>
            Reason for reporting
            <textarea
              required
              value={reason}
              onChange={(event) => setReason(event.target.value)}
              readOnly={busy}
            />
          </label>
          <small>{length} / 255 characters</small>
          <button disabled={busy || !length || length > 255}>
            Submit report
          </button>{' '}
          <button
            type="button"
            disabled={busy}
            onClick={() => {
              setReason('');
              setReporting(false);
            }}
          >
            Cancel
          </button>
        </form>
      )}
      {message && <p role="status">{message}</p>}
    </details>
  );
}
