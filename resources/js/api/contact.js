import { postJson } from './http.js';

export const sendContactMessage = (payload) => postJson('/contact', payload);
