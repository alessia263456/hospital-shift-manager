import { expect, test, type Page } from '@playwright/test'

const acceptanceRoles = [
  { role: 'employee', navigation: 'Calendar' },
  { role: 'head_nurse', navigation: 'Planificare' },
  { role: 'head_doctor', navigation: 'Graficul secției' },
  { role: 'admin', navigation: 'Personal' },
] as const

async function currentUserStatus(page: Page): Promise<number> {
  return page.evaluate(async () => {
    const response = await fetch('/api/user', {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    })

    return response.status
  })
}

async function getApiResponse(page: Page, path: string): Promise<{ status: number; body: unknown }> {
  return page.evaluate(async (url) => {
    const response = await fetch(url, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    })

    return { status: response.status, body: await response.json() }
  }, path)
}

async function verifySlice3ReadAccess(page: Page, role: string): Promise<void> {
  const month = await page.evaluate(() => new Intl.DateTimeFormat('sv-SE', {
    timeZone: 'Europe/Bucharest',
    year: 'numeric',
    month: '2-digit',
  }).format(new Date()))
  const year = month.slice(0, 4)
  const expectedStatus = role === 'head_nurse' ? 200 : 403
  const responses = new Map<string, { status: number; body: unknown }>()

  for (const path of [
    '/api/shift-definitions',
    `/api/shifts?month=${month}`,
    `/api/hospital-closure-periods?year=${year}`,
  ]) {
    const response = await getApiResponse(page, path)
    expect(response.status, `${role} GET ${path}`).toBe(expectedStatus)
    responses.set(path, response)
  }

  if (role !== 'head_nurse') return

  const definitions = (responses.get('/api/shift-definitions')!.body as { data: Array<{
    code: string
    starts_local: string
    ends_local: string
    ends_next_day: boolean
  }> }).data
  expect(definitions.map(({ code }) => code)).toEqual([
    'weekday_morning',
    'weekday_afternoon',
    'weekday_night',
    'weekend_morning',
    'weekend_night',
  ])
  expect(definitions.map(({ starts_local, ends_local, ends_next_day }) => [
    starts_local.slice(0, 5), ends_local.slice(0, 5), ends_next_day,
  ])).toEqual([
    ['07:00', '15:00', false],
    ['15:00', '23:00', false],
    ['23:00', '07:00', true],
    ['07:00', '19:00', false],
    ['19:00', '07:00', true],
  ])

  const roster = responses.get(`/api/shifts?month=${month}`)!.body as { data?: unknown[]; meta?: { calendar?: Array<{ date: string; classification: string }> } }
  expect(Array.isArray(roster.data)).toBe(true)
  expect(Array.isArray(roster.meta?.calendar)).toBe(true)
  expect(roster.meta?.calendar?.length).toBeGreaterThan(0)
  expect(roster.meta?.calendar?.every(({ date, classification }) => Boolean(date) && Boolean(classification))).toBe(true)

  expect(Array.isArray((responses.get(`/api/hospital-closure-periods?year=${year}`)!.body as { data?: unknown[] }).data)).toBe(true)

  const mutationMethods: string[] = []
  page.on('request', (request) => {
    if (request.url().includes('/api/') && request.method() !== 'GET' && request.method() !== 'HEAD') {
      mutationMethods.push(request.method())
    }
  })

  await page.getByRole('navigation', { name: 'Navigare principală' }).getByRole('link', { name: 'Planificare' }).click()
  await page.getByRole('button', { name: 'Necesar de personal' }).click()

  const staffingDialog = page.getByRole('dialog', { name: 'Necesar de personal' })
  await expect(staffingDialog).toBeVisible()
  await expect(staffingDialog.locator('fieldset.roster-definition')).toHaveCount(5)
  await expect(staffingDialog.getByRole('button', { name: 'Salvează configurația' })).toBeVisible()
  await expect(staffingDialog.locator('input[type="number"]')).not.toHaveCount(0)
  await staffingDialog.getByRole('button', { name: 'Închide' }).click()

  await page.getByRole('button', { name: 'Perioade de închidere' }).click()
  await expect(page.getByRole('dialog', { name: 'Perioade de închidere' })).toBeVisible()
  expect(mutationMethods).toEqual([])
}

for (const account of acceptanceRoles) {
  const email = process.env[`E2E_${account.role.toUpperCase()}_EMAIL`]
  const password = process.env[`E2E_${account.role.toUpperCase()}_PASSWORD`]

  test(`production sign-in, session refresh, protected access, and logout for ${account.role}`, async ({ page }) => {
    test.skip(!process.env.E2E_BASE_URL || !email || !password, 'Set E2E_BASE_URL and the role-specific E2E email/password variables after authorized deployment.')

    await page.goto('/')
    expect(await currentUserStatus(page)).toBe(401)
    await page.getByLabel('Adresă de e-mail').fill(email!)
    await page.getByLabel('Parolă', { exact: true }).fill(password!)
    await page.getByRole('button', { name: 'Autentificare' }).click()

    await expect(page).toHaveURL(new RegExp(`/app/${account.role}$`))
    const shellNavigation = page.getByRole('navigation', { name: 'Navigare principală' })
    await expect(shellNavigation).toBeVisible()
    await expect(shellNavigation.getByRole('link', { name: account.navigation }).first()).toBeVisible()
    expect(await currentUserStatus(page)).toBe(200)
    await verifySlice3ReadAccess(page, account.role)
    await page.reload()
    await expect(shellNavigation).toBeVisible()
    await page.getByRole('button', { name: 'Deconectare' }).click()
    await expect(page.getByRole('heading', { name: 'Bine ai venit!' })).toBeVisible()
    expect(await currentUserStatus(page)).toBe(401)
  })
}
