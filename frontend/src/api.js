// All feature requests stay on the same origin and carry the current session cookie.
export async function api(path, { method = 'GET', body, token, signal } = {}) {
  const headers = { Accept: 'application/json' };
  if (token) headers['X-CSRF-Token'] = token;
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  const response = await globalThis.fetch('/ink/api' + path, {
    method,
    headers,
    signal,
    cache: 'no-store',
    body: body === undefined ? undefined : JSON.stringify(body),
  });
  const result = await response.json();
  if (!response.ok) {
    const error = new Error(
      result.error || 'The request could not be completed.',
    );
    error.status = response.status;
    throw error;
  }
  return result;
}
