import { expect, test } from '@playwright/test'
import { resolve } from 'node:path'

const password = process.env.E2E_HEAD_NURSE_PASSWORD ?? ''

test('Head Nurse records a classified absence after preview and sees its independent replacement workflow @absence-real', async ({ page }) => {
  test.setTimeout(60_000)
  expect(password).not.toBe('')
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('head-nurse-e2e@example.test')
  await page.getByLabel('Parolă').fill(password)
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await expect(page.getByRole('heading', { name: 'Schimburi de ture' })).toBeVisible()
  await page.getByRole('tab', { name: /Înlocuiri/ }).click()
  await expect(page.getByRole('heading', { name: 'Înlocuiri de personal' })).toBeVisible()

  const preview = await page.evaluate(async () => {
    const employeesResponse = await fetch('/api/employees', { credentials: 'same-origin' }).then((response) => response.json())
    const shiftsResponse = await fetch('/api/shifts?month=2026-12', { credentials: 'same-origin' }).then((response) => response.json())
    const rosterResponse = await fetch('/api/rosters?month=2026-12', { credentials: 'same-origin' }).then((response) => response.json())
    const now = Date.now()
    const employee = employeesResponse.data.find((item: { id: number; name: string; application_role: string }) => item.application_role === 'employee' && item.name === 'Asistent 3')
    const assignments = rosterResponse.data.assignments as { occurrence_id: number; place_id: string; employee_id: number | null }[]
    const shift = shiftsResponse.data.find((item: { id: number; roster_date: string; starts_local: string }) => assignments.some((assignment) => assignment.occurrence_id === item.id && assignment.employee_id === employee.id) && new Date(`${item.roster_date}T${item.starts_local}+02:00`).getTime() > now)
    if (!employee || !shift) throw new Error('No future published assignment in E2E fixture')
    const assignment = assignments.find((item) => item.occurrence_id === shift.id && item.employee_id === employee.id)
    if (!assignment) throw new Error('Published roster assignment is missing')
    return { employeeId: employee.id as number, date: shift.roster_date as string, placeId: assignment.place_id, occurrenceId: shift.id as number }
  })
  await page.getByLabel('Angajat').selectOption(String(preview.employeeId))
  await page.getByLabel('De la').fill(preview.date)
  await page.getByLabel('Până la').fill(preview.date)
  await page.getByLabel('Clasificare').selectOption('Ab.')
  await page.getByRole('button', { name: 'Previzualizează turele' }).click()
  await expect(page.getByRole('dialog', { name: 'Previzualizare absență' })).toContainText(preview.date)
  await page.getByRole('dialog', { name: 'Previzualizare absență' }).getByRole('button', { name: 'Înregistrează absența' }).click()
  await expect(page.getByRole('status')).toContainText('Absența a fost înregistrată.')
  const absence = page.locator('[data-absence-card]').filter({ hasText: preview.date }).first()
  await expect(absence).toContainText('Ab.')
  await expect(absence).toContainText('Necesită înlocuire')
  await expect(absence).toContainText('Încarcă lista eligibilă înainte de lansarea unei căutări.')
  await expect(absence.getByRole('button', { name: 'Revizuiește candidații' })).toBeVisible()

  await absence.getByRole('button', { name: 'Revizuiește candidații' }).click()
  await expect(page.getByRole('status')).toContainText('Ordinea inițială respectă orele programate și ID-ul angajatului.')
  const candidateRows = absence.locator('.absence-candidate-list li')
  if (await candidateRows.count() === 0) {
    await expect(absence).toContainText('Nu există candidați eligibili pentru această tură.')
    await expect(absence.getByRole('button', { name: 'Lansează căutările selectate' })).toBeDisabled()
  } else {
    await expect(candidateRows.first()).toBeVisible()
    if (await candidateRows.count() > 1) {
      const firstCandidate = (await candidateRows.first().innerText()).split(' · ')[0]
      await absence.getByRole('button', { name: `Mută ${firstCandidate} mai jos` }).click()
      await expect(candidateRows.nth(1)).toContainText(firstCandidate)
    }
  }
  for (const [width, height] of [[390, 844], [768, 1024], [1440, 1000]] as const) {
    await page.setViewportSize({ width, height })
    await page.evaluate(() => { window.scrollTo(0, 0); const main = document.querySelector<HTMLElement>('.desktop-main'); if (main) main.scrollTop = 0 })
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { localStorage.setItem('theme', value); document.documentElement.dataset.theme = value }, theme)
      await expect(page.locator('html')).toHaveAttribute('data-theme', theme)
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
      await page.screenshot({ path: resolve(process.cwd(), `../docs/design/screens/implementation/DS-010.absence.head-nurse.${width}.${theme}.png`), fullPage: false })
    }
  }

  await page.getByRole('link', { name: 'Planificare' }).click()
  await expect(page.getByRole('heading', { name: 'Planificare' })).toBeVisible()
  await expect(page.locator('.roster-grid')).toBeVisible({ timeout: 30_000 })
  await expect(page.locator('.roster-classified-absence').filter({ hasText: 'Ab.' })).toBeVisible({ timeout: 30_000 })
  for (const [width, height] of [[390, 844], [768, 1024], [1440, 1000]] as const) {
    await page.setViewportSize({ width, height })
    await page.evaluate(() => { window.scrollTo(0, 0); const main = document.querySelector<HTMLElement>('.desktop-main'); if (main) main.scrollTop = 0; const grid = document.querySelector<HTMLElement>('.roster-grid-wrap'); if (grid) grid.scrollLeft = grid.scrollWidth })
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { localStorage.setItem('theme', value); document.documentElement.dataset.theme = value }, theme)
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
      await page.screenshot({ path: resolve(process.cwd(), `../docs/design/screens/implementation/DS-008.classified-absence.${width}.${theme}.png`), fullPage: false })
    }
  }
  await page.getByRole('button', { name: 'Deconectare' }).click()
  await expect(page.getByLabel('Adresă de e-mail')).toBeVisible()
  await page.getByLabel('Adresă de e-mail').fill('roster-source-asistent-3@example.test')
  await page.getByLabel('Parolă').fill(password)
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await page.getByRole('link', { name: 'Calendar' }).click()
  await expect(page.getByRole('heading', { name: 'Calendar' })).toBeVisible()
  await expect(page.getByRole('tab', { name: 'Calendar personal' })).toBeVisible()
  await page.getByRole('button', { name: new RegExp(`${Number(preview.date.slice(-2))} decembrie 2026`) }).click()
  await expect(page.locator('.calendar-day-status')).toContainText('Absență raportată')
  for (const [width, height] of [[390, 844], [768, 1024], [1440, 1000]] as const) {
    await page.setViewportSize({ width, height })
    await page.evaluate(() => { window.scrollTo(0, 0); const main = document.querySelector<HTMLElement>('.desktop-main'); if (main) main.scrollTop = 0 })
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { localStorage.setItem('theme', value); document.documentElement.dataset.theme = value }, theme)
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
      await page.screenshot({ path: resolve(process.cwd(), `../docs/design/screens/implementation/DS-009.personal-absence.employee.${width}.${theme}.png`), fullPage: false })
    }
  }
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await expect(page.getByRole('heading', { name: 'Oferte de înlocuire' })).toBeVisible()
  await expect(page.getByText('Nu ai oferte de înlocuire în așteptare.')).toBeVisible()
  await page.getByRole('button', { name: 'Deconectare' }).click()
  await page.getByLabel('Adresă de e-mail').fill('head-nurse-e2e@example.test')
  await page.getByLabel('Parolă').fill(password)
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await page.getByRole('tab', { name: /Înlocuiri/ }).click()
  const recordedAbsence = page.locator('[data-absence-card]').filter({ hasText: preview.date }).first()
  await recordedAbsence.getByRole('button', { name: 'Anulează data' }).click()
  await expect(recordedAbsence.getByRole('button', { name: 'Anulează data' })).toHaveCount(0)
  const cancelledAssignmentEmployeeId = await page.evaluate(async (placeId) => {
    const roster = await fetch('/api/rosters?month=2026-12', { credentials: 'same-origin' }).then((response) => response.json())
    return (roster.data.assignments as { place_id: string; employee_id: number | null }[]).find((assignment) => assignment.place_id === placeId)?.employee_id ?? null
  }, preview.placeId)
  expect(cancelledAssignmentEmployeeId).toBeNull()
})
