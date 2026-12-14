import { expect, test } from '@playwright/test'
import { resolve } from 'node:path'

const employees = [{ id: 1, name: 'Maria Popescu', email: 'maria@test', professional_role: { id: 1, code: 'asistent-medical', name: 'Asistent medical' }, qualifications: [], contracts: [] }, { id: 2, name: 'Medic Șef Test', email: 'doctor@test', professional_role: { id: 2, code: 'medic-sef', name: 'Medic șef' }, qualifications: [], contracts: [] }]
const fixedPatterns = [
  { code: 'weekday_morning', name: 'Zi lucrătoare', starts_local: '07:00:00', ends_local: '15:00:00', ends_next_day: false, shift_period: 'morning', day_class: 'weekday' },
  { code: 'weekday_afternoon', name: 'După-amiază lucrătoare', starts_local: '15:00:00', ends_local: '23:00:00', ends_next_day: false, shift_period: 'afternoon', day_class: 'weekday' },
  { code: 'weekday_night', name: 'Noapte lucrătoare', starts_local: '23:00:00', ends_local: '07:00:00', ends_next_day: true, shift_period: 'night', day_class: 'weekday' },
  { code: 'weekend_morning', name: 'Zi de weekend / sărbătoare', starts_local: '07:00:00', ends_local: '19:00:00', ends_next_day: false, shift_period: 'morning', day_class: 'weekend_holiday' },
  { code: 'weekend_night', name: 'Noapte de weekend / sărbătoare', starts_local: '19:00:00', ends_local: '07:00:00', ends_next_day: true, shift_period: 'night', day_class: 'weekend_holiday' },
] as const

async function openRoster(page: import('@playwright/test').Page, calendarAvailable = true, withOccurrence = false, requested: string[] = [], shiftHandler?: (route: import('@playwright/test').Route) => Promise<void>) {
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/api/user', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: { id: 1, name: 'Elena', email: 'e@test', application_role: 'head_nurse' } }) }))
  await page.route('**/api/employees', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: employees }) }))
  await page.route('**/api/shifts?*', shiftHandler ?? (async (route) => {
    const month = new URL(route.request().url()).searchParams.get('month') ?? '2026-12'
    requested.push(month)
    const count = new Date(Number(month.slice(0, 4)), Number(month.slice(5, 7)), 0).getDate()
    const calendar = Array.from({ length: count }, (_, index) => ({ date: `${month}-${String(index + 1).padStart(2, '0')}`, classification: 'weekday', underlying_day_class: 'weekday', is_public_holiday: false, public_holiday_name: null, closure: null, automatic_generation_allowed: true }))
    const occurrence = { id: 2, roster_date: `${month}-01`, end_date: `${month}-01`, shift_code: 'weekday_morning', status: 'draft', starts_local: '07:00:00', ends_local: '15:00:00', staffing_requirements: [{ role_code: 'asistent-medical', role_name: 'Asistent medical', required_count: 1, qualification_codes: [], places: [{ id: 3, number: 1, status: 'vacant', assignee: null }] }], calendar: { classification: 'weekday', underlying_day_class: 'weekday', is_public_holiday: false, public_holiday_name: null, closure: null, automatic_generation_allowed: true } }
    return route.fulfill({ status: calendarAvailable ? 200 : 503, contentType: 'application/json', body: JSON.stringify(calendarAvailable ? { data: withOccurrence ? [occurrence] : [], meta: { calendar } } : { message: 'Clasificarea calendarului nu este disponibilă.' }) })
  }))
  await page.goto('/')
  await page.getByRole('link', { name: 'Planificare' }).click()
}

test('Head Nurse sees the roster without inferred assignments and can navigate months', async ({ page }) => {
  const requested: string[] = []
  await openRoster(page, true, true, requested)
  await expect(page.getByRole('heading', { name: 'Planificare' })).toBeVisible()
  await expect(page.getByText('Maria Popescu')).toBeVisible()
  await expect(page.getByText('Medic Șef Test')).toHaveCount(0)
  await expect(page.locator('[data-roster-employee="1"]')).not.toContainText('07:00')
  await expect(page.getByText(/locuri libere|posturi neocupate/i)).toHaveCount(0)
  await page.getByRole('button', { name: 'Luna următoare' }).click()
  await expect.poll(() => requested.at(-1)).toBe('2027-01')
})

