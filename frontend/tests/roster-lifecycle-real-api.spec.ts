import { expect, test } from '@playwright/test'
import { resolve } from 'node:path'

const e2ePassword = process.env.E2E_HEAD_NURSE_PASSWORD ?? ''

async function signInAsHeadNurse(page: import('@playwright/test').Page) {
  expect(e2ePassword, 'Set an ephemeral E2E_HEAD_NURSE_PASSWORD for the isolated browser test.').not.toBe('')
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('head-nurse-e2e@example.test')
  await page.getByLabel('Parolă').fill(e2ePassword)
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await page.getByRole('link', { name: 'Planificare' }).click()
  await expect(page.getByRole('heading', { name: 'Planificare' })).toBeVisible()
}

async function selectMonth(page: import('@playwright/test').Page, target: string) {
  let selected = false
  for (let attempt = 0; attempt < 36; attempt++) {
    const current = await page.locator('[data-roster-month]').getAttribute('data-roster-month')
    if (current === target) { selected = true; break }
    await page.getByRole('button', { name: current && current < target ? 'Luna următoare' : 'Luna anterioară' }).click()
    await expect(page.locator('[data-roster-month]')).toHaveAttribute('data-roster-month', /\d{4}-\d{2}/)
  }
  if (!selected) throw new Error(`Could not select ${target}`)
  await expect(page.locator('[data-roster-employee]').first()).toBeVisible({ timeout: 30_000 })
}

function monthOffset(offset: number) {
  const parts = new Intl.DateTimeFormat('en', { timeZone: 'Europe/Bucharest', year: 'numeric', month: '2-digit' }).formatToParts(new Date())
  const year = Number(parts.find((part) => part.type === 'year')!.value)
  const month = Number(parts.find((part) => part.type === 'month')!.value)
  const date = new Date(year, month - 1 + offset, 1, 12)
  const target = new Intl.DateTimeFormat('en', { timeZone: 'Europe/Bucharest', year: 'numeric', month: '2-digit' }).formatToParts(date)
  return `${target.find((part) => part.type === 'year')!.value}-${target.find((part) => part.type === 'month')!.value}`
}

test('December source roster uses the ordinary month workspace and shows provenance separately from cutoff @real', async ({ page }) => {
  await signInAsHeadNurse(page)
  await selectMonth(page, '2026-12')
  await expect(page.locator('.roster-month-status')).toContainText('Sursă de date · ROSTER.md', { timeout: 30_000 })
  await expect(page.locator('.roster-month-status')).not.toContainText('Termen lunar')
  const response = await page.evaluate(async () => fetch('/api/rosters?month=2026-12').then((result) => result.json()))
  expect(response.data.source_provenance.source).toBe('ROSTER.md')
  expect(response.data.assignments).toHaveLength(255)
  const decemberElevenVacancies = response.data.vacancies.filter((vacancy: { date: string }) => vacancy.date === '2026-12-11')
  expect(decemberElevenVacancies.some((vacancy: { role_code: string }) => vacancy.role_code === 'asistenta-sefa')).toBe(false)
  expect(decemberElevenVacancies.some((vacancy: { shift_code: string; role_code: string }) => vacancy.shift_code === 'weekday_night' && vacancy.role_code === 'asistent-medical')).toBe(false)
  const decemberElevenMarkerLabels = await page.locator('th[data-roster-date="2026-12-11"] .roster-vacancy-marker').evaluateAll((markers) => markers.map((marker) => marker.getAttribute('aria-label') ?? ''))
  expect(decemberElevenMarkerLabels.some((label) => label.includes('Tură de noapte') && label.includes('Asistent medical'))).toBe(false)
  await expect(page.locator('[data-roster-employee]')).toHaveCount(18)
  await expect(page.locator('[data-professional-role="asistenta-sefa"]')).toHaveCount(1)
  await expect(page.locator('[data-professional-role="asistent-medical"]')).toHaveCount(9)
  await expect(page.locator('[data-professional-role="registrator"]')).toHaveCount(1)
  await expect(page.locator('[data-professional-role="infirmier"]')).toHaveCount(3)
  await expect(page.locator('[data-professional-role="ingrijitor"]')).toHaveCount(3)
  await expect(page.locator('[data-professional-role="brancardier"]')).toHaveCount(1)
  await expect(page.locator('.roster-grid .roster-shift')).toHaveCount(255)
  const asistent4Id = response.data.assignments.find((assignment: { source_label: string; employee_id: number | null }) => assignment.source_label === 'Asistent 4')?.employee_id
  expect(asistent4Id).not.toBeNull()
  await expect(page.locator(`[data-roster-employee="${asistent4Id}"] td`).nth(19).locator('.roster-weekend_morning')).toHaveCount(1)
  await expect(page.locator('.roster-assignment-summary')).toHaveCount(0)
  await expect(page.locator('.roster-month-status')).not.toContainText(/OPTIMAL|FEASIBLE|solver|run number/i)
  await expect(page.getByRole('region', { name: 'Graficul lunar, decembrie 2026' })).toBeVisible()
})

