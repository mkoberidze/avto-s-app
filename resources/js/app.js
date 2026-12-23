import React from 'react';
import { createRoot } from 'react-dom/client';
import App from './app/App.jsx';

// After a deploy, a tab still running the old build asks for chunks that no
// longer exist. Reload to get the new build, at most once a minute so a chunk
// that is really missing shows the error page instead of a reload loop.
const RELOADED_AT = 'sentra_chunk_reload_at';
window.addEventListener('vite:preloadError', (event) => {
    const last = Number(sessionStorage.getItem(RELOADED_AT)) || 0;
    if (Date.now() - last < 60_000) return;
    sessionStorage.setItem(RELOADED_AT, String(Date.now()));
    event.preventDefault();
    window.location.reload();
});

const container = document.getElementById('react-root');
if (container) {
    createRoot(container).render(
        React.createElement(React.StrictMode, null, React.createElement(App))
    );
}
