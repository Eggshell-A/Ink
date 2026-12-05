// Edit the signed-in account's five Ink Lines without leaving the timeline.
import { useState } from 'react';

/** Open the editor on demand and keep the draft intact if saving fails. */
export default function InkLines({ csrfToken }) {
  const [open, setOpen] = useState(false);
  const [lines, setLines] = useState(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');

  /** Load the saved profile the first time the editor opens. */
  async function toggle() {
    setOpen(!open);
    if (open || lines) return;
    setBusy(true);
    setMessage('');
    try {
      const response = await globalThis.fetch('/ink/api/profile', {
        cache: 'no-store',
      });
      if (!response.ok) throw new Error();
      const profile = await response.json();
      setLines(Array.from({ length: 5 }, (_, i) => profile.lines[i] ?? ''));
    } catch {
      setOpen(false);
      setMessage('Could not load your Ink Lines. Please try again.');
    } finally {
      setBusy(false);
    }
  }

  /** Save all five lines together using the session token. */
  async function save(event) {
    event.preventDefault();
    if (busy) return;
    setBusy(true);
    setMessage('');
    try {
      const response = await globalThis.fetch('/ink/api/profile/lines', {
        method: 'PUT',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken,
        },
        body: JSON.stringify({ lines }),
      });
      const profile = await response.json();
      if (!response.ok) {
        setMessage(profile.error || 'Could not save your Ink Lines.');
        return;
      }
      setLines(profile.lines);
      setMessage('Ink Lines saved.');
    } catch {
      setMessage('Could not confirm the save. Please try again.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-label="Ink Lines">
      <button disabled={busy} onClick={toggle} aria-expanded={open}>
        My Ink Lines
      </button>
      {open && lines && (
        <form onSubmit={save}>
          {lines.map((line, i) => (
            <label key={i}>
              Ink Line {i + 1}
              <textarea
                required
                rows={2}
                readOnly={busy}
                value={line}
                onChange={(event) =>
                  setLines(
                    lines.map((v, j) => (i === j ? event.target.value : v)),
                  )
                }
              />
            </label>
          ))}
          <small>Write up to 120 characters per line.</small>
          <button
            disabled={
              busy ||
              lines.some(
                (line) => !line.trim() || [...line.trim()].length > 120,
              )
            }
          >
            Save Ink Lines
          </button>
        </form>
      )}
      <p role="status">{message}</p>
    </section>
  );
}
