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

test('December source roster uses the ordinary month workspace while provenance stays in the API @real', async ({ page }) => {
  await signInAsHeadNurse(page)
  await selectMonth(page, '2026-12')
  await expect(page.locator('.roster-month-status')).not.toContainText('ROSTER.md', { timeout: 30_000 })
  await expect(page.locator('.roster-month-status')).not.toContainText('Termen lunar')
  const response = await page.evaluate(async () => fetch('/api/rosters?month=2026-12').then((result) => result.json()))
  expect(response.data.source_provenance.source).toBe('ROSTER.md')
  expect(response.data.assignments).toHaveLength(253)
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
  await expect(page.locator('.roster-grid .roster-shift')).toHaveCount(253)
  const asistent4Id = response.data.assignments.find((assignment: { source_label: string; employee_id: number | null }) => assignment.source_label === 'Asistent 4')?.employee_id
  expect(asistent4Id).not.toBeNull()
  await expect(page.locator(`[data-roster-employee="${asistent4Id}"] td[data-roster-date="2026-12-13"]`).locator('.roster-weekend_morning')).toHaveCount(1)
  await expect(page.locator('.roster-assignment-summary')).toHaveCount(0)
  await expect(page.locator('.roster-month-status')).not.toContainText(/OPTIMAL|FEASIBLE|solver|run number/i)
  await expect(page.getByRole('region', { name: 'Graficul lunar, decembrie 2026' })).toBeVisible()
})

test('a historical month remains readable and read-only after its monthly cutoff @real', async ({ page }) => {
  await signInAsHeadNurse(page)
  const historicalMonth = monthOffset(-1)
  await selectMonth(page, historicalMonth)
  await expect(page.getByRole('region', { name: /Graficul lunar/ })).toBeVisible()
  await expect(page.locator('.roster-month-status')).toContainText('Termenul de modificare pentru această lună a trecut')
  await expect(page.getByRole('button', { name: 'Salvează marcajele' })).toBeDisabled()
  await expect(page.getByRole('button', { name: 'Generează grafic' })).toBeDisabled()
  const response = await page.evaluate(async (selectedMonth) => fetch(`/api/rosters?month=${selectedMonth}`).then((result) => result.json()), historicalMonth)
  expect(response.data.month).toBe(historicalMonth)
})

test('repeated preparation saves retain previously saved manual assignments @real', async ({ page }) => {
  await signInAsHeadNurse(page)
  await selectMonth(page, '2027-03')
  const nurseRows = page.locator('[data-professional-role="asistent-medical"]')
  const firstNurse = await nurseRows.first().getAttribute('data-roster-employee')
  const secondNurse = await nurseRows.nth(1).getAttribute('data-roster-employee')
  expect(firstNurse).not.toBeNull()
  expect(secondNurse).not.toBeNull()

  await page.locator('.roster-shift-tool[data-shift-code="weekday_morning"]').click()
  await page.locator(`[data-roster-employee="${firstNurse}"] td[data-roster-date="2027-03-01"] .roster-input-cell`).click()
  const firstSave = page.waitForResponse((response) => response.request().method() === 'PUT' && response.url().includes('/api/rosters/2027-03/preparation'))
  await page.getByRole('button', { name: 'Salvează marcajele' }).click()
  expect((await firstSave).status()).toBe(200)
  const manualBefore = await page.evaluate(async () => (await fetch('/api/rosters?month=2027-03').then((response) => response.json())).data.assignments.filter((row: { source: string }) => row.source === 'manual'))
  expect(manualBefore).toHaveLength(1)

  await page.getByRole('button', { name: 'PD · Preferință dimineață' }).click()
  await page.locator(`[data-roster-employee="${secondNurse}"] td[data-roster-date="2027-03-02"] .roster-input-cell`).click()
  const secondSave = page.waitForResponse((response) => response.request().method() === 'PUT' && response.url().includes('/api/rosters/2027-03/preparation'))
  await page.getByRole('button', { name: 'Salvează marcajele' }).click()
  expect((await secondSave).status()).toBe(200)
  const manualAfter = await page.evaluate(async () => (await fetch('/api/rosters?month=2027-03').then((response) => response.json())).data.assignments.filter((row: { source: string }) => row.source === 'manual'))
  expect(manualAfter).toHaveLength(1)
  expect(manualAfter[0]).toMatchObject({ assignment_id: manualBefore[0].assignment_id, occurrence_id: manualBefore[0].occurrence_id, employee_id: manualBefore[0].employee_id, place_id: manualBefore[0].place_id, source: 'manual' })
  expect(manualAfter[0].roster_version).toBeGreaterThan(manualBefore[0].roster_version)
})

