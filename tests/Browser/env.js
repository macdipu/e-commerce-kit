// Settings for running the browser tests against another site, such as your own demo server:
//   E2E_URL=https://demo.myshop.com E2E_ADMIN_PATH=office-7k E2E_STAFF_PASSWORD=... npx playwright test
// Only for sites in demo mode that you own: the tests place orders.
export const ADMIN = '/' + (process.env.E2E_ADMIN_PATH || 'admin');
export const STAFF_PASSWORD = process.env.E2E_STAFF_PASSWORD || 'demo-password';
