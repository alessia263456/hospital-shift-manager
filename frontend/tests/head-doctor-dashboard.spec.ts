import { expect, test } from '@playwright/test'
import { mkdirSync } from 'node:fs'
import { resolve } from 'node:path'

async function signInAsHeadDoctor(page: import('@playwright/test').Page) {
  let authenticated = false
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/login', (route) => { authenticated = true; return route.fulfill({ status: 204 }) })
  await page.route('**/api/user', (route) => route.fulfill(authenticated ? { status: 200, contentType: 'application/json', body: JSON.stringify({ data: { id: 2, name: 'Mihai Doctor', email: 'doctor@spital.ro', application_role: 'head_doctor' } }) } : { status: 401, contentType: 'application/json', body: JSON.stringify({ message: 'Unauthenticated.' }) }))
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('doctor@spital.ro')
  await page.getByLabel('Parolă', { exact: true }).fill('test-password')
  await page.getByRole('button', { name: 'Autentificare' }).click()
}

test('Head Doctor dashboard keeps the timesheet integration explicitly unavailable and opens published roster', async ({ page }) => {
  await signInAsHeadDoctor(page)
  await expect(page.getByRole('heading', { name: 'Pontajul lunar' })).toBeVisible()
  await expect(page.getByText(/nu este disponibilă încă/i)).toBeVisible()
  await expect(page.getByRole('button', { name: /revizuiește pontajul/i })).toHaveCount(0)
  await page.route('**/api/shifts?month=*', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [], meta: { calendar: [] } }) }))
  await page.route('**/api/rosters?month=*', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: { status: 'unpublished', assignments: [] } }) }))
  await page.getByRole('main').getByRole('button', { name: 'Graficul secției' }).click()
  await expect(page.getByRole('heading', { name: 'Calendarul secției' })).toBeVisible()
  await expect(page.getByRole('tab', { name: 'Calendar personal' })).toHaveCount(0)
})

test('Head Doctor can navigate to the read-only staff directory', async ({ page }) => {
  await signInAsHeadDoctor(page)
  await page.route('**/api/employees', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) }))
  await page.route('**/api/professional-roles', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) }))
  await page.route('**/api/qualifications', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) }))
  await page.getByRole('button', { name: 'Personalul secției' }).click()
  await expect(page.getByRole('heading', { name: 'Personal', exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Adaugă angajat' })).toHaveCount(0)
})

test('capture Head Doctor dashboard at supported widths in light and dark themes', async ({ page }) => {
  test.setTimeout(90_000)
  const output = process.env.DESIGN_SCREENSHOT_DIR ?? resolve(process.cwd(), '../docs/design/screens/implementation')
  mkdirSync(output, { recursive: true })
  await signInAsHeadDoctor(page)
  await expect(page.getByRole('heading', { name: 'Pontajul lunar' })).toBeVisible()
  for (const width of [320, 390, 430, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: width < 500 ? 844 : 900 })
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    for (const theme of ['light', 'dark']) {
      await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
      const capturePath = width === 320 || width === 430
        ? resolve('/tmp/p47-responsive-captures', `DS-006.${theme}.${width}.png`)
        : resolve(output, `DS-006.${theme}.${width}.png`)
      if (width === 320 || width === 430) mkdirSync('/tmp/p47-responsive-captures', { recursive: true })
      await page.screenshot({ path: capturePath, fullPage: true })
    }
  }
})
