import { expect, test, type Page } from '@playwright/test'
import { resolve } from 'node:path'

async function openHome(page: Page, failOffers = false) {
  let signedIn = false
  const month = new Date().toLocaleDateString('sv-SE').slice(0, 7)
  const today = new Date().toLocaleDateString('sv-SE')
  await page.route('**/api/user', (route) => route.fulfill({ status: signedIn ? 200 : 401, json: signedIn ? { data: { id: 1, employee_id: 7, name: 'Ana Asistent', email: 'user@example.test', application_role: 'employee' } } : { message: 'Unauthenticated.' } }))
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/login', async (route) => { signedIn = true; await route.fulfill({ status: 204 }) })
  await page.route('**/api/marketplace/context', (route) => route.fulfill({ json: { data: { employee_id: 7 } } }))
  await page.route('**/api/shifts?month=*', (route) => route.fulfill({ json: { data: [{ id: 51, roster_date: today, shift_code: 'weekday_morning', shift_name: 'Tură de zi', starts_local: '07:00:00', ends_local: '15:00:00', colleagues: [{ employee_id: 8, place_id: 'p-8', name: 'Mara Ionescu', professional_role: 'Asistent medical' }] }] } }))
  await page.route('**/api/rosters?month=*', (route) => route.fulfill({ json: { data: { status: 'published', assignments: [{ occurrence_id: 51, employee_id: 7, employee_name: 'Ana Asistent', professional_role: 'Asistent medical' }, { occurrence_id: 51, employee_id: 8, employee_name: 'Mara Ionescu', professional_role: 'Asistent medical' }], personal_marks: [] } } }))
  await page.route('**/api/marketplace/offers', (route) => failOffers ? route.fulfill({ status: 503, json: { message: 'Serviciul nu este disponibil.' } }) : route.fulfill({ json: { data: [{ id: 'offer-1', kind: 'open_swap', date: today, shift_name: 'Tură de zi', owner: { name: 'Mara Ionescu' } }] } }))
  await page.route('**/api/marketplace/requests*', (route) => route.fulfill({ json: { data: [{ id: 'request-1', kind: 'named_swap', state: 'pending_approval' }] } }))
  await page.route('**/api/attendance?month=*', (route) => route.fulfill({ json: { month, data: [{ employee: { id: 7, name: 'Elena Popescu' }, assignment: { id: 51, roster_date: today, shift: 'Tură de zi', starts_at: `${today}T07:00:00+02:00`, ends_at: `${today}T15:00:00+02:00` }, attendance: null, status: 'awaiting_clock_in' }, { employee: { id: 9, name: 'Alt angajat' }, assignment: { id: 52, roster_date: today, shift: 'Tură de zi', starts_at: `${today}T07:00:00+02:00`, ends_at: `${today}T15:00:00+02:00` }, attendance: { clock_out_estimated: true, verified: false }, status: 'requires_verification' }] } }))
  const attendanceCalls: { path: string; assignment_id?: number }[] = []
  await page.route('**/api/attendance/clock-*', async (route) => { const body = route.request().postDataJSON() as { assignment_id?: number; code?: string }; attendanceCalls.push({ path: new URL(route.request().url()).pathname, assignment_id: body.assignment_id }); if (body.code === '111111') return route.fulfill({ status: 422, json: { message: 'Codul de prezență este invalid sau a expirat.' } }); await route.fulfill({ status: route.request().url().endsWith('clock-in') ? 201 : 200, json: { data: { id: 9, clocked_in_at: new Date().toISOString(), clocked_out_at: new Date().toISOString() } } }) })
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill('user@example.test')
  await page.getByLabel('Parolă', { exact: true }).fill('password')
  await page.getByRole('button', { name: 'Autentificare' }).click()
  return attendanceCalls
}

test('Employee dashboard renders API values and permits own check-in and check-out', async ({ page }) => {
    const attendanceCalls = await openHome(page)
    await expect(page.getByRole('heading', { name: /Bună, Ana/ })).toBeVisible()
    await expect(page.getByRole('heading', { name: 'Zile de concediu' })).toHaveCount(0)
    await expect(page.getByRole('heading', { name: 'Solicitări de schimb recente' })).toBeVisible()
    await expect(page.getByText('În așteptarea aprobării')).toBeVisible()
    for (const width of [390, 768, 1440]) {
      await page.setViewportSize({ width, height: width === 390 ? 844 : 1000 })
      for (const theme of ['light', 'dark'] as const) {
        await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
        await page.waitForTimeout(100)
        await page.screenshot({ path: resolve(process.env.SCREENSHOT_DIR ?? resolve(process.cwd(), '../docs/design/screens/implementation'), `DS-003.employee.${width}.${theme}.png`), fullPage: true })
      }
    }
    const marketplaceCard = await page.locator('.employee-home-market').boundingBox()
    const activityCard = await page.locator('.employee-home-activity').boundingBox()
    expect(marketplaceCard).not.toBeNull()
    expect(activityCard).not.toBeNull()
    expect(activityCard!.x).toBeGreaterThan(marketplaceCard!.x + marketplaceCard!.width - 1)
    const checkIn = page.getByRole('button', { name: /Înregistrează intrarea/ })
    await expect(checkIn).toBeVisible()
    await checkIn.click()
    await page.getByLabel('Cod numeric').fill('111111')
    await page.getByRole('button', { name: 'Confirmă' }).click()
    await expect(page.getByRole('status')).toContainText('invalid sau a expirat')
    await page.getByLabel('Cod numeric').fill('827364')
    await page.getByRole('button', { name: 'Confirmă' }).click()
    await expect(page.getByRole('status')).toContainText('înregistrată')
    await page.getByRole('button', { name: /Înregistrează ieșirea/ }).click()
    await page.getByLabel('Cod numeric').fill('827364')
    await page.getByRole('button', { name: 'Confirmă' }).click()
    await expect(page.getByRole('status')).toContainText('ieșire a fost înregistrată')
    expect(attendanceCalls).toEqual([{ path: '/api/attendance/clock-in', assignment_id: 51 }, { path: '/api/attendance/clock-in', assignment_id: 51 }, { path: '/api/attendance/clock-out', assignment_id: 51 }])
  })

test('Employee dashboard keeps roster data visible when marketplace offers fail', async ({ page }) => {
  await openHome(page, true)
  await expect(page.getByRole('heading', { name: /Bună, Ana/ })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Săptămâna ta' })).toBeVisible()
  await expect(page.getByText('Tură de zi', { exact: true }).first()).toBeVisible()
  await expect(page.locator('.employee-home-market')).toContainText('nu au putut fi încărcate')
  await expect(page.getByText('În așteptarea aprobării')).toBeVisible()
})