test('unavailable calendar classification fails closed', async ({ page }) => {
  await openRoster(page, false)
  await expect(page.getByRole('alert')).toContainText('calendar')
  await expect(page.locator('[data-calendar-class="weekday"]')).toHaveCount(0)
})

test('configuration and closure tools open in separate accessible dialogs', async ({ page }) => {
  await page.route('**/api/shift-definitions', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [], meta: { professional_roles: [] } }) }))
  await page.route('**/api/hospital-closure-periods?*', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) }))
  await page.route('**/api/qualifications', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) }))
  await openRoster(page)
  await page.getByRole('button', { name: 'Necesar de personal' }).click()
  await expect(page.getByRole('dialog', { name: 'Necesar de personal' })).toBeVisible()
  await page.keyboard.press('Escape')
  await page.getByRole('button', { name: 'Perioade de închidere' }).click()
  await expect(page.getByRole('dialog', { name: 'Perioade de închidere' })).toBeVisible()
})

test('calendar metadata styles holidays and closures and keeps both labels when they overlap', async ({ page }) => {
  const shiftHandler = async (route: import('@playwright/test').Route) => {
    const month = new URL(route.request().url()).searchParams.get('month') ?? '2026-12'
    const calendar = Array.from({ length: new Date(Number(month.slice(0, 4)), Number(month.slice(5, 7)), 0).getDate() }, (_, index) => ({ date: `${month}-${String(index + 1).padStart(2, '0')}`, classification: 'weekday', underlying_day_class: 'weekday', is_public_holiday: false, public_holiday_name: null, closure: null, automatic_generation_allowed: true }))
    if (month === '2026-12') {
      calendar[4] = { ...calendar[4], classification: 'weekend_holiday', underlying_day_class: 'weekend_holiday' }
      calendar[24] = { ...calendar[24], classification: 'public_holiday', is_public_holiday: true, public_holiday_name: 'Sărbătoare de iarnă' }
      calendar[25] = { ...calendar[25], classification: 'hospital_closure', is_public_holiday: true, public_holiday_name: 'Sărbătoare de iarnă', closure: { id: 8, start_date: '2026-12-26', end_date: '2026-12-26' } }
    }
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [], meta: { calendar } }) })
  }
  await openRoster(page, true, false, [], shiftHandler)
  await expect(page.locator('th[data-calendar-class="weekend_holiday"]')).toHaveCount(1)
  await expect(page.locator('th[data-calendar-class="public_holiday"] [aria-label]')).toHaveAttribute('aria-label', 'Sărbătoare legală: Sărbătoare de iarnă')
  const overlap = page.locator('th[data-calendar-class="hospital_closure"]')
  await expect(overlap.locator('[aria-label="Perioadă de închidere: 26 decembrie 2026 – 26 decembrie 2026"]')).toHaveCount(1)
  await expect(overlap.locator('.roster-closure-marker svg')).toHaveAttribute('width', '14')
  await expect(overlap.locator('[aria-label="Sărbătoare legală: Sărbătoare de iarnă"]')).toHaveCount(1)
  await expect(overlap.locator('.roster-day-markers > span')).toHaveCount(2)
  const widths = await page.locator('.roster-grid thead th').evaluateAll((headers) => headers.slice(1).map((header) => Math.round(header.getBoundingClientRect().width)))
  expect(new Set(widths).size).toBe(1)
  expect(widths[0]).toBeGreaterThanOrEqual(44)
  expect(widths[0]).toBeLessThanOrEqual(48)
  await expect(page.getByLabel('Legendă calendar')).toHaveCount(0)
  await expect(overlap.locator('[aria-label^="Perioadă de închidere"]')).toHaveAttribute('title', 'Perioadă de închidere: 26 decembrie 2026 – 26 decembrie 2026')
  await expect(page.locator('.roster-grid thead th').nth(1).locator('.roster-weekday')).not.toContainText('.')
  await expect(page.locator('.roster-calendar-shell .roster-toolbar')).toBeVisible()
})



