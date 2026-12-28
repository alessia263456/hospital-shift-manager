import { expect, test, type Page } from '@playwright/test'
import { mkdirSync } from 'node:fs'
import { resolve } from 'node:path'

test.use({ timezoneId: 'Europe/Bucharest' })

type Fixture = {
  date?: string
  time?: string
  shiftDate?: string | null
  shiftCode?: string
  shiftName?: string
  starts?: string
  ends?: string
  endsNextDay?: boolean
  clockedInAt?: string | null
  clockedOutAt?: string | null
  failOffers?: boolean
  offerCount?: number
  delayReads?: boolean
  requestState?: string
  decidedAt?: string | null
  personalMarks?: { date: string; mark: 'C' | 'L' }[]
  holidays?: { date: string; name: string }[]
}

async function openHome(page: Page, fixture: Fixture = {}) {
  const date = fixture.date ?? '2026-12-14'
  const today = date
  const month = date.slice(0, 7)
  const shiftDate = fixture.shiftDate === undefined ? today : fixture.shiftDate
  const occurrenceId = 51
  const assignmentId = 951
  const starts = fixture.starts ?? '07:00:00'
  const ends = fixture.ends ?? '15:00:00'
  let signedIn = false
  let clockedInAt = fixture.clockedInAt ?? null
  let clockedOutAt = fixture.clockedOutAt ?? null
  const attendanceCalls: { path: string; assignment_id?: number }[] = []

  await page.clock.install({ time: new Date(`${date}T${fixture.time ?? '08:15:00'}+02:00`) })
  await page.route('**/api/user', (route) => route.fulfill({ status: signedIn ? 200 : 401, json: signedIn ? { data: { id: 1, employee_id: 7, name: 'Ana Asistent', email: 'user@example.test', application_role: 'employee' } } : { message: 'Unauthenticated.' } }))
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/login', async (route) => { signedIn = true; await route.fulfill({ status: 204 }) })
  await page.route('**/api/marketplace/context', (route) => route.fulfill({ json: { data: { employee_id: 7 } } }))
  await page.route('**/api/shifts?month=*', (route) => route.fulfill({ json: { data: shiftDate ? [{ id: occurrenceId, roster_date: shiftDate, shift_code: fixture.shiftCode ?? 'weekday_morning', shift_name: fixture.shiftName ?? 'Tură de zi', starts_local: starts, ends_local: ends, ends_next_day: fixture.endsNextDay ?? false, colleagues: [{ employee_id: 8, place_id: 'p-8', name: 'Mara Ionescu', professional_role: 'Asistent medical' }] }] : [], meta: { calendar: (fixture.holidays ?? []).map(({ date: holidayDate, name }) => ({ date: holidayDate, is_public_holiday: true, public_holiday_name: name, closure: { is_closed: false } })) } } }))
  await page.route('**/api/rosters?month=*', (route) => route.fulfill({ json: { data: { status: 'published', assignments: shiftDate ? [{ occurrence_id: occurrenceId, employee_id: 7, employee_name: 'Ana Asistent', professional_role: 'Asistent medical' }, { occurrence_id: occurrenceId, employee_id: 8, employee_name: 'Mara Ionescu', professional_role: 'Asistent medical' }] : [], personal_marks: fixture.personalMarks ?? [] } } }))
  await page.route('**/api/marketplace/offers', async (route) => { if (fixture.delayReads) await new Promise((resolve) => setTimeout(resolve, 500)); return fixture.failOffers ? route.fulfill({ status: 503, json: { message: 'Serviciul nu este disponibil.' } }) : route.fulfill({ json: { data: Array.from({ length: fixture.offerCount ?? 1 }, (_, index) => ({ id: `offer-${index}`, kind: 'open_swap', date, shift_name: 'Tură de zi', owner: { name: 'Mara Ionescu' } })) } }) })
  await page.route('**/api/marketplace/requests*', async (route) => { if (fixture.delayReads) await new Promise((resolve) => setTimeout(resolve, 500)); return route.fulfill({ json: { data: [{ id: 'request-1', kind: 'named_swap', state: fixture.requestState ?? 'pending_approval', decided_at: fixture.decidedAt ?? null, participants: [{ employee_id: 7, name: 'Ana Asistent' }, { employee_id: 8, name: 'Mara Ionescu' }] }] } }) })
  await page.route('**/api/attendance?month=*', (route) => route.fulfill({ json: { month, data: shiftDate ? [{ employee: { id: 7, name: 'Ana Asistent' }, assignment: { id: assignmentId, roster_date: shiftDate, shift: fixture.shiftName ?? 'Tură de zi', starts_at: `${shiftDate}T${starts}+02:00`, ends_at: `${shiftDate}T${ends}+02:00` }, attendance: clockedInAt ? { clocked_in_at: clockedInAt, clocked_out_at: clockedOutAt } : null, status: clockedOutAt ? 'complete' : clockedInAt ? 'incomplete' : 'awaiting_clock_in' }] : [] } }))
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
  await page.getByLabel('Adresă de e-mail').fill('user@example.test')
  await page.getByLabel('Parolă', { exact: true }).fill('password')
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await expect(page.locator('.employee-home')).toBeVisible()
  await expect(page.locator('.employee-home-hero')).not.toContainText('Se încarcă')
  return attendanceCalls
}

