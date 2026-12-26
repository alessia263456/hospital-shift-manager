import { expect, test } from '@playwright/test'

const password = process.env.E2E_HEAD_NURSE_PASSWORD ?? ''

test('Head Nurse DS-011 loads attendance and C-028 monthly sources from the isolated API @real', async ({ page }) => {
  expect(password).not.toBe('')
  const responses: { path: string; status: number }[] = []
  page.on('response', (response) => {
    const url = new URL(response.url())
    if (url.pathname.startsWith('/api/')) responses.push({ path: `${url.pathname}${url.search}`, status: response.status() })
  })

  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('head-nurse-e2e@example.test')
  await page.getByLabel('Parolă').fill(password)
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await expect(page.locator('.head-home')).toBeVisible()
  await page.getByRole('link', { name: 'Prezență' }).click()
  await expect(page.getByRole('heading', { name: 'Prezență' })).toBeVisible()
  await expect(page.getByRole('status', { name: 'Se încarcă prezențele' })).toHaveCount(0, { timeout: 30_000 })
  await expect(page.getByRole('alert')).toHaveCount(0)

  for (const endpoint of ['/api/attendance?month=', '/api/absences?month=', '/api/roster-inputs?month=', '/api/employees']) {
    const matching = responses.filter((response) => response.path.startsWith(endpoint))
    expect(matching.length, `${endpoint} request count`).toBeGreaterThan(0)
    expect(matching.every((response) => response.status === 200), `${endpoint} response statuses`).toBe(true)
  }
})
