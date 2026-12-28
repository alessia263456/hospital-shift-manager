import { expect, test, type Page } from '@playwright/test'
import { mkdirSync } from 'node:fs'
import { resolve } from 'node:path'

const month = new Date().toLocaleDateString('sv-SE').slice(0, 7)
const date = `${month}-10`
const monthTitle = new Date(`${month}-15T12:00:00`).toLocaleDateString('ro-RO', { month: 'long', year: 'numeric' })
const capitalizedMonthTitle = monthTitle[0].toLocaleUpperCase('ro-RO') + monthTitle.slice(1)
const shifts = [
  { id: 101, roster_date: date, shift_code: 'weekday_morning', shift_name: 'Tură de zi', starts_local: '07:00:00', ends_local: '15:00:00', colleagues: [{ employee_id: 7, place_id: 'p1', name: 'Ana Asistent', professional_role: 'Asistent medical' }, { employee_id: 8, place_id: 'p2', name: 'Mara Registrator', professional_role: 'Registrator' }] },
  { id: 102, roster_date: date, shift_code: 'weekday_afternoon', shift_name: 'Tură de după-amiază', starts_local: '15:00:00', ends_local: '23:00:00', colleagues: [{ employee_id: 7, place_id: 'p1', name: 'Ana Asistent', professional_role: 'Asistent medical' }] },
  { id: 103, roster_date: date, shift_code: 'weekday_night', shift_name: 'Tură de noapte', starts_local: '23:00:00', ends_local: '07:00:00', colleagues: [{ employee_id: 8, place_id: 'p1', name: 'Mara Registrator', professional_role: 'Registrator' }] },
]

async function openCalendar(page: Page, role: 'employee' | 'head_nurse', status = 'published') {
  let authenticated = false
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/login', (route) => { authenticated = true; return route.fulfill({ status: 204 }) })
  await page.route('**/api/user', (route) => route.fulfill({ status: authenticated ? 200 : 401, contentType: 'application/json', body: JSON.stringify(authenticated ? { data: { id: 1, employee_id: 7, name: 'Ana Asistent', email: 'ana@example.test', application_role: role } } : { message: 'Unauthenticated.' }) }))
  await page.route('**/api/marketplace/context', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: { employee_id: 7 } }) }))
  await page.route('**/api/shifts?month=*', (route) => {
    const requestedMonth = new URL(route.request().url()).searchParams.get('month') ?? month
    const datedShifts = shifts.map((shift) => ({ ...shift, roster_date: `${requestedMonth}-10`, ...(role === 'head_nurse' ? { colleagues: undefined } : {}) }))
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: datedShifts }) })
  })
  await page.route('**/api/rosters?month=*', (route) => {
    const requestedMonth = new URL(route.request().url()).searchParams.get('month') ?? month
    const assignments = shifts.flatMap((shift) => shift.colleagues.map((person) => ({ occurrence_id: shift.id, employee_id: person.employee_id, employee_name: person.name, professional_role: person.professional_role })))
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: { status, assignments: status === 'published' ? assignments : [], personal_marks: status === 'published' ? [{ date: `${requestedMonth}-11`, mark: 'C' }, { date: `${requestedMonth}-12`, mark: 'L' }] : [] } }) })
  })
  await page.route('**/api/absences?month=*', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) }))
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('ana@example.test')
  await page.getByLabel('Parolă', { exact: true }).fill('test-password')
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await page.getByRole('link', { name: 'Calendar' }).click()
  await expect(page.getByRole('heading', { name: 'Calendar' })).toBeVisible()
  await expect(page.getByRole('tab', { name: 'Calendar personal' })).toBeVisible()
  return page
}

