import { expect, test, type Page } from '@playwright/test'
import { resolve } from 'node:path'

const password = process.env.E2E_HEAD_NURSE_PASSWORD ?? ''
const screenshots = resolve(process.cwd(), '../docs/design/screens/implementation')

async function signIn(page: Page, email: string) {
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill(email)
  await page.getByLabel('Parolă').fill(password)
  const loginResponse = page.waitForResponse((response) => new URL(response.url()).pathname === '/login')
  await page.getByRole('button', { name: 'Autentificare' }).click()
  expect((await loginResponse).status(), `fixture login for ${email}`).toBe(204)
}

async function signOut(page: Page) {
  await page.getByRole('button', { name: 'Deconectare' }).click()
  await expect(page.getByLabel('Adresă de e-mail')).toBeVisible()
}

async function openReplacementWorkspace(page: Page) {
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await expect(page.getByRole('heading', { name: 'Schimburi de ture' })).toBeVisible()
  await page.getByRole('tab', { name: /Înlocuiri/ }).click()
  await expect(page.getByRole('heading', { name: 'Absențe și înlocuiri' })).toBeVisible()
}

test('classified absence launches independent real-API searches through employee responses and Head Nurse decisions @absence-real', async ({ page }) => {
  test.setTimeout(240_000)
  expect(password).not.toBe('')
  await signIn(page, 'head-nurse-e2e@example.test')
  await openReplacementWorkspace(page)
  await expect(page.getByRole('tablist', { name: 'Schimburi' }).getByRole('tab')).toHaveCount(3)
  await expect(page.getByRole('tab', { name: 'Absențe' })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Înregistrează absență' })).toBeVisible()
  const month = '2027-04'
  await expect(page.getByText('Nu sunt absențe active', { exact: true })).toBeVisible({ timeout: 30_000 })

  const preview = await page.evaluate(async () => {
    const employeesResponse = await fetch('/api/employees', { credentials: 'same-origin' }).then((response) => response.json())
    const employee = employeesResponse.data.find((item: { id: number; name: string; application_role: string }) => item.application_role === 'employee' && item.name === 'Asistent 3')
    if (!employee) throw new Error('Asistent 3 is missing from the isolated E2E fixture')
    const replacements = employeesResponse.data.filter((item: { name: string }) => item.name === 'Asistent 2' || item.name === 'Asistent 4')
    const month = '2027-04'
    const dates = [`${month}-01`, `${month}-02`]
    const [shifts, roster] = await Promise.all([
      fetch(`/api/shifts?month=${month}`, { credentials: 'same-origin' }).then((response) => response.json()).then((response) => response.data),
      fetch(`/api/rosters?month=${month}`, { credentials: 'same-origin' }).then((response) => response.json()).then((response) => response.data),
    ])
    const selected = dates.map((date) => {
      const occurrence = shifts.find((shift: { id: number; roster_date: string }) => String(shift.roster_date).startsWith(date))
      if (!occurrence) throw new Error(`Missing seeded replacement shift for ${date}`)
      const assignment = roster.assignments.find((row: { occurrence_id: number; employee_id: number }) => row.occurrence_id === occurrence.id && row.employee_id === employee.id)
      if (!assignment) throw new Error(`Missing seeded target assignment for ${date}`)
      return { date, placeId: assignment.place_id }
    })
    return {
      employeeId: employee.id as number,
      startDate: selected[0].date,
      endDate: selected[1].date,
      selected,
      month,
      replacementIds: Object.fromEntries(replacements.map((item: { id: number; name: string }) => [item.name, item.id])) as Record<string, number>,
    }
  })

  await page.getByRole('button', { name: 'Înregistrează absență' }).click()
  await page.getByLabel('Angajat').selectOption(String(preview.employeeId))
  await page.getByLabel('Data de început').fill(preview.startDate)
  await page.getByLabel('Data de sfârșit').fill(preview.endDate)
  await page.getByLabel('Clasificare').selectOption('Ab.')
  await page.getByRole('button', { name: 'Previzualizează turele' }).click()
  const previewDialog = page.getByRole('dialog', { name: 'Previzualizare absență' })
  for (const assignment of preview.selected) await expect(previewDialog).toContainText(new Date(`${assignment.date}T12:00:00+02:00`).toLocaleDateString('ro-RO', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'Europe/Bucharest' }))
  for (const [width, height] of [[390, 844], [768, 1024], [1024, 900], [1440, 1000]] as const) {
    await page.setViewportSize({ width, height })
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { localStorage.setItem('theme', value); document.documentElement.dataset.theme = value }, theme)
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
      await page.screenshot({ path: resolve(screenshots, `DS-010.absence.preview.${width}.${theme}.png`), fullPage: false })
    }
  }
  await page.setViewportSize({ width: 390, height: 844 })
  await page.evaluate(() => { localStorage.setItem('theme', 'light'); document.documentElement.dataset.theme = 'light' })
  await previewDialog.getByRole('button', { name: 'Confirmă absența' }).click()
  await expect(page.getByRole('status')).toContainText('Absența a fost înregistrată.')
  await expect(page.getByRole('tab', { name: /Înlocuiri/ })).toHaveAttribute('aria-selected', 'true')
  const candidateDebug = await page.evaluate(async ({ employeeId, month }) => {
    const groups = await fetch(`/api/absences?month=${month}`, { credentials: 'same-origin' }).then((response) => response.json())
    const absence = groups.data.find((item: { employee_id: number }) => item.employee_id === employeeId)
    return { absenceId: absence.id, result: await fetch(`/api/absences/${absence.id}/replacement-candidates`, { credentials: 'same-origin' }).then((response) => response.json()) }
  }, { employeeId: preview.employeeId, month: preview.month })
  expect(candidateDebug.result.data.assignments.every((row: { candidates: unknown[] }) => row.candidates.length >= 2)).toBe(true)

  const absence = page.locator(`[data-absence-id="${candidateDebug.absenceId}"]`)
  await expect(absence).toContainText('Absență raportată')
  await expect(absence).toContainText('Personal insuficient')
  const assignmentCards = absence.locator('.absence-expanded-shift')
  await expect(assignmentCards).toHaveCount(2)
  await assignmentCards.nth(0).getByRole('button', { name: 'Caută înlocuitor' }).click()
  let candidateDialog = page.getByRole('dialog', { name: 'Candidați eligibili' })
  await expect(candidateDialog.locator('.absence-candidate-list')).toContainText('Asistent 2')
  await expect(candidateDialog.locator('.absence-candidate-list')).toContainText('Asistent 4')
  const expected = candidateDebug.result.data.assignments[0].candidates.map((candidate: { name: string }) => candidate.name)
  expect(await candidateDialog.locator('.absence-candidate-list li strong').allTextContents()).toEqual(expected)
  for (const [width, height] of [[390, 844], [768, 1024], [1024, 900], [1440, 1000]] as const) {
    await page.setViewportSize({ width, height })
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { localStorage.setItem('theme', value); document.documentElement.dataset.theme = value }, theme)
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
      await page.screenshot({ path: resolve(screenshots, `DS-010.absence.candidates.${width}.${theme}.png`), fullPage: false })
    }
  }
  await page.setViewportSize({ width: 390, height: 844 })
  await page.evaluate(() => { localStorage.setItem('theme', 'light'); document.documentElement.dataset.theme = 'light' })

  async function moveCandidateToPosition(dialog: ReturnType<typeof page.getByRole>, name: string, targetPosition: number) {
    const rows = dialog.locator('.absence-candidate-list li')
    for (let move = 0; move < await rows.count(); move++) {
      const currentTexts = await rows.allTextContents()
      const currentPosition = currentTexts.findIndex((text) => text.includes(name))
      if (currentPosition === targetPosition) break
      const direction = currentPosition > targetPosition ? 'sus' : 'jos'
      await dialog.getByRole('button', { name: `Mută ${name} mai ${direction}` }).click()
    }
    await expect(rows.nth(targetPosition)).toContainText(name)
  }
  await moveCandidateToPosition(candidateDialog, 'Asistent 4', 0)
  await moveCandidateToPosition(candidateDialog, 'Asistent 2', 1)
  await candidateDialog.getByRole('button', { name: 'Lansează căutarea' }).click()
  await expect(page.getByRole('status')).toContainText('Căutarea de înlocuitor a fost lansată.')
  await assignmentCards.nth(1).getByRole('button', { name: 'Caută înlocuitor' }).click()
  candidateDialog = page.getByRole('dialog', { name: 'Candidați eligibili' })
  await expect(candidateDialog.locator('.absence-candidate-list')).toContainText('Asistent 2')
  await moveCandidateToPosition(candidateDialog, 'Asistent 2', 0)
  await moveCandidateToPosition(candidateDialog, 'Asistent 4', 1)
  await candidateDialog.getByRole('checkbox', { name: 'Include în căutările multiple' }).check()
  await candidateDialog.locator('.staff-dialog-footer').getByRole('button', { name: 'Închide' }).click()
  await absence.getByRole('button', { name: 'Lansează căutările selectate' }).click()
  await expect(page.getByRole('status')).toContainText('Căutările selectate au fost lansate.')
  await expect(assignmentCards.nth(0)).toContainText('Așteaptă răspunsul candidatului')
  await expect(assignmentCards.nth(1)).toContainText('Așteaptă răspunsul candidatului')

  for (const [width, height] of [[390, 844], [768, 1024], [1024, 900], [1440, 1000]] as const) {
    await page.setViewportSize({ width, height })
    await page.evaluate(() => { window.scrollTo(0, 0); const main = document.querySelector<HTMLElement>('.desktop-main'); if (main) main.scrollTop = 0 })
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { localStorage.setItem('theme', value); document.documentElement.dataset.theme = value }, theme)
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
      await page.screenshot({ path: resolve(screenshots, `DS-010.absence.head-nurse.${width}.${theme}.png`), fullPage: false })
    }
  }

  await signOut(page)
  await signIn(page, 'roster-source-asistent-4@example.test')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  const declinedOffer = page.locator('.employee-replacement-offer')
  await expect(declinedOffer).toHaveCount(1)
  await declinedOffer.getByRole('button', { name: 'Refuză' }).click()
  await expect(page.getByRole('status')).toContainText('Ai refuzat oferta. Căutarea continuă cu următorul candidat.')

  await signOut(page)
  await signIn(page, 'roster-source-asistent-2@example.test')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  const secondShiftDay = String(Number(preview.selected[1].date.slice(-2)))
  const acceptedOfferForSecondShift = page.locator('.employee-replacement-offer').filter({ has: page.locator('.marketplace-date-tile strong').getByText(secondShiftDay, { exact: true }) })
  await expect(acceptedOfferForSecondShift).toHaveCount(1)
  await acceptedOfferForSecondShift.getByRole('button', { name: 'Acceptă' }).click()
  await expect(page.getByRole('status')).toContainText('Ai acceptat oferta. Tura așteaptă decizia asistentei șefe.')

  await signOut(page)
  await signIn(page, 'head-nurse-e2e@example.test')
  await openReplacementWorkspace(page)
  await page.getByLabel('Filtru de afișare', { exact: true }).selectOption(preview.month)
  let currentAbsence = page.locator(`[data-absence-id="${candidateDebug.absenceId}"]`)
  await expect(currentAbsence).toBeVisible({ timeout: 30_000 })
  await currentAbsence.getByRole('button', { name: /Extinde absența/ }).click()
  const secondAssignment = currentAbsence.locator('.absence-expanded-shift').nth(1)
  await secondAssignment.getByRole('button', { name: 'Revizuiește aprobarea' }).click()
  let searchDialog = page.getByRole('dialog', { name: 'Revizuiește aprobarea' })
  await expect(searchDialog).toContainText('Așteaptă decizia ta')
  await searchDialog.getByRole('button', { name: 'Respinge oferta' }).click()
  await expect(page.getByRole('status')).toContainText('Oferta a fost respinsă; următorul candidat a fost contactat.')
  await expect(searchDialog).toContainText('Asistent 4')
  await searchDialog.locator('.staff-dialog-footer').getByRole('button', { name: 'Închide' }).click()

  await signOut(page)
  await signIn(page, 'roster-source-asistent-4@example.test')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  const acceptedOfferForSecondCandidate = page.locator('.employee-replacement-offer')
  await expect(acceptedOfferForSecondCandidate).toHaveCount(1)
  await acceptedOfferForSecondCandidate.getByRole('button', { name: 'Acceptă' }).click()
  await expect(page.getByRole('status')).toContainText('Ai acceptat oferta. Tura așteaptă decizia asistentei șefe.')

  await signOut(page)
  await signIn(page, 'head-nurse-e2e@example.test')
  await openReplacementWorkspace(page)
  await page.getByLabel('Filtru de afișare', { exact: true }).selectOption(preview.month)
  currentAbsence = page.locator(`[data-absence-id="${candidateDebug.absenceId}"]`)
  await expect(currentAbsence).toBeVisible({ timeout: 30_000 })
  await currentAbsence.getByRole('button', { name: /Extinde absența/ }).click()
  const refreshedAssignments = currentAbsence.locator('.absence-expanded-shift')
  const finalSecondAssignment = refreshedAssignments.nth(1)
  await finalSecondAssignment.getByRole('button', { name: 'Revizuiește aprobarea' }).click()
  searchDialog = page.getByRole('dialog', { name: 'Revizuiește aprobarea' })
  await expect(searchDialog).toContainText('Așteaptă decizia ta')
  await searchDialog.getByRole('button', { name: 'Aprobă înlocuitorul' }).click()
  await expect(finalSecondAssignment).toContainText('Rezolvată · Asistent 4')
  await searchDialog.locator('.staff-dialog-footer').getByRole('button', { name: 'Închide' }).click()
  await expect(page.getByRole('status')).toContainText('Înlocuitorul a fost aprobat.')

  await signOut(page)
  await signIn(page, 'roster-source-asistent-2@example.test')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  const acceptedOfferForFirstShift = page.locator('.employee-replacement-offer')
  await expect(acceptedOfferForFirstShift).toHaveCount(1)
  await acceptedOfferForFirstShift.getByRole('button', { name: 'Acceptă' }).click()
  await expect(page.getByRole('status')).toContainText('Ai acceptat oferta. Tura așteaptă decizia asistentei șefe.')

  await signOut(page)
  await signIn(page, 'head-nurse-e2e@example.test')
  await openReplacementWorkspace(page)
  await page.getByLabel('Filtru de afișare', { exact: true }).selectOption(preview.month)
  currentAbsence = page.locator(`[data-absence-id="${candidateDebug.absenceId}"]`)
  await expect(currentAbsence).toBeVisible({ timeout: 30_000 })
  await currentAbsence.getByRole('button', { name: /Extinde absența/ }).click()
  const finalFirstAssignment = currentAbsence.locator('.absence-expanded-shift').nth(0)
  await finalFirstAssignment.getByRole('button', { name: 'Revizuiește aprobarea' }).click()
  searchDialog = page.getByRole('dialog', { name: 'Revizuiește aprobarea' })
  await expect(searchDialog).toContainText('Așteaptă decizia ta')
  await searchDialog.getByRole('button', { name: 'Aprobă înlocuitorul' }).click()
  await expect(finalFirstAssignment).toContainText('Rezolvată · Asistent 2')
  await searchDialog.locator('.staff-dialog-footer').getByRole('button', { name: 'Închide' }).click()
  await expect(page.getByRole('status')).toContainText('Înlocuitorul a fost aprobat.')

  const resultingRoster = await page.evaluate(async (month) => (await fetch(`/api/rosters?month=${month}`, { credentials: 'same-origin' }).then((response) => response.json())).data.assignments as { place_id: string; employee_id: number | null }[], preview.month)
  expect(resultingRoster.find((assignment) => assignment.place_id === preview.selected[0].placeId)?.employee_id).toBe(preview.replacementIds['Asistent 2'])
  expect(resultingRoster.find((assignment) => assignment.place_id === preview.selected[1].placeId)?.employee_id).toBe(preview.replacementIds['Asistent 4'])

  await page.getByRole('link', { name: 'Planificare' }).click()
  await expect(page.getByRole('heading', { name: 'Planificare' })).toBeVisible()
  for (let attempt = 0; attempt < 36; attempt++) {
    const selectedMonth = await page.locator('[data-roster-month]').getAttribute('data-roster-month')
    if (selectedMonth === preview.month) break
    const direction = selectedMonth && selectedMonth < preview.month ? 1 : -1
    await page.getByRole('button', { name: direction > 0 ? 'Luna următoare' : 'Luna anterioară' }).click()
    const next = new Date(`${selectedMonth}-01T12:00:00`)
    next.setMonth(next.getMonth() + direction)
    const expectedMonth = `${next.getFullYear()}-${String(next.getMonth() + 1).padStart(2, '0')}`
    await expect(page.locator('[data-roster-month]')).toHaveAttribute('data-roster-month', expectedMonth)
    await expect(page.locator('.roster-grid')).toBeVisible({ timeout: 30_000 })
  }
  await expect(page.locator('[data-roster-month]')).toHaveAttribute('data-roster-month', preview.month)
  await expect(page.locator('.roster-grid')).toBeVisible({ timeout: 30_000 })
  const classifiedOverlays = page.locator('.roster-classified-absence').filter({ hasText: 'Ab.' })
  await expect(classifiedOverlays).toHaveCount(2, { timeout: 30_000 })
  for (const overlay of await classifiedOverlays.all()) await expect(overlay).toBeVisible()
  for (const [width, height] of [[390, 844], [768, 1024], [1024, 900], [1440, 1000]] as const) {
    await page.setViewportSize({ width, height })
    await page.evaluate(() => { window.scrollTo(0, 0); const main = document.querySelector<HTMLElement>('.desktop-main'); if (main) main.scrollTop = 0; const grid = document.querySelector<HTMLElement>('.roster-grid-wrap'); if (grid) grid.scrollLeft = 0 })
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { localStorage.setItem('theme', value); document.documentElement.dataset.theme = value }, theme)
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
      await page.screenshot({ path: resolve(screenshots, `DS-008.classified-absence.${width}.${theme}.png`), fullPage: false })
    }
  }

  await signOut(page)
  await signIn(page, 'roster-source-asistent-3@example.test')
  await page.getByRole('link', { name: 'Calendar' }).click()
  await expect(page.getByRole('heading', { name: 'Calendar' })).toBeVisible()
  for (let month = 0; month < 4; month++) await page.getByRole('button', { name: 'Luna următoare' }).click()
  const employeeCalendarDate = new Date(`${preview.startDate}T12:00:00`).toLocaleDateString('ro-RO', { day: 'numeric', month: 'long', year: 'numeric' })
  await page.getByRole('button', { name: new RegExp(`^${employeeCalendarDate}(?:,|$)`) }).click()
  await expect(page.locator('.calendar-day-status')).toContainText('Absență raportată')
  for (const [width, height] of [[390, 844], [768, 1024], [1024, 900], [1440, 1000]] as const) {
    await page.setViewportSize({ width, height })
    await page.evaluate(() => { window.scrollTo(0, 0); const main = document.querySelector<HTMLElement>('.desktop-main'); if (main) main.scrollTop = 0 })
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { localStorage.setItem('theme', value); document.documentElement.dataset.theme = value }, theme)
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
      await page.screenshot({ path: resolve(screenshots, `DS-009.personal-absence.employee.${width}.${theme}.png`), fullPage: false })
    }
  }

  await signOut(page)
  await signIn(page, 'roster-source-asistent-2@example.test')
  await page.getByRole('link', { name: 'Calendar' }).click()
  await expect(page.getByRole('heading', { name: 'Calendar' })).toBeVisible()
  for (let month = 0; month < 4; month++) await page.getByRole('button', { name: 'Luna următoare' }).click()
  await page.getByRole('button', { name: employeeCalendarDate, exact: true }).click()
  const effectiveAssignments = await page.evaluate(async ({ placeIds, month, date, employeeId }) => {
    const roster = await fetch(`/api/rosters?month=${month}`, { credentials: 'same-origin' }).then((response) => response.json())
    const shifts = await fetch(`/api/shifts?month=${month}`, { credentials: 'same-origin' }).then((response) => response.json())
    const assignments = (roster.data.assignments as { place_id: string; employee_id: number | null }[]).filter((assignment) => placeIds.includes(assignment.place_id))
    const targetShift = shifts.data.find((shift: { roster_date: string }) => shift.roster_date === date)
    return { assignments: assignments.map((assignment) => assignment.employee_id), hasPersonalShift: targetShift?.colleagues.some((person: { employee_id: number }) => person.employee_id === employeeId) ?? false }
  }, { placeIds: preview.selected.map((assignment) => assignment.placeId), month: preview.month, date: preview.startDate, employeeId: preview.replacementIds['Asistent 2'] })
  expect(effectiveAssignments.assignments).toEqual([
    preview.replacementIds['Asistent 2'],
    preview.replacementIds['Asistent 4'],
  ])
  expect(effectiveAssignments.hasPersonalShift).toBe(true)
  await expect(page.locator('.calendar-shift')).toBeVisible()
})
