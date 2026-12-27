import { expect, test, type Page } from '@playwright/test'
import { mkdirSync } from 'node:fs'
import { resolve } from 'node:path'

test.use({ timezoneId: 'Europe/Bucharest' })

type Fixture = {
  date?: string
  time?: string
  shiftDate?: string
  starts?: string
  ends?: string
  clockedInAt?: string | null
  clockedOutAt?: string | null
  failRequests?: boolean
  delayReads?: boolean
  replacements?: { id: number; absence_id: number; absence_assignment_id: number; assignment_id: number; roster_date: string; shift_starts_at: string; status: string; version: number; current_position: number; current_offer: { id: number; candidate_name: string } | null; offers: unknown[]; absent_employee_name: string; shift_name: string; starts_local: string; ends_local: string }[]
}

async function openHome(page: Page, fixture: Fixture = {}) {
  const date = fixture.date ?? '2026-12-14'
  const month = date.slice(0, 7)
  const shiftDate = fixture.shiftDate ?? date
  const occurrenceId = 51
  const assignmentId = 951
  const starts = fixture.starts ?? '07:00:00'
  const ends = fixture.ends ?? '15:00:00'
  let signedIn = false
  let clockedInAt = fixture.clockedInAt ?? null
  let clockedOutAt = fixture.clockedOutAt ?? null
  const attendanceCalls: { path: string; assignment_id?: number }[] = []

  await page.clock.install({ time: new Date(`${date}T${fixture.time ?? '08:15:00'}+02:00`) })
  await page.route('**/api/user', (route) => route.fulfill({ status: signedIn ? 200 : 401, json: signedIn ? { data: { id: 2, employee_id: 7, name: 'Elena Popescu', email: 'nurse@example.test', application_role: 'head_nurse' } } : { message: 'Unauthenticated.' } }))
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/login', async (route) => { signedIn = true; await route.fulfill({ status: 204 }) })
  await page.route('**/api/shifts?month=*', (route) => route.fulfill({ json: { data: [{ id: occurrenceId, roster_date: shiftDate, shift_code: 'weekday_morning', shift_name: 'Tură de zi', starts_local: starts, ends_local: ends }] } }))
  await page.route('**/api/rosters?month=*', async (route) => { if (fixture.delayReads) await new Promise((resolve) => setTimeout(resolve, 500)); return route.fulfill({ json: { data: { status: 'published', assignments: [{ occurrence_id: occurrenceId, employee_id: 7, employee_name: 'Elena Popescu', professional_role: 'Asistentă șefă' }], vacancies: [] } } }) })
  await page.route('**/api/marketplace/requests?view=review', async (route) => { if (fixture.delayReads) await new Promise((resolve) => setTimeout(resolve, 500)); return fixture.failRequests ? route.fulfill({ status: 503, json: { message: 'Serviciul nu este disponibil.' } }) : route.fulfill({ json: { data: [{ id: 'request-1', kind: 'named_swap', state: 'pending_approval' }] } }) })
  await page.route('**/api/replacement-searches/overview', (route) => route.fulfill({ json: { data: fixture.replacements ?? [] } }))
  await page.route('**/api/attendance?month=*', async (route) => { if (fixture.delayReads) await new Promise((resolve) => setTimeout(resolve, 500)); return route.fulfill({ json: { month, data: [{ employee: { id: 7, name: 'Elena Popescu' }, assignment: { id: assignmentId, roster_date: shiftDate, shift: 'Tură de zi', starts_at: `${shiftDate}T${starts}+02:00`, ends_at: `${shiftDate}T${ends}+02:00` }, attendance: clockedInAt ? { clocked_in_at: clockedInAt, clocked_out_at: clockedOutAt } : null, status: clockedOutAt ? 'complete' : clockedInAt ? 'incomplete' : 'awaiting_clock_in' }, { employee: { id: 9, name: 'Mara Ionescu' }, assignment: { id: 952, roster_date: shiftDate, shift: 'Tură de zi', starts_at: `${shiftDate}T${starts}+02:00`, ends_at: `${shiftDate}T${ends}+02:00` }, attendance: { clock_out_estimated: true, verified: false }, status: 'requires_verification' }] } }) })
  await page.route('**/api/attendance/clock-*', async (route) => {
    const body = route.request().postDataJSON() as { assignment_id?: number; code?: string }
    attendanceCalls.push({ path: new URL(route.request().url()).pathname, assignment_id: body.assignment_id })
    if (body.code === '111111') return route.fulfill({ status: 422, json: { message: 'Codul de prezență este invalid sau a expirat.' } })
    if (route.request().url().endsWith('clock-in')) {
      clockedInAt = new Date().toISOString()
      return route.fulfill({ status: 201, json: { data: { id: 9, clocked_in_at: clockedInAt, clocked_out_at: null } } })
    }
    clockedOutAt = new Date().toISOString()
    return route.fulfill({ status: 200, json: { data: { id: 9, clocked_in_at: clockedInAt, clocked_out_at: clockedOutAt } } })
  })
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('nurse@example.test')
  await page.getByLabel('Parolă', { exact: true }).fill('password')
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await expect(page.locator('.head-home')).toBeVisible()
  await expect(page.locator('.head-home-hero')).not.toContainText('Se încarcă')
  return attendanceCalls
}