test('closure dates remain fully visible and align when populated in dd/mm/yyyy', async ({ page }) => {
  await page.route('**/api/hospital-closure-periods?*', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [{ id: 8, start_date: '2026-12-01', end_date: '2026-12-31' }] }) }))
  await openRoster(page)
  await page.getByRole('button', { name: 'Perioade de închidere' }).click()
  const dialog = page.getByRole('dialog', { name: 'Perioade de închidere' })
  await dialog.getByRole('button', { name: 'Editează' }).click()
  const start = page.getByRole('textbox', { name: 'Data de început', exact: true })
  const end = page.getByRole('textbox', { name: 'Data de sfârșit', exact: true })
  await expect(start).toHaveValue('01/12/2026')
  await expect(end).toHaveValue('31/12/2026')
  await start.fill('2')
  await expect(start).toHaveValue('2')
  await start.fill('31')
  await expect(start).toHaveValue('31/')
  await start.fill('31a/12b/2026')
  await expect(start).toHaveValue('31/12/2026')
  await page.getByLabel('Calendar pentru data de început').fill('2026-12-02')
  await expect(start).toHaveValue('02/12/2026')
  const sizes = await Promise.all([start, end].map((input) => input.evaluate((element) => { const rect = element.getBoundingClientRect(); return { x: Math.round(rect.x), width: Math.round(rect.width), scroll: element.scrollWidth, client: element.clientWidth } })))
  expect(sizes[0].x).toBe(sizes[1].x)
  for (const size of sizes) {
    expect(size.width).toBeGreaterThanOrEqual(160)
    expect(size.scroll).toBeLessThanOrEqual(size.client)
  }
  await page.screenshot({ path: resolve(process.cwd(), '../docs/design/screens/implementation/DS-008-dialog-closures.png') })
})

test('configuration saves fixed patterns and reports the effective date when no shifts exist', async ({ page }) => {
  const role = { id: 1, code: 'asistent-medical', name: 'Asistent medical' }
  const doctorRole = { id: 2, code: 'medic-sef', name: 'Medic șef' }
  const definitions = () => fixedPatterns.map((pattern, index) => ({ id: index + 1, ...pattern, version: { effective_from: '2027-01-01' }, requirements: [{ id: 1, role_code: role.code, role_name: role.name, required_count: 1, qualifications: [] }, { id: 2, role_code: doctorRole.code, role_name: doctorRole.name, required_count: 1, qualifications: [] }] }))
  let savedBody: { definitions: { code: string; requirements: { required_count: number; qualification_codes: string[] }[] }[] } | null = null
  await page.route('**/api/shift-definitions', async (route) => {
    if (route.request().method() === 'PUT') savedBody = route.request().postDataJSON()
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: definitions(), meta: { professional_roles: [role, doctorRole] } }) })
  })
  await page.route('**/api/qualifications', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [{ id: 4, code: 'head_nurse_substitute', name: 'Înlocuitor asistentă șefă' }] }) }))
  await openRoster(page)
  await page.getByRole('button', { name: 'Necesar de personal' }).click()
  await expect(page.getByRole('spinbutton', { name: /Medic șef/ })).toHaveCount(0)
  await page.getByRole('spinbutton', { name: 'weekday_morning: Asistent medical' }).fill('3')
  await expect(page.getByRole('checkbox', { name: /Înlocuitor/ })).toHaveCount(0)
  await page.getByRole('button', { name: 'Salvează configurația' }).click()
  await expect.poll(() => savedBody?.definitions.length).toBe(5)
  expect(savedBody?.definitions[0].requirements[0]).toMatchObject({ required_count: 3, qualification_codes: [] })
  expect(savedBody?.definitions[0].requirements[1]).toMatchObject({ required_count: 0, qualification_codes: [] })
  await expect(page.locator('.roster-dialog-status')).toContainText('1 ianuarie 2027')
  await expect(page.locator('.roster-dialog-status')).toContainText('Nu s-au creat sau modificat ture')
})

