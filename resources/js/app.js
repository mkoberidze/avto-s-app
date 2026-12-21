import React from 'react';
import { createRoot } from 'react-dom/client';
import App from './app/App.jsx';

const container = document.getElementById('react-root');
if (container) {
    createRoot(container).render(
        React.createElement(React.StrictMode, null, React.createElement(App))
    );
}
