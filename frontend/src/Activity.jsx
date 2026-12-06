// Show in-app notifications and the signed-in user's block list.
import { useEffect, useRef, useState } from 'react';
import { api } from './api.js';

const descriptions = {
  post_resonance: 'resonated with your post.',
  interest: 'sent you an Interest.',
  match: 'matched with you.',
};

/** Refresh visible activity on entry, after actions and every minute. */
export default function Activity({ session, onChange }) {
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [revision, setRevision] = useState(0);
  const generation = useRef(0);

  useEffect(() => {
    let active = true;
    /** Ignore slower responses when a more recent refresh has started. */
    async function load() {
      const request = ++generation.current;
      try {
        const [notes, list] = await Promise.all([
          api('/notifications'),
          api('/blocks'),
        ]);
        if (active && request === generation.current) {
          setData({ ...notes, ...list });
          setError('');
        }
      } catch (failure) {
        if (active && request === generation.current) setError(failure.message);
      }
    }
    load();
    const timer = globalThis.setInterval(load, 60000);
    return () => {
      active = false;
      globalThis.clearInterval(timer);
    };
  }, [revision, session.user.id]);

  /** Apply a read or unblock action and refresh the navigation count. */
  async function update(path, method, body) {
    if (busy) return;
    setBusy(true);
    setError('');
    try {
      await api(path, { method, body, token: session.csrf_token });
      setRevision((value) => value + 1);
      onChange?.();
    } catch (failure) {
      setError(failure.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-label="Activity">
      <h2>Notifications</h2>
      {error && (
        <p role="alert">
          {error}{' '}
          <button onClick={() => setRevision((value) => value + 1)}>
            Retry
          </button>
        </p>
      )}
      {!data && !error && <p role="status">Loading activity…</p>}
      {data && (
        <>
          {data.unread_count > 0 && (
            <button
              disabled={busy}
              onClick={() =>
                update('/notifications/read', 'POST', {
                  through_id: Number(data.notifications[0].id),
                })
              }
            >
              Mark all as read
            </button>
          )}
          {data.notifications.length === 0 ? (
            <p>No notifications yet.</p>
          ) : (
            <ul>
              {data.notifications.map((item) => (
                <li key={item.id}>
                  {!item.is_read && <strong>Unread · </strong>}
                  {item.username} {descriptions[item.type]}{' '}
                  <small>
                    <time
                      dateTime={item.created_at.replace(' ', 'T') + '+08:00'}
                    >
                      {item.created_at} HKT
                    </time>
                  </small>
                </li>
              ))}
            </ul>
          )}
          <h3>Blocked users</h3>
          {data.blocks.length === 0 ? (
            <p>You haven’t blocked anyone.</p>
          ) : (
            <ul>
              {data.blocks.map((person) => (
                <li key={person.user_id}>
                  {person.username}{' '}
                  <button
                    disabled={busy}
                    onClick={() =>
                      update('/blocks/' + person.user_id, 'DELETE')
                    }
                  >
                    Unblock
                  </button>
                </li>
              ))}
            </ul>
          )}
        </>
      )}
    </section>
  );
}
