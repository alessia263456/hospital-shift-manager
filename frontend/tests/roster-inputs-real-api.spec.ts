import { expect, test } from '@playwright/test'
import { resolve } from 'node:path'

const month = (() => {
  const date = new Date()
  date.setMonth(date.getMonth() + 1)
  const parts = new Intl.DateTimeFormat('en', { timeZone: 'Europe/Bucharest', year: 'numeric', month: '2-digit' }).formatToParts(date)
  return `${parts.find((part) => part.type === 'year')!.value}-${parts.find((part) => part.type === 'month')!.value}`
})()

async function selectTestMonth(page: import('@playwright/test').Page) {
  for (let attempt = 0; attempt < 2; attempt++) {
    const selectedMonth = await page.locator('[data-roster-month]').getAttribute('data-roster-month')
    if (selectedMonth === month) break
    await page.getByRole('button', { name: selectedMonth && selectedMonth < month ? 'Luna următoare' : 'Luna anterioară' }).click()
  }
  await expect(page.locator('[data-roster-month]')).toHaveAttribute('data-roster-month', month)
  await expect(page.getByRole('button', { name: 'Salvează marcajele' })).toBeVisible({ timeout: 30_000 })
  await expect(page.getByText('Se încarcă graficul…')).toHaveCount(0, { timeout: 30_000 })
  await expect(page.locator('[data-roster-employee]').first()).toBeVisible({ timeout: 30_000 })
}
const e2ePassword = process.env.E2E_HEAD_NURSE_PASSWORD ?? ''

test('Head Nurse saves, replaces, undoes, erases and reloads monthly inputs through the isolated API @real', async ({ page }) => {
  test.setTimeout(180_000)
  expect(e2ePassword, 'Set an ephemeral E2E_HEAD_NURSE_PASSWORD for the isolated browser test.').not.toBe('')
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('head-nurse-e2e@example.test')
  await page.getByLabel('Parolă').fill(e2ePassword)
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await page.getByRole('link', { name: 'Planificare' }).click()
  await expect(page.getByRole('heading', { name: 'Planificare' })).toBeVisible()
  await selectTestMonth(page)
  await expect(page.locator(`[data-roster-employee]`).first()).toBeVisible({ timeout: 30_000 })
  const firstEmployee = page.locator('[data-roster-employee]').first()
  const firstCell = firstEmployee.locator('td[data-roster-date]').first()
  const markButton = () => firstCell.locator('button.roster-input-cell')
  const save = page.getByRole('button', { name: 'Salvează marcajele' })
  await page.getByRole('button', { name: 'C · Concediu' }).click()
  await markButton().click()
  const saveReadiness = await page.evaluate(() => ({
    month: document.querySelector('[data-roster-month]')?.getAttribute('data-roster-month'),
    saveDisabled: (document.querySelector('.roster-save-button') as HTMLButtonElement | null)?.disabled,
    cutoff: document.querySelector('.roster-cutoff-note')?.textContent ?? null,
    loading: document.querySelector('.roster-state')?.textContent ?? null,
    status: document.querySelector('.roster-input-status')?.textContent ?? null,
  }))
  expect(saveReadiness.saveDisabled, JSON.stringify(saveReadiness)).toBe(false)
  await save.click()
  await expect(markButton()).toHaveAttribute('aria-label', /; C$/)
  await expect(page.locator('.roster-input-status')).toContainText('Salvat.', { timeout: 30_000 })

  for (const [width, height, size] of [[390, 844, 'compact'], [1440, 1000, 'wide']] as const) {
    await page.setViewportSize({ width, height })
    if (size === 'compact') {
      await page.evaluate(() => {
        const panel = document.querySelector('.roster-input-toolbar')
        const navigation = document.querySelector('.mobile-bottom-nav')
        if (!panel || !navigation) return
        const panelBottom = panel.getBoundingClientRect().bottom
        const navigationTop = navigation.getBoundingClientRect().top
        const main = document.querySelector<HTMLElement>('.desktop-main')
        main?.scrollBy(0, Math.max(0, panelBottom - navigationTop + 8))
      })
      const panelAboveNavigation = await page.locator('.roster-input-toolbar').evaluate((panel) => {
        const panelRect = panel.getBoundingClientRect()
        const navigationTop = document.querySelector('.mobile-bottom-nav')?.getBoundingClientRect().top ?? window.innerHeight
        return panelRect.top >= 0 && panelRect.bottom <= navigationTop
      })
      expect(panelAboveNavigation).toBe(true)
    } else await page.locator('.desktop-main').evaluate((main) => { main.scrollTop = 0 })
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => {
        localStorage.setItem('theme', value)
        document.documentElement.dataset.theme = value
      }, theme)
      await expect(page.locator('html')).toHaveAttribute('data-theme', theme)
      await page.screenshot({ path: resolve(process.cwd(), `../docs/design/screens/implementation/DS-008.monthly-inputs.${theme}.${size}.png`), fullPage: false })
    }
  }

  await page.getByRole('button', { name: 'L · Liber' }).click()
  await markButton().click()
  await save.click()
  await expect(page.locator('.roster-input-status')).toContainText('Salvat.', { timeout: 30_000 })
  await expect(markButton()).toHaveAttribute('aria-label', /; L$/)
  await page.reload()
  await page.getByRole('navigation', { name: 'Navigare principală' }).getByRole('link', { name: 'Planificare' }).click()
  await expect(page.getByRole('heading', { name: 'Planificare' })).toBeVisible()
  await selectTestMonth(page)
  await expect(markButton()).toHaveAttribute('aria-label', /; L$/)

  await page.getByRole('button', { name: 'PA · Preferință după-amiază' }).click()
  await markButton().click()
  await expect(markButton()).toHaveAttribute('aria-label', /; PA$/)
  await page.getByRole('button', { name: 'Anulează' }).click()
  await expect(markButton()).toHaveAttribute('aria-label', /; L$/)
  await expect(save).toBeDisabled()

  await page.getByRole('button', { name: 'Șterge', exact: true }).click()
  await markButton().click()
  await save.click()
  await expect(page.locator('.roster-input-status')).toContainText('Salvat.', { timeout: 30_000 })
  await page.reload()
  await page.getByRole('navigation', { name: 'Navigare principală' }).getByRole('link', { name: 'Planificare' }).click()
  await expect(page.getByRole('heading', { name: 'Planificare' })).toBeVisible()
  await selectTestMonth(page)
  await expect(markButton()).toHaveAttribute('aria-label', /fără marcaj$/)

  const response = await page.evaluate(async (url) => {
    const result = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    return { status: result.status, body: await result.json() }
  }, `/api/roster-inputs?month=${month}`)
  expect(response.status).toBe(200)
  expect(response.body).toEqual({ data: [] })
})

test('unauthenticated browser session cannot read monthly inputs @real', async ({ page }) => {
  await page.goto('/')
  const response = await page.request.get(`/api/roster-inputs?month=${month}`, { headers: { Accept: 'application/json' } })
  expect(response.status()).toBe(401)
})
