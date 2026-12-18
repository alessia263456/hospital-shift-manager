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
  await expect(page.locator(`[data-roster-employee="${asistent4Id}"] td`).nth(18).locator('.roster-weekend_morning')).toHaveCount(1)
  await expect(page.locator('.roster-assignment-summary')).toHaveCount(0)
  await expect(page.locator('.roster-month-status')).not.toContainText(/OPTIMAL|FEASIBLE|solver|run number/i)
  const vacancySummary = page.locator('.roster-vacancy-summary')
  await expect(vacancySummary).toBeVisible()
  await vacancySummary.locator('summary').click()
  expect(await page.locator('.roster-vacancy-list li').count()).toBeLessThan(25)
  await expect(page.getByRole('region', { name: 'Graficul lunar, decembrie 2026' })).toBeVisible()
  const correctionResponse = page.waitForResponse((response) => response.request().method() === 'PATCH' && response.url().includes('/api/rosters/2026-12/assignments/'))
  await page.locator('.roster-grid .roster-shift').first().click()
  const correctionDialog = page.getByRole('dialog', { name: 'Corectare manuală' })
  await expect(correctionDialog.getByLabel('Motivul corectării')).toHaveCount(0)
  await correctionDialog.getByRole('button', { name: 'Salvează corectarea' }).click()
  const correction = await correctionResponse
  expect(correction.status()).toBe(422) // The imported source has hard violations; the request is rejected for those, not for a missing reason.
  expect(correction.request().postDataJSON()).not.toHaveProperty('reason')
  await expect(correctionDialog).toBeVisible()
  await correctionDialog.getByRole('button', { name: 'Anulează' }).click()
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
  const generationResponse = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().includes('/api/rosters/generate'))
  await page.getByRole('button', { name: 'Generează grafic' }).click()
  expect((await generationResponse).status()).toBe(200)
  await expect(page.locator('.roster-grid .roster-shift').first()).toBeVisible({ timeout: 30_000 })
  await expect(page.locator('.roster-input-status')).toContainText('Registrul a fost generat.')
  const january = await page.evaluate(async () => fetch('/api/rosters?month=2027-01').then((result) => result.json()))
  expect(january.data.status).toBe('draft')
  expect(january.data.assignments.some((assignment: { employee_id: number | null }) => assignment.employee_id !== null)).toBe(true)
  expect(Array.isArray(january.data.vacancies)).toBe(true)
  expect(january.data.findings.hard_violations).toEqual([])
  await expect(page.locator('.roster-month-status')).not.toContainText(/OPTIMAL|FEASIBLE|solver|run number/i)
  await selectMonth(page, '2026-12')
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