test('Employee dashboard renders API values and permits its eligible check-in and check-out', async ({ page }) => {
  const attendanceCalls = await openHome(page, { personalMarks: [{ date: '2026-12-16', mark: 'C' }, { date: '2026-12-17', mark: 'L' }], holidays: [{ date: '2026-12-18', name: 'Sărbătoare demonstrativă' }] })
  await expect(page.getByRole('heading', { name: /Bună, Ana/ })).toBeVisible()
  await expect(page.getByText('Bun venit în Grafic Smart')).toHaveCount(0)
  await expect(page.getByText('Programul tău este la zi.')).toHaveCount(0)
  await expect(page.getByRole('heading', { name: 'Zile de concediu' })).toHaveCount(0)
  await expect(page.getByRole('heading', { name: 'Solicitări de schimb recente' })).toBeVisible()
  await expect(page.getByText('În așteptarea aprobării')).toBeVisible()
  await expect(page.locator('.employee-home-meta')).not.toContainText('Mara Ionescu')
  await expect(page.locator('.employee-home-activity')).toContainText('Schimb cu Mara Ionescu')
  await expect(page.locator('.employee-home-activity')).toContainText('În așteptarea aprobării')
  await expect(page.locator('.employee-home-market')).toContainText('1 schimb disponibil')
  await expect(page.locator('.employee-home-market')).not.toContainText('oferte disponibile')
  await expect(page.locator('.employee-home-count strong')).toHaveText('1')
  await expect(page.locator('.employee-home-count span')).toHaveText('schimb disponibil')
  await expect(page.locator('.employee-home-count strong')).toHaveCSS('font-weight', '600')
  await expect(page.locator('.employee-home-count strong')).toHaveCSS('font-size', '30px')
  await expect(page.locator('.employee-home-count span')).toHaveCSS('font-weight', '400')
  await expect(page.locator('.employee-home-date')).toContainText('Luni, 14 Decembrie')
  await expect(page.locator('.employee-home-day').first().locator('span')).toHaveText('Lu')
  await expect(page.locator('.employee-home-legend .legend-morning')).toHaveCSS('background-color', 'rgb(128, 150, 249)')
  await expect(page.locator('.employee-home-legend .legend-afternoon')).toHaveCSS('background-color', 'rgb(73, 197, 162)')
  await expect(page.locator('.employee-home-legend .legend-night')).toHaveCSS('background-color', 'rgb(244, 123, 145)')
  await expect(page.locator('.employee-home-legend .legend-free')).toBeVisible()
  await expect(page.locator('.employee-home-day.today.tone-blue b')).toHaveCSS('outline-style', 'none')
  await expect(page.locator('.employee-home-day.today.tone-blue b')).toHaveCSS('box-shadow', 'rgb(25, 95, 166) 0px 0px 0px 2px')
  await expect(page.locator('.employee-home-day[aria-label*="Miercuri"] b')).toHaveCSS('box-shadow', /inset/)
  await expect(page.locator('.employee-home-day[aria-label*="Joi"] b')).toHaveCSS('box-shadow', /inset/)
  await expect(page.locator('.employee-home-day[aria-label*="Vineri"] sup')).toHaveText('*')
  await expect(page.locator('.employee-home-day[aria-label*="Vineri"]')).toHaveAttribute('aria-label', /Sărbătoare legală: Sărbătoare demonstrativă/)
  await expect(page.locator('.employee-home-legend')).toHaveCSS('flex-wrap', 'wrap')
  await expect(page.locator('.employee-home-activity time')).toHaveCount(0)
  await expect(page.locator('.employee-home-week-detail')).toHaveCount(0)
  for (const width of [320, 390, 430, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: width < 500 ? 844 : 1000 })
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    if (width < 640) {
      const [mainBounds, navigationBounds] = await Promise.all([page.locator('.desktop-main').boundingBox(), page.locator('.mobile-bottom-nav').boundingBox()])
      expect(mainBounds).not.toBeNull()
      expect(navigationBounds).not.toBeNull()
      expect(mainBounds!.y + mainBounds!.height).toBeLessThanOrEqual(navigationBounds!.y)
    }
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
      const capturePath = width === 320 || width === 430
        ? resolve('/tmp/p47-responsive-captures', `DS-003.employee.${width}.${theme}.png`)
        : resolve(process.env.SCREENSHOT_DIR ?? resolve(process.cwd(), '../docs/design/screens/implementation'), `DS-003.employee.${width}.${theme}.png`)
      if (width === 320 || width === 430) mkdirSync('/tmp/p47-responsive-captures', { recursive: true })
      await page.screenshot({ path: capturePath, fullPage: true })
    }
  }
  const marketplaceCard = await page.locator('.employee-home-market').boundingBox()
  const activityCard = await page.locator('.employee-home-activity').boundingBox()
  expect(marketplaceCard).not.toBeNull()
  expect(activityCard).not.toBeNull()
  expect(activityCard!.x).toBeGreaterThan(marketplaceCard!.x + marketplaceCard!.width - 1)

  const checkIn = page.getByRole('button', { name: 'Înregistrează intrarea' })
  await expect(checkIn).toBeVisible()
  await checkIn.click()
  await expect(page.locator('.employee-attendance-dialog')).toBeVisible()
  await expect(page.locator('.employee-attendance-dialog')).toHaveJSProperty('open', true)
  expect(await page.locator('.employee-attendance-dialog').evaluate((element) => element.matches(':modal'))).toBe(true)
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
  await expect(page.locator('.employee-home-actions button')).toHaveCount(0)
  expect(attendanceCalls).toEqual([{ path: '/api/attendance/clock-in', assignment_id: 951 }, { path: '/api/attendance/clock-in', assignment_id: 951 }, { path: '/api/attendance/clock-out', assignment_id: 951 }])
})

