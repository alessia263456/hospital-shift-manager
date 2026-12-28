import { expect, test } from '@playwright/test'

const code = { code: '827364', rotates_at: '2026-12-27T00:00:00+02:00' }

async function signInAsAdmin(page: import('@playwright/test').Page, mockCode = true) {
  let authenticated = false
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/login', (route) => { authenticated = true; return route.fulfill({ status: 204 }) })
  await page.route('**/api/user', (route) => route.fulfill(authenticated
    ? { status: 200, contentType: 'application/json', body: JSON.stringify({ data: { id: 1, name: 'Alex Admin', email: 'admin@spital.ro', application_role: 'admin' } }) }
    : { status: 401, contentType: 'application/json', body: JSON.stringify({ message: 'Unauthenticated.' }) }))
  await page.route('**/api/employees', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) }))
  if (mockCode) await page.route('**/api/attendance/code', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: code }) }))
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('admin@spital.ro')
  await page.getByLabel('Parolă', { exact: true }).fill('test-password')
  await page.getByRole('button', { name: 'Autentificare' }).click()
}

test('Admin loads and copies the current daily attendance code', async ({ page, context }) => {
  await page.clock.install({ time: new Date('2026-12-26T12:00:00+02:00') })
  let reads = 0
  await context.grantPermissions(['clipboard-read', 'clipboard-write'])
  await page.route('**/api/attendance/code', (route) => {
    reads++
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: code }) })
  })
  await signInAsAdmin(page, false)
  await expect(page.getByRole('region', { name: 'Codul zilnic de prezență' })).toContainText('827364')
  await expect(page.getByText('Se rotește pe 27 decembrie 2026 la 00:00')).toBeVisible()
  await page.getByRole('button', { name: 'Copiază codul' }).click()
  await expect(page.getByRole('status')).toContainText('Codul a fost copiat.')
  expect(await page.evaluate(() => navigator.clipboard.readText())).toBe('827364')
  expect(reads).toBe(1)
})

test('manual code replacement requires confirmation and can be cancelled', async ({ page }) => {
  let current = code
  await page.route('**/api/attendance/code', async (route) => {
    if (route.request().method() === 'PUT') {
      const body = route.request().postDataJSON() as { code: string }
      current = { ...code, code: body.code }
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: current }) })
    }
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: current }) })
  })
  await signInAsAdmin(page, false)
  await page.getByRole('button', { name: 'Schimbă codul' }).click()
  await page.getByLabel('Noul cod de prezență').fill('135790')
  await page.getByRole('button', { name: 'Anulează' }).click()
  await expect(page.getByText('827364')).toBeVisible()
  await expect(page.getByLabel('Noul cod de prezență')).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Schimbă codul' })).toBeVisible()
  expect(current.code).toBe('827364')

  await page.getByRole('button', { name: 'Schimbă codul' }).click()
  await page.getByLabel('Noul cod de prezență').fill('135790')
  await page.getByRole('button', { name: 'Continuă' }).click()
  await expect(page.getByText('Codul actual se va înlocui. Confirmi schimbarea?')).toBeVisible()
  await page.getByRole('button', { name: 'Confirmă schimbarea codului' }).click()
  await expect(page.getByText('135790')).toBeVisible()
  expect(current.code).toBe('135790')
})

test('Admin code card exposes retry and copy failure feedback', async ({ page }) => {
  let reads = 0
  await page.route('**/api/attendance/code', (route) => {
    reads++
    return route.fulfill(reads === 1
      ? { status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'Unavailable' }) }
      : { status: 200, contentType: 'application/json', body: JSON.stringify({ data: code }) })
  })
  await signInAsAdmin(page, false)
  const card = page.getByRole('region', { name: 'Codul zilnic de prezență' })
  await expect(card.getByRole('alert')).toContainText('Codul de prezență nu a putut fi încărcat')
  await card.getByRole('button', { name: 'Reîncearcă' }).click()
  await expect(card).toContainText('827364')
  await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { writeText: () => Promise.reject(new Error('blocked')) } }))
  await card.getByRole('button', { name: 'Copiază codul' }).click()
  await expect(card.getByRole('status')).toContainText('Codul nu a putut fi copiat.')
})

test('daily code refreshes when a suspended tab becomes visible after expiry', async ({ page }) => {
  await page.clock.install({ time: new Date('2026-12-25T12:00:00+02:00') })
  let reads = 0
  await page.route('**/api/attendance/code', (route) => {
    reads++
    const data = reads === 1 ? { ...code, rotates_at: '2026-12-25T13:00:00+02:00' } : { ...code, code: '135790', rotates_at: '2026-12-27T00:00:00+02:00' }
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data }) })
  })
  await signInAsAdmin(page, false)
  await expect(page.getByRole('region', { name: 'Codul zilnic de prezență' })).toContainText('827364')
  await page.evaluate(() => {
    Object.defineProperty(document, 'visibilityState', { configurable: true, value: 'hidden' })
  })
  await page.clock.setSystemTime(new Date('2026-12-26T01:00:00+02:00'))
  await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')))
  expect(reads).toBe(1)
  await page.evaluate(() => {
    Object.defineProperty(document, 'visibilityState', { configurable: true, value: 'visible' })
    document.dispatchEvent(new Event('visibilitychange'))
  })
  await expect(page.getByRole('region', { name: 'Codul zilnic de prezență' })).toContainText('135790')
  expect(reads).toBe(2)
})

test('non-Admin roles never fetch or display the Admin daily code card', async ({ page, context }) => {
  for (const role of ['employee', 'head_nurse', 'head_doctor']) {
    const rolePage = role === 'employee' ? page : await context.newPage()
    let authenticated = false
    let reads = 0
    await rolePage.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
    await rolePage.route('**/login', (route) => { authenticated = true; return route.fulfill({ status: 204 }) })
    await rolePage.route('**/api/user', (route) => route.fulfill(authenticated
      ? { status: 200, contentType: 'application/json', body: JSON.stringify({ data: { id: 2, employee_id: 2, name: 'Mara Asistentă', email: 'mara@spital.ro', application_role: role } }) }
      : { status: 401, contentType: 'application/json', body: JSON.stringify({ message: 'Unauthenticated.' }) }))
    await rolePage.route('**/api/attendance/code', (route) => {
      reads++
      return route.fulfill({ status: 403, contentType: 'application/json', body: JSON.stringify({ message: 'Forbidden.' }) })
    })
    await rolePage.goto('/')
    await rolePage.getByLabel('Adresă de e-mail').fill('mara@spital.ro')
    await rolePage.getByLabel('Parolă', { exact: true }).fill('test-password')
    await rolePage.getByRole('button', { name: 'Autentificare' }).click()
    await expect(rolePage.getByRole('navigation', { name: 'Navigare principală' })).toBeVisible()
    await expect(rolePage.getByRole('region', { name: 'Codul zilnic de prezență' })).toHaveCount(0)
    expect(reads).toBe(0)
    if (role !== 'employee') await rolePage.close()
  }
})
