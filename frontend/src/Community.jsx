// Navigate between the timeline, private profile and community features.
import { useCallback, useEffect, useState } from 'react';
import { NavLink, useLocation } from 'react-router-dom';
import styled from '@emotion/styled';
import { api } from './api.js';
import Activity from './Activity.jsx';
import Daily from './Daily.jsx';
import InkLines from './InkLines.jsx';
import Matching from './Matching.jsx';
import PostComposer from './PostComposer.jsx';
import Timeline from './Timeline.jsx';

const destinations = [
  ['/', 'Timeline'],
  ['/discover', 'Discover'],
  ['/inbox', 'Inbox'],
  ['/matches', 'Matches'],
  ['/daily', 'Daily Ink'],
  ['/activity', 'Activity'],
  ['/profile', 'Profile'],
];
const Shell = styled.div`
  min-width: 0;
  overflow-wrap: anywhere;
  button,
  textarea,
  input,
  select {
    max-width: 100%;
  }
  @media (max-width: 719px) {
    padding-bottom: calc(8rem + env(safe-area-inset-bottom));
  }
`;
const Navigation = styled.nav`
  display: flex;
  flex-wrap: wrap;
  gap: 0 0.65rem;
  border-block: 1px solid ${({ theme }) => theme.colors.wash};
  margin-bottom: ${({ theme }) => theme.spacing.small};
  background: ${({ theme }) => theme.colors.paper};
  a {
    text-decoration: none;
  }
  a[aria-current='page'] {
    font-weight: bold;
    text-decoration: underline;
  }
  @media (max-width: 719px) {
    position: fixed;
    z-index: 2;
    inset: auto 0 0;
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0;
    margin: 0;
    padding-bottom: env(safe-area-inset-bottom);
    a {
      justify-content: center;
      font-size: 0.875rem;
    }
  }
`;

/** Mount only the current view so private data is released when the user navigates away. */
export default function Community({ session }) {
  const { pathname } = useLocation();
  const section = pathname.replace(/^\//, '');
  const [version, setVersion] = useState(0);
  const [unread, setUnread] = useState(0);
  const changed = useCallback(() => setVersion((v) => v + 1), []);
  useEffect(() => {
    let current = true;
    async function refresh() {
      if (document.hidden) return;
      try {
        const data = await api('/notifications');
        if (current) setUnread(data.unread_count);
      } catch {
        /* Activity displays its own retry action. */
      }
    }
    refresh();
    const timer = globalThis.setInterval(refresh, 60000);
    document.addEventListener('visibilitychange', refresh);
    return () => {
      current = false;
      globalThis.clearInterval(timer);
      document.removeEventListener('visibilitychange', refresh);
    };
  }, [session.user.id, section, version]);
  return (
    <Shell>
      <Navigation aria-label="Ink navigation">
        {destinations.map(([path, name]) => (
          <NavLink key={path} end to={path}>
            {name}
            {path === '/activity' && unread > 0 ? ' (' + unread + ')' : ''}
          </NavLink>
        ))}
      </Navigation>
      {section === 'profile' ? (
        <InkLines csrfToken={session.csrf_token} />
      ) : section === 'daily' ? (
        <Daily session={session} onChange={changed} />
      ) : section === 'activity' ? (
        <Activity session={session} onChange={changed} />
      ) : ['discover', 'inbox', 'matches'].includes(section) ? (
        <Matching
          key={section}
          section={section}
          session={session}
          onChange={changed}
        />
      ) : (
        <>
          <PostComposer csrfToken={session.csrf_token} onPublished={changed} />
          <Timeline key={version} session={session} onChange={changed} />
        </>
      )}
    </Shell>
  );
}
