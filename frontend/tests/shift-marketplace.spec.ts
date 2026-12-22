import { expect, test, type Page } from '@playwright/test'

const shift = { id: 41, roster_date: '2027-01-22', shift_code: 'weekday_morning', shift_name: 'Tura de dimineață', starts_local: '08:00:00', ends_local: '16:00:00', colleagues: [{ employee_id: 7, place_id: 'p-7', name: 'Ana Popescu' }, { employee_id: 8, place_id: 'p-8', name: 'Mara Ionescu' }] }
const reciprocalShift = { id: 42, roster_date: '2027-01-23', shift_code: 'weekday_morning', shift_name: 'Tura de dimineață', starts_local: '08:00:00', ends_local: '16:00:00', colleagues: [{ employee_id: 7, place_id: 'p-9', name: 'Ana Popescu' }] }
const offer = { id: 'offer-1', kind: 'illness_transfer', state: 'open', owner: { id: 8, name: 'Mara Ionescu' }, occurrence_id: 41, place_id: 'p-8', date: '2027-01-22', shift_name: 'Tura de dimineață', starts_local: '08:00:00', ends_local: '16:00:00', deadline_at: '2027-01-22T08:00:00+02:00', eligible_for_offered_place: true }
const request = { id: 'request-1', offer_id: null, kind: 'named_swap', state: 'pending_approval', owner_employee_id: 7, proposer_employee_id: null, participants: [{ employee_id: 7, role: 'owner', consent: 'accepted' }, { employee_id: 8, role: 'recipient', consent: 'accepted' }], legs: [{ occurrence_id: 41, place_id: 'p-7', from_employee_id: 7, to_employee_id: 8, date: '2027-01-22', shift_name: 'Tura de dimineață', starts_local: '08:00:00', ends_local: '16:00:00' }], deadline_at: '2027-01-22T08:00:00+02:00', manual_review_required: false }

async function mockMarketplace(page: Page, role: 'employee' | 'head_nurse') {
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204, headers: { 'set-cookie': 'XSRF-TOKEN=market-token; Path=/' } }))
  await page.route('**/api/user', (route) => route.fulfill({ json: { data: { id: role === 'employee' ? 70 : 71, employee_id: role === 'employee' ? 7 : null, name: role === 'employee' ? 'Ana Popescu' : 'Asistenta șefă', email: 'test@example.test', application_role: role } } }))
  await page.route('**/api/shifts?month=*', (route) => route.fulfill({ json: { data: [shift, reciprocalShift], meta: { calendar: [] } } }))
  await page.route('**/api/marketplace/offers', (route) => route.fulfill({ json: { data: [offer] } }))
  await page.route('**/api/marketplace/offers/mine', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/marketplace/requests*', (route) => route.fulfill({ json: { data: [request] } }))
}

test('employee marketplace shows open transfer and request history in mobile layout', async ({ page }, testInfo) => {
  await mockMarketplace(page, 'employee')
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await expect(page.getByRole('heading', { name: 'Schimburi de ture' })).toBeVisible()
  await expect(page.getByText('Transfer pentru boală')).toBeVisible()
  await page.screenshot({ path: testInfo.outputPath('marketplace-employee-mobile.png'), fullPage: true })
  await page.getByRole('tab', { name: /Solicitările mele/ }).click()
  await expect(page.getByText('În așteptarea aprobării')).toBeVisible()
  await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
  await page.screenshot({ path: testInfo.outputPath('marketplace-employee-mobile-dark.png'), fullPage: true })
})

test('employee sees ineligible open offers without a proposal action', async ({ page }) => {
  await mockMarketplace(page, 'employee')
  await page.route('**/api/marketplace/offers', (route) => route.fulfill({ json: { data: [{ ...offer, eligible_for_offered_place: false }] } }))
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await expect(page.getByText('Transfer pentru boală')).toBeVisible()
  await expect(page.getByText('Nu îndeplinești cerințele pentru tura oferită')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Propune preluarea' })).toHaveCount(0)
})

test('open swap only lists backend-approved reciprocal shifts', async ({ page }) => {
  await mockMarketplace(page, 'employee')
  await page.route('**/api/marketplace/offers', (route) => route.fulfill({ json: { data: [{ ...offer, kind: 'open_swap', eligible_for_offered_place: true }] } }))
  await page.route('**/api/marketplace/offers/offer-1/eligible-shifts', (route) => route.fulfill({ json: { data: [{ occurrence_id: shift.id, place_id: 'p-7' }] } }))
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  const dropdown = page.getByLabel('Tura oferită în schimb')
  await expect(dropdown.locator('option')).toHaveCount(2)
  await expect(dropdown.getByRole('option', { name: /22 ian/ })).toHaveCount(1)
  await expect(dropdown.getByRole('option', { name: /23 ian/ })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Propune preluarea' })).toBeDisabled()
})

test('open swap with no eligible reciprocal shift explains why and disables proposal', async ({ page }) => {
  await mockMarketplace(page, 'employee')
  await page.route('**/api/marketplace/offers', (route) => route.fulfill({ json: { data: [{ ...offer, kind: 'open_swap', eligible_for_offered_place: true }] } }))
  await page.route('**/api/marketplace/offers/offer-1/eligible-shifts', (route) => route.fulfill({ json: { data: [] } }))
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await expect(page.getByText('Nu ai ture eligibile pentru acest schimb.')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Propune preluarea' })).toBeDisabled()
})

test('proposal conflict shows the server guidance without a generic failure heading', async ({ page }) => {
  await mockMarketplace(page, 'employee')
  await page.route('**/api/marketplace/offers', (route) => route.fulfill({ json: { data: [{ ...offer, kind: 'open_swap', eligible_for_offered_place: true }] } }))
  await page.route('**/api/marketplace/offers/offer-1/eligible-shifts', (route) => route.fulfill({ json: { data: [{ occurrence_id: shift.id, place_id: 'p-7' }] } }))
  await page.route('**/api/marketplace/offers/offer-1/proposals', (route) => route.fulfill({ status: 409, json: { message: 'Oferta nu mai este disponibilă.' } }))
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await page.getByLabel('Tura oferită în schimb').selectOption(`${shift.id}|p-7`)
  await page.getByRole('button', { name: 'Propune preluarea' }).click()
  await expect(page.getByRole('alert')).toContainText('Oferta nu mai este disponibilă.')
  await expect(page.getByRole('alert')).not.toContainText('Nu s-a putut finaliza.')
})

test('Head Nurse can review and approve a pending exchange', async ({ page }, testInfo) => {
  await mockMarketplace(page, 'head_nurse')
  let approved = false
  await page.route('**/api/marketplace/requests/request-1/approve', async (route) => {
    approved = true
    await route.fulfill({ json: { data: { ...request, state: 'approved' } } })
  })
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await expect(page.getByRole('heading', { name: 'Piața schimburilor' })).toBeVisible()
  await expect(page.getByRole('heading', { name: /Tura de dimineață/ })).toBeVisible()
  await page.screenshot({ path: testInfo.outputPath('marketplace-head-nurse-desktop.png'), fullPage: true })
  await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
  await page.screenshot({ path: testInfo.outputPath('marketplace-head-nurse-desktop-dark.png'), fullPage: true })
  await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
  await page.getByRole('button', { name: 'Aprobă schimbul' }).click()
  await expect.poll(() => approved).toBe(true)
  await expect(page.getByRole('status')).toContainText('graficul actualizat')
})