test('warning details are specific and long publication lists keep the dialog actions visible @real', async ({ page }) => {
  test.setTimeout(90_000)
  await signInAsHeadNurse(page)
  await page.setViewportSize({ width: 1280, height: 620 })
  await selectMonth(page, '2027-03')
  const { occurrence, employee } = await page.evaluate(async () => {
    await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
    const token = decodeURIComponent(document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '')
    const [existingResponse, employeeResponse] = await Promise.all([
      fetch('/api/shifts?month=2027-03').then((response) => response.json()),
      fetch('/api/employees').then((response) => response.json()),
    ])
    let occurrence = existingResponse.data.find((item: { shift_code: string }) => item.shift_code === 'weekday_morning')
    if (!occurrence) {
      const shiftResponse = await fetch('/api/shifts', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify({ date: '2027-03-01', shift_code: 'weekday_morning' }) }).then((response) => response.json())
      occurrence = shiftResponse.data
    }
    return {
      occurrence,
      employee: employeeResponse.data.find((item: { professional_role: { code: string } }) => item.professional_role.code === 'asistent-medical'),
    }
  })
  expect(occurrence).toBeTruthy()
  expect(employee).toBeTruthy()
  const warningEmployeeName = employee.name
  let includeHardViolation = true
  await page.route((url) => url.pathname === '/api/rosters' && url.searchParams.get('month') === '2027-03', async (route) => {
    const rosterResponse = await route.fetch()
    const payload = await rosterResponse.json()
    payload.data.status = 'draft'
    payload.data.assignments = []
    payload.data.provenance = { run_number: 1, created_at: '2027-02-01T10:00:00+02:00', created_by_user_id: 1, input_fingerprint: 'test', solver_identity: 'test', solver_status: 'OPTIMAL', optimality_proven: true, elapsed_ms: 1 }
    payload.data.vacancies = Array.from({ length: 28 }, (_, index) => {
      const day = String(index < 3 ? 1 : index - 1).padStart(2, '0')
      return { place_id: `test-place-${day}`, finding_code: 'coverage.place_unfilled', explanation: 'Locul de personal nu este acoperit.', occurrence_id: occurrence.id, date: `2027-03-${day}`, shift_code: `shift-${index + 1}`, shift_name: `Tură ${day}`, starts_local: '07:00:00', ends_local: '15:00:00', role_code: 'asistent-medical', role_name: 'Asistent medical' }
    })
    const warning = { code: 'hours.weekly_cap', occurrence_id: occurrence.id, employee_id: employee.id, place_id: null, details: { hours: 56, week: '2027-09' } }
    payload.data.findings.warnings = [warning, warning, { ...warning, code: 'rest.consecutive_workdays', details: { days: 6 } }, ...Array.from({ length: 26 }, (_, index) => ({ ...warning, details: { hours: 57 + index, week: '2027-09' } }))]
    payload.data.findings.context_findings = []
    payload.data.findings.hard_violations = includeHardViolation ? [{ code: 'assignment.role_mismatch', occurrence_id: occurrence.id, employee_id: employee.id, place_id: null, details: {} }] : []
    payload.data.vacancies_fingerprint = 'test-vacancies'
    payload.data.warnings_fingerprint = 'test-warnings'
    await route.fulfill({ response: rosterResponse, body: JSON.stringify(payload) })
  })
  await page.getByRole('button', { name: 'Luna anterioară' }).click()
  await expect(page.locator('[data-roster-month]')).toHaveAttribute('data-roster-month', '2027-02')
  await page.getByRole('button', { name: 'Luna următoare' }).click()
  await expect(page.locator('[data-roster-month]')).toHaveAttribute('data-roster-month', '2027-03')
  const marker = page.locator(`th[data-roster-date="${occurrence.roster_date}"] .roster-vacancy-marker`)
  await expect(marker).toHaveAttribute('aria-label', /3 locuri neacoperite și 29 probleme de planificare/)
  await expect(page.locator('.roster-month-status')).not.toContainText('Acoperirea maximă')
  await expect(page.locator('.roster-month-status')).not.toContainText('Nu au fost disponibile toate datele')
  await marker.hover()
  const inspector = page.getByRole('tooltip', { name: 'Constatări de personal pentru 1 martie 2027' })
  await expect(inspector).toContainText(warningEmployeeName)
  await expect(inspector).toContainText('56 de ore')
  await expect(inspector).toContainText(/săptămâna \d+ martie–\d+ martie/)
  await expect(inspector).toContainText('nu este eligibil pentru acest loc')
  await expect(inspector).toContainText('Asistent medical: 0 din 3 locuri acoperite; 3 neacoperite.')
  await expect(inspector).not.toContainText('2027-09')
  expect(await inspector.evaluate((element) => element.scrollHeight > element.clientHeight)).toBe(true)
  const popoverBounds = await inspector.evaluate((element) => {
    const rect = element.getBoundingClientRect()
    return { top: rect.top, left: rect.left, right: rect.right, bottom: rect.bottom, height: rect.height, scrollHeight: element.scrollHeight }
  })
  expect(popoverBounds.left).toBeGreaterThanOrEqual(0)
  expect(popoverBounds.right).toBeLessThanOrEqual(1280)
  expect(popoverBounds.top).toBeGreaterThanOrEqual(0)
  expect(popoverBounds.bottom).toBeLessThanOrEqual(620)
  await inspector.evaluate((element) => { element.scrollTop = element.scrollHeight })
  await marker.focus()
  await expect(inspector).toBeVisible()
  await page.mouse.move(4, 4)
  await expect(inspector).toBeHidden()
  await marker.evaluate((element) => element.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, pointerType: 'touch' })))
  await expect(inspector).toBeVisible()
  await marker.evaluate((element) => element.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, pointerType: 'touch' })))
  await expect(inspector).toBeHidden()
  await expect(page.getByRole('button', { name: 'Publică graficul' })).toBeDisabled()
  await expect(page.locator('.roster-month-status')).toContainText('Publicarea este blocată')

  const workspaceMetrics = await page.locator('.roster-calendar-shell').evaluate((shell) => {
    const main = document.querySelector('.desktop-main')!
    const grid = shell.querySelector('.roster-grid-wrap')!
    const toolbar = shell.querySelector('.roster-input-toolbar')!
    const header = shell.querySelector('.roster-grid thead th')!
    return {
      shellHeight: shell.getBoundingClientRect().height,
      mainHeight: main.clientHeight,
      gridClientHeight: grid.clientHeight,
      gridScrollHeight: grid.scrollHeight,
      gridClientWidth: grid.clientWidth,
      gridScrollWidth: grid.scrollWidth,
      toolbarHeight: toolbar.getBoundingClientRect().height,
      headerPosition: getComputedStyle(header).position,
      mainCanScroll: main.scrollHeight > main.clientHeight,
    }
  })
  expect(workspaceMetrics.shellHeight).toBeLessThan(workspaceMetrics.mainHeight)
  expect(workspaceMetrics.gridScrollHeight).toBeGreaterThan(workspaceMetrics.gridClientHeight)
  expect(workspaceMetrics.gridScrollWidth).toBeGreaterThan(workspaceMetrics.gridClientWidth)
  expect(workspaceMetrics.toolbarHeight).toBeGreaterThan(0)
  expect(workspaceMetrics.headerPosition).toBe('sticky')
  expect(workspaceMetrics.mainCanScroll).toBe(true)
  await expect(page.getByRole('heading', { name: 'Instrumente' })).toBeVisible()
  await expect(page.locator('.roster-input-actions button')).toHaveCount(2)

  await page.keyboard.press('Escape')
  includeHardViolation = false
  await page.getByRole('button', { name: 'Luna anterioară' }).click()
  await page.getByRole('button', { name: 'Luna următoare' }).click()
  await expect(page.locator('[data-roster-month]')).toHaveAttribute('data-roster-month', '2027-03')
  await page.getByRole('button', { name: 'Publică graficul' }).click()
  const dialog = page.getByRole('dialog', { name: 'Confirmă publicarea' })
  await expect(dialog.locator('.roster-vacancy-list li')).toHaveCount(28)
  await expect(dialog.locator('.roster-publication-warnings li')).toHaveCount(28)
  const scrollArea = dialog.locator('.roster-confirm-body')
  expect(await scrollArea.evaluate((element) => element.scrollHeight > element.clientHeight)).toBe(true)
  await scrollArea.evaluate((element) => { element.scrollTop = element.scrollHeight })
  await expect(dialog.getByRole('heading', { name: 'Confirmi publicarea graficului?' })).toBeVisible()
  await expect(dialog.getByRole('button', { name: 'Confirmă publicarea cu lipsuri' })).toBeVisible()
  await expect(dialog.getByRole('button', { name: 'Confirmă publicarea cu lipsuri' })).toBeDisabled()
  await dialog.getByRole('checkbox').check()
  await expect(dialog.getByRole('button', { name: 'Confirmă publicarea cu lipsuri' })).toBeEnabled()
  await dialog.getByRole('button', { name: 'Revino la grafic' }).click()
  await page.getByRole('button', { name: 'Publică graficul' }).click()
  await expect(dialog.getByRole('checkbox')).not.toBeChecked()
  await scrollArea.evaluate((element) => { element.scrollTop = element.scrollHeight })
  for (const theme of ['light', 'dark'] as const) {
    await page.evaluate((value) => { localStorage.setItem('theme', value); document.documentElement.dataset.theme = value }, theme)
    await page.screenshot({ path: resolve(process.cwd(), `../docs/design/screens/implementation/DS-008.publication-${theme}.png`), fullPage: true })
  }
})