test('staffing form edits one Infirmier/Îngrijitor count', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 720 })
  const roles = [{ id: 3, code: 'infirmier', name: 'Infirmier' }, { id: 4, code: 'ingrijitor', name: 'Îngrijitor' }]
  const definitions = fixedPatterns.map((pattern, index) => ({ id: index + 1, ...pattern, requirements: [{ id: 7, role_code: 'ingrijitor', role_name: 'Infirmier/Îngrijitor', required_count: 2, qualifications: [], eligible_role_codes: ['infirmier', 'ingrijitor'] }] }))
  let saved: { definitions: { requirements: { role_code: string; required_count: number }[] }[] } | null = null
  await page.route('**/api/shift-definitions', async (route) => {
    if (route.request().method() === 'PUT') saved = route.request().postDataJSON()
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: definitions, meta: { professional_roles: roles } }) })
  })
  await openRoster(page)
  await page.getByRole('button', { name: 'Necesar de personal' }).click()
  const dialog = page.getByRole('dialog', { name: 'Necesar de personal' })
  await expect(dialog.getByRole('spinbutton')).toHaveCount(5)
  await expect(dialog.getByRole('spinbutton', { name: 'weekday_morning: Infirmier/Îngrijitor' })).toHaveValue('2')
  for (const pattern of fixedPatterns) {
    await expect(dialog.locator('legend', { hasText: pattern.name })).toContainText(`${pattern.starts_local.slice(0, 5)}–${pattern.ends_local.slice(0, 5)}`)
  }
  const content = dialog.locator('.roster-dialog-body')
  await expect(content).toHaveCSS('overflow-y', 'auto')
  expect(await content.evaluate((element) => element.scrollHeight > element.clientHeight)).toBe(true)
  await content.evaluate((element) => { element.scrollTop = element.scrollHeight })
  await expect(dialog.locator('.staff-dialog-header')).toBeInViewport()
  await expect(dialog.getByRole('button', { name: 'Salvează configurația' })).toBeInViewport()
  await content.evaluate((element) => { element.scrollTop = 0 })
  await page.screenshot({ path: resolve(process.cwd(), '../docs/design/screens/implementation/DS-008-dialog-staffing.png') })
  const numericBoxes = await dialog.getByRole('spinbutton').evaluateAll((inputs) => inputs.map((input) => Math.round(input.getBoundingClientRect().x)))
  expect(new Set(numericBoxes).size).toBe(1)
  await dialog.getByRole('spinbutton', { name: 'weekday_morning: Infirmier/Îngrijitor' }).fill('3')
  await dialog.getByRole('button', { name: 'Salvează configurația' }).click()
  await expect.poll(() => saved?.definitions[0].requirements).toEqual([{ role_code: 'ingrijitor', required_count: 3, qualification_codes: [] }])
})

test('account profile popover remains above the sticky roster header', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 720 })
  await openRoster(page)
  await page.locator('.account-menu > summary').click()
  const popover = page.locator('.account-popover')
  await expect(popover).toContainText('Elena')
  const overlapsHeader = await popover.evaluate((element) => {
    const popoverRect = element.getBoundingClientRect()
    const tableHeader = document.querySelector('.roster-grid thead')?.getBoundingClientRect()
    if (!tableHeader) return false
    const left = Math.max(popoverRect.left, tableHeader.left)
    const right = Math.min(popoverRect.right, tableHeader.right)
    const top = Math.max(popoverRect.top, tableHeader.top)
    const bottom = Math.min(popoverRect.bottom, tableHeader.bottom)
    if (left >= right || top >= bottom) return false
    const visibleElement = document.elementFromPoint((left + right) / 2, (top + bottom) / 2)
    return visibleElement !== null && element.contains(visibleElement)
  })
  expect(overlapsHeader).toBe(true)
  for (const [theme, size, viewport] of [
    ['light', 'small', { width: 390, height: 844 }],
    ['light', 'large', { width: 1440, height: 960 }],
    ['dark', 'small', { width: 390, height: 844 }],
    ['dark', 'large', { width: 1440, height: 960 }],
  ] as const) {
    await page.setViewportSize(viewport)
    await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
    await expect(popover).toBeVisible()
    await page.screenshot({ path: resolve(process.cwd(), `../docs/design/screens/implementation/DS-008-account-popover.${theme}.${size}.png`) })
  }
})

