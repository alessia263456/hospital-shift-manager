import { expect, test } from '@playwright/test'

const e2ePassword = process.env.E2E_HEAD_NURSE_PASSWORD ?? ''

async function signIn(page: import('@playwright/test').Page, email: string) {
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill(email)
  await page.getByLabel('Parolă').fill(e2ePassword)
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await page.getByRole('link', { name: 'Schimburi' }).click()
}

test('Employee marketplace reads the published calendar and marketplace from the isolated API @marketplace-real', async ({ page }) => {
  expect(e2ePassword).not.toBe('')
  await signIn(page, 'roster-source-asistent-2@example.test')
  await expect(page.getByRole('heading', { name: 'Schimburi de ture' })).toBeVisible()
  await expect(page.getByRole('tab', { name: /Oferte/ })).toBeVisible()
  await expect(page.getByText('Nu sunt oferte disponibile').first()).toBeVisible()
  await expect(page.getByText('Solicitare nouă')).toBeVisible()
})

test('Head Nurse marketplace reads approval history from the isolated API without requesting the employee calendar @marketplace-real', async ({ page }) => {
  expect(e2ePassword).not.toBe('')
  const employeeCalendarRequests: string[] = []
  page.on('request', (request) => { if (request.url().includes('/api/shifts?month=')) employeeCalendarRequests.push(request.url()) })
  await signIn(page, 'head-nurse-e2e@example.test')
  await expect(page.getByRole('heading', { name: 'Piața schimburilor' })).toBeVisible()
  await expect(page.getByRole('tab', { name: /Aprobări/ })).toBeVisible()
  await expect(page.getByText('Nu sunt solicitări de aprobat')).toBeVisible()
  await expect.poll(() => employeeCalendarRequests).toHaveLength(0)
})
