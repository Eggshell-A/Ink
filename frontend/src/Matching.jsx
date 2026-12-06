// Read profile cards, respond to Interests, and view contact details after a Match.
import { useEffect, useState } from 'react';
import styled from '@emotion/styled';
import { api } from './api.js';
import SafetyActions from './SafetyActions.jsx';

const Card = styled.article`
  margin: ${({ theme }) => theme.spacing.small} 0;
  padding: ${({ theme }) => theme.spacing.small};
  border: 1px solid ${({ theme }) => theme.colors.wash};
  text-align: left;
  overflow-wrap: anywhere;
  h3 {
    display: flex;
    align-items: center;
    gap: 0.65rem;
  }
  h3 span {
    display: inline-grid;
    place-items: center;
    width: 2rem;
    height: 2rem;
    border: 1px solid ${({ theme }) => theme.colors.seal};
    border-radius: ${({ theme }) => theme.radii.seal};
    color: ${({ theme }) => theme.colors.seal};
    font: italic 1.2rem ${({ theme }) => theme.fonts.reading};
  }
  fieldset {
    margin: 1rem 0;
    min-width: 0;
    border: 0;
    padding: 0;
  }
  label {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-height: 44px;
    cursor: pointer;
  }
  input[type='checkbox'] {
    width: 1.15rem;
    height: 1.15rem;
    flex: none;
  }
  button {
    min-height: 44px;
  }
  li {
    padding-block: 0.25rem;
  }
  li strong {
    color: ${({ theme }) => theme.colors.seal};
  }
`;

const paths = {
  discover: '/discover/next',
  inbox: '/inbox',
  matches: '/matches',
};
const titles = { discover: 'Discover', inbox: 'Inbox', matches: 'Matches' };
const messages = {
  skipped: 'Card dismissed.',
  interest: 'Interest sent.',
  match: 'You have a Match. Open Matches to see their contact details.',
};

/** Display a profile seal without repeating its letter for screen readers. */
function Name({ username }) {
  return (
    <h3>
      <span aria-hidden="true">{username[0]}</span>
      {username}
    </h3>
  );
}

/** Let the reader choose distinct lines and submit an empty selection as a Skip. */
function PickCard({ card, ownLines, threshold, busy, send, session, changed }) {
  const [picks, setPicks] = useState([]);
  const liked = new Set(card.picked_lines?.map((line) => line.id));
  return (
    <Card>
      <Name username={card.username} />
      {ownLines && (
        <section aria-label="Their Picks">
          <h4>Their Picks from your Ink Lines</h4>
          <ol>
            {ownLines.map((line) => (
              <li key={line.id}>
                {liked.has(line.id) ? (
                  <strong>{line.body} · Picked</strong>
                ) : (
                  line.body
                )}
              </li>
            ))}
          </ol>
        </section>
      )}
      <fieldset disabled={busy}>
        <legend>
          Pick {threshold} or more of their Ink Lines to send an Interest.
        </legend>
        {card.lines.map((line) => (
          <label key={line.id}>
            <input
              type="checkbox"
              checked={picks.includes(line.id)}
              onChange={(event) =>
                setPicks(
                  event.target.checked
                    ? [...picks, line.id]
                    : picks.filter((id) => id !== line.id),
                )
              }
            />
            {line.body}
          </label>
        ))}
      </fieldset>
      <button disabled={busy} onClick={() => send(card.id, picks)}>
        {picks.length ? 'Send' : 'Skip'}
      </button>
      <SafetyActions session={session} userId={card.id} onChange={changed} />
    </Card>
  );
}

/** Render the selected section with fresh state after navigation or a session change. */
export default function Matching(props) {
  return (
    <MatchingPage
      key={props.section + '-' + props.session.user.id}
      {...props}
    />
  );
}

