import { expect, test, type Page } from '@playwright/test'

const password = process.env.E2E_HEAD_NURSE_PASSWORD ?? ''
test.use({ timezoneId: 'Europe/Bucharest' })

async function openDashboard(page: Page, role: 'employee' | 'head_nurse') {
  expect(password).not.toBe('')
  const responses: { path: string; status: number }[] = []
  page.on('response', (response) => {
    const url = new URL(response.url())
    if (url.pathname.startsWith('/api/')) responses.push({ path: `${url.pathname}${url.search}`, status: response.status() })
  })
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill(role === 'employee' ? 'roster-source-asistent-2@example.test' : 'head-nurse-e2e@example.test')
  await page.getByLabel('Parolă').fill(password)
  await page.getByRole('button', { name: 'Autentificare' }).click()
  const dashboard = role === 'employee' ? '.employee-home' : '.head-home'
  await page.locator(dashboard).waitFor()
  await expect(page.locator(dashboard)).not.toContainText('Se încarcă')
  await expect(page.getByRole('alert')).toHaveCount(0)
  await expect.poll(() => responses.some((response) => response.path.startsWith('/api/attendance?month='))).toBe(true)
  return responses
}

test('Employee and Head Nurse dashboards load attendance and other sections from the isolated API', async ({ browser }) => {
  const employeeContext = await browser.newContext({ timezoneId: 'Europe/Bucharest' })
  const nurseContext = await browser.newContext({ timezoneId: 'Europe/Bucharest' })
  const employeePage = await employeeContext.newPage()
  const nursePage = await nurseContext.newPage()
  try {
    const employeeResponses = await openDashboard(employeePage, 'employee')
    const nurseResponses = await openDashboard(nursePage, 'head_nurse')
    for (const [responses, role] of [[employeeResponses, 'employee'], [nurseResponses, 'head_nurse']] as const) {
      const attendance = responses.filter((response) => response.path.startsWith('/api/attendance?month='))
      expect(attendance.length, `${role} attendance request count`).toBeGreaterThan(0)
      expect(attendance.every((response) => response.status === 200), `${role} attendance response statuses`).toBe(true)
      expect(responses.filter((response) => response.path.includes('/api/shifts?month=')).every((response) => response.status === 200)).toBe(true)
      expect(responses.filter((response) => response.path.includes('/api/rosters?month=')).every((response) => response.status === 200)).toBe(true)
    }
  } finally {
    await employeeContext.close()
    await nurseContext.close()
  }
})