test('Employee dashboard shows a free day today and separates tomorrow’s next shift', async ({ page }) => {
  await openHome(page, { date: '2026-12-14', time: '18:30:00', shiftDate: '2026-12-15' })
  const hero = page.locator('.employee-home-hero')
  await expect(hero).toContainText('Astăzi ești liberă')
  await expect(hero).toContainText('Bună seara!')
  await expect(hero).not.toContainText('Tură de zi')
  await expect(page.locator('.employee-home-week-detail')).toContainText('Următoarea tură')
  await expect(page.locator('.employee-home-week-detail')).toContainText('15:00')
  await expect(page.locator('.employee-home-day.today:not(.tone-blue):not(.tone-green):not(.tone-red) b')).toHaveCSS('box-shadow', /0px 0px 0px 2px/)
  await expect(page.locator('.employee-home-day.today:not(.tone-blue):not(.tone-green):not(.tone-red) b')).toHaveCSS('background-color', 'rgb(242, 243, 246)')
  await expect(page.locator('.employee-home-actions button')).toHaveCount(0)
  for (const width of [390, 768, 1440]) {
    await page.setViewportSize({ width, height: width === 390 ? 844 : 1000 })
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
      await page.screenshot({ path: resolve(process.env.SCREENSHOT_DIR ?? resolve(process.cwd(), '../docs/design/screens/implementation'), `DS-003.dayoff.${width}.${theme}.png`), fullPage: true })
    }
  }
})

