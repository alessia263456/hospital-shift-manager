import { expect, test } from '@playwright/test'
import { mkdirSync } from 'node:fs'
import { resolve } from 'node:path'
import type { EmployeeProfile } from '../src/types'

const employee = (id: number, contracts: EmployeeProfile['contracts'] = []): EmployeeProfile => ({
  id, name: `Angajat ${id}`, email: `angajat${id}@spital.ro`, application_role: 'employee',
  professional_role: { id: 3, code: 'asistent-medical', name: 'Asistent medical' }, qualifications: [], contracts,
})

async function signInAsAdmin(page: import('@playwright/test').Page) {
  let authenticated = false
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/login', (route) => { authenticated = true; return route.fulfill({ status: 204 }) })
  await page.route('**/api/user', (route) => route.fulfill(authenticated ? { status: 200, contentType: 'application/json', body: JSON.stringify({ data: { id: 1, name: 'Alex Admin', email: 'admin@spital.ro', application_role: 'admin' } }) } : { status: 401, contentType: 'application/json', body: JSON.stringify({ message: 'Unauthenticated.' }) }))
  await page.route('**/api/employees', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [employee(1), employee(2, [{ id: 2, weekly_hours: '40.00', effective_from: '2026-01-01', effective_to: null }])] }) }))
  await page.route('**/api/attendance/code', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: { code: '827364', rotates_at: '2026-12-27T00:00:00+02:00' } }) }))
  await page.route('**/api/professional-roles', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) }))
  await page.route('**/api/qualifications', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) }))
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('admin@spital.ro')
  await page.getByLabel('Parolă', { exact: true }).fill('test-password')
  await page.getByRole('button', { name: 'Autentificare' }).click()
}

test('Admin dashboard uses returned staff and current-contract data and routes to management', async ({ page }) => {
  await signInAsAdmin(page)
  await expect(page.getByRole('heading', { name: '2 angajați' })).toBeVisible()
  await expect(page.getByText('1 angajat fără contract curent')).toBeVisible()
  await page.getByRole('button', { name: 'Gestionează personalul' }).click()
  await expect(page.getByRole('heading', { name: 'Personal', exact: true })).toBeVisible()
})

test('Admin dashboard reports loading and API failures without a fake zero count', async ({ page }) => {
  let authenticated = false
  let releaseEmployees!: () => void
  const employeeRequest = new Promise<void>((resolve) => { releaseEmployees = resolve })
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/login', (route) => { authenticated = true; return route.fulfill({ status: 204 }) })
  await page.route('**/api/user', (route) => route.fulfill(authenticated ? { status: 200, contentType: 'application/json', body: JSON.stringify({ data: { id: 1, name: 'Alex Admin', email: 'admin@spital.ro', application_role: 'admin' } }) } : { status: 401, contentType: 'application/json', body: JSON.stringify({ message: 'Unauthenticated.' }) }))
  await page.route('**/api/attendance/code', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: { code: '827364', rotates_at: '2026-12-27T00:00:00+02:00' } }) }))
  await page.route('**/api/employees', async (route) => { await employeeRequest; return route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'Unavailable' }) }) })
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('admin@spital.ro')
  await page.getByLabel('Parolă', { exact: true }).fill('test-password')
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await expect(page.getByRole('heading', { name: 'Se încarcă personalul…' })).toBeVisible()
  releaseEmployees()
  await expect(page.locator('.dashboard-error[role="alert"]')).toContainText('Personalul nu a putut fi încărcat')
  await expect(page.getByRole('heading', { name: /angajați/ })).toHaveCount(0)
  await expect(page.getByText(/fără contract curent/)).toHaveCount(0)
})

test('Admin dashboard renders an actual empty directory without an unsupported contract alert', async ({ page }) => {
  let authenticated = false
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/login', (route) => { authenticated = true; return route.fulfill({ status: 204 }) })
  await page.route('**/api/user', (route) => route.fulfill(authenticated ? { status: 200, contentType: 'application/json', body: JSON.stringify({ data: { id: 1, name: 'Alex Admin', email: 'admin@spital.ro', application_role: 'admin' } }) } : { status: 401, contentType: 'application/json', body: JSON.stringify({ message: 'Unauthenticated.' }) }))
  await page.route('**/api/attendance/code', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: { code: '827364', rotates_at: '2026-12-27T00:00:00+02:00' } }) }))
  await page.route('**/api/employees', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) }))
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('admin@spital.ro')
  await page.getByLabel('Parolă', { exact: true }).fill('test-password')
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await expect(page.getByRole('heading', { name: '0 angajați' })).toBeVisible()
  await expect(page.getByText(/fără contract curent/)).toHaveCount(0)
})

test('capture Admin dashboard at supported widths in light and dark themes', async ({ page }) => {
  test.setTimeout(90_000)
  const output = process.env.DESIGN_SCREENSHOT_DIR ?? resolve(process.cwd(), '../docs/design/screens/implementation')
  mkdirSync(output, { recursive: true })
  await signInAsAdmin(page)
  await expect(page.getByRole('heading', { name: '2 angajați' })).toBeVisible()
  for (const width of [320, 390, 430, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: width < 500 ? 844 : 900 })
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    for (const theme of ['light', 'dark']) {
      await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
      const capturePath = width === 320 || width === 430
        ? resolve('/tmp/p47-responsive-captures', `DS-005.${theme}.${width}.png`)
        : resolve(output, `DS-005.${theme}.${width}.png`)
      if (width === 320 || width === 430) mkdirSync('/tmp/p47-responsive-captures', { recursive: true })
      await page.screenshot({ path: capturePath, fullPage: true })
    }
  }
})
