import { expect, test } from '@playwright/test'

const acceptanceRoles = [
  { role: 'employee', navigation: 'Calendar' },
  { role: 'head_nurse', navigation: 'Planificare' },
  { role: 'head_doctor', navigation: 'Graficul secției' },
  { role: 'admin', navigation: 'Calificări' },
] as const

for (const account of acceptanceRoles) {
  const email = process.env[`E2E_${account.role.toUpperCase()}_EMAIL`]
  const password = process.env[`E2E_${account.role.toUpperCase()}_PASSWORD`]

  test(`production sign-in, session refresh, protected access, and logout for ${account.role}`, async ({ page }) => {
    test.skip(!process.env.E2E_BASE_URL || !email || !password, 'Set E2E_BASE_URL and the role-specific E2E email/password variables after authorized deployment.')

    const anonymous = await page.request.get('/api/user', { headers: { Accept: 'application/json' } })
    expect(anonymous.status()).toBe(401)
    await page.goto('/')
    await page.getByLabel('Adresă de e-mail').fill(email!)
    await page.getByLabel('Parolă', { exact: true }).fill(password!)
    await page.getByRole('button', { name: 'Autentificare' }).click()

    await expect(page).toHaveURL(new RegExp(`/app/${account.role}$`))
    const shellNavigation = page.getByRole('navigation', { name: 'Navigare principală' })
    await expect(shellNavigation).toBeVisible()
    await expect(shellNavigation.getByRole('link', { name: account.navigation }).first()).toBeVisible()
    expect((await page.request.get('/api/user', { headers: { Accept: 'application/json' } })).status()).toBe(200)
    await page.reload()
    await expect(shellNavigation).toBeVisible()
    await page.getByRole('button', { name: 'Deconectare' }).click()
    await expect(page.getByRole('heading', { name: 'Bine ai venit!' })).toBeVisible()
    expect((await page.request.get('/api/user', { headers: { Accept: 'application/json' } })).status()).toBe(401)
  })
}