test('shows published leave and day off with their distinct existing treatments', async ({ page }) => {
  await openCalendar(page, 'employee')
  await expect(page.locator('.employee-calendar-toolbar strong')).toHaveText(capitalizedMonthTitle)
  await page.getByRole('button', { name: '12' }).click()
  await expect(page.locator('.calendar-day-status')).toHaveText('Liber')
  await expect(page.locator('.calendar-day-status')).toHaveClass(/mark-L/)
  const dayOffColor = await page.locator('.calendar-day-status').evaluate((element) => getComputedStyle(element).backgroundColor)
  const dayOffCircleColor = await page.locator('.employee-days button.mark-L span').evaluate((element) => getComputedStyle(element).backgroundColor)
  await page.getByRole('button', { name: '11' }).click()
  await expect(page.locator('.calendar-day-status')).toHaveText('Concediu')
  await expect(page.locator('.calendar-day-status')).toHaveClass(/mark-C/)
  await expect(page.locator('.calendar-day-status')).toHaveCSS('border-inline-start-width', '0px')
  await expect(page.locator('.calendar-day-status')).toHaveCSS('background-color', dayOffColor)
  await expect(page.locator('.employee-days button.mark-C span')).toHaveCSS('background-color', dayOffCircleColor)
  await expect(page.locator('.employee-days button[aria-pressed="true"] span')).toHaveCSS('border-radius', '50%')
  await page.screenshot({ path: '../docs/design/screens/implementation/DS-009.remaining.personal.light.compact.png', fullPage: true })
  await page.getByRole('button', { name: 'Schimbă tema' }).click()
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
  await page.screenshot({ path: '../docs/design/screens/implementation/DS-009.remaining.personal.dark.compact.png', fullPage: true })
})

for (const role of ['employee', 'head_nurse'] as const) {
  test(`shows only assigned colleagues on personal shifts for ${role}`, async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 })
    await openCalendar(page, role)
    await page.getByRole('button', { name: '10' }).click()
    await expect(page.getByRole('heading', { name: 'Colegi în tură' })).toBeVisible()
    await expect(page.locator('.calendar-colleagues').getByText('Mara Registrator', { exact: true })).toBeVisible()
    await expect(page.locator('.calendar-colleagues').getByText('Ana Asistent', { exact: true })).toHaveCount(0)
    await expect(page.locator('.calendar-colleagues li i')).toHaveCount(0)
    await expect(page.locator('.calendar-shift').first()).toHaveCSS('border-top-width', '1px')
    await page.screenshot({ path: `../docs/design/screens/implementation/DS-009.refinement.personal.${role}.light.compact.png`, fullPage: true })
    await page.getByRole('button', { name: 'Schimbă tema' }).click()
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
    await expect(page.locator('.calendar-colleagues').getByText('Mara Registrator', { exact: true })).toBeVisible()
    await expect(page.locator('.calendar-shift').first()).toHaveCSS('border-top-width', '1px')
    await expect(page.locator('.calendar-shift').first()).not.toHaveCSS('background-color', 'rgba(0, 0, 0, 0)')
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    await page.screenshot({ path: `../docs/design/screens/implementation/DS-009.refinement.personal.${role}.dark.compact.png`, fullPage: true })
  })
}

test('does not present a day off for an unpublished roster', async ({ page }) => {
  await openCalendar(page, 'employee', 'unpublished')
  await page.getByRole('button', { name: '11' }).click()
  await expect(page.getByText('Nu ai ture programate în această zi.')).toBeVisible()
  await expect(page.getByText('Liber', { exact: true })).toHaveCount(0)
  await expect(page.getByText('Concediu', { exact: true })).toHaveCount(0)
})

test('reloads department shifts when moving December → January → December', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 })
  await openCalendar(page, 'head_nurse')
  await page.getByRole('button', { name: '11' }).click()
  await expect(page.locator('.calendar-day-status')).toHaveText('Concediu')

  await page.getByRole('button', { name: 'Luna următoare' }).click()
  await expect(page.getByText('ianuarie 2027')).toBeVisible()
  await page.getByRole('tab', { name: 'Calendarul secției' }).click()
  await expect(page.locator('.calendar-shift')).toHaveCount(3)
  await expect(page.getByRole('heading', { name: /10 ianuarie/ })).toBeVisible()

  await page.getByRole('tab', { name: 'Calendar personal' }).click()
  await page.getByRole('button', { name: 'Luna anterioară' }).click()
  await expect(page.getByText('decembrie 2026')).toBeVisible()
  await page.getByRole('tab', { name: 'Calendarul secției' }).click()
  await expect(page.locator('.calendar-shift')).toHaveCount(3)
  await expect(page.getByRole('heading', { name: /10 decembrie/ })).toBeVisible()
})

