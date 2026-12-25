import { expect, test, type Page } from '@playwright/test'
import { resolve } from 'node:path'

async function openHome(page: Page, failRequests = false) {
  let signedIn = false
  const month = new Date().toLocaleDateString('sv-SE').slice(0, 7)
  const today = new Date().toLocaleDateString('sv-SE')
  const attendanceCalls: { path: string; assignment_id?: number }[] = []
  await page.route('**/api/user', (route) => route.fulfill({ status: signedIn ? 200 : 401, json: signedIn ? { data: { id: 2, employee_id: 7, name: 'Elena Popescu', email: 'nurse@example.test', application_role: 'head_nurse' } } : { message: 'Unauthenticated.' } }))
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/login', async (route) => { signedIn = true; await route.fulfill({ status: 204 }) })
  await page.route('**/api/shifts?month=*', (route) => route.fulfill({ json: { data: [{ id: 51, roster_date: today, shift_code: 'weekday_morning', shift_name: 'Tură de zi', starts_local: '07:00:00', ends_local: '15:00:00' }] } }))
  await page.route('**/api/rosters?month=*', (route) => route.fulfill({ json: { data: { status: 'published', assignments: [{ occurrence_id: 51, employee_id: 7, employee_name: 'Elena Popescu', professional_role: 'Asistentă șefă' }], vacancies: [] } } }))
  await page.route('**/api/marketplace/requests?view=review', (route) => failRequests ? route.fulfill({ status: 503, json: { message: 'Serviciul nu este disponibil.' } }) : route.fulfill({ json: { data: [{ id: 'request-1', kind: 'named_swap', state: 'pending_approval' }] } }))
  await page.route('**/api/attendance?month=*', (route) => route.fulfill({ json: { month, data: [{ employee: { id: 7, name: 'Elena Popescu' }, assignment: { id: 51, roster_date: today, shift: 'Tură de zi', starts_at: `${today}T07:00:00+02:00`, ends_at: `${today}T15:00:00+02:00` }, attendance: null, status: 'awaiting_clock_in' }, { employee: { id: 9, name: 'Mara Ionescu' }, assignment: { id: 52, roster_date: today, shift: 'Tură de zi', starts_at: `${today}T07:00:00+02:00`, ends_at: `${today}T15:00:00+02:00` }, attendance: { clock_out_estimated: true, verified: false }, status: 'requires_verification' }] } }))
  await page.route('**/api/attendance/clock-*', async (route) => { const body = route.request().postDataJSON() as { assignment_id?: number; code?: string }; attendanceCalls.push({ path: new URL(route.request().url()).pathname, assignment_id: body.assignment_id }); if (body.code === '111111') return route.fulfill({ status: 422, json: { message: 'Codul de prezență este invalid sau a expirat.' } }); await route.fulfill({ status: route.request().url().endsWith('clock-in') ? 201 : 200, json: { data: { id: 9, clocked_in_at: new Date().toISOString(), clocked_out_at: new Date().toISOString() } } }) })
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('nurse@example.test')
  await page.getByLabel('Parolă', { exact: true }).fill('password')
  await page.getByRole('button', { name: 'Autentificare' }).click()
  return attendanceCalls
}

test('Head Nurse dashboard keeps department review separate from personal clock-in/out', async ({ page }) => {
  const codeReads: string[] = []
  page.on('request', (request) => { if (new URL(request.url()).pathname === '/api/attendance/code') codeReads.push(request.url()) })
  const attendanceCalls = await openHome(page)
  await expect(page.getByRole('heading', { name: /Bună, Elena/ })).toBeVisible()
  for (const width of [390, 768, 1440]) {
    await page.setViewportSize({ width, height: width === 390 ? 844 : 1000 })
    if (width <= 820) {
      await expect(page.locator('.head-home-hero')).toHaveCSS('min-height', '416px')
      const stackColumns = await page.locator('.head-home-stack').evaluate((element) => getComputedStyle(element).gridTemplateColumns.split(' ').length)
      expect(stackColumns).toBe(1)
      await expect(page.locator('.desktop-sidebar')).toBeHidden()
      await expect(page.locator('.mobile-bottom-nav')).toBeVisible()
    }
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
      await page.waitForTimeout(100)
      await page.screenshot({ path: resolve(process.env.SCREENSHOT_DIR ?? resolve(process.cwd(), '../docs/design/screens/implementation'), `DS-004.head-nurse.${width}.${theme}.png`), fullPage: true })
    }
  }
  await expect(page.getByRole('heading', { name: 'Prezențe de verificat' })).toBeVisible()
  await expect(page.locator('.head-home-lavender > p').first()).toHaveText('1')
  await expect(page.getByText('Revizuirea detaliată nu este disponibilă încă.')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Înregistrează intrarea' })).toBeVisible()
  await page.getByRole('button', { name: 'Înregistrează intrarea' }).click()
  await page.getByLabel('Cod numeric').fill('111111')
  await page.getByRole('button', { name: 'Confirmă' }).click()
  await expect(page.getByRole('status')).toContainText('invalid sau a expirat')
  await page.getByLabel('Cod numeric').fill('827364')
  await page.getByRole('button', { name: 'Confirmă' }).click()
  await expect(page.getByRole('status')).toContainText('intrare a fost înregistrată')
  await page.getByRole('button', { name: 'Înregistrează ieșirea' }).click()
  await page.getByLabel('Cod numeric').fill('827364')
  await page.getByRole('button', { name: 'Confirmă' }).click()
  await expect(page.getByRole('status')).toContainText('ieșire a fost înregistrată')
  expect(attendanceCalls).toEqual([{ path: '/api/attendance/clock-in', assignment_id: 51 }, { path: '/api/attendance/clock-in', assignment_id: 51 }, { path: '/api/attendance/clock-out', assignment_id: 51 }])
  expect(codeReads).toEqual([])
})

test('Head Nurse dashboard keeps roster data visible when marketplace requests fail', async ({ page }) => {
  await openHome(page, true)
  await expect(page.getByRole('heading', { name: /Bună, Elena/ })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Grafic publicat' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Acoperirea de azi' })).toBeVisible()
  await expect(page.locator('.head-home-honey')).toContainText('nu au putut fi încărcate')
})
