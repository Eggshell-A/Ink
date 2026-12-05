// Start React and provide the shared theme to the application.
import { ThemeProvider } from '@emotion/react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Route, Routes } from 'react-router-dom';
import App from './App.jsx';
import GlobalStyles from './theme/GlobalStyles.jsx';
import theme from './theme/theme.js';

createRoot(document.getElementById('root')).render(
  <ThemeProvider theme={theme}>
    <GlobalStyles />
    <BrowserRouter basename="/ink">
      <Routes>
        <Route path="/" element={<App />} />
        <Route path="/login" element={<App />} />
        <Route path="/register" element={<App />} />
        <Route path="/phase0-check" element={<App />} />
      </Routes>
    </BrowserRouter>
  </ThemeProvider>,
);