test('closure periods create, edit and delete with occurrence warnings and validation', async ({ page }) => {
  let periods = [{ id: 7, start_date: '2026-12-10', end_date: '2026-12-11' }]
  let nextId = 8
  await page.route('**/api/hospital-closure-periods**', async (route) => {
    const request = route.request()
    const url = new URL(request.url())
    if (request.method() === 'GET') return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: periods }) })
    if (request.method() === 'DELETE') {
      periods = periods.filter((period) => period.id !== Number(url.pathname.split('/').at(-1)))
      return route.fulfill({ status: 204 })
    }
    const body = request.postDataJSON() as { start_date: string; end_date: string }
    if (body.start_date <= '2026-12-11' && body.end_date >= '2026-12-10') return route.fulfill({ status: 422, contentType: 'application/json', body: JSON.stringify({ message: 'Datele se suprapun cu o perioadă existentă.' }) })
    if (request.method() === 'PATCH') periods = periods.map((period) => period.id === Number(url.pathname.split('/').at(-1)) ? { ...period, ...body } : period)
    else periods = [...periods, { id: nextId++, ...body }]
    return route.fulfill({ status: request.method() === 'POST' ? 201 : 200, contentType: 'application/json', body: JSON.stringify({ data: periods.at(-1), warnings: [{ date: body.start_date, occurrence_id: 54, shift_code: 'weekday_morning', status: 'draft' }] }) })
  })
  await openRoster(page)
  await page.getByRole('button', { name: 'Perioade de închidere' }).click()
  await expect(page.getByText('10/12/2026 – 11/12/2026')).toBeVisible()
  await page.getByRole('textbox', { name: 'Data de început', exact: true }).fill('11/12/2026')
  await page.getByRole('textbox', { name: 'Data de sfârșit', exact: true }).fill('12/12/2026')
  await page.getByRole('button', { name: 'Adaugă perioada' }).click()
  await expect(page.getByRole('alert')).toContainText('se suprapun')
  await page.getByRole('textbox', { name: 'Data de început', exact: true }).fill('20/12/2026')
  await page.getByRole('textbox', { name: 'Data de sfârșit', exact: true }).fill('21/12/2026')
  await page.getByRole('button', { name: 'Adaugă perioada' }).click()
  await expect(page.locator('.roster-dialog-status')).toContainText('Turele existente')
  await expect(page.locator('.roster-dialog-status')).toContainText('au rămas neschimbate')
  const addedPeriod = page.locator('.roster-closure-list li').filter({ hasText: '20/12/2026' })
  await addedPeriod.getByRole('button', { name: 'Editează' }).click()
  await page.getByRole('textbox', { name: 'Data de sfârșit', exact: true }).fill('22/12/2026')
  await page.getByRole('button', { name: 'Salvează modificările' }).click()
  await expect(page.locator('.roster-closure-list')).toContainText('22/12/2026')
  await addedPeriod.getByRole('button', { name: 'Elimină' }).click()
  await expect(addedPeriod).toContainText('Elimini această perioadă?')
  await addedPeriod.getByRole('button', { name: 'Confirmă eliminarea' }).click()
  await expect(page.locator('.roster-closure-list')).not.toContainText('20/12/2026')
})

test('captures the scoped roster in light and dark at compact and wide viewports', async ({ page }) => {
  await openRoster(page, true, false, [], async (route) => {
    const month = new URL(route.request().url()).searchParams.get('month') ?? '2026-12'
    const count = new Date(Number(month.slice(0, 4)), Number(month.slice(5, 7)), 0).getDate()
    const calendar = Array.from({ length: count }, (_, index) => {
      const date = `${month}-${String(index + 1).padStart(2, '0')}`
      const weekend = [0, 6].includes(new Date(`${date}T12:00:00`).getDay())
      return { date, classification: weekend ? 'weekend' : 'weekday', underlying_day_class: weekend ? 'weekend_holiday' : 'weekday', is_public_holiday: false, public_holiday_name: null, closure: null, automatic_generation_allowed: true }
    })
    if (month === '2026-12') {
      calendar[4] = { ...calendar[4], classification: 'public_holiday', is_public_holiday: true, public_holiday_name: 'Sărbătoare de probă' }
      calendar[5] = { ...calendar[5], classification: 'hospital_closure', closure: { id: 8, start_date: '2026-12-06', end_date: '2026-12-07' } }
    }
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [], meta: { calendar } }) })
  })
  for (const [theme, size, viewport] of [
    ['light', 'small', { width: 390, height: 844 }],
    ['light', 'large', { width: 1440, height: 960 }],
    ['dark', 'small', { width: 390, height: 844 }],
    ['dark', 'large', { width: 1440, height: 960 }],
  ] as const) {
    await page.setViewportSize(viewport)
    await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    await page.screenshot({ path: resolve(process.cwd(), `../docs/design/screens/implementation/DS-008.${theme}.${size}.png`), fullPage: false })
  }
})
