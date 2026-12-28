import { expect, test } from '@playwright/test'
import { mkdirSync } from 'node:fs'
import { resolve } from 'node:path'

const password = process.env.E2E_HEAD_NURSE_PASSWORD ?? ''
test.use({ timezoneId: 'Europe/Bucharest' })

test('Pontaj shift badges keep palette, detail and responsive layout for both leadership roles', async ({ page }) => {
  test.setTimeout(90_000)
  const output = '/tmp/p47-pontaj-refinement'
  mkdirSync(output, { recursive: true })
  let signedIn = false
  let role: 'head_nurse' | 'head_doctor' = 'head_nurse'
  const month = '2026-12'
  const employeeNames = ['Ana Popescu', 'Mara Ionescu', 'Ioana Stan', 'Elena Radu', 'Maria Dumitru', 'Andreea Matei', 'Alexandra Stoica', 'Cristina Marin', 'Gabriela Florea', 'Nicoleta Dobre', 'Daniela Tudor', 'Simona Ilie', 'Laura Barbu', 'Oana Preda', 'Mihaela Pavel', 'Alina Nistor', 'Irina Munteanu', 'Claudia Enache']
  const professions = ['Asistentă medicală', 'Medic specialist', 'Infirmieră']
  const people = employeeNames.map((name, index) => ({ id: index + 1, name, professional_role: professions[index % professions.length] }))
  const shifts = [
    { id: 11, employeeId: 1, date: `${month}-01`, name: 'Tură de zi', starts: '07:00', ends: '15:00' },
    { id: 12, employeeId: 1, date: `${month}-02`, name: 'După-amiază lucrătoare', starts: '15:00', ends: '23:00' },
    { id: 13, employeeId: 1, date: `${month}-03`, name: 'Noapte lucrătoare', starts: '23:00', ends: '07:00', nextDay: true },
    { id: 14, employeeId: 2, date: `${month}-04`, name: 'Tură de zi 12 ore', starts: '07:00', ends: '19:00' },
  ]
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/login', (route) => { signedIn = true; return route.fulfill({ status: 204 }) })
  await page.route('**/api/user', (route) => route.fulfill(signedIn ? { status: 200, json: { data: { id: 10, name: 'Utilizator test', email: 'test@example.test', application_role: role } } } : { status: 401, json: { message: 'Unauthenticated.' } }))
  await page.route('**/api/payroll-reports?month=*', (route) => route.fulfill({ json: { data: {
    month,
    status: 'preparation',
    current_version: 0,
    snapshot: {
      month,
      rows: shifts.map((shift) => ({
        employee: people.find((person) => person.id === shift.employeeId),
        assignment: { id: shift.id, roster_date: shift.date, shift: shift.name, starts_at: `${shift.date}T${shift.starts}:00+02:00`, ends_at: `${shift.nextDay ? `${month}-04` : shift.date}T${shift.ends}:00+02:00` },
        attendance: shift.id === 14 ? { clocked_in_at: `${shift.date}T07:00:00+02:00`, clocked_out_at: `${shift.date}T19:00:00+02:00`, estimated: true, verified: true } : null,
        classified_absence: null,
        status: shift.id === 14 ? 'complete' : 'scheduled',
        planned_minutes: shift.id === 14 ? 720 : 480,
        worked_minutes: shift.id === 14 ? 715 : null,
      })),
      summary: people.map((employee) => ({ employee, planned_minutes: 1200, worked_minutes: 715, difference_minutes: -485, incomplete_count: 0, estimated_minutes: employee.id === 2 ? 715 : 0, shift_counts: { morning: 1, afternoon: 1, night: 1 }, leave_hours: { CO: 0, CM: 0 }, absence_days: { E: 0, 'Ab.': 0 }, premium_eligible: employee.id === 1 })),
      submission_blockers: [],
      sources: { classified_days: {}, roster_inputs: [] },
    },
    versions: [],
  } } }))

  for (const currentRole of ['head_nurse', 'head_doctor'] as const) {
    role = currentRole
    signedIn = false
    await page.goto('/')
    await page.getByLabel('Adresă de e-mail').fill(`${currentRole}@example.test`)
    await page.getByLabel('Parolă', { exact: true }).fill('test-password')
    await page.getByRole('button', { name: 'Autentificare' }).click()
    await page.getByRole('link', { name: 'Pontaj lunar' }).click()
    await page.getByLabel('Luna raportată').fill(month)
    await expect(page.locator('.pontaj-table tbody tr')).toHaveCount(18)
    await expect(page.locator('.pontaj-shift')).toHaveCount(4)
    await expect(page.locator('.pontaj-table thead tr:nth-child(2) .day-column')).toHaveCount(31)
    await expect(page.locator('.pontaj-table thead tr:nth-child(2) .sum-head')).toHaveCount(10)
    await expect(page.locator('.pontaj-table thead tr:nth-child(2) .sum-head').last()).toHaveText('Spor')
    await expect(page.locator('.pontaj-shift').nth(0)).toHaveClass(/tone-blue/)
    await expect(page.locator('.pontaj-shift').nth(1)).toHaveClass(/tone-green/)
    await expect(page.locator('.pontaj-shift').nth(2)).toHaveClass(/tone-red/)
    await expect(page.locator('.pontaj-shift').nth(3)).toHaveText('12')
    await expect(page.locator('.pontaj-shift').nth(1)).toHaveAttribute('title', /După-amiază lucrătoare.*15:00–23:00.*8 ore planificate/)
    await page.locator('.pontaj-shift').nth(0).focus()
    await expect(page.locator('.pontaj-shift').nth(0)).toBeFocused()
    expect(await page.locator('.pontaj-shift').nth(0).evaluate((element) => getComputedStyle(element, '::after').display)).toBe('block')
    await expect(page.locator('.pontaj-table .premium').nth(0)).toHaveText('DA')
    await expect(page.locator('.pontaj-table .premium').nth(1)).toHaveText('NU')
    await expect(page.locator('.pontaj-table .worked').nth(1)).toHaveText('11:55')
    await expect(page.locator('.pontaj-shift').nth(3)).toHaveAttribute('title', /12 ore planificate.*11:55 lucrate/)
    await expect(page.locator('.pontaj-table .estimate-label')).toHaveCount(0)
    await expect(page.locator('.pontaj-table')).not.toContainText(' · E')

    for (const width of [390, 768, 1440]) {
      await page.setViewportSize({ width, height: width === 390 ? 844 : 960 })
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
      for (const theme of ['light', 'dark']) {
        await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
        await page.screenshot({ path: resolve(output, `DS-012.${currentRole}.${theme}.${width}.png`), fullPage: true })
      }
    }

    await page.setViewportSize({ width: 1062, height: 734 })
    await page.emulateMedia({ media: 'print' })
    const printLayout = await page.locator('.pontaj-table').evaluate((table) => {
      const page = table.closest('.pontaj-page')!
      const frame = table.closest('.pontaj-table-frame')!
      const tableBounds = table.getBoundingClientRect()
      const pageBounds = page.getBoundingClientRect()
      const lastHeaderBounds = table.querySelector('thead tr:nth-child(2) .sum-head:last-child')!.getBoundingClientRect()
      const lastValueBounds = table.querySelector('tbody tr:last-child .premium')!.getBoundingClientRect()
      return { tableWidth: tableBounds.width, pageWidth: pageBounds.width, lastHeaderRight: lastHeaderBounds.right, lastValueRight: lastValueBounds.right, frameOverflow: getComputedStyle(frame).overflowX, tableLayout: getComputedStyle(table).tableLayout }
    })
    expect(printLayout.tableWidth).toBeLessThanOrEqual(printLayout.pageWidth + 1)
    expect(printLayout.lastHeaderRight).toBeLessThanOrEqual(printLayout.pageWidth + 1)
    expect(printLayout.lastValueRight).toBeLessThanOrEqual(printLayout.pageWidth + 1)
    expect(printLayout.frameOverflow).toBe('visible')
    expect(printLayout.tableLayout).toBe('fixed')
    const pdfPath = resolve(output, `DS-012.${currentRole}.landscape.pdf`)
    await page.pdf({ path: pdfPath, format: 'A4', landscape: true, printBackground: true, preferCSSPageSize: true })
    await page.screenshot({ path: resolve(output, `DS-012.${currentRole}.print.png`), fullPage: true })
    await page.emulateMedia({ media: 'screen' })
  }
})

