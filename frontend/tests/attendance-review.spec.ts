import { expect, test, type Page } from '@playwright/test'
import { mkdirSync } from 'node:fs'
import { resolve } from 'node:path'

const month = '2026-12'
const rosterDay = '2026-12-19'

async function openReview(page: Page) {
  let signedIn = false
  const mutations: { method: string; url: string; body: Record<string, unknown> }[] = []
  const rows = [
    { employee: { id: 8, name: 'Mara Ionescu', professional_role: 'Asistentă medicală' }, assignment: { id: 801, roster_version: 3, roster_date: rosterDay, shift: 'Tură de zi', starts_at: `${rosterDay}T07:00:00+02:00`, ends_at: `${rosterDay}T15:00:00+02:00` }, attendance: { id: 91, employee_id: 8, clocked_in_at: `${rosterDay}T07:03:00+02:00`, clocked_out_at: `${rosterDay}T15:00:00+02:00`, clock_out_estimated: true, verified: false, version: 1, corrections: [] }, absence: null, status: 'requires_verification' },
    { employee: { id: 9, name: 'Ana Popescu', professional_role: 'Asistentă medicală' }, assignment: { id: 802, roster_version: 3, roster_date: rosterDay, shift: 'Tură de noapte', starts_at: `${rosterDay}T23:00:00+02:00`, ends_at: '2026-12-20T07:00:00+02:00' }, attendance: null, absence: null, status: 'not_recorded' },
  ]
  await page.clock.install({ time: new Date('2026-12-26T12:00:00+02:00') })
  await page.route('**/api/user', (route) => route.fulfill({ status: signedIn ? 200 : 401, json: signedIn ? { data: { id: 2, employee_id: 7, name: 'Elena Popescu', email: 'nurse@example.test', application_role: 'head_nurse' } } : { message: 'Unauthenticated.' } }))
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/login', async (route) => { signedIn = true; await route.fulfill({ status: 204 }) })
  await page.route('**/api/shifts?month=*', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/rosters?month=*', (route) => route.fulfill({ json: { data: { status: 'published', assignments: [], vacancies: [] } } }))
  await page.route('**/api/marketplace/requests?view=review', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/attendance?month=*', (route) => route.fulfill({ json: { month, data: rows } }))
  await page.route('**/api/absences?month=*', (route) => route.fulfill({ json: { data: [
    { id: 31, employee_id: 8, version: 1, days: [{ id: 3101, date: '2026-12-01', classification: 'CO', version: 1, status: 'active' }, { id: 3102, date: '2026-12-02', classification: 'CO', version: 1, status: 'active' }, { id: 3103, date: '2026-12-03', classification: 'CM', version: 1, status: 'active' }, { id: 3104, date: '2026-12-04', classification: 'E', version: 1, status: 'active' }, { id: 3105, date: '2026-12-05', classification: 'E', version: 1, status: 'active' }, { id: 3106, date: '2026-12-06', classification: 'Ab.', version: 1, status: 'active' }], assignments: [] },
    { id: 32, employee_id: 9, version: 1, days: [{ id: 3201, date: '2026-12-05', classification: 'CO', version: 1, status: 'active' }], assignments: [] },
  ] } }))
  await page.route('**/api/roster-inputs?month=*', (route) => route.fulfill({ json: { data: ['2026-12-05', '2026-12-06', '2026-12-07', '2026-12-08', '2026-12-09'].map((date) => ({ employee_id: 9, date, mark: 'C' })) } }))
  await page.route('**/api/employees', (route) => route.fulfill({ json: { data: rows.map((row) => ({ id: row.employee.id, name: row.employee.name, professional_role: { name: row.employee.professional_role } })) } }))
  await page.route('**/api/attendance/manual', async (route) => {
    mutations.push({ method: route.request().method(), url: new URL(route.request().url()).pathname, body: route.request().postDataJSON() as Record<string, unknown> })
    await route.fulfill({ status: 201, json: { data: { id: 92 } } })
  })
  await page.route('**/api/attendance/91', async (route) => {
    mutations.push({ method: route.request().method(), url: new URL(route.request().url()).pathname, body: route.request().postDataJSON() as Record<string, unknown> })
    await route.fulfill({ json: { data: { id: 91 } } })
  })
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('nurse@example.test')
  await page.getByLabel('Parolă', { exact: true }).fill('password')
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await expect(page.locator('.head-home')).toBeVisible()
  await page.getByRole('link', { name: 'Prezență', exact: true }).first().click()
  await expect(page.getByRole('heading', { name: 'Prezență', exact: true })).toBeVisible()
  await expect(page.locator('.attendance-review-header .attendance-review-eyebrow')).toHaveCount(0)
  await expect(page.getByRole('button', { name: /Mara Ionescu/ })).toBeVisible()
  return mutations
}

test('Head Nurse reviews monthly records and preserves manual verification through the existing API', async ({ page }) => {
  const mutations = await openReview(page)
  await expect(page.locator('.attendance-summary-row').filter({ hasText: 'Mara Ionescu' })).toContainText('1 de verificat')
  await expect(page.locator('.attendance-summary-row').filter({ hasText: 'Mara Ionescu' })).toContainText('16:00')
  await expect(page.locator('.attendance-summary-row').filter({ hasText: 'Mara Ionescu' })).toContainText('8:00')
  await expect(page.locator('.attendance-summary-row').filter({ hasText: 'Mara Ionescu' }).locator('[data-label="Ab."]')).toHaveText('1')
  await expect(page.locator('.attendance-review-note')).toContainText('marcajele C')

  await page.getByRole('button', { name: /Mara Ionescu/ }).click()
  await expect(page.getByRole('heading', { name: 'Înregistrări zilnice' })).toBeVisible()
  await page.getByRole('button', { name: 'Corectează și verifică' }).click()
  await expect(page.getByRole('dialog', { name: 'Corectează pontajul' })).toBeVisible()
  await page.getByLabel('Verificată de asistenta șefă').check()
  await page.getByRole('button', { name: 'Salvează verificarea' }).click()
  await expect(page.locator('.attendance-review-feedback')).toContainText('Corecția a fost salvată')

  await page.getByRole('button', { name: /Înapoi la listă/ }).click()
  await page.getByRole('button', { name: /Ana Popescu/ }).click()
  await page.getByRole('button', { name: 'Introdu pontarea lipsă' }).click()
  await expect(page.getByRole('dialog', { name: 'Introdu pontarea lipsă' })).toBeVisible()
  await page.getByLabel('Intrare').fill('2026-12-19T23:04')
  await page.getByLabel('Ieșire').fill('2026-12-20T07:01')
  await page.getByLabel('Verificată de asistenta șefă').check()
  await page.getByRole('button', { name: 'Salvează verificarea' }).click()
  await expect(page.locator('.attendance-review-feedback')).toContainText('Pontarea a fost introdusă și verificată')

  expect(mutations.map(({ method, url }) => `${method} ${url}`)).toEqual(['PATCH /api/attendance/91', 'POST /api/attendance/manual'])
  expect(mutations[0].body).toMatchObject({ verified: true })
  expect(mutations[1].body).toMatchObject({ assignment_id: 802, verified: true })
})

test('Head Nurse can open the monthly attendance review from mobile navigation', async ({ page }) => {
  await openReview(page)
  await expect(page.locator('.attendance-review-header h1')).toHaveCSS('font-size', '28px')
  await page.setViewportSize({ width: 390, height: 844 })
  await expect(page.getByRole('navigation', { name: 'Navigare pe mobil' }).getByRole('link', { name: 'Prezență' })).toBeVisible()
  await expect(page.locator('.attendance-summary-list')).toBeVisible()
  await expect(page.locator('body')).toHaveJSProperty('scrollWidth', 390)
})

test('DS-011 review fixtures capture responsive light and dark states', async ({ page }) => {
  await openReview(page)
  for (const width of [320, 390, 430, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: width < 500 ? 844 : 1000 })
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
      const capturePath = width === 320 || width === 430
        ? resolve('/tmp/p47-responsive-captures', `DS-011.${theme}.${width}.png`)
        : resolve(process.env.SCREENSHOT_DIR ?? resolve(process.cwd(), '../docs/design/screens/implementation'), `DS-011.${theme}.${width}.png`)
      if (width === 320 || width === 430) mkdirSync('/tmp/p47-responsive-captures', { recursive: true })
      await page.screenshot({ path: capturePath, fullPage: true })
    }
  }
})
