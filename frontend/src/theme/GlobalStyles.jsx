// Apply the shared page defaults using the Emotion theme.
import { Global, css, useTheme } from '@emotion/react';

/** Set the background, text and basic layout for every page. */
export default function GlobalStyles() {
  const theme = useTheme();

  return (
    <Global
      styles={css`
        *,
        *::before,
        *::after {
          box-sizing: border-box;
        }

        body {
          margin: 0;
          background: ${theme.colors.paper};
          color: ${theme.colors.ink};
          font-family: ${theme.fonts.interface};
        }

        ::selection {
          background: ${theme.colors.wash};
        }
      `}
    />
  );
}