test('Head Nurse opens Pontaj from the real API and captures DS-012 themes and sizes @real @pontaj', async ({ page }) => {
  expect(password).not.toBe('')
  await page.addInitScript(() => {
    localStorage.setItem('theme', 'light')
    ;(window as Window & { __pontajPrintCount?: number }).__pontajPrintCount = 0
    window.print = () => { (window as Window & { __pontajPrintCount?: number }).__pontajPrintCount = ((window as Window & { __pontajPrintCount?: number }).__pontajPrintCount ?? 0) + 1 }
  })
  const responsePromise = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/payroll-reports')
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('head-nurse-e2e@example.test')
  await page.getByLabel('Parolă').fill(password)
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await expect(page.locator('.head-home')).toBeVisible()
  await page.getByRole('link', { name: 'Pontaj lunar' }).click()
  const response = await responsePromise
  expect(response.status()).toBe(200)
  await expect(page.getByRole('heading', { name: 'Pontaj lunar' })).toBeVisible()
  await expect(page.locator('.pontaj-eyebrow')).toHaveCount(0)
  await expect(page.locator('.pontaj-table')).toBeVisible()
  const shift = page.locator('.pontaj-shift').first()
  await expect(shift).toBeVisible()
  await expect(shift).toHaveText(/^(8|12)$/)
  await expect(shift).toHaveAttribute('title', /Zi lucrătoare.*07:00–15:00.*8 ore planificate/)
  await shift.focus()
  await expect(shift).toBeFocused()
  await expect(page.locator('.pontaj-table .estimate-label')).toHaveCount(0)
  await expect(page.locator('.pontaj-table .premium').first()).toHaveText(/^(DA|NU)$/)
  await expect(page.locator('.pontaj-status')).toContainText('În pregătire')
  await expect(page.getByRole('button', { name: 'Exportă PDF' })).toBeVisible()
  await page.getByRole('button', { name: 'Exportă PDF' }).click()
  await expect.poll(() => page.evaluate(() => (window as Window & { __pontajPrintCount?: number }).__pontajPrintCount)).toBe(1)
  await page.emulateMedia({ media: 'print' })
  await page.pdf({ path: '/docs/design/screens/implementation/DS-012.preview.pdf', format: 'A4', landscape: true, printBackground: true, preferCSSPageSize: true })
  await page.screenshot({ path: '/docs/design/screens/implementation/DS-012.print-preview.png', fullPage: true })
  await page.emulateMedia({ media: 'screen' })

  for (const width of [390, 768, 1440]) {
    await page.setViewportSize({ width, height: width === 390 ? 844 : 960 })
    await expect(page.locator('.pontaj-table')).toBeVisible()
    await page.screenshot({ path: `/docs/design/screens/implementation/DS-012.light.${width}.png`, fullPage: true })
    await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
    await page.screenshot({ path: `/docs/design/screens/implementation/DS-012.dark.${width}.png`, fullPage: true })
    await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'light')
  }
})
