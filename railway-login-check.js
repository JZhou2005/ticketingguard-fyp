import http from 'k6/http';

export const options = { vus: 1, iterations: 1};

const baseUrl = __ENV.BASE_URL || 'http://127.0.0.1:8001';

export default function () {
  const page = http.get(`${baseUrl}/login`, { redirects: 0 });
  console.log(`GET /login: HTTP ${page.status}`);

  if (page.status !== 200) return;

  const token = page.body.match(
    /<input[^>]*name=["']_token["'][^>]*value=["']([^"']+)["']/i
  );
  if (!token) throw new Error('Login form token not found.');

  for (let attempt = 1; attempt <= 12; attempt++) {
    const response = http.post(`${baseUrl}/login`, {
      _token: token[1],
      email: 'attacker@example.test',
      password: 'wrong-local-password',
    }, { redirects: 0 });

    console.log(`POST /login ${attempt}: HTTP ${response.status}`);

    if (response.status === 429 || response.status === 403) {
      console.log('Protection responded; stopping the test.');
      return;
    }
    if (response.status >= 500) {
      throw new Error('Server error; stopping the test.');
    }
  }

  console.log('No protection response within 12 submissions.');
}