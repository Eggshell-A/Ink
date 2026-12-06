// Read today's anonymous Ink Line and manage voluntary Daily Ink participation.
import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import styled from '@emotion/styled';
import { api } from './api.js';

const Line = styled.blockquote`
  margin: ${({ theme }) => theme.spacing.medium} 0;
  padding-inline-start: ${({ theme }) => theme.spacing.medium};
  border-inline-start: 2px solid ${({ theme }) => theme.colors.seal};
  font: 1.4rem/1.6 ${({ theme }) => theme.fonts.reading};
  overflow-wrap: anywhere;
  white-space: pre-wrap;
`;

const messages = {
  incomplete:
    'Complete your profile with five Ink Lines and contact text to draw.',
  disabled: 'Join the pool to draw an Ink Line.',
  empty: 'Nobody to draw today, come back tomorrow.',
  unavailable: 'This Ink Line is no longer available. Come back tomorrow.',
  passed: 'You passed on today’s Ink Line.',
  matched: 'You made a Match.',
};

/** Keep the line anonymous and link to Matches after a successful response. */
export default function Daily({ session, onChange }) {
  const [state, setState] = useState(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [version, setVersion] = useState(0);
  useEffect(() => {
    let active = true;
    api('/daily')
      .then((data) => {
        if (active) setState(data);
      })
      .catch((failure) => {
        if (active) setError(failure.message);
      });
    return () => {
      active = false;
    };
  }, [version, session.user.id]);

  /** Reload the authoritative state after a failed or interrupted action. */
  async function act(action) {
    if (busy) return;
    setBusy(true);
    setError('');
    try {
      const settings = action === 'settings';
      const data = await api('/daily/' + action, {
        method: settings ? 'PUT' : 'POST',
        body: settings ? { enabled: !state.enabled } : { date: state.date },
        token: session.csrf_token,
      });
      setState(data);
      if (action === 'match') onChange?.();
    } catch (failure) {
      setError(failure.message);
      setState(null);
      setVersion((value) => value + 1);
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-label="Daily Ink">
      <h2>Daily Ink</h2>
      <p>
        Draw one anonymous Ink Line each day. A new draw opens at midnight in
        Hong Kong.
      </p>
      {error && <p role="alert">{error}</p>}
      {!state &&
        (error ? (
          <button
            onClick={() => {
              setError('');
              setVersion((value) => value + 1);
            }}
          >
            Try again
          </button>
        ) : (
          <p role="status">Loading Daily Ink…</p>
        ))}
      {state && (
        <>
          <section aria-label="Today’s draw" aria-live="polite">
            {messages[state.status] && <p>{messages[state.status]}</p>}
            {state.status === 'ready' && (
              <button disabled={busy} onClick={() => act('draw')}>
                Draw an Ink Line
              </button>
            )}
            {state.status === 'pending' && (
              <>
                <Line>{state.line}</Line>
                <p>
                  Matching lets you both see each other’s profile and contact
                  text.
                </p>
                <button disabled={busy} onClick={() => act('match')}>
                  Match
                </button>{' '}
                <button disabled={busy} onClick={() => act('pass')}>
                  Pass
                </button>
              </>
            )}
            {state.status === 'matched' && (
              <Link to="/matches">View Matches</Link>
            )}
          </section>
          <h3>Daily Ink settings</h3>
          <p id="daily-consent">
            Joining lets another member draw one of your Ink Lines and Match
            with you immediately. You both get to see each other’s profile and
            contact text. You can leave the pool at any time.
          </p>
          <label>
            <input
              type="checkbox"
              checked={state.enabled}
              disabled={busy || (!state.enabled && !state.complete)}
              aria-describedby="daily-consent"
              onChange={() => act('settings')}
            />
            Join the Daily Ink pool
          </label>
        </>
      )}
    </section>
  );
}
