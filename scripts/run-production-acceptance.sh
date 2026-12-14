#!/usr/bin/env bash
set -euo pipefail
set +x

frontend_dir=$(cd "$(dirname "${BASH_SOURCE[0]}")/../frontend" && pwd)
cleanup_credentials() {
  unset E2E_BASE_URL \
    E2E_EMPLOYEE_EMAIL E2E_EMPLOYEE_PASSWORD \
    E2E_HEAD_NURSE_EMAIL E2E_HEAD_NURSE_PASSWORD \
    E2E_HEAD_DOCTOR_EMAIL E2E_HEAD_DOCTOR_PASSWORD \
    E2E_ADMIN_EMAIL E2E_ADMIN_PASSWORD
}
cleanup_credentials
trap cleanup_credentials EXIT HUP INT TERM

export E2E_BASE_URL=https://grafic-smart.me
E2E_EMPLOYEE_EMAIL=p47-e2e-employee@example.invalid
E2E_HEAD_NURSE_EMAIL=p47-e2e-head-nurse@example.invalid
E2E_HEAD_DOCTOR_EMAIL=p47-e2e-head-doctor@example.invalid
E2E_ADMIN_EMAIL=p47-e2e-admin@example.invalid

printf 'Enter each temporary account password. Input is hidden; values are not written to files.\n'
read -r -s -p 'Employee password: ' E2E_EMPLOYEE_PASSWORD; printf '\n'
read -r -s -p 'Head Nurse password: ' E2E_HEAD_NURSE_PASSWORD; printf '\n'
read -r -s -p 'Head Doctor password: ' E2E_HEAD_DOCTOR_PASSWORD; printf '\n'
read -r -s -p 'Admin password: ' E2E_ADMIN_PASSWORD; printf '\n'
export E2E_EMPLOYEE_EMAIL E2E_EMPLOYEE_PASSWORD \
  E2E_HEAD_NURSE_EMAIL E2E_HEAD_NURSE_PASSWORD \
  E2E_HEAD_DOCTOR_EMAIL E2E_HEAD_DOCTOR_PASSWORD \
  E2E_ADMIN_EMAIL E2E_ADMIN_PASSWORD

cd "$frontend_dir"
npm run test:production -- --workers=1
