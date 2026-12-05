// Present the Ink identity and account controls.
import styled from '@emotion/styled';

import AuthPanel from './AuthPanel.jsx';

const Page = styled.main`
  min-height: 100vh;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  place-items: start center;
  padding: ${({ theme }) => theme.spacing.medium} clamp(1rem, 4vw, 2rem);
`;

const Welcome = styled.section`
  width: min(100%, 40rem);
  text-align: center;
`;

const Seal = styled.div`
  display: grid;
  place-items: center;
  width: 4.5rem;
  height: 4.5rem;
  margin: 0 auto ${({ theme }) => theme.spacing.medium};
  border: 1px solid ${({ theme }) => theme.colors.seal};
  border-radius: ${({ theme }) => theme.radii.seal};
  color: ${({ theme }) => theme.colors.seal};
  font: italic 2.5rem ${({ theme }) => theme.fonts.reading};
`;

const Title = styled.h1`
  margin: 0;
  font: 3.5rem ${({ theme }) => theme.fonts.reading};
`;

const Tagline = styled.p`
  margin: ${({ theme }) => theme.spacing.small} 0 0;
  font: 1.125rem ${({ theme }) => theme.fonts.reading};
`;

/** Render the application entry point. */
export default function App() {
  return (
    <Page>
      <Welcome>
        <Seal aria-hidden="true">I</Seal>
        <Title>Ink</Title>
        <Tagline>Read the words first.</Tagline>
        <AuthPanel />
      </Welcome>
    </Page>
  );
}
