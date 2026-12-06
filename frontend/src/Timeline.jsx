// Load visible timeline posts one cursor page at a time.
import { useEffect, useRef, useState } from 'react';
import SafetyActions from './SafetyActions.jsx';
import { api } from './api.js';
import PostActions from './PostActions.jsx';
import styled from '@emotion/styled';

const Entry = styled.article`
  border-top: 1px solid ${({ theme }) => theme.colors.wash};
  padding-block: ${({ theme }) => theme.spacing.small};
  overflow-wrap: anywhere;
  p {
    white-space: pre-wrap;
    font-family: ${({ theme }) => theme.fonts.reading};
  }
`;

/** Save the reaction before updating its count and pressed state. */
function Resonate({ post, session, onUpdate }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  /** Retry safely using the desired state and the server's current count. */
  async function toggle() {
    if (busy) return;
    setBusy(true);
    setError('');
    try {
      const result = await api('/posts/' + post.id + '/resonate', {
        method: post.resonated ? 'DELETE' : 'POST',
        token: session.csrf_token,
      });
      onUpdate(result);
    } catch (failure) {
      setError(failure.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <>
      <button
        type="button"
        aria-pressed={post.resonated}
        disabled={busy}
        onClick={toggle}
      >
        Resonate · {post.resonance_count}
      </button>
      {error && <p role="alert">{error}</p>}
    </>
  );
}

/** Render the first page and load older posts when the paging button comes into view. */
export default function Timeline({ session, onChange }) {
  const [posts, setPosts] = useState([]);
  const [cursor, setCursor] = useState(null);
  const [next, setNext] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [attempt, setAttempt] = useState(0);
  const more = useRef(null);
  const blocked = useRef(new Set());

  /** Remove every loaded post from the newly blocked account. */
  function hideUser(id) {
    blocked.current.add(id);
    setPosts((rows) => rows.filter((row) => Number(row.user_id) !== id));
    onChange?.();
  }

  useEffect(() => {
    const controller = new globalThis.AbortController();
    async function load() {
      setLoading(true);
      setError('');
      try {
        const url = '/ink/api/posts' + (cursor ? '?before_id=' + cursor : '');
        const response = await globalThis.fetch(url, {
          signal: controller.signal,
          cache: 'no-store',
        });
        if (!response.ok) throw new Error();
        const page = await response.json();
        if (!controller.signal.aborted) {
          const visible = page.posts.filter(
            (post) => !blocked.current.has(Number(post.user_id)),
          );
          setPosts((previous) =>
            cursor ? [...previous, ...visible] : visible,
          );
          setNext(page.next_before_id);
        }
      } catch {
        if (!controller.signal.aborted)
          setError('Could not load the timeline.');
      } finally {
        if (!controller.signal.aborted) setLoading(false);
      }
    }
    load();
    return () => controller.abort();
  }, [cursor, attempt]);

  useEffect(() => {
    if (
      !more.current ||
      !next ||
      loading ||
      error ||
      !globalThis.IntersectionObserver
    )
      return;
    const observer = new globalThis.IntersectionObserver(([entry]) => {
      if (entry.isIntersecting) setCursor(next);
    });
    observer.observe(more.current);
    return () => observer.disconnect();
  }, [next, loading, error]);

  return (
    <section aria-label="Timeline">
      <h2>Timeline</h2>
      {posts.map((post) => (
        <Entry key={post.id}>
          <strong>{post.username}</strong>{' '}
          <time dateTime={post.created_at.replace(' ', 'T') + '+08:00'}>
            {post.created_at} HKT
          </time>
          {post.updated_at && <small> (edited)</small>}
          <p>{post.body}</p>
          <Resonate
            post={post}
            session={session}
            onUpdate={(result) =>
              setPosts((rows) =>
                rows.map((row) =>
                  row.id === post.id ? { ...row, ...result } : row,
                ),
              )
            }
          />
          {post.username !== session.user.username && (
            <SafetyActions
              session={session}
              userId={post.user_id}
              postId={post.id}
              onChange={hideUser}
            />
          )}
          {post.username === session.user.username && (
            <PostActions
              post={post}
              csrfToken={session.csrf_token}
              onEdit={(body) =>
                setPosts((rows) =>
                  rows.map((row) =>
                    row.id === post.id
                      ? { ...row, body, updated_at: true }
                      : row,
                  ),
                )
              }
              onDelete={() =>
                setPosts((rows) => rows.filter((row) => row.id !== post.id))
              }
            />
          )}
        </Entry>
      ))}
      {loading && <p role="status">Loading posts…</p>}
      {error && (
        <>
          <p role="status">{error}</p>
          <button onClick={() => setAttempt((n) => n + 1)}>Retry</button>
        </>
      )}
      {!loading && !error && posts.length === 0 && <p>No posts yet.</p>}
      {!loading && !error && next && (
        <button ref={more} onClick={() => setCursor(next)}>
          Load older posts
        </button>
      )}
    </section>
  );
}
