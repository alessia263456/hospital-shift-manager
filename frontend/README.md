See the [root README](../README.md) for setup and development commands.

## Production authentication acceptance

After an authorized deployment, run `npm run test:production` from this directory on a trusted workstation with `E2E_BASE_URL` and the four role-specific `E2E_*_EMAIL` / `E2E_*_PASSWORD` pairs set in the process environment. The Chromium suite checks anonymous denial, sign-in, role navigation, session refresh after reload and logout for each account. It also checks that all four roles have the expected read access to Slice 3 endpoints; as Head Nurse it checks the five fixed patterns and intervals, roster and closure reads, and opens both configuration dialogs without saving. The test issues only GET requests to the Slice 3 API; a roster read may fill the existing year-based holiday cache. It does not create, edit or delete staff, shifts, configurations or closures.

For temporary production testing, follow the existing administrator-SSH provisioning commands in `docs/DEPLOY.md`, using fictional identities such as `p47-e2e-employee@example.invalid`, `p47-e2e-head-nurse@example.invalid`, `p47-e2e-head-doctor@example.invalid` and `p47-e2e-admin@example.invalid`. Generate unique passwords with a password manager and enter them only at the provisioner's hidden password prompts. Store them in a password manager only for the test window. Supply them locally to `npm run test:production`; do not add them as repository or organization secrets, and never run a workflow with production credentials on a pull request. Read the values with terminal prompts that do not echo, export them only in the trusted local shell, then `unset` them after the run. The suite skips any role without all required variables.

For example, after provisioning the accounts, from `frontend/` in a trusted local terminal:

```sh
export E2E_BASE_URL='https://grafic-smart.me'
read -r -p 'Employee test email: ' E2E_EMPLOYEE_EMAIL
read -r -s -p 'Employee test password: ' E2E_EMPLOYEE_PASSWORD; printf '\n'
read -r -p 'Head Nurse test email: ' E2E_HEAD_NURSE_EMAIL
read -r -s -p 'Head Nurse test password: ' E2E_HEAD_NURSE_PASSWORD; printf '\n'
read -r -p 'Head Doctor test email: ' E2E_HEAD_DOCTOR_EMAIL
read -r -s -p 'Head Doctor test password: ' E2E_HEAD_DOCTOR_PASSWORD; printf '\n'
read -r -p 'Admin test email: ' E2E_ADMIN_EMAIL
read -r -s -p 'Admin test password: ' E2E_ADMIN_PASSWORD; printf '\n'
export E2E_EMPLOYEE_EMAIL E2E_EMPLOYEE_PASSWORD E2E_HEAD_NURSE_EMAIL E2E_HEAD_NURSE_PASSWORD
export E2E_HEAD_DOCTOR_EMAIL E2E_HEAD_DOCTOR_PASSWORD E2E_ADMIN_EMAIL E2E_ADMIN_PASSWORD
npm run test:production
unset E2E_BASE_URL E2E_EMPLOYEE_EMAIL E2E_EMPLOYEE_PASSWORD E2E_HEAD_NURSE_EMAIL E2E_HEAD_NURSE_PASSWORD
unset E2E_HEAD_DOCTOR_EMAIL E2E_HEAD_DOCTOR_PASSWORD E2E_ADMIN_EMAIL E2E_ADMIN_PASSWORD
```

After acceptance, return to Lightsail browser SSH and use the production `docker compose ... exec backend php artisan tinker` command documented in `docs/DEPLOY.md`. Delete only the four exact fictional accounts and their session rows. First verify that none has an `employees` row; stop and investigate if one does. The acceptance suite itself creates no employee or schedule rows. Then unset local `E2E_*` variables and remove the temporary passwords from the password manager. The four provisioning commands can be run again later with new passwords.