test('Employee week uses Calendar personal shift colors for each shift type', async ({ page }) => {
  for (const [shiftCode, color] of [['weekday_morning', 'rgb(128, 150, 249)'], ['weekday_afternoon', 'rgb(73, 197, 162)'], ['weekday_night', 'rgb(244, 123, 145)']] as const) {
    const colorPage = await page.context().newPage()
    await openHome(colorPage, { shiftCode, shiftName: shiftCode === 'weekday_afternoon' ? 'Tură de după-amiază' : shiftCode === 'weekday_night' ? 'Tură de noapte' : 'Tură de zi' })
    await expect(colorPage.locator('.employee-home-day.tone-' + (shiftCode.includes('afternoon') ? 'green' : shiftCode.includes('night') ? 'red' : 'blue') + ' b')).toHaveCSS('background-color', color)
    await colorPage.close()
  }
})

test('Employee dashboard shows neutral loading skeletons and no false schedule or offer data', async ({ page }) => {
  const date = '2026-12-14'
  await page.clock.install({ time: new Date(`${date}T08:15:00+02:00`) })
  await page.route('**/api/user', (route) => route.fulfill({ status: 200, json: { data: { id: 1, employee_id: 7, name: 'Ana Asistent', application_role: 'employee' } } }))
  await page.route('**/api/shifts?month=*', async (route) => { await new Promise((resolve) => setTimeout(resolve, 500)); return route.fulfill({ json: { data: [] } }) })
  await page.route('**/api/rosters?month=*', async (route) => { await new Promise((resolve) => setTimeout(resolve, 500)); return route.fulfill({ json: { data: { status: 'published', assignments: [] } } }) })
  await page.route('**/api/marketplace/offers', async (route) => { await new Promise((resolve) => setTimeout(resolve, 500)); return route.fulfill({ json: { data: [] } }) })
  await page.route('**/api/marketplace/requests*', async (route) => { await new Promise((resolve) => setTimeout(resolve, 500)); return route.fulfill({ json: { data: [] } }) })
  await page.route('**/api/attendance?month=*', async (route) => { await new Promise((resolve) => setTimeout(resolve, 500)); return route.fulfill({ json: { data: [] } }) })
  await page.goto('/')
  await expect(page.locator('.employee-home-skeleton').first()).toBeVisible()
  await expect(page.locator('.employee-home-hero')).not.toHaveClass(/hero-dayoff/)
  await expect(page.locator('.employee-home-art')).not.toBeVisible()
  await expect(page.locator('.employee-home-week')).not.toContainText('unassigned')
  await expect(page.locator('.employee-home-skeleton')).toHaveCount(0, { timeout: 3000 })
})

test('Employee marketplace count uses Romanian singular and plural forms', async ({ page }) => {
  for (const [count, expected] of [[0, '0 schimburi disponibile'], [1, '1 schimb disponibil'], [2, '2 schimburi disponibile'], [20, '20 de schimburi disponibile']] as const) {
    const countPage = await page.context().newPage()
    await openHome(countPage, { offerCount: count })
    await expect(countPage.locator('.employee-home-market')).toContainText(expected)
    await countPage.close()
  }
})

