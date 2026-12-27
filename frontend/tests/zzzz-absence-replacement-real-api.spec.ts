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
  await expect(page.getByRole('heading', { name: 'Înlocuiri de personal' })).toBeVisible()
}

test('classified absence launches independent real-API searches through employee responses and Head Nurse decisions @absence-real', async ({ page }) => {
  test.setTimeout(150_000)
  expect(password).not.toBe('')
  await signIn(page, 'head-nurse-e2e@example.test')
  await openReplacementWorkspace(page)
  const month = '2027-04'
  await page.locator('.absence-workspace-heading input[type="month"]').fill(month)
  await expect(page.getByText('Nu sunt absențe active pentru această lună')).toBeVisible({ timeout: 30_000 })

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

  await page.getByLabel('Angajat').selectOption(String(preview.employeeId))
  await page.getByLabel('De la').fill(preview.startDate)
  await page.getByLabel('Până la').fill(preview.endDate)
  await page.locator('.absence-record-form').getByLabel('Clasificare').selectOption('Ab.')
  await page.getByRole('button', { name: 'Previzualizează turele' }).click()
  const previewDialog = page.getByRole('dialog', { name: 'Previzualizare absență' })
  for (const assignment of preview.selected) await expect(previewDialog).toContainText(assignment.date)
  await previewDialog.getByRole('button', { name: 'Înregistrează absența' }).click()
  await expect(page.getByRole('status')).toContainText('Absența a fost înregistrată.')
  const candidateDebug = await page.evaluate(async ({ employeeId, month }) => {
    const groups = await fetch(`/api/absences?month=${month}`, { credentials: 'same-origin' }).then((response) => response.json())
    const absence = groups.data.find((item: { employee_id: number }) => item.employee_id === employeeId)
    return fetch(`/api/absences/${absence.id}/replacement-candidates`, { credentials: 'same-origin' }).then((response) => response.json())
  }, { employeeId: preview.employeeId, month: preview.month })
  expect(candidateDebug.data.assignments.every((row: { candidates: unknown[] }) => row.candidates.length >= 2)).toBe(true)

  const absence = page.locator('[data-absence-card]').filter({ hasText: preview.startDate }).first()
  await expect(absence).toContainText('Ab.')
  await expect(absence).toContainText('Necesită înlocuire')
  await absence.getByRole('button', { name: 'Revizuiește candidații' }).click()
  await expect(page.getByRole('status')).toContainText('Ordinea inițială respectă orele programate și ID-ul angajatului.')
  const assignmentCards = absence.locator('.absence-assignment-card')
  await expect(assignmentCards).toHaveCount(2)
  for (const [index, assignmentCard] of (await assignmentCards.all()).entries()) {
    const rows = assignmentCard.locator('.absence-candidate-list li')
    const displayed = (await rows.allTextContents()).map((value) => value.split(' · ')[0].trim())
    const expected = candidateDebug.data.assignments[index].candidates.map((candidate: { name: string }) => candidate.name)
    expect(displayed).toEqual(expected)
    await expect(assignmentCard.locator('.absence-candidate-list')).toContainText('Asistent 2')
    await expect(assignmentCard.locator('.absence-candidate-list')).toContainText('Asistent 4')
  }

  async function moveCandidateToPosition(assignmentCard: ReturnType<typeof assignmentCards.nth>, name: string, targetPosition: number) {
    const rows = assignmentCard.locator('.absence-candidate-list li')
    for (let move = 0; move < await rows.count(); move++) {
      const currentTexts = await rows.allTextContents()
      const currentPosition = currentTexts.findIndex((text) => text.includes(name))
      if (currentPosition === targetPosition) break
      const direction = currentPosition > targetPosition ? 'sus' : 'jos'
      await assignmentCard.getByRole('button', { name: `Mută ${name} mai ${direction}` }).click()
    }
    await expect(rows.nth(targetPosition)).toContainText(name)
  }
  const firstAssignment = assignmentCards.nth(0)
  await moveCandidateToPosition(firstAssignment, 'Asistent 4', 0)
  await moveCandidateToPosition(firstAssignment, 'Asistent 2', 1)
  await moveCandidateToPosition(assignmentCards.nth(1), 'Asistent 2', 0)
  await moveCandidateToPosition(assignmentCards.nth(1), 'Asistent 4', 1)
  await firstAssignment.getByRole('checkbox', { name: 'Selectează pentru căutare' }).check()
  await assignmentCards.nth(1).getByRole('checkbox', { name: 'Selectează pentru căutare' }).check()
  await absence.getByRole('button', { name: 'Lansează căutările selectate' }).click()
  await expect(page.getByRole('status')).toContainText('Căutările independente au fost lansate.')
  await expect(assignmentCards.nth(0).locator('.absence-chain-state')).toContainText('Asistent 4')
  await expect(assignmentCards.nth(1).locator('.absence-chain-state')).toContainText('Asistent 2')

  for (const [width, height] of [[390, 844], [768, 1024], [1440, 1000]] as const) {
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
  await expect(page.getByRole('heading', { name: 'Oferte de înlocuire' })).toBeVisible()
  const declinedOffer = page.locator('.employee-replacement-offer')
  await expect(declinedOffer).toHaveCount(1)
  await declinedOffer.getByRole('button', { name: 'Refuză' }).click()
  await expect(page.getByRole('status')).toContainText('Ai refuzat oferta. Căutarea continuă cu următorul candidat.')

  await signOut(page)
  await signIn(page, 'roster-source-asistent-2@example.test')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  const acceptedOfferForSecondShift = page.locator('.employee-replacement-offer').filter({ hasText: 'poziția 1' })
  await expect(acceptedOfferForSecondShift).toHaveCount(1)
  await acceptedOfferForSecondShift.getByRole('button', { name: 'Acceptă' }).click()
  await expect(page.getByRole('status')).toContainText('Ai acceptat oferta. Tura așteaptă aprobarea asistentei șefe.')

  await signOut(page)
  await signIn(page, 'head-nurse-e2e@example.test')
  await openReplacementWorkspace(page)
  await page.locator('.absence-workspace-heading input[type="month"]').fill(preview.month)
  let currentAbsence = page.locator('[data-absence-card]').filter({ hasText: preview.startDate }).first()
  await expect(currentAbsence).toBeVisible({ timeout: 30_000 })
  await currentAbsence.getByRole('button', { name: 'Reîncarcă starea căutărilor' }).click()
  const secondAssignment = currentAbsence.locator('.absence-assignment-card').nth(1)
  await expect(secondAssignment.locator('.absence-chain-state')).toContainText('Starea căutării: awaiting_head_nurse')
  await secondAssignment.getByRole('button', { name: 'Respinge oferta' }).click()
  await expect(page.getByRole('status')).toContainText('Oferta a fost respinsă; următorul candidat a fost contactat.')
  await expect(secondAssignment.locator('.absence-chain-state')).toContainText('Asistent 4')

  await signOut(page)
  await signIn(page, 'roster-source-asistent-4@example.test')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  const acceptedOfferForSecondCandidate = page.locator('.employee-replacement-offer')
  await expect(acceptedOfferForSecondCandidate).toHaveCount(1)
  await acceptedOfferForSecondCandidate.getByRole('button', { name: 'Acceptă' }).click()
  await expect(page.getByRole('status')).toContainText('Ai acceptat oferta. Tura așteaptă aprobarea asistentei șefe.')

  await signOut(page)
  await signIn(page, 'head-nurse-e2e@example.test')
  await openReplacementWorkspace(page)
  await page.locator('.absence-workspace-heading input[type="month"]').fill(preview.month)
  currentAbsence = page.locator('[data-absence-card]').filter({ hasText: preview.startDate }).first()
  await expect(currentAbsence).toBeVisible({ timeout: 30_000 })
  await currentAbsence.getByRole('button', { name: 'Reîncarcă starea căutărilor' }).click()
  const refreshedAssignments = currentAbsence.locator('.absence-assignment-card')
  const finalSecondAssignment = refreshedAssignments.nth(1)
  await expect(finalSecondAssignment.locator('.absence-chain-state')).toContainText('Starea căutării: awaiting_head_nurse')
  await finalSecondAssignment.getByRole('button', { name: 'Aprobă înlocuitorul' }).click()
  await expect(finalSecondAssignment).toContainText('Înlocuitor aprobat')
  await expect(page.getByRole('status')).toContainText('Înlocuitorul a fost aprobat.')

  await signOut(page)
  await signIn(page, 'roster-source-asistent-2@example.test')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  const acceptedOfferForFirstShift = page.locator('.employee-replacement-offer')
  await expect(acceptedOfferForFirstShift).toHaveCount(1)
  await acceptedOfferForFirstShift.getByRole('button', { name: 'Acceptă' }).click()
  await expect(page.getByRole('status')).toContainText('Ai acceptat oferta. Tura așteaptă aprobarea asistentei șefe.')

  await signOut(page)
  await signIn(page, 'head-nurse-e2e@example.test')
  await openReplacementWorkspace(page)
  await page.locator('.absence-workspace-heading input[type="month"]').fill(preview.month)
  currentAbsence = page.locator('[data-absence-card]').filter({ hasText: preview.startDate }).first()
  await expect(currentAbsence).toBeVisible({ timeout: 30_000 })
  await currentAbsence.getByRole('button', { name: 'Reîncarcă starea căutărilor' }).click()
  const finalFirstAssignment = currentAbsence.locator('.absence-assignment-card').nth(0)
  await expect(finalFirstAssignment.locator('.absence-chain-state')).toContainText('Starea căutării: awaiting_head_nurse')
  await finalFirstAssignment.getByRole('button', { name: 'Aprobă înlocuitorul' }).click()
  await expect(finalFirstAssignment).toContainText('Înlocuitor aprobat')
  await expect(page.getByRole('status')).toContainText('Înlocuitorul a fost aprobat.')

  const resultingRoster = await page.evaluate(async (month) => (await fetch(`/api/rosters?month=${month}`, { credentials: 'same-origin' }).then((response) => response.json())).data.assignments as { place_id: string; employee_id: number | null }[], preview.month)
  expect(resultingRoster.find((assignment) => assignment.place_id === preview.selected[0].placeId)?.employee_id).toBe(preview.replacementIds['Asistent 2'])
  expect(resultingRoster.find((assignment) => assignment.place_id === preview.selected[1].placeId)?.employee_id).toBe(preview.replacementIds['Asistent 4'])

  await page.getByRole('link', { name: 'Planificare' }).click()
  await expect(page.getByRole('heading', { name: 'Planificare' })).toBeVisible()
  for (let attempt = 0; attempt < 36; attempt++) {
    const selectedMonth = await page.locator('[data-roster-month]').getAttribute('data-roster-month')
    if (selectedMonth === preview.month) break
    await page.getByRole('button', { name: selectedMonth && selectedMonth < preview.month ? 'Luna următoare' : 'Luna anterioară' }).click()
  }
  await expect(page.locator('[data-roster-month]')).toHaveAttribute('data-roster-month', preview.month)
  await expect(page.locator('.roster-grid')).toBeVisible({ timeout: 30_000 })
  const classifiedOverlays = page.locator('.roster-classified-absence').filter({ hasText: 'Ab.' })
  await expect(classifiedOverlays).toHaveCount(2, { timeout: 30_000 })
  for (const overlay of await classifiedOverlays.all()) await expect(overlay).toBeVisible()
  for (const [width, height] of [[390, 844], [768, 1024], [1440, 1000]] as const) {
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
  await page.getByRole('button', { name: `${Number(preview.startDate.slice(-2))} aprilie 2027`, exact: true }).click()
  await expect(page.locator('.calendar-day-status')).toContainText('Absență raportată')
  for (const [width, height] of [[390, 844], [768, 1024], [1440, 1000]] as const) {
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
  await page.getByRole('button', { name: `${Number(preview.startDate.slice(-2))} aprilie 2027`, exact: true }).click()
  await expect(page.locator('.calendar-shift')).toBeVisible()
  const effectiveEmployeeIds = await page.evaluate(async ({ placeIds, month }) => {
    const roster = await fetch(`/api/rosters?month=${month}`, { credentials: 'same-origin' }).then((response) => response.json())
    return (roster.data.assignments as { place_id: string; employee_id: number | null }[]).filter((assignment) => placeIds.includes(assignment.place_id)).map((assignment) => assignment.employee_id)
  }, { placeIds: preview.selected.map((assignment) => assignment.placeId), month: preview.month })
  expect(effectiveEmployeeIds).toEqual([
    preview.replacementIds['Asistent 2'],
    preview.replacementIds['Asistent 4'],
  ])
})
