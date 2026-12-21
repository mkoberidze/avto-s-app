import '@testing-library/jest-dom/vitest';
import { cleanup } from '@testing-library/react';
import axios from 'axios';
import { afterAll, afterEach, beforeAll } from 'vitest';
import { server } from './server.js';

beforeAll(() => {
    server.listen({ onUnhandledRequest: 'error' });
});

afterEach(() => {
    cleanup();
    server.resetHandlers();
    server.requests.length = 0;
    localStorage.clear();
    sessionStorage.clear();
    delete axios.defaults.headers.common.Authorization;
    window.history.replaceState(null, '', '/');
});

afterAll(() => server.close());
