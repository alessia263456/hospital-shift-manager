import { expect, test } from '@playwright/test'

const password = process.env.E2E_HEAD_NURSE_PASSWORD ?? ''
test.use({ timezoneId: 'Europe/Bucharest' })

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
