import http from 'k6/http';

export const options = {
  vus: 1,
  iterations: 1,
};

const baseUrl = __ENV.BASE_URL || 'http://127.0.0.1:8001';
const maxAttempts = Number(__ENV.MAX_ATTEMPTS || 25);

function csrf(html) {
  const match = html.match(/<input[^>]*name=["']_token["'][^>]*value=["']([^"']+)["']/i);
  if (!match) throw new Error('Login form token not found.');
  return match[1];
}

export default function () {
  if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(baseUrl)) {
    throw new Error('This script is local-only. Use BASE_URL=http://127.0.0.1:8001.');
  }

  const loginPage = http.get(`${baseUrl}/login`, { redirects: 0 });
  console.log(`GET /login: HTTP ${loginPage.status}`);
  if (loginPage.status !== 200) throw new Error('Local login page unavailable.');

  const token = csrf(loginPage.body);

  if (!Number.isInteger(maxAttempts) || maxAttempts < 1) {
    throw new Error('MAX_ATTEMPTS must be a positive whole number.');
  }

  for (let attempt = 1; attempt <= maxAttempts; attempt++) {
    // A valid email with an empty password causes validation 422, not a
    // failed-password event. The JSON header makes Laravel return 422 rather
    // than the normal browser redirect, while the request still counts toward
    // the login request limiter.
    const response = http.post(`${baseUrl}/login`, {
      _token: token,
      email: 'validation@example.test',
      password: '',
    }, {
      redirects: 0,
      headers: { Accept: 'application/json' },
    });

    const retryAfter = response.headers['Retry-After'] || 'not returned';
    console.log(`POST /login ${attempt}: HTTP ${response.status} (Retry-After: ${retryAfter})`);

    if (response.status === 429) {
      console.log(`Login request limiter responded on request ${attempt}.`);
      return;
    }
    if (response.status >= 500) {
      throw new Error(`Server error ${response.status}; stopping.`);
    }
  }

  throw new Error(`No login request rate limit within ${maxAttempts} submissions.`);
}