/** Load cards on entry and refresh the private list after successful changes. */
function MatchingPage({ section, session, onChange }) {
  const [data, setData] = useState(null);
  const [revision, setRevision] = useState(0);
  const [opened, setOpened] = useState(null);
  const [confirm, setConfirm] = useState(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  useEffect(() => {
    let active = true;
    api(paths[section])
      .then((result) => {
        if (active) setData(result);
      })
      .catch((reason) => {
        if (active) setError(reason.message);
      });
    return () => {
      active = false;
    };
  }, [section, revision]);

  /** Drop old private data before requesting the next view. */
  function reload() {
    setData(null);
    setOpened(null);
    setConfirm(null);
    setError('');
    setRevision((value) => value + 1);
  }

  /** Refresh both this view and the parent's notification count after an action. */
  function changed() {
    reload();
    onChange?.();
  }

  /** Save the card response and show the server's actual outcome. */
  async function send(target, picks) {
    if (busy) return;
    setBusy(true);
    setError('');
    setNotice('');
    try {
      const result = await api('/discover/respond', {
        method: 'POST',
        token: session.csrf_token,
        body: { target_id: target, picked_line_ids: picks },
      });
      setNotice(messages[result.outcome]);
      changed();
    } catch (reason) {
      setError(reason.message);
    } finally {
      setBusy(false);
    }
  }

  /** Remove the Match using its membership-checked id. */
  async function unmatch(id) {
    if (busy) return;
    setBusy(true);
    setError('');
    setNotice('');
    try {
      await api('/matches/' + id, {
        method: 'DELETE',
        token: session.csrf_token,
      });
      setNotice('Match removed.');
      changed();
    } catch (reason) {
      setError(reason.message);
    } finally {
      setBusy(false);
    }
  }

  const controls = { threshold: data?.threshold, busy, send, session, changed };
  return (
    <section aria-label={titles[section]}>
      <h2>{titles[section]}</h2>
      {notice && <p role="status">{notice}</p>}
      {error && (
        <div role="alert">
          {error}{' '}
          <button disabled={busy} onClick={reload}>
            Refresh
          </button>
        </div>
      )}
      {!data && !error && <p role="status">Loading…</p>}
      {data &&
        section === 'discover' &&
        (data.card ? (
          <PickCard key={data.card.id} card={data.card} {...controls} />
        ) : (
          <p>No more profiles to discover right now.</p>
        ))}
      {data &&
        section === 'inbox' &&
        (data.cards.length ? (
          data.cards.map((card) => (
            <div key={card.id}>
              <button
                aria-expanded={opened === card.id}
                onClick={() => setOpened(opened === card.id ? null : card.id)}
              >
                Interest from {card.username}
              </button>
              {opened === card.id && (
                <PickCard card={card} ownLines={data.own_lines} {...controls} />
              )}
            </div>
          ))
        ) : (
          <p>No pending Interests.</p>
        ))}
      {data &&
        section === 'matches' &&
        (data.matches.length ? (
          data.matches.map((match) => (
            <Card key={match.id}>
              <Name username={match.username} />
              <ol aria-label="Ink Lines">
                {match.lines.map((line) => (
                  <li key={line.id}>{line.body}</li>
                ))}
              </ol>
              <h4>Contact</h4>
              <p>{match.contact || 'Contact unavailable.'}</p>
              {confirm === match.id ? (
                <div>
                  <p>
                    Remove this Match and hide contact details for both of you?
                  </p>
                  <button disabled={busy} onClick={() => unmatch(match.id)}>
                    Confirm unmatch
                  </button>
                  <button disabled={busy} onClick={() => setConfirm(null)}>
                    Cancel
                  </button>
                </div>
              ) : (
                <button disabled={busy} onClick={() => setConfirm(match.id)}>
                  Unmatch
                </button>
              )}
              <SafetyActions
                session={session}
                userId={match.user_id}
                onChange={changed}
              />
            </Card>
          ))
        ) : (
          <p>No Matches yet.</p>
        ))}
    </section>
  );
}
