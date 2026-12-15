import type { Answer } from './types';

// Every request goes to this plugin's own REST routes, signed with the dashboard's nonce.
// An answer always has ok and errors (contract 5.7), whatever the HTTP status.

const settings = () => window.smtApp;

async function send(method: 'GET' | 'POST', path: string, data?: Record<string, unknown>): Promise<Answer> {
  let url = settings().rest.replace(/\/$/, '') + path;
  const init: RequestInit = {
    method,
    credentials: 'same-origin',
    headers: { 'X-WP-Nonce': settings().nonce, Accept: 'application/json' },
  };
  if (method === 'GET' && data) {
    const query = new URLSearchParams();
    for (const [name, value] of Object.entries(data)) {
      if (value !== undefined && value !== null && value !== '') {
        query.set(name, String(value));
      }
    }
    const text = query.toString();
    if (text) {
      url += (url.includes('?') ? '&' : '?') + text;
    }
  }
  if (method === 'POST') {
    (init.headers as Record<string, string>)['Content-Type'] = 'application/json';
    init.body = JSON.stringify(data ?? {});
  }
  try {
    const response = await fetch(url, init);
    const body = (await response.json()) as Partial<Answer> & { message?: string; code?: string };
    if (typeof body.ok === 'boolean' && Array.isArray(body.errors)) {
      return body as Answer;
    }
    // WordPress itself refused the request (signed out, no right): its own error shape.
    return { ok: false, errors: [{ code: body.code ?? 'invalid', message: body.message ?? 'The website refused the request.' }] };
  } catch {
    return { ok: false, errors: [{ code: 'busy', message: 'The website did not answer. Check your connection and try again.' }] };
  }
}

export const get = (path: string, query?: Record<string, unknown>) => send('GET', path, query);
export const post = (path: string, body?: Record<string, unknown>) => send('POST', path, body);
export const firstError = (answer: Answer): string => answer.errors.map((error) => error.message).join(' ');
export const may = (right: string): boolean => settings().rights[right] === true;
export const app = settings;