test('a historical month remains readable and read-only after its monthly cutoff @real', async ({ page }) => {
  await signInAsHeadNurse(page)
  const historicalMonth = monthOffset(-1)
  await selectMonth(page, historicalMonth)
  await expect(page.getByRole('region', { name: /Graficul lunar/ })).toBeVisible()
  await expect(page.locator('.roster-month-status')).toContainText('Termen lunar depășit')
  await expect(page.getByRole('button', { name: 'Salvează marcajele' })).toBeDisabled()
  await expect(page.getByRole('button', { name: 'Generează grafic' })).toBeDisabled()
  const response = await page.evaluate(async (selectedMonth) => fetch(`/api/rosters?month=${selectedMonth}`).then((result) => result.json()), historicalMonth)
  expect(response.data.month).toBe(historicalMonth)
})

test('January generation uses the exact workforce and latest December boundary without invented qualifications @real', async ({ page }) => {
  test.setTimeout(360_000)
  await signInAsHeadNurse(page)

  // December is the immediately preceding, source-imported roster. No qualification assignments were approved.
  await selectMonth(page, '2027-01')
  const december = await page.evaluate(async () => fetch('/api/rosters?month=2026-12').then((result) => result.json()))
  expect(december.data.source_provenance.source).toBe('ROSTER.md')
  expect(december.data.assignments).toHaveLength(255)
  await expect(page.getByRole('button', { name: 'Generează grafic' })).toBeEnabled()
  const nurse = await page.locator('[data-professional-role="asistent-medical"]').first().getAttribute('data-roster-employee')
  expect(nurse).not.toBeNull()
  await page.getByRole('button', { name: 'C · Concediu' }).click()
  await page.locator(`[data-roster-employee="${nurse}"] td[data-roster-date="2027-01-02"] .roster-input-cell`).click()
  const generationSequence: string[] = []
  page.on('request', (request) => {
    if (request.method() === 'PUT' && request.url().includes('/api/roster-inputs?month=2027-01')) generationSequence.push('save')
    if (request.method() === 'POST' && request.url().includes('/api/rosters/generate')) generationSequence.push('generate')
  })
  const generationResponse = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().includes('/api/rosters/generate'))
  await page.getByRole('button', { name: 'Generează grafic' }).click()
  expect((await generationResponse).status()).toBe(200)
  expect(generationSequence.slice(0, 2)).toEqual(['save', 'generate'])
  await expect(page.locator('.roster-grid .roster-shift').first()).toBeVisible({ timeout: 30_000 })
  await expect(page.locator('.roster-input-status')).toContainText('Registrul a fost generat.')
  await expect(page.locator('.roster-grid thead th.roster-hours-heading')).toHaveText('Ore repartizate')
  const vacancyMarker = page.locator('.roster-vacancy-marker').first()
  await expect(vacancyMarker).toBeVisible()
  await vacancyMarker.click()
  const vacancyInspector = page.getByRole('status', { name: 'Loc neacoperit' })
  await expect(vacancyInspector.locator('strong')).toContainText(/\d+ ianuarie 2027 ·/)
  await expect(vacancyInspector.locator('span')).toHaveText(/\S+/)
  await vacancyInspector.getByRole('button', { name: 'Selectează instrumentul turei' }).click()
  await expect(page.locator('.roster-shift-tool[aria-pressed="true"]')).toHaveCount(1)
  await expect(page.locator('.roster-shift-legend')).toHaveCount(0)
  await expect(page.locator('.roster-shift-tool[data-shift-code="weekend_morning"] .roster-shift-badge-segment')).toHaveText(['8', '4'])
  await expect(page.locator('.roster-grid [data-roster-hours]').first()).toBeVisible()
  await expect(page.locator('.roster-shift-tool[data-shift-code="weekday_morning"]')).toBeVisible()
  const scrolledAssignment = page.locator('.roster-grid tbody tr[data-roster-employee]:has(.roster-shift)').last().locator('.roster-shift').last()
  await expect(scrolledAssignment).toBeVisible()
  await scrolledAssignment.scrollIntoViewIfNeeded()
  const shiftAlignment = await scrolledAssignment.evaluate((shift) => {
    const shiftRect = shift.getBoundingClientRect()
    const cellRect = shift.closest('td')!.getBoundingClientRect()
    return { dx: Math.abs(shiftRect.left + shiftRect.width / 2 - (cellRect.left + cellRect.width / 2)), dy: Math.abs(shiftRect.top + shiftRect.height / 2 - (cellRect.top + cellRect.height / 2)), height: cellRect.height }
  })
  expect(shiftAlignment.dx).toBeLessThanOrEqual(1)
  expect(shiftAlignment.dy).toBeLessThanOrEqual(1)
  expect(shiftAlignment.height).toBeGreaterThanOrEqual(48)
  const assignmentClass = await scrolledAssignment.getAttribute('class')
  const assignmentShiftCode = assignmentClass?.split(/\s+/).find((name) => name.startsWith('roster-') && name !== 'roster-shift')?.slice('roster-'.length)
  const assignedEmployeeId = await scrolledAssignment.locator('xpath=ancestor::tr[@data-roster-employee]').getAttribute('data-roster-employee')
  expect(assignmentShiftCode).toBeTruthy()
  const cellDate = await scrolledAssignment.locator('xpath=ancestor::td').getAttribute('data-roster-date')
  const targetCell = page.locator(`[data-roster-employee="${assignedEmployeeId}"] td[data-roster-date="${cellDate}"]`)
  const targetInput = targetCell.locator('.roster-input-cell')
  const placeToEdit = await page.evaluate(async ({ date, shiftCode, employeeId }) => {
    const [occurrences, roster] = await Promise.all([
      fetch('/api/shifts?month=2027-01').then((result) => result.json()),
      fetch('/api/rosters?month=2027-01').then((result) => result.json()),
    ])
    const occurrence = occurrences.data.find((item: { roster_date: string; shift_code: string }) => item.roster_date === date && item.shift_code === shiftCode)
    return roster.data.assignments.find((item: { occurrence_id: number; employee_id: number | null }) => item.occurrence_id === occurrence.id && item.employee_id === Number(employeeId))
  }, { date: cellDate, shiftCode: assignmentShiftCode!, employeeId: assignedEmployeeId! })
  expect(placeToEdit).toBeTruthy()
  await page.locator('.roster-input-actions').getByRole('button', { name: 'Șterge' }).click()
  const eraseResponse = page.waitForResponse((response) => response.request().method() === 'PATCH' && response.url().includes('/api/rosters/2027-01/assignments/'))
  await targetInput.click()
  expect((await eraseResponse).status()).toBe(200)
  await expect(targetCell.locator('.roster-shift')).toHaveCount(0)
  await page.locator(`.roster-shift-tool[data-shift-code="${assignmentShiftCode}"]`).click()
  const applyResponse = page.waitForResponse((response) => response.request().method() === 'PATCH' && response.url().includes('/api/rosters/2027-01/assignments/'))
  await targetInput.click()
  expect((await applyResponse).status()).toBe(200)
  await expect(page.getByRole('dialog', { name: 'Corectează atribuirea' })).toHaveCount(0)
  await expect(targetCell.locator(`.roster-shift.roster-${assignmentShiftCode}`)).toBeVisible()
  const appliedRoster = await page.evaluate(async () => fetch('/api/rosters?month=2027-01').then((result) => result.json()))
  expect(appliedRoster.data.assignments.find((item: { place_id: string }) => item.place_id === placeToEdit.place_id)?.employee_id).toBe(Number(assignedEmployeeId))
  expect(cellDate).toMatch(/^2027-01-\d{2}$/)
  const savedMarks = await page.evaluate(async () => fetch('/api/roster-inputs?month=2027-01').then((result) => result.json()))
  expect(savedMarks.data).toContainEqual({ employee_id: Number(nurse), date: '2027-01-02', mark: 'C' })
  const january = await page.evaluate(async () => fetch('/api/rosters?month=2027-01').then((result) => result.json()))
  expect(january.data.status).toBe('draft')
  expect(january.data.assignments.some((assignment: { employee_id: number | null }) => assignment.employee_id !== null)).toBe(true)
  expect(Array.isArray(january.data.vacancies)).toBe(true)
  const expectedHours = Number(january.data.monthly_scheduled_hours[String(nurse)] ?? 0).toLocaleString('ro-RO', { maximumFractionDigits: 2 })
  await expect(page.locator(`[data-roster-hours="${nurse}"]`)).toHaveText(expectedHours)
  expect(january.data.findings.hard_violations).toEqual([])
  await expect(page.locator('.roster-month-status')).not.toContainText(/OPTIMAL|FEASIBLE|solver|run number/i)
  await page.locator('.roster-grid-wrap').evaluate((element) => { element.scrollLeft = 0; element.scrollTop = 0 })
  for (const [width, height, size] of [[390, 844, 'compact'], [1440, 960, 'wide']] as const) {
    await page.setViewportSize({ width, height })
    await page.evaluate(() => window.scrollTo(0, 0))
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { localStorage.setItem('theme', value); document.documentElement.dataset.theme = value }, theme)
      await page.evaluate(() => window.scrollTo(0, 0))
      await page.screenshot({ path: resolve(process.cwd(), `../docs/design/screens/implementation/DS-008.roster-repair-${theme}.${size}.png`), fullPage: true })
    }
  }


})

