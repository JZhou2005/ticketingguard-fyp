import http from 'k6/http';
import { Counter } from 'k6/metrics';

const baseUrl = __ENV.BASE_URL || 'http://127.0.0.1:8001';
const maxAttempts = Number(__ENV.MAX_ATTEMPTS || 15);
const protectedCheckout = new Counter('checkout_429');

export const options = {
  vus: 1,
  iterations: 1,
  thresholds: { checkout_429: ['count>=1'] },
};

function csrf(html) {
  const match = html.match(/<input[^>]*name=["']_token["'][^>]*value=["']([^"']+)["']/i);
  if (!match) throw new Error('CSRF token not found.');
  return match[1];
}

export default function () {
  if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(baseUrl)) {
    throw new Error('This checkout rate-limit script is local-only. Use BASE_URL=http://127.0.0.1:8001.');
  }

  const password = __ENV.FYP_TEST_PASSWORD;
  if (!password) throw new Error('Demo customer password is missing.');
  if (!Number.isInteger(maxAttempts) || maxAttempts < 1) {
    throw new Error('MAX_ATTEMPTS must be a positive whole number.');
  }

  const loginPage = http.get(`${baseUrl}/login`, { redirects: 0 });
  console.log(`GET /login: HTTP ${loginPage.status}`);
  if (loginPage.status !== 200) throw new Error('Login page unavailable.');

  const login = http.post(`${baseUrl}/login`, {
    _token: csrf(loginPage.body),
    email: __ENV.FYP_TEST_EMAIL || 'user@fyp.test',
    password,
  }, { redirects: 0 });
  console.log(`Customer login: HTTP ${login.status}`);

  const cart = http.get(`${baseUrl}/cart`, { redirects: 0 });
  console.log(`GET /cart: HTTP ${cart.status}`);
  if (cart.status !== 200) {
    throw new Error('Customer is not signed in; checkout was not tested.');
  }

  const token = csrf(cart.body);
  for (let attempt = 1; attempt <= maxAttempts; attempt++) {
    const response = http.post(`${baseUrl}/checkout`, {
      _token: token,
      payment_method: '__invalid_rate_test__',
    }, { redirects: 0 });

    console.log(`POST /checkout ${attempt}: HTTP ${response.status}`);

    if (response.status === 429) {
      protectedCheckout.add(1);
      console.log('Checkout rate limit responded; stopping.');
      return;
    }
    if (response.status !== 302) {
      throw new Error(`Unexpected checkout response ${response.status}; stopping.`);
    }
  }
  throw new Error(`No checkout rate limit within ${maxAttempts} submissions.`);
}