test('Head Nurse dashboard separates department review and eligible personal attendance actions', async ({ page }) => {
  const codeReads: string[] = []
  page.on('request', (request) => { if (new URL(request.url()).pathname === '/api/attendance/code') codeReads.push(request.url()) })
  const attendanceCalls = await openHome(page)
  await expect(page.getByRole('heading', { name: /Bună, Elena/ })).toBeVisible()
  await expect(page.locator('.head-home-welcome')).toContainText('Luni, 14 Decembrie')
  for (const width of [320, 390, 430, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: width < 500 ? 844 : 1000 })
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    if (width <= 820) {
      const [mainBounds, navigationBounds] = await Promise.all([page.locator('.desktop-main').boundingBox(), page.locator('.mobile-bottom-nav').boundingBox()])
      expect(mainBounds).not.toBeNull()
      expect(navigationBounds).not.toBeNull()
      expect(mainBounds!.y + mainBounds!.height).toBeLessThanOrEqual(navigationBounds!.y)
      await expect(page.locator('.head-home-hero')).toHaveCSS('min-height', '416px')
      const stackColumns = await page.locator('.head-home-stack').evaluate((element) => getComputedStyle(element).gridTemplateColumns.split(' ').length)
      expect(stackColumns).toBe(1)
      if (width <= 639) {
        const navColumns = await page.locator('.mobile-bottom-nav').evaluate((element) => getComputedStyle(element).gridTemplateColumns.split(' ').length)
        expect(navColumns).toBe(5)
        const navLabelsFit = await page.locator('.mobile-bottom-nav .mobile-nav-link > span:last-child').evaluateAll((labels) => labels.every((label) => {
          const range = document.createRange()
          range.selectNodeContents(label)
          const bounds = range.getBoundingClientRect()
          return bounds.left >= 0 && bounds.right <= window.innerWidth
        }))
        expect(navLabelsFit).toBe(true)
      }
      await expect(page.locator('.desktop-sidebar')).toBeHidden()
      await expect(page.locator('.mobile-bottom-nav')).toBeVisible()
    }
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
      const capturePath = width === 320 || width === 430
        ? resolve('/tmp/p47-responsive-captures', `DS-004.head-nurse.${width}.${theme}.png`)
        : resolve(process.env.SCREENSHOT_DIR ?? resolve(process.cwd(), '../docs/design/screens/implementation'), `DS-004.head-nurse.${width}.${theme}.png`)
      if (width === 320 || width === 430) mkdirSync('/tmp/p47-responsive-captures', { recursive: true })
      await page.screenshot({ path: capturePath, fullPage: true })
    }
  }
  await expect(page.getByRole('heading', { name: 'Prezențe de verificat' })).toBeVisible()
  await expect(page.locator('.head-home-lavender > p').first()).toHaveText('1')
  await expect(page.getByText('Revizuirea detaliată nu este disponibilă încă.')).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Grafic publicat' })).toHaveCount(1)
  await expect(page.getByRole('button', { name: 'Înregistrează intrarea' })).toBeVisible()
  await page.getByRole('button', { name: 'Înregistrează intrarea' }).click()
  await expect(page.locator('.head-attendance-dialog')).toBeVisible()
  await expect(page.locator('.head-attendance-dialog')).toHaveJSProperty('open', true)
  expect(await page.locator('.head-attendance-dialog').evaluate((element) => element.matches(':modal'))).toBe(true)
  await page.getByLabel('Cod numeric').fill('111111')
  await page.getByRole('button', { name: 'Confirmă' }).click()
  await expect(page.getByRole('status')).toContainText('invalid sau a expirat')
  await expect(page.getByRole('button', { name: 'Înregistrează intrarea' })).toBeVisible()
  await page.getByLabel('Cod numeric').fill('827364')
  await page.getByRole('button', { name: 'Confirmă' }).click()
  await expect(page.getByRole('button', { name: 'Înregistrează ieșirea' })).toBeVisible()
  await page.getByRole('button', { name: 'Înregistrează ieșirea' }).click()
  await page.getByLabel('Cod numeric').fill('827364')
  await page.getByRole('button', { name: 'Confirmă' }).click()
  await expect(page.locator('.head-home-own-clock button')).toHaveCount(0)
  expect(attendanceCalls).toEqual([{ path: '/api/attendance/clock-in', assignment_id: 951 }, { path: '/api/attendance/clock-in', assignment_id: 951 }, { path: '/api/attendance/clock-out', assignment_id: 951 }])
  expect(codeReads).toEqual([])
})

