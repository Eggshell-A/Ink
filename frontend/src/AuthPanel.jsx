import InkLines from './InkLines.jsx';
import Timeline from './Timeline.jsx';
import PostComposer from './PostComposer.jsx';
// Show the account form and keep the interface in sync with the PHP session.
import { useEffect, useState } from 'react';
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom';
import styled from '@emotion/styled';

const Panel = styled.section`
  width: min(100%, 24rem);
  margin: ${({ theme }) => theme.spacing.medium} auto;
  text-align: left;
  &[data-timeline] {
    width: 100%;
  }
  h2 {
    font-family: ${({ theme }) => theme.fonts.reading};
    overflow-wrap: anywhere;
  }
  form,
  label {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 0.45rem;
  }
  form {
    gap: 1rem;
  }
  input,
  textarea,
  button {
    font: inherit;
    min-height: 44px;
  }
  textarea {
    resize: vertical;
  }
  textarea,
  input:not([type='checkbox']) {
    width: 100%;
    padding: 0.55rem;
    color: inherit;
    background: transparent;
    border: 1px solid ${({ theme }) => theme.colors.sepia};
  }
  label:has([type='checkbox']) {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    min-height: 44px;
  }
  button {
    padding: 0.65rem 1.5rem;
    border: 0;
    color: ${({ theme }) => theme.colors.paper};
    background: ${({ theme }) => theme.colors.ink};
    cursor: pointer;
  }
  button:disabled {
    opacity: 0.65;
  }
  a {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    color: ${({ theme }) => theme.colors.seal};
  }
`;

/** Read the current server session, including its current CSRF token. */
async function readSession() {
  const response = await globalThis.fetch('/ink/api/auth/me', {
    cache: 'no-store',
  });
  if (!response.ok) throw new Error('Session unavailable');
  return response.json();
}

/** Require a session check before displaying authenticated content. */
export default function AuthPanel() {
  const [timelineVersion, setTimelineVersion] = useState(0);
  const [session, setSession] = useState(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [reload, setReload] = useState(0);
  const { pathname } = useLocation();
  const navigate = useNavigate();
  const register = pathname === '/register';

  useEffect(() => {
    let active = true;
    readSession()
      .then((value) => {
        if (active) setSession(value);
      })
      .catch(() => {
        if (active)
          setMessage('Could not load your session. Please try again.');
      });
    return () => {
      active = false;
    };
  }, [reload]);

  /** Submit the active form once and apply the session returned by the API. */
  async function submit(event) {
    event.preventDefault();
    if (busy) return;
    const form = event.currentTarget;
    const action = session.user ? 'logout' : register ? 'register' : 'login';
    const data = Object.fromEntries(new globalThis.FormData(form));
    if (register) {
      data.birth_year = Number(data.birth_year);
      data.adult_confirmed = data.adult_confirmed === 'on';
      if (
        [...data.password].length < 8 ||
        new globalThis.TextEncoder().encode(data.password).length > 72
      ) {
        setMessage(
          'Use at least 8 characters and at most 72 UTF-8 bytes for your password.',
        );
        return;
      }
    }
    setBusy(true);
    setMessage('');
    try {
      const response = await globalThis.fetch('/ink/api/auth/' + action, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': session.csrf_token,
        },
        body: JSON.stringify(data),
      });
      const result = await response.json();
      if (response.status === 403) {
        setSession(null);
        setReload((n) => n + 1);
        setMessage('Your session changed. Please try again.');
      } else if (!response.ok) {
        setMessage(result.error || 'Request failed. Please try again.');
      } else if (action === 'register') {
        navigate('/login', { replace: true });
        setMessage('Account created. Sign in to continue.');
      } else if (action === 'logout') {
        setSession(null);
        setReload((n) => n + 1);
        navigate('/login', { replace: true });
      } else {
        setSession(result);
        navigate('/', { replace: true });
      }
    } catch {
      setMessage('Could not reach Ink. Refresh to check your session.');
    } finally {
      setBusy(false);
    }
  }

  if (!session)
    return (
      <Panel>
        <p role="status">{message || 'Loading your session…'}</p>
        {message && (
          <button
            onClick={() => {
              setMessage('');
              setReload((n) => n + 1);
            }}
          >
            Retry
          </button>
        )}
      </Panel>
    );
  if (!session.user && !['/login', '/register'].includes(pathname))
    return <Navigate to="/login" replace />;
  if (session.user && ['/login', '/register'].includes(pathname))
    return <Navigate to="/" replace />;
  const lastBirthYear =
    Number(
      new Intl.DateTimeFormat('en', {
        year: 'numeric',
        timeZone: 'Asia/Hong_Kong',
      }).format(new Date()),
    ) - 19;
  return (
    <Panel data-timeline={session.user ? true : undefined}>
      <h2>
        {session.user
          ? session.user.username
          : register
            ? 'Create an account'
            : 'Sign in'}
      </h2>
      {session.user && <InkLines csrfToken={session.csrf_token} />}
      {session.user && (
        <PostComposer
          csrfToken={session.csrf_token}
          onPublished={() => setTimelineVersion((n) => n + 1)}
        />
      )}
      <form key={pathname} onSubmit={submit}>
        {!session.user && (
          <>
            <label>
              Username
              <input
                name="username"
                required
                autoComplete="username"
                pattern="[A-Za-z0-9_]{3,20}"
                title="3–20 letters, numbers or underscores"
              />
            </label>
            <label>
              Password
              <input
                name="password"
                type="password"
                required
                autoComplete={register ? 'new-password' : 'current-password'}
              />
            </label>
            {register && (
              <>
                <small>
                  Use 3–20 letters, numbers or underscores for your username and
                  at least 8 characters (up to 72 UTF-8 bytes) for your
                  password.
                </small>
                <label>
                  Birth year
                  <input
                    name="birth_year"
                    type="number"
                    required
                    min="1"
                    max={lastBirthYear}
                  />
                </label>
                <small>
                  With year-only verification, Ink accepts birth years up to{' '}
                  {lastBirthYear}.
                </small>
                <label>
                  <input name="adult_confirmed" type="checkbox" required /> I
                  confirm I am at least 18 years old.
                </label>
              </>
            )}
          </>
        )}
        <button disabled={busy}>
          {session.user ? 'Sign out' : register ? 'Create account' : 'Sign in'}
        </button>
      </form>
      <p role="status">{message}</p>
      {session.user && <Timeline key={timelineVersion} session={session} />}
      {!session.user && !busy && (
        <Link
          to={register ? '/login' : '/register'}
          onClick={() => setMessage('')}
        >
          {register ? 'Back to sign in' : 'Create an account'}
        </Link>
      )}
    </Panel>
  );
}