test('January generation uses the exact workforce and latest December boundary without invented qualifications @real', async ({ page }) => {
  test.setTimeout(360_000)
  await signInAsHeadNurse(page)

  // December is the immediately preceding, source-imported roster. No qualification assignments were approved.
  await selectMonth(page, '2027-01')
  const december = await page.evaluate(async () => fetch('/api/rosters?month=2026-12').then((result) => result.json()))
  expect(december.data.source_provenance.source).toBe('ROSTER.md')
  expect(december.data.assignments).toHaveLength(253)
  await expect(page.getByRole('button', { name: 'Generează grafic' })).toBeEnabled()
  await expect(page.locator('.roster-grid thead th.roster-hours-heading, .roster-grid thead th.roster-premium-heading')).toHaveCount(0)
  const nurse = await page.locator('[data-professional-role="asistent-medical"]').first().getAttribute('data-roster-employee')
  expect(nurse).not.toBeNull()
  await page.getByRole('button', { name: 'C · Concediu' }).click()
  await page.locator(`[data-roster-employee="${nurse}"] td[data-roster-date="2027-01-02"] .roster-input-cell`).click()
  const generationSequence: string[] = []
  page.on('request', (request) => {
    if (request.method() === 'PUT' && request.url().includes('/api/rosters/2027-01/preparation')) generationSequence.push('save')
    if (request.method() === 'POST' && request.url().includes('/api/rosters/generate')) generationSequence.push('generate')
  })
  const generationResponse = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().includes('/api/rosters/generate'))
  await page.getByRole('button', { name: 'Generează grafic' }).click()
  await expect(page.getByRole('status').filter({ hasText: 'Se generează graficul.' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Se generează…' })).toBeDisabled()
  for (const theme of ['light', 'dark'] as const) {
    await page.evaluate((value) => { localStorage.setItem('theme', value); document.documentElement.dataset.theme = value }, theme)
    await page.screenshot({ path: resolve(process.cwd(), `../docs/design/screens/implementation/DS-008.generating-${theme}.png`), fullPage: true })
  }
  expect((await generationResponse).status()).toBe(200)
  expect(generationSequence.slice(0, 2)).toEqual(['save', 'generate'])
  await expect(page.locator('.roster-grid .roster-shift').first()).toBeVisible({ timeout: 30_000 })
  await expect(page.locator('.roster-input-status')).toContainText('Graficul a fost generat.')
  await expect(page.locator('.roster-grid thead th.roster-hours-heading')).toHaveText('Ore')
  await expect(page.locator('.roster-grid thead th.roster-premium-heading')).toHaveText('Ture')
  const vacancyMarker = page.locator('.roster-vacancy-marker').first()
  await expect(vacancyMarker).toBeVisible()
  await vacancyMarker.hover()
  const vacancyInspector = page.getByRole('tooltip', { name: /Constatări de personal pentru/ })
  await expect(vacancyInspector.locator('strong')).toContainText(/\d+ ianuarie 2027 · Probleme de personal/)
  await expect(vacancyInspector.locator('li').first()).toHaveText(/\S+/)
  await expect(page.locator('.roster-shift-tool[aria-pressed="true"]')).toHaveCount(0)
  await page.keyboard.press('Escape')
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
  const eraseResponse = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().includes('/api/rosters/2027-01/assignments'))
  await targetInput.click()
  expect((await eraseResponse).status()).toBe(200)
  await expect(targetCell.locator('.roster-shift')).toHaveCount(0)
  await page.locator(`.roster-shift-tool[data-shift-code="${assignmentShiftCode}"]`).click()
  const applyResponse = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().includes('/api/rosters/2027-01/assignments'))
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
  for (const [width, height, size] of [[390, 844, 'compact'], [768, 960, 'medium'], [1920, 1080, 'wide']] as const) {
    await page.setViewportSize({ width, height })
    await page.evaluate(() => window.scrollTo(0, 0))
    await expect(page.locator('.roster-monthbar')).toHaveCSS('flex-wrap', 'nowrap')
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    const responsiveLayout = await page.evaluate(() => {
      const calendar = document.querySelector('.roster-calendar')!.getBoundingClientRect()
      const tools = document.querySelector('.roster-input-toolbar')?.getBoundingClientRect()
      const table = document.querySelector('.roster-grid-wrap')!
      return {
        toolsBelowTable: tools ? tools.top >= calendar.bottom : true,
        toolsBesideTable: tools ? tools.left >= calendar.right : false,
        tableScrollContained: table.scrollWidth > table.clientWidth && table.parentElement!.scrollWidth <= table.parentElement!.clientWidth,
      }
    })
    if (width <= 1023) {
      expect(responsiveLayout.toolsBelowTable).toBe(true)
      expect(responsiveLayout.tableScrollContained).toBe(true)
    } else {
      expect(responsiveLayout.toolsBesideTable).toBe(true)
    }
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { localStorage.setItem('theme', value); document.documentElement.dataset.theme = value }, theme)
      await page.evaluate(() => window.scrollTo(0, 0))
      await page.screenshot({ path: resolve(process.cwd(), `../docs/design/screens/implementation/DS-008.roster-repair-${theme}.${size}.png`), fullPage: true })
    }
  }

  await page.getByRole('button', { name: 'Publică graficul' }).click()
  const publication = page.getByRole('dialog', { name: 'Confirmă publicarea' })
  if (january.data.vacancies.length || january.data.findings.warnings.length) {
    await publication.getByRole('checkbox').check()
  }
  await publication.getByRole('button', { name: /Confirmă publicarea/ }).click()
  await expect(page.getByText('Grafic publicat', { exact: true })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Instrumente' })).toHaveCount(0)
  await page.getByRole('button', { name: 'Editează graficul' }).click()
  await expect(page.getByRole('button', { name: 'Republică graficul' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Instrumente' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Regenerează' })).toHaveCount(0)
  await page.locator('.roster-input-actions').getByRole('button', { name: 'Șterge' }).click()
  const revisionErase = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().includes('/revisions/') && response.url().includes('/assignments'))
  await targetInput.click()
  expect((await revisionErase).status()).toBe(200)
  await expect(page.getByRole('dialog', { name: 'Corectează atribuirea' })).toHaveCount(0)
  await page.locator('.roster-input-actions').getByRole('button', { name: 'Anulează' }).click()
  await expect(targetCell.locator(`.roster-shift.roster-${assignmentShiftCode}`)).toBeVisible()
  await page.getByRole('button', { name: 'Republică graficul' }).click()
  const republication = page.getByRole('dialog', { name: 'Confirmă republicarea' })
  if (await republication.getByRole('checkbox').count()) {
    await expect(republication.getByRole('button', { name: /Confirmă republicarea/ })).toBeDisabled()
    await republication.getByRole('checkbox').check()
  }
  await republication.getByRole('button', { name: /Confirmă republicarea/ }).click()
  await expect(page.getByText('Revizia a fost republicată.')).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Instrumente' })).toHaveCount(0)
  await page.getByRole('button', { name: 'Editează graficul' }).click()
  await expect(page.getByRole('heading', { name: 'Instrumente' })).toBeVisible()
  await page.getByRole('button', { name: 'Renunță la modificări' }).click()
  await expect(page.getByRole('heading', { name: 'Instrumente' })).toHaveCount(0)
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
  await page.route((url) => url.pathname === '/api/rosters/2027-02/preparation', async (route) => {
    if (route.request().method() === 'PUT') await route.fulfill({ status: 500, contentType: 'application/json', body: JSON.stringify({ message: 'Eroare temporară de salvare.' }) })
    else await route.continue()
  })
  await page.getByRole('button', { name: 'Generează grafic' }).click()
  await expect(page.getByRole('alert')).toContainText('Graficul nu a fost generat')
  await expect(markCell.locator('.roster-mark-badge')).toHaveText('C')
  expect(generationRequests).toBe(0)
})