test('Head Nurse dashboard shows neutral loading skeletons until dashboard reads settle', async ({ page }) => {
  await page.clock.install({ time: new Date('2026-12-14T08:15:00+02:00') })
  await page.route('**/api/user', (route) => route.fulfill({ status: 200, json: { data: { id: 2, employee_id: 7, name: 'Elena Popescu', application_role: 'head_nurse' } } }))
  await page.route('**/api/shifts?month=*', async (route) => { await new Promise((resolve) => setTimeout(resolve, 1200)); return route.fulfill({ json: { data: [] } }) })
  await page.route('**/api/rosters?month=*', async (route) => { await new Promise((resolve) => setTimeout(resolve, 1200)); return route.fulfill({ json: { data: { status: 'published', assignments: [], vacancies: [] } } }) })
  await page.route('**/api/marketplace/requests?view=review', async (route) => { await new Promise((resolve) => setTimeout(resolve, 1200)); return route.fulfill({ json: { data: [] } }) })
  await page.route('**/api/replacement-searches/overview', async (route) => { await new Promise((resolve) => setTimeout(resolve, 1200)); return route.fulfill({ json: { data: [] } }) })
  await page.route('**/api/attendance?month=*', async (route) => { await new Promise((resolve) => setTimeout(resolve, 1200)); return route.fulfill({ json: { data: [] } }) })
  await page.goto('/')
  await expect(page.locator('.head-home-skeleton').first()).toBeVisible()
  await expect(page.locator('.head-home-summary > p')).toHaveCount(0)
  await expect(page.locator('.head-home-hero')).not.toContainText('Nu există un grafic salvat')
  await expect(page.locator('.head-home-skeleton')).toHaveCount(0, { timeout: 3000 })
})

test('Head Nurse dashboard shows replacement decisions and opens the exact approval', async ({ page }) => {
  const replacement = { id: 44, absence_id: 21, absence_assignment_id: 31, assignment_id: 41, roster_date: '2027-02-04', shift_starts_at: '2027-02-04T08:00:00+02:00', status: 'awaiting_head_nurse', version: 3, current_position: 1, current_offer: { id: 501, candidate_name: 'Ioana Matei' }, offers: [], absent_employee_name: 'Mara Ionescu', shift_name: 'Tură de dimineață', starts_local: '08:00:00', ends_local: '16:00:00' }
  await openHome(page, { replacements: [replacement] })
  await expect(page.locator('.head-home-honey > p').first()).toHaveText('2')
  await expect(page.locator('.head-home-replacement')).toContainText('Așteaptă decizia ta')
  await expect(page.locator('.head-home-replacement')).toContainText('Mara Ionescu')
  for (const width of [390, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: width === 390 ? 844 : 1000 })
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { localStorage.setItem('theme', value); document.documentElement.dataset.theme = value }, theme)
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
      await page.screenshot({ path: resolve(process.env.SCREENSHOT_DIR ?? resolve(process.cwd(), '../docs/design/screens/implementation'), `DS-004.replacement.${width}.${theme}.png`), fullPage: true })
    }
  }
  await page.route('**/api/absences?month=*', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/employees', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/rosters?month=*', (route) => route.fulfill({ json: { data: { assignments: [], vacancies: [] } } }))
  await page.route('**/api/replacement-searches?absence_id=*', (route) => route.fulfill({ json: { data: [replacement] } }))
  await page.route('**/api/marketplace/requests?view=review', (route) => route.fulfill({ json: { data: [] } }))
  await page.setViewportSize({ width: 1440, height: 1000 })
  await page.getByRole('button', { name: 'Revizuiește aprobarea' }).click()
  await expect(page.getByRole('heading', { name: 'Schimburi de ture' })).toBeVisible()
  await expect(page.getByRole('dialog', { name: 'Revizuiește aprobarea' })).toContainText('Ioana Matei')
})

test('Head Nurse attendance does not offer check-in outside the shift interval', async ({ page }) => {
  await openHome(page, { date: '2026-12-14', time: '06:59:00' })
  await expect(page.locator('.head-home-own-clock button')).toHaveCount(0)
  await expect(page.locator('.head-home-own-clock')).toContainText('Nu ai o acțiune de pontare disponibilă')
})

test('Head Nurse can check out after shift end and across overnight midnight', async ({ page }) => {
  await openHome(page, { date: '2026-12-15', time: '07:01:00', shiftDate: '2026-12-14', starts: '23:00:00', ends: '07:00:00', clockedInAt: '2026-12-14T23:15:00+02:00' })
  await expect(page.getByRole('button', { name: 'Înregistrează ieșirea' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Înregistrează intrarea' })).toHaveCount(0)
})

test('Head Nurse dashboard keeps roster data visible when marketplace requests fail', async ({ page }) => {
  await openHome(page, { failRequests: true })
  await expect(page.getByRole('heading', { name: /Bună, Elena/ })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Grafic publicat' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Acoperirea de azi' })).toBeVisible()
  await expect(page.locator('.head-home-honey')).toContainText('nu au putut fi încărcate')
})
