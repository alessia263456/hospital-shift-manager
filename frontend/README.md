See the [root README](../README.md) for setup and development commands.

## Production authentication acceptance

After an authorized deployment, provide `E2E_BASE_URL` and the protected environment variables `E2E_EMPLOYEE_EMAIL`, `E2E_EMPLOYEE_PASSWORD`, `E2E_HEAD_NURSE_EMAIL`, `E2E_HEAD_NURSE_PASSWORD`, `E2E_HEAD_DOCTOR_EMAIL`, `E2E_HEAD_DOCTOR_PASSWORD`, `E2E_ADMIN_EMAIL` and `E2E_ADMIN_PASSWORD`, then run `npm run test:production`. The Chromium suite checks anonymous denial, sign-in, role navigation, session refresh after reload and logout for each account. It skips roles whose variables are absent. Do not write credential values to files or logs.
