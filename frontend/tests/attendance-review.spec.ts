import { expect, test, type Page } from '@playwright/test'
import { mkdirSync } from 'node:fs'
import { resolve } from 'node:path'

const month = '2026-12'
const rosterDay = '2026-12-19'

async function openReview(page: Page, extraRows: Record<string, unknown>[] = []) {
  let signedIn = false
  const mutations: { method: string; url: string; body: Record<string, unknown> }[] = []
  const rows = [
    { employee: { id: 8, name: 'Mara Ionescu', professional_role: 'Asistentă medicală' }, assignment: { id: 801, roster_version: 3, roster_date: rosterDay, shift: 'Tură de zi', starts_at: `${rosterDay}T07:00:00+02:00`, ends_at: `${rosterDay}T15:00:00+02:00` }, attendance: { id: 91, employee_id: 8, clocked_in_at: `${rosterDay}T07:03:00+02:00`, clocked_out_at: `${rosterDay}T15:00:00+02:00`, clocked_in_provenance: 'recorded', clocked_out_provenance: 'estimated', clock_out_estimated: true, verified: false, version: 1, corrections: [] }, absence: null, status: 'requires_verification' },
    { employee: { id: 9, name: 'Ana Popescu', professional_role: 'Asistentă medicală' }, assignment: { id: 802, roster_version: 3, roster_date: rosterDay, shift: 'Tură de noapte', starts_at: `${rosterDay}T23:00:00+02:00`, ends_at: '2026-12-20T07:00:00+02:00' }, attendance: null, absence: null, status: 'not_recorded' },
    { employee: { id: 10, name: 'Ioana Blocată', professional_role: 'Asistentă medicală' }, assignment: { id: 803, roster_version: 3, roster_date: rosterDay, shift: 'Tură de zi', starts_at: `${rosterDay}T07:00:00+02:00`, ends_at: `${rosterDay}T15:00:00+02:00` }, attendance: null, absence: null, status: 'not_recorded', verification_locked: true },
  ]
  const fixtureRows = [...rows, ...extraRows] as typeof rows
  await page.clock.install({ time: new Date('2026-12-26T12:00:00+02:00') })
  await page.route('**/api/user', (route) => route.fulfill({ status: signedIn ? 200 : 401, json: signedIn ? { data: { id: 2, employee_id: 7, name: 'Elena Popescu', email: 'nurse@example.test', application_role: 'head_nurse' } } : { message: 'Unauthenticated.' } }))
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/login', async (route) => { signedIn = true; await route.fulfill({ status: 204 }) })
  await page.route('**/api/shifts?month=*', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/rosters?month=*', (route) => route.fulfill({ json: { data: { status: 'published', assignments: [], vacancies: [] } } }))
  await page.route('**/api/marketplace/requests?view=review', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/attendance?month=*', (route) => route.fulfill({ json: { month, data: fixtureRows } }))
  await page.route('**/api/absences?month=*', (route) => route.fulfill({ json: { data: [
    { id: 31, employee_id: 8, version: 1, days: [{ id: 3101, date: '2026-12-01', classification: 'CO', version: 1, status: 'active' }, { id: 3102, date: '2026-12-02', classification: 'CO', version: 1, status: 'active' }, { id: 3103, date: '2026-12-03', classification: 'CM', version: 1, status: 'active' }, { id: 3104, date: '2026-12-04', classification: 'E', version: 1, status: 'active' }, { id: 3105, date: '2026-12-05', classification: 'E', version: 1, status: 'active' }, { id: 3106, date: '2026-12-06', classification: 'Ab.', version: 1, status: 'active' }], assignments: [] },
    { id: 32, employee_id: 9, version: 1, days: [{ id: 3201, date: '2026-12-05', classification: 'CO', version: 1, status: 'active' }], assignments: [] },
  ] } }))
  await page.route('**/api/roster-inputs?month=*', (route) => route.fulfill({ json: { data: ['2026-12-05', '2026-12-06', '2026-12-07', '2026-12-08', '2026-12-09'].map((date) => ({ employee_id: 9, date, mark: 'C' })) } }))
  await page.route('**/api/employees', (route) => route.fulfill({ json: { data: fixtureRows.map((row) => ({ id: row.employee.id, name: row.employee.name, professional_role: { name: row.employee.professional_role } })) } }))
  await page.route('**/api/attendance/manual', async (route) => {
    mutations.push({ method: route.request().method(), url: new URL(route.request().url()).pathname, body: route.request().postDataJSON() as Record<string, unknown> })
    await route.fulfill({ status: 201, json: { data: { id: 92 } } })
  })
  await page.route('**/api/attendance/91', async (route) => {
    mutations.push({ method: route.request().method(), url: new URL(route.request().url()).pathname, body: route.request().postDataJSON() as Record<string, unknown> })
    await route.fulfill({ json: { data: { id: 91 } } })
  })
  await page.route('**/api/attendance/verify-selection', async (route) => {
    mutations.push({ method: route.request().method(), url: new URL(route.request().url()).pathname, body: route.request().postDataJSON() as Record<string, unknown> })
    await route.fulfill({ json: { data: [] } })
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
  await expect(page.getByRole('checkbox', { name: 'Verificată de asistenta șefă' })).toHaveCount(0)
  await page.getByRole('button', { name: 'Confirmă verificarea' }).click()
  await expect(page.locator('.attendance-review-feedback')).toContainText('Pontarea a fost salvată și verificată')

  await page.getByRole('button', { name: /Înapoi la listă/ }).click()
  await page.getByRole('button', { name: /Ana Popescu/ }).click()
  await page.getByRole('button', { name: 'Introdu pontarea lipsă' }).click()
  await expect(page.getByRole('dialog', { name: 'Introdu pontarea lipsă' })).toBeVisible()
  await expect(page.getByLabel('Intrare')).toHaveValue('2026-12-19T23:00')
  await expect(page.getByLabel('Ieșire')).toHaveValue('2026-12-20T07:00')
  await expect(page.locator('.attendance-editor-preview')).toContainText('8:00 h')
  await page.getByRole('button', { name: 'Confirmă verificarea' }).click()
  await expect(page.locator('.attendance-review-feedback')).toContainText('Pontarea a fost introdusă și verificată')

  expect(mutations.map(({ method, url }) => `${method} ${url}`)).toEqual(['PATCH /api/attendance/91', 'POST /api/attendance/manual'])
  expect(mutations[0].body).toMatchObject({ verified: true })
  expect(mutations[1].body).toMatchObject({ assignment_id: 802, clocked_in_at: '2026-12-19T21:00:00.000Z', clocked_out_at: '2026-12-20T05:00:00.000Z', verified: true })
})

test('Head Nurse reviews and confirms only the selected eligible attendance rows in bulk', async ({ page }) => {
  const mutations = await openReview(page)
  await expect(page.locator('.attendance-verification-summary')).toContainText('2')
  await page.getByRole('button', { name: 'Verifică pontările' }).click()
  await expect(page.getByRole('dialog', { name: 'Verificarea pontărilor' })).toBeVisible()
  await expect(page.getByRole('dialog').getByRole('button', { name: 'Mara Ionescu', exact: true })).toBeVisible()
  await expect(page.getByRole('dialog').getByRole('button', { name: 'Ana Popescu', exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Editează' })).toHaveCount(0)
  await page.getByRole('button', { name: 'Extinde pontările pentru Ana Popescu' }).click()
  await page.getByRole('button', { name: 'Extinde pontările pentru Mara Ionescu' }).click()
  await expect(page.getByRole('button', { name: 'Editează' })).toHaveCount(2)
  const modalScreenshotDir = resolve(process.env.SCREENSHOT_DIR ?? resolve(process.cwd(), '../docs/design/screens/implementation'))
  mkdirSync(modalScreenshotDir, { recursive: true })
  for (const width of [320, 390, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: width < 500 ? 844 : 1000 })
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
      await page.screenshot({ path: resolve(modalScreenshotDir, `DS-011.bulk-review.${theme}.${width}.png`) })
    }
  }
  await page.getByRole('checkbox', { name: /selectează pontarea.*Ana Popescu/i }).uncheck()
  await page.getByRole('button', { name: 'Confirmă verificarea' }).click()
  await expect(page.locator('.attendance-review-feedback')).toContainText('Au fost verificate 1 pontări')
  expect(mutations.map(({ method, url }) => `${method} ${url}`)).toEqual(['POST /api/attendance/verify-selection'])
  expect(mutations[0].body.items).toHaveLength(1)
  expect((mutations[0].body.items as { assignment_id: number }[])[0].assignment_id).toBe(801)
})

test('main verification modal lists employee names and scrolls expanded missed days above its fixed footer', async ({ page }) => {
  const extraRows = Array.from({ length: 12 }, (_, index) => {
    const day = String(index + 10).padStart(2, '0')
    const rosterDate = `2026-12-${day}`
    const nextDay = `2026-12-${String(index + 11).padStart(2, '0')}`
    return {
      employee: { id: 9, name: 'Ana Popescu', professional_role: 'Asistentă medicală' },
      assignment: { id: 900 + index, roster_version: 3, roster_date: rosterDate, shift: 'Tură de noapte', starts_at: `${rosterDate}T23:00:00+02:00`, ends_at: `${nextDay}T07:00:00+02:00` },
      attendance: null,
      absence: null,
      status: 'not_recorded',
    }
  })
  await openReview(page, extraRows)
  await page.getByRole('button', { name: 'Verifică pontările' }).click()
  const dialog = page.getByRole('dialog', { name: 'Verificarea pontărilor' })
  await expect(dialog.getByRole('button', { name: 'Mara Ionescu', exact: true })).toBeVisible()
  await expect(dialog.getByRole('button', { name: 'Ana Popescu', exact: true })).toBeVisible()
  await dialog.getByRole('button', { name: 'Extinde pontările pentru Ana Popescu' }).click()
  await expect(dialog.locator('.attendance-verification-record')).toHaveCount(13)
  await page.setViewportSize({ width: 320, height: 568 })
  const list = dialog.locator('.attendance-verification-groups')
  const footer = dialog.locator('footer')
  const footerTop = await footer.evaluate((element) => element.getBoundingClientRect().top)
  await list.hover()
  await page.mouse.wheel(0, 5000)
  await expect.poll(() => list.evaluate((element) => element.scrollTop)).toBeGreaterThan(0)
  const lastRecord = dialog.locator('.attendance-verification-record').last()
  const lastRecordBox = await lastRecord.boundingBox()
  const listBox = await list.boundingBox()
  expect(lastRecordBox).not.toBeNull()
  expect(listBox).not.toBeNull()
  expect(lastRecordBox!.y).toBeLessThan(listBox!.y + listBox!.height)
  expect(lastRecordBox!.y + lastRecordBox!.height).toBeGreaterThan(listBox!.y)
  expect(await footer.evaluate((element) => element.getBoundingClientRect().top)).toBeCloseTo(footerTop, 0)
  const footerBottom = await footer.evaluate((element) => element.getBoundingClientRect().bottom)
  const dialogBottom = await dialog.evaluate((element) => element.getBoundingClientRect().bottom)
  expect(footerBottom).toBeLessThanOrEqual(dialogBottom)
})

test('employee group navigation warns before discarding inline timestamp edits and preserves the month', async ({ page }) => {
  await openReview(page)
  await page.getByRole('button', { name: 'Verifică pontările' }).click()
  await page.getByRole('button', { name: 'Extinde pontările pentru Ana Popescu' }).click()
  await page.getByRole('button', { name: 'Editează' }).click()
  await page.getByLabel('Intrare').fill('2026-12-19T23:15')
  page.once('dialog', (dialog) => void dialog.dismiss())
  await page.getByRole('dialog').getByRole('button', { name: 'Ana Popescu', exact: true }).click()
  await expect(page.getByRole('dialog', { name: 'Verificarea pontărilor' })).toBeVisible()
  page.once('dialog', (dialog) => void dialog.accept())
  await page.getByRole('dialog').getByRole('button', { name: 'Ana Popescu', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Ana Popescu' })).toBeVisible()
  await expect(page.locator('.attendance-review-eyebrow')).toContainText('decembrie 2026')
  await expect(page.getByRole('button', { name: 'Verifică pontările' })).toBeVisible()
})

test('inline corrections stay pending and are saved with the grouped verification', async ({ page }) => {
  const mutations = await openReview(page)
  await page.getByRole('button', { name: 'Verifică pontările' }).click()
  const dialog = page.getByRole('dialog', { name: 'Verificarea pontărilor' })
  await dialog.getByRole('button', { name: 'Extinde pontările pentru Ana Popescu' }).click()
  await dialog.getByRole('button', { name: 'Editează' }).click()
  await dialog.getByLabel('Intrare').fill('2026-12-19T23:15')
  await expect(dialog.locator('.attendance-verification-record-top')).toContainText('7:45 h calculate')
  await expect(mutations).toHaveLength(0)
  await dialog.getByRole('button', { name: 'Confirmă verificarea' }).click()
  await expect.poll(() => mutations.length).toBe(1)
  expect((mutations[0].body.items as { assignment_id: number; clocked_in_at: string }[]).find((item) => item.assignment_id === 802)?.clocked_in_at).toBe('2026-12-19T21:15:00.000Z')
})

test('individual employee page opens a scoped grouped verification modal', async ({ page }) => {
  await openReview(page)
  await page.getByRole('button', { name: /Ana Popescu/ }).click()
  await page.getByRole('button', { name: 'Verifică pontările' }).click()
  const dialog = page.getByRole('dialog', { name: 'Verificarea pontărilor' })
  await expect(dialog.getByRole('button', { name: 'Ana Popescu', exact: true })).toBeVisible()
  await expect(dialog.getByRole('button', { name: 'Mara Ionescu', exact: true })).toHaveCount(0)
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
