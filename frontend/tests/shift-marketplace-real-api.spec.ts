import { expect, test } from '@playwright/test'
import { resolve } from 'node:path'

const e2ePassword = process.env.E2E_HEAD_NURSE_PASSWORD ?? ''
const screenshots = resolve(process.cwd(), '../docs/design/screens/implementation')

async function signIn(page: import('@playwright/test').Page, email: string) {
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill(email)
  await page.getByLabel('Parolă').fill(e2ePassword)
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await page.getByRole('link', { name: 'Schimburi' }).click()
}

async function captureTheme(page: import('@playwright/test').Page, theme: 'light' | 'dark', filename: string) {
  await page.evaluate((nextTheme) => {
    document.documentElement.dataset.theme = nextTheme
    localStorage.setItem('theme', nextTheme)
  }, theme)
  await expect(page.locator('html')).toHaveAttribute('data-theme', theme)
  await page.screenshot({ path: resolve(screenshots, filename), fullPage: true })
}

test('Employee marketplace reads the published calendar and marketplace from the isolated API @marketplace-real', async ({ page }) => {
  expect(e2ePassword).not.toBe('')
  const startedAt = Date.now()
  const apiTimings: { path: string; durationMs: number }[] = []
  page.on('requestfinished', (request) => {
    const url = new URL(request.url())
    if (!url.pathname.startsWith('/api/')) return
    const timing = request.timing()
    apiTimings.push({ path: `${url.pathname}${url.search}`, durationMs: Math.max(0, Math.round(timing.responseEnd - timing.responseStart)) })
  })
  await signIn(page, 'roster-source-asistent-2@example.test')
  await expect(page.getByRole('heading', { name: 'Schimburi de ture' })).toBeVisible()
  await expect(page.getByText('Nu sunt oferte disponibile').first()).toBeVisible()
  await expect(page.getByRole('tab', { name: /Oferte/ })).toBeVisible()
  await expect(page.getByText('Nu sunt oferte disponibile').first()).toBeVisible()
  await expect(page.getByText('Solicitare nouă')).toBeVisible()
  console.log(`MARKETPLACE_REAL_PAGELOAD ${JSON.stringify({ role: 'employee', wallMs: Date.now() - startedAt, requestCount: apiTimings.length, endpointTimings: apiTimings })}`)
})

test('Head Nurse marketplace reads approval history from the isolated API without requesting the employee calendar @marketplace-real', async ({ page }) => {
  expect(e2ePassword).not.toBe('')
  const employeeCalendarRequests: string[] = []
  const startedAt = Date.now()
  const apiTimings: { path: string; durationMs: number }[] = []
  page.on('requestfinished', (request) => {
    const url = new URL(request.url())
    if (!url.pathname.startsWith('/api/')) return
    const timing = request.timing()
    apiTimings.push({ path: `${url.pathname}${url.search}`, durationMs: Math.max(0, Math.round(timing.responseEnd - timing.responseStart)) })
  })
  page.on('request', (request) => { if (request.url().includes('/api/shifts?month=')) employeeCalendarRequests.push(request.url()) })
  await signIn(page, 'head-nurse-e2e@example.test')
  await expect(page.getByRole('heading', { name: 'Piața schimburilor' })).toBeVisible()
  await expect(page.getByText('Nu sunt solicitări de aprobat')).toBeVisible()
  await expect(page.getByRole('tab', { name: /Aprobări/ })).toBeVisible()
  await expect(page.getByText('Nu sunt solicitări de aprobat')).toBeVisible()
  await expect.poll(() => employeeCalendarRequests).toHaveLength(0)
  console.log(`MARKETPLACE_REAL_PAGELOAD ${JSON.stringify({ role: 'head_nurse', wallMs: Date.now() - startedAt, requestCount: apiTimings.length, endpointTimings: apiTimings })}`)
})

test('Employee marketplace captures responsive light and dark real-API states @marketplace-real', async ({ page }) => {
  expect(e2ePassword).not.toBe('')
  await signIn(page, 'roster-source-asistent-2@example.test')
  await expect(page.getByRole('heading', { name: 'Schimburi de ture' })).toBeVisible()
  await expect(page.getByText('Nu sunt oferte disponibile').first()).toBeVisible()
  for (const [label, width, height] of [['compact', 390, 844], ['medium', 768, 1024], ['wide', 1440, 1000]] as const) {
    await page.setViewportSize({ width, height })
    await captureTheme(page, 'light', `DS-010.marketplace-employee.${label}.light.png`)
    await captureTheme(page, 'dark', `DS-010.marketplace-employee.${label}.dark.png`)
  }
})

test('Head Nurse marketplace captures responsive light and dark real-API states @marketplace-real', async ({ page }) => {
  expect(e2ePassword).not.toBe('')
  await signIn(page, 'head-nurse-e2e@example.test')
  await expect(page.getByRole('heading', { name: 'Piața schimburilor' })).toBeVisible()
  await expect(page.getByText('Nu sunt solicitări de aprobat')).toBeVisible()
  for (const [label, width, height] of [['compact', 390, 844], ['medium', 768, 1024], ['wide', 1440, 1000]] as const) {
    await page.setViewportSize({ width, height })
    await captureTheme(page, 'light', `DS-010.marketplace-head-nurse.${label}.light.png`)
    await captureTheme(page, 'dark', `DS-010.marketplace-head-nurse.${label}.dark.png`)
  }
})
