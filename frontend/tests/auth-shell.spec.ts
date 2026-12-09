import { expect, test } from '@playwright/test'

const users = [
  { role: 'employee', navigation: ['Acasă', 'Calendar', 'Schimburi'] },
  { role: 'head_nurse', navigation: ['Panou', 'Planificare', 'Personal', 'Schimburi', 'Prezență', 'Salarizare'] },
  { role: 'head_doctor', navigation: ['Panou', 'Graficul secției', 'Personal', 'Salarizare'] },
  { role: 'admin', navigation: ['Panou', 'Personal', 'Conturi', 'Calificări'] },
] as const

async function mockSession(page: import('@playwright/test').Page, role: string, name = 'Elena Popescu') {
  let authenticated = false
  let logoutCount = 0
  await page.route('**/sanctum/csrf-cookie', async (route) => {
    await route.fulfill({ status: 204, headers: { 'set-cookie': 'XSRF-TOKEN=test-token; Path=/; SameSite=Lax' } })
  })
  await page.route('**/login', async (route) => {
    authenticated = true
    await route.fulfill({ status: 204 })
  })
  await page.route('**/logout', async (route) => {
    authenticated = false
    logoutCount += 1
    await route.fulfill({ status: 204 })
  })
  await page.route('**/api/user', async (route) => {
    if (!authenticated) {
      await route.fulfill({ status: 401, body: JSON.stringify({ message: 'Unauthenticated.' }) })
      return
    }
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ data: { id: 1, name, email: 'elena@spital.ro', application_role: role } }),
    })
  })
  return () => logoutCount
}

test('signs in, restores the session after reload, and logs out', async ({ page }) => {
  const logoutCount = await mockSession(page, 'employee')
  await page.goto('/')

  await expect(page.getByRole('heading', { name: 'Bine ai venit!' })).toBeVisible()
  await page.getByLabel('Adresă de e-mail').fill('elena@spital.ro')
  await page.getByLabel('Parolă', { exact: true }).fill('parola-test')
  await page.getByRole('button', { name: 'Autentificare' }).click()

  await expect(page.getByRole('navigation', { name: 'Navigare principală' })).toBeVisible()
  await expect(page.locator('.sidebar-account .account-name')).toHaveText('Elena Popescu')
  await expect(page.locator('.account-avatar svg')).toBeVisible()
  await expect(page.locator('.account-avatar')).toHaveText('')
  await expect(page.locator('.desktop-footer')).toHaveCSS('text-align', 'start')
  await page.reload()
  await expect(page.getByRole('navigation', { name: 'Navigare principală' })).toBeVisible()
  await page.getByRole('button', { name: 'Deconectare' }).click()
  await expect(page.getByRole('heading', { name: 'Bine ai venit!' })).toBeVisible()
  expect(logoutCount()).toBe(1)
})

for (const user of users) {
  test(`shows only ${user.role} navigation after sign-in`, async ({ page }) => {
    await mockSession(page, user.role)
    await page.goto('/')
    await page.getByLabel('Adresă de e-mail').fill(`${user.role}@spital.ro`)
    await page.getByLabel('Parolă', { exact: true }).fill('parola-test')
    await page.getByRole('button', { name: 'Autentificare' }).click()

    await expect(page).toHaveURL(new RegExp(`/app/${user.role}$`))
    const navigation = page.getByRole('navigation', { name: 'Navigare principală' })
    await expect(navigation).toBeVisible()
    await expect(navigation.getByRole('link')).toHaveCount(user.navigation.length)
    for (const label of user.navigation) await expect(navigation.getByRole('link', { name: label }).first()).toBeVisible()
  })
}

test('supports theme switching and compact navigation without horizontal overflow', async ({ page }) => {
  await mockSession(page, 'employee')
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('employee@spital.ro')
  await page.getByLabel('Parolă', { exact: true }).fill('parola-test')
  await page.getByRole('button', { name: 'Autentificare' }).click()

  await page.getByRole('button', { name: 'Schimbă tema' }).click()
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
  await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
  await expect(page.getByRole('navigation', { name: 'Navigare pe mobil' })).toBeVisible()
})

test('shows a clear credential error and lets the user reveal and hide the password', async ({ page }) => {
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/api/user', (route) => route.fulfill({ status: 401, body: JSON.stringify({ message: 'Unauthenticated.' }) }))
  await page.route('**/login', (route) => route.fulfill({ status: 422, body: JSON.stringify({ message: 'Invalid credentials.' }) }))
  await page.goto('/')

  const password = page.getByLabel('Parolă', { exact: true })
  await password.fill('parola-test')
  await page.getByRole('button', { name: 'Afișează parola' }).click()
  await expect(password).toHaveAttribute('type', 'text')
  await page.getByRole('button', { name: 'Ascunde parola' }).click()
  await expect(password).toHaveAttribute('type', 'password')
  await page.getByLabel('Adresă de e-mail').fill('gresit@spital.ro')
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await expect(page.getByRole('alert')).toContainText('Verifică adresa de e-mail și parola')
})

test('exposes loading and keyboard focus states on sign-in', async ({ page }) => {
  let authenticated = false
  await page.route('**/sanctum/csrf-cookie', async (route) => {
    await new Promise((resolve) => setTimeout(resolve, 500))
    await route.fulfill({ status: 204 })
  })
  await page.route('**/login', async (route) => { authenticated = true; await route.fulfill({ status: 204 }) })
  await page.route('**/api/user', (route) => authenticated
    ? route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: { id: 1, name: 'Test', email: 'test@spital.ro', application_role: 'employee' } }) })
    : route.fulfill({ status: 401, contentType: 'application/json', body: JSON.stringify({ message: 'Unauthenticated.' }) }))
  await page.goto('/')
  await page.keyboard.press('Tab')
  await expect(page.getByRole('button', { name: 'Schimbă tema' })).toBeFocused()
  await page.getByLabel('Adresă de e-mail').fill('test@spital.ro')
  await page.getByLabel('Parolă', { exact: true }).fill('parola-test')
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await expect(page.getByRole('button', { name: 'Se verifică datele…' })).toBeDisabled()
})

test('keeps a long account name available when the shell truncates it', async ({ page }) => {
  const name = 'Nume foarte lung pentru verificarea textului accesibil din meniu'
  await mockSession(page, 'admin', name)
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('admin@spital.ro')
  await page.getByLabel('Parolă', { exact: true }).fill('parola-test')
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await expect(page.locator('.sidebar-account .account-name')).toHaveAttribute('title', name)
  await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
})

test('supports the collapsible desktop role menu', async ({ page }) => {
  await mockSession(page, 'head_nurse')
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('head-nurse@spital.ro')
  await page.getByLabel('Parolă', { exact: true }).fill('parola-test')
  await page.getByRole('button', { name: 'Autentificare' }).click()

  const collapse = page.getByRole('button', { name: 'Restrânge meniul' })
  await collapse.click()
  await expect(page.getByRole('button', { name: 'Extinde meniul' })).toHaveAttribute('aria-expanded', 'false')
  await expect(page.getByRole('navigation', { name: 'Navigare principală' }).getByRole('link', { name: 'Planificare' })).toBeVisible()
})