test('Employee marketplace request shows a Bucharest approval date only after approval', async ({ page }) => {
  await openHome(page, { requestState: 'approved', decidedAt: '2026-12-13T23:30:00+00:00' })
  await expect(page.locator('.employee-home-activity')).toContainText('Schimb cu Mara Ionescu')
  await expect(page.locator('.employee-home-activity')).toContainText('Aprobată')
  await expect(page.locator('.employee-home-activity time')).toHaveText('Aprobată pe 14 Decembrie')
  for (const width of [390, 1440]) {
    await page.setViewportSize({ width, height: width === 390 ? 844 : 1000 })
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
      await page.screenshot({ path: resolve(process.env.SCREENSHOT_DIR ?? resolve(process.cwd(), '../docs/design/screens/implementation'), `DS-003.employee-approved.${width}.${theme}.png`), fullPage: true })
    }
  }
})

test('Employee greeting follows Bucharest time instead of the shift start', async ({ page }) => {
  for (const [time, greeting] of [['05:00:00', 'Bună dimineața'], ['11:59:00', 'Bună dimineața'], ['12:00:00', 'Bună ziua'], ['17:59:00', 'Bună ziua'], ['18:00:00', 'Bună seara']] as const) {
    const greetingPage = await page.context().newPage()
    await openHome(greetingPage, { date: '2026-12-14', time, shiftCode: 'weekday_night', shiftName: 'Tură de noapte', starts: '23:00:00', ends: '07:00:00', endsNextDay: true })
    await expect(greetingPage.locator('.employee-home-hero')).toContainText(greeting)
    await expect(greetingPage.locator('.employee-home-hero')).toHaveClass(/hero-night/)
    await greetingPage.close()
  }
})

test('Employee attendance exposes check-in only inside the shift window and preserves late check-out', async ({ page }) => {
  const beforeShift = await page.context().newPage()
  await openHome(beforeShift, { date: '2026-12-14', time: '06:59:00' })
  await expect(beforeShift.locator('.employee-home-actions button')).toHaveCount(0)
  await beforeShift.close()

  const afterShiftWithoutClockIn = await page.context().newPage()
  await openHome(afterShiftWithoutClockIn, { date: '2026-12-14', time: '15:01:00' })
  await expect(afterShiftWithoutClockIn.locator('.employee-home-actions button')).toHaveCount(0)
  await afterShiftWithoutClockIn.close()

  const afterShiftWithClockIn = await page.context().newPage()
  await openHome(afterShiftWithClockIn, { date: '2026-12-14', time: '15:01:00', clockedInAt: '2026-12-14T08:15:00+02:00' })
  await expect(afterShiftWithClockIn.getByRole('button', { name: 'Înregistrează ieșirea' })).toBeVisible()
  await expect(afterShiftWithClockIn.getByRole('button', { name: 'Înregistrează intrarea' })).toHaveCount(0)
  await afterShiftWithClockIn.close()
})

test('Employee can check out an overnight shift after crossing Bucharest midnight and its scheduled end', async ({ page }) => {
  await openHome(page, { date: '2026-12-15', time: '07:01:00', shiftDate: '2026-12-14', shiftCode: 'weekday_night', shiftName: 'Tură de noapte', starts: '23:00:00', ends: '07:00:00', endsNextDay: true, clockedInAt: '2026-12-14T23:15:00+02:00' })
  await expect(page.getByRole('button', { name: 'Înregistrează ieșirea' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Înregistrează intrarea' })).toHaveCount(0)
})

test('Employee dashboard keeps roster data visible when marketplace offers fail', async ({ page }) => {
  await openHome(page, { failOffers: true })
  await expect(page.getByRole('heading', { name: /Bună, Ana/ })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Săptămâna ta' })).toBeVisible()
  await expect(page.getByText('Tură de zi', { exact: true }).first()).toBeVisible()
  await expect(page.locator('.employee-home-market')).toContainText('nu au putut fi încărcate')
  await expect(page.getByText('În așteptarea aprobării')).toBeVisible()
})