test('uses stable employee IDs for department names and renders full-width responsive shift cards', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 })
  await openCalendar(page, 'head_nurse')
  await page.getByRole('button', { name: '11' }).click()
  await expect(page.locator('.calendar-day-status')).toHaveText('Concediu')
  await page.getByRole('tab', { name: 'Calendarul secției' }).click()
  await page.getByRole('button', { name: '10' }).click()
  await expect(page.getByText('Grafic publicat')).toHaveCount(1)
  const selectedDay = page.locator('.department-weekdays button[aria-pressed="true"]')
  const neutralBorder = await page.locator('.employee-month').evaluate((element) => getComputedStyle(element).borderColor)
  await expect(selectedDay).toHaveCSS('box-shadow', 'none')
  await expect(selectedDay).toHaveCSS('border-color', neutralBorder)
  await expect(page.getByText('Ana Asistent').last()).toBeVisible()
  await expect(page.getByText('Mara Registrator').last()).toBeVisible()
  await expect(page.getByText('Tu', { exact: true })).toHaveCount(2)
  await expect(page.locator('.calendar-shift')).toHaveCount(3)
  await expect(page.locator('.calendar-shift.tone-blue')).toHaveCount(1)
  await expect(page.locator('.calendar-shift.tone-green')).toHaveCount(1)
  await expect(page.locator('.calendar-shift.tone-red')).toHaveCount(1)
  await expect(page.locator('.calendar-role-group li i')).toHaveCount(0)
  const cardRects = await page.locator('.calendar-shift').evaluateAll((cards) => cards.map((card) => { const rect = card.getBoundingClientRect(); return { x: rect.x, y: rect.y, width: rect.width } }))
  expect(cardRects[0].y).toBe(cardRects[1].y)
  expect(cardRects[0].width).toBeGreaterThan(290)

  for (const theme of ['light', 'dark']) {
    if (theme === 'dark') {
      await page.getByRole('button', { name: 'Schimbă tema' }).click()
      await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
    }
    for (const width of [320, 390, 430, 768, 1024, 1440]) {
      await page.setViewportSize({ width, height: 844 })
      if (width === 320) await expect(page.locator('.employee-calendar-tabs button').first()).toHaveCSS('white-space', 'nowrap')
      await expect(page.locator('.employee-weekdays.department-weekdays')).toBeVisible()
      await expect(page.locator('.calendar-shift').first()).toHaveCSS('border-top-width', '1px')
      await expect(page.locator('.calendar-shift').first()).not.toHaveCSS('background-color', 'rgba(0, 0, 0, 0)')
      const viewport = await page.evaluate(() => ({
        width: window.innerWidth,
        scrollWidth: document.documentElement.scrollWidth,
        overflow: Array.from(document.querySelectorAll<HTMLElement>('*')).map((element) => ({
          element: element.tagName.toLowerCase(),
          className: typeof element.className === 'string' ? element.className : '',
          right: Math.round(element.getBoundingClientRect().right),
          width: Math.round(element.getBoundingClientRect().width),
        })).filter((element) => element.right > window.innerWidth + 1).slice(0, 8),
      }))
      expect(viewport.scrollWidth <= viewport.width, JSON.stringify(viewport)).toBe(true)
      const capturePath = width === 320 || width === 430
        ? resolve('/tmp/p47-responsive-captures', `DS-009.department.${theme}.${width}.png`)
        : resolve(process.cwd(), `../docs/design/screens/implementation/DS-009.remaining.department.${theme}.${width}.png`)
      if (width === 320 || width === 430) mkdirSync('/tmp/p47-responsive-captures', { recursive: true })
      await page.screenshot({ path: capturePath, fullPage: true })
      if (width < 1000) {
        const rows = await page.locator('.calendar-shift').evaluateAll((cards) => cards.map((card) => card.getBoundingClientRect().y))
        expect(new Set(rows).size).toBe(3)
      }
    }
  }
})