test('generation stops when saving pending marks fails and leaves the mark visible @real', async ({ page }) => {
  await signInAsHeadNurse(page)
  await selectMonth(page, '2027-02')
  const nurse = await page.locator('[data-professional-role="asistent-medical"]').first().getAttribute('data-roster-employee')
  expect(nurse).not.toBeNull()
  await page.getByRole('button', { name: 'C · Concediu' }).click()
  const markCell = page.locator(`[data-roster-employee="${nurse}"] td[data-roster-date="2027-02-01"] .roster-input-cell`)
  await markCell.click()
  let generationRequests = 0
  page.on('request', (request) => { if (request.method() === 'POST' && request.url().includes('/api/rosters/generate')) generationRequests += 1 })
  await page.route((url) => url.pathname === '/api/roster-inputs' && url.searchParams.get('month') === '2027-02', async (route) => {
    if (route.request().method() === 'PUT') await route.fulfill({ status: 500, contentType: 'application/json', body: JSON.stringify({ message: 'Eroare temporară de salvare.' }) })
    else await route.continue()
  })
  await page.getByRole('button', { name: 'Generează grafic' }).click()
  await expect(page.getByRole('alert')).toContainText('Graficul nu a fost generat')
  await expect(markCell.locator('.roster-mark-badge')).toHaveText('C')
  expect(generationRequests).toBe(0)
})
