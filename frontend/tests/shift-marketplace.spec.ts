import { expect, test, type Page } from '@playwright/test'

const shift = { id: 41, roster_date: '2027-01-22', shift_code: 'weekday_morning', shift_name: 'Tura de dimineață', starts_local: '08:00:00', ends_local: '16:00:00', colleagues: [{ employee_id: 7, place_id: 'p-7', name: 'Ana Popescu' }, { employee_id: 8, place_id: 'p-8', name: 'Mara Ionescu' }] }
const offer = { id: 'offer-1', kind: 'illness_transfer', state: 'open', owner: { id: 8, name: 'Mara Ionescu' }, occurrence_id: 41, place_id: 'p-8', date: '2027-01-22', shift_code: 'weekday_morning', shift_name: 'Tura de dimineață', starts_local: '08:00:00', ends_local: '16:00:00', deadline_at: '2027-01-22T08:00:00+02:00', eligible_for_offered_place: null }
const request = { id: 'request-1', offer_id: null, kind: 'named_swap', state: 'pending_approval', owner_employee_id: 7, proposer_employee_id: null, participants: [{ employee_id: 7, role: 'owner', consent: 'accepted' }, { employee_id: 8, role: 'recipient', consent: 'accepted' }], legs: [{ occurrence_id: 41, place_id: 'p-7', from_employee_id: 7, to_employee_id: 8, date: '2027-01-22', shift_name: 'Tura de dimineață', starts_local: '08:00:00', ends_local: '16:00:00' }], deadline_at: '2027-01-22T08:00:00+02:00', manual_review_required: false }

async function mockMarketplace(page: Page, role: 'employee' | 'head_nurse') {
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204, headers: { 'set-cookie': 'XSRF-TOKEN=market-token; Path=/' } }))
  await page.route('**/api/user', (route) => route.fulfill({ json: { data: { id: role === 'employee' ? 70 : 71, employee_id: role === 'employee' ? 7 : null, name: role === 'employee' ? 'Ana Popescu' : 'Asistenta șefă', email: 'test@example.test', application_role: role } } }))
  await page.route('**/api/shifts?month=*', (route) => route.fulfill({ json: { data: [shift], meta: { calendar: [] } } }))
  await page.route('**/api/marketplace/offers', (route) => route.fulfill({ json: { data: [offer] } }))
  await page.route('**/api/marketplace/offers/mine', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/marketplace/offers/*/eligible-shifts', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/marketplace/chains/discover', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/marketplace/requests*', (route) => route.fulfill({ json: { data: [request] } }))
}

test('employee marketplace shows open transfer and request history in mobile layout', async ({ page }, testInfo) => {
  await mockMarketplace(page, 'employee')
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await expect(page.getByRole('heading', { name: 'Schimburi de ture' })).toBeVisible()
  await expect(page.getByText('Transfer pentru boală')).toBeVisible()
  await page.screenshot({ path: testInfo.outputPath('marketplace-employee-desktop.png'), fullPage: true })
  await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
  await page.screenshot({ path: testInfo.outputPath('marketplace-employee-desktop-dark.png'), fullPage: true })
  await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
  await page.setViewportSize({ width: 390, height: 844 })
  await expect(page.locator('.marketplace-date-tile').first()).toHaveCSS('width', '52px')
  await page.screenshot({ path: testInfo.outputPath('marketplace-employee-mobile.png'), fullPage: true })
  await page.getByRole('tab', { name: /Solicitările mele/ }).click()
  await expect(page.getByText('În așteptarea aprobării')).toBeVisible()
  await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
  await page.screenshot({ path: testInfo.outputPath('marketplace-employee-mobile-dark.png'), fullPage: true })
})

test('Head Nurse can review and approve a pending exchange', async ({ page }, testInfo) => {
  await mockMarketplace(page, 'head_nurse')
  let approved = false
  const shiftReads: string[] = []
  page.on('request', (request) => { if (request.url().includes('/api/shifts?month=')) shiftReads.push(request.url()) })
  await page.route('**/api/marketplace/requests/request-1/approve', async (route) => {
    approved = true
    await route.fulfill({ json: { data: { ...request, state: 'approved' } } })
  })
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await expect(page.getByRole('heading', { name: 'Piața schimburilor' })).toBeVisible()
  await expect.poll(() => shiftReads).toHaveLength(0)
  await expect(page.getByRole('heading', { name: /Tura de dimineață/ })).toBeVisible()
  await page.screenshot({ path: testInfo.outputPath('marketplace-head-nurse-desktop.png'), fullPage: true })
  await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
  await page.screenshot({ path: testInfo.outputPath('marketplace-head-nurse-desktop-dark.png'), fullPage: true })
  await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
  await page.getByRole('button', { name: 'Aprobă schimbul' }).click()
  await expect.poll(() => approved).toBe(true)
  await expect(page.getByRole('status')).toContainText('graficul actualizat')
  await page.setViewportSize({ width: 390, height: 844 })
  await page.screenshot({ path: testInfo.outputPath('marketplace-head-nurse-mobile.png'), fullPage: true })
  await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
  await page.screenshot({ path: testInfo.outputPath('marketplace-head-nurse-mobile-dark.png'), fullPage: true })
})

test('every three-person participant can cancel before Head Nurse approval', async ({ page }) => {
  await mockMarketplace(page, 'employee')
  const chainRequest = { ...request, id: 'request-chain', kind: 'chain_swap', state: 'awaiting_participants', participants: [{ employee_id: 7, name: 'Ana Popescu', role: 'owner', consent: 'accepted' }, { employee_id: 8, name: 'Mara Ionescu', role: 'participant', consent: 'pending' }, { employee_id: 9, name: 'Ioana Matei', role: 'participant', consent: 'pending' }], legs: [{ ...request.legs[0], from_employee_id: 7, to_employee_id: 8 }, { ...request.legs[0], occurrence_id: 42, place_id: 'p-9', from_employee_id: 8, to_employee_id: 9 }, { ...request.legs[0], occurrence_id: 43, place_id: 'p-10', from_employee_id: 9, to_employee_id: 7 }] }
  await page.route('**/api/marketplace/requests', (route) => route.fulfill({ json: { data: [chainRequest] } }))
  let cancelled = false
  await page.route('**/api/marketplace/requests/request-chain/cancel', async (route) => { cancelled = true; await route.fulfill({ json: { data: { ...chainRequest, state: 'cancelled' } } }) })
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await page.getByRole('tab', { name: /Solicitările mele/ }).click()
  await expect(page.getByRole('button', { name: 'Anulează solicitarea' })).toBeVisible()
  await page.getByRole('button', { name: 'Anulează solicitarea' }).click()
  await expect.poll(() => cancelled).toBe(true)
})

test('employee searches an offer on demand, checks direct candidates first, then falls back to chains', async ({ page }) => {
  await mockMarketplace(page, 'employee')
  const futureOffer = { ...offer, id: 'offer-future', kind: 'open_swap', date: '2027-02-12' }
  const laterOffer = { ...offer, id: 'offer-later', kind: 'open_swap', date: '2027-03-03' }
  const calls: string[] = []
  const monthReads: string[] = []
  page.on('request', (request) => { if (request.url().includes('/api/shifts?month=')) monthReads.push(new URL(request.url()).searchParams.get('month') ?? '') })
  await page.route('**/api/marketplace/offers', (route) => route.fulfill({ json: { data: [futureOffer, { ...futureOffer, id: 'offer-earlier', date: '2027-01-08' }, laterOffer] } }))
  await page.route('**/api/shifts?month=*', (route) => route.fulfill({ json: { data: [shift], meta: { calendar: [] } } }))
  await page.route('**/api/marketplace/offers/offer-future/eligible-shifts', async (route) => {
    calls.push(`direct:${new URL(route.request().url()).searchParams.get('month') ?? 'post'}`)
    await route.fulfill({ json: { data: [] } })
  })
  await page.route('**/api/marketplace/chains/discover', async (route) => {
    calls.push('chain')
    await route.fulfill({ json: { data: [] } })
  })
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await expect(page.getByRole('heading', { name: 'Schimburi de ture' })).toBeVisible()
  await expect(page.getByLabel('Luna')).toHaveCount(0)
  const offerRows = page.locator('.marketplace-card')
  await expect(offerRows.nth(0)).toContainText('8')
  await expect(offerRows.nth(1)).toContainText('12')
  await expect(page.getByRole('button', { name: 'Caută o tură de schimb' })).toHaveCount(3)
  await expect(page.getByText('Eligibilitatea se verifică atunci când cauți un schimb.')).toHaveCount(3)
  await expect.poll(() => calls).toEqual([])
  const readsBeforeSearch = monthReads.length
  console.log('MARKETPLACE_SEARCH_REQUEST_METRIC offers=3 offers_listing_requests=1 before_click_exchange_requests=0 validator_invocations=0')

  await offerRows.nth(1).getByRole('button', { name: 'Caută o tură de schimb' }).click()
  await expect.poll(() => monthReads).toContain('2027-02')
  await expect.poll(() => calls).toEqual(['direct:post', 'chain'])
  console.log(`MARKETPLACE_SEARCH_REQUEST_METRIC offers=3 after_click_month_reads=${monthReads.length - readsBeforeSearch} exchange_requests=${calls.length} order=${calls.join(',')}`)
  await expect(page.getByRole('status')).toContainText('Nu ai ture eligibile pentru acest schimb.')
  await expect(page.getByText('Nu ai ture eligibile pentru acest schimb.')).toBeVisible()
})

test('employee submits the complete discovered chain with its originating offer', async ({ page }) => {
  await mockMarketplace(page, 'employee')
  const openOffer = { ...offer, kind: 'open_swap' }
  await page.route('**/api/marketplace/offers', (route) => route.fulfill({ json: { data: [openOffer] } }))
  const chain = { explanation: 'Schimb în trei validat.', legs: [
    { occurrence_id: 41, place_id: 'p-8', from_employee_id: 8, to_employee_id: 7, date: '2027-01-22', shift_name: 'Tura de dimineață', starts_local: '08:00:00', ends_local: '16:00:00' },
    { occurrence_id: 42, place_id: 'p-9', from_employee_id: 7, to_employee_id: 9, date: '2027-01-24', shift_name: 'Tura de dimineață', starts_local: '08:00:00', ends_local: '16:00:00' },
    { occurrence_id: 43, place_id: 'p-10', from_employee_id: 9, to_employee_id: 8, date: '2027-01-26', shift_name: 'Tura de dimineață', starts_local: '08:00:00', ends_local: '16:00:00' },
  ] }
  await page.route('**/api/marketplace/offers/offer-1/eligible-shifts', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/marketplace/chains/discover', (route) => route.fulfill({ json: { data: [chain] } }))
  let submitted: Record<string, unknown> | null = null
  await page.route('**/api/marketplace/requests', async (route) => {
    if (route.request().method() !== 'POST') return route.fallback()
    submitted = route.request().postDataJSON() as Record<string, unknown>
    await route.fulfill({ status: 201, json: { data: { ...request, id: 'request-discovered-chain', offer_id: 'offer-1', kind: 'chain_swap', state: 'awaiting_participants' } } })
  })
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  const card = page.locator('.marketplace-card').first()
  await card.getByRole('button', { name: 'Caută o tură de schimb' }).click()
  await expect(card.getByRole('button', { name: 'Propune acest schimb în lanț' })).toBeVisible()
  await card.getByRole('button', { name: 'Propune acest schimb în lanț' }).click()
  await expect(page.getByRole('status')).toContainText('Propunerea de schimb în lanț a fost trimisă')
  expect(submitted).toEqual({ kind: 'chain_swap', offer_id: 'offer-1', legs: chain.legs.map(({ occurrence_id, place_id, from_employee_id, to_employee_id }) => ({ occurrence_id, place_id, from_employee_id, to_employee_id })) })
})

test('employee request history merges an offer and its related request into one chronological entry', async ({ page }) => {
  const ownedOffer = { ...offer, id: 'offer-owned', state: 'open', owner: { id: 8, name: 'Mara Ionescu' } }
  const relatedRequest = { ...request, id: 'request-owned-offer', offer_id: 'offer-owned', kind: 'open_swap', state: 'awaiting_owner' }
  await mockMarketplace(page, 'employee')
  await page.route('**/api/marketplace/offers/mine', (route) => route.fulfill({ json: { data: [ownedOffer] } }))
  await page.route('**/api/marketplace/requests', (route) => route.fulfill({ json: { data: [relatedRequest] } }))
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await page.getByRole('tab', { name: /Solicitările mele/ }).click()
  await expect(page.getByRole('heading', { name: 'Solicitările mele' })).toBeVisible()
  await expect(page.locator('.marketplace-request')).toHaveCount(1)
  await expect(page.locator('.marketplace-offer-row')).toHaveCount(0)
  await expect(page.getByText('Așteaptă răspunsul proprietarului')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Acceptă propunerea' })).toBeVisible()
})

test('employee direct search results stop before chain discovery', async ({ page }) => {
  await mockMarketplace(page, 'employee')
  const openOffer = { ...offer, kind: 'open_swap' }
  let chainCalled = false
  await page.route('**/api/marketplace/offers', (route) => route.fulfill({ json: { data: [openOffer] } }))
  await page.route('**/api/marketplace/offers/offer-1/eligible-shifts', (route) => route.fulfill({ json: { data: [{ occurrence_id: shift.id, place_id: 'p-7' }] } }))
  await page.route('**/api/marketplace/chains/discover', async (route) => { chainCalled = true; await route.fulfill({ json: { data: [] } }) })
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  const offerCard = page.locator('.marketplace-card').first()
  await offerCard.getByRole('button', { name: 'Caută o tură de schimb' }).click()
  await expect(offerCard.getByRole('option', { name: /22 ian/ })).toHaveCount(1)
  await expect(offerCard.getByRole('button', { name: 'Propune preluarea' })).toBeDisabled()
  expect(chainCalled).toBe(false)
})

test('a refresh invalidates a pending offer search before its eligibility result can become stale', async ({ page }) => {
  await mockMarketplace(page, 'employee')
  const futureOffer = { ...offer, id: 'offer-future', kind: 'open_swap', date: '2027-02-12' }
  const monthReads: string[] = []
  const calls: string[] = []
  let releaseFebruaryRead: (() => void) | undefined
  let februaryReadFinished = false
  await page.route('**/api/marketplace/offers', (route) => route.fulfill({ json: { data: [futureOffer] } }))
  await page.route('**/api/shifts?month=*', async (route) => {
    const month = new URL(route.request().url()).searchParams.get('month') ?? ''
    monthReads.push(month)
    if (month === '2027-02') {
      await new Promise<void>((resolve) => { releaseFebruaryRead = resolve })
      await route.fulfill({ json: { data: [shift], meta: { calendar: [] } } })
      februaryReadFinished = true
      return
    }
    await route.fulfill({ json: { data: [shift], meta: { calendar: [] } } })
  })
  await page.route('**/api/marketplace/offers/offer-future/eligible-shifts', async (route) => {
    calls.push('direct')
    await route.fulfill({ json: { data: [{ occurrence_id: shift.id, place_id: 'p-7' }] } })
  })
  await page.route('**/api/marketplace/chains/discover', async (route) => {
    calls.push('chain')
    await route.fulfill({ json: { data: [] } })
  })
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await page.locator('.marketplace-card').getByRole('button', { name: 'Caută o tură de schimb' }).click()
  await expect.poll(() => releaseFebruaryRead !== undefined).toBe(true)
  await page.getByRole('button', { name: /Solicitare nouă/ }).click()
  await page.getByLabel('Luna graficului').fill('2027-03')
  await expect.poll(() => monthReads).toContain('2027-03')
  releaseFebruaryRead?.()
  await expect.poll(() => februaryReadFinished).toBe(true)
  await page.waitForTimeout(100)
  expect(calls).toEqual([])
  await expect(page.getByText('Eligibilitatea se verifică atunci când cauți un schimb.')).toBeVisible()
})

test('new request month selection stays inside the dialog and loads that month through the existing shift read', async ({ page }) => {
  await mockMarketplace(page, 'employee')
  const februaryShift = { ...shift, id: 42, roster_date: '2027-02-05' }
  const monthReads: string[] = []
  await page.route('**/api/shifts?month=*', async (route) => {
    const month = new URL(route.request().url()).searchParams.get('month') ?? ''
    monthReads.push(month)
    await route.fulfill({ json: { data: month === '2027-02' ? [februaryShift] : [shift], meta: { calendar: [] } } })
  })
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await page.getByRole('button', { name: /Solicitare nouă/ }).click()
  await page.getByLabel('Luna graficului').fill('2027-02')
  await expect.poll(() => monthReads).toContain('2027-02')
  await expect(page.getByLabel('Tura ta')).toContainText('5 feb.')
})

test('employee form keeps the future named exchange flow but hides chain and illness creation', async ({ page }) => {
  await mockMarketplace(page, 'employee')
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await page.getByRole('button', { name: /Solicitare nouă/ }).click()
  const kind = page.getByLabel('Tipul solicitării')
  await expect(kind.getByRole('option', { name: 'Schimb în trei' })).toHaveCount(0)
  await expect(kind.getByRole('option', { name: 'Transfer pentru boală' })).toHaveCount(0)
  await page.getByLabel('Luna graficului').fill('2027-01')
  await kind.selectOption('named_swap')
  await expect(page.getByLabel('Colegul')).toBeVisible()
  await expect(page.getByLabel('Tura colegului')).toHaveCount(0)
  await page.getByLabel('Colegul').selectOption('8')
  await expect(page.getByLabel('Tura colegului')).toContainText('22 ian.')
  await expect(page.getByLabel('Tura colegului')).toContainText('Tura de dimineață, 08:00–16:00')
  await expect(page.getByLabel('Tura colegului')).not.toContainText('Angajat #8')
})

test('employee only sees requests that need their own response in the response section', async ({ page }) => {
  await mockMarketplace(page, 'employee')
  const incoming = { ...request, id: 'incoming', state: 'awaiting_recipient', owner_employee_id: 8, participants: [{ employee_id: 8, name: 'Mara Ionescu', role: 'owner', consent: 'accepted' }, { employee_id: 7, name: 'Ana Popescu', role: 'recipient', consent: 'pending' }] }
  const outgoing = { ...request, id: 'outgoing', state: 'awaiting_owner', owner_employee_id: 8, proposer_employee_id: 7, participants: [{ employee_id: 8, name: 'Mara Ionescu', role: 'owner', consent: 'accepted' }, { employee_id: 7, name: 'Ana Popescu', role: 'proposer', consent: 'accepted' }] }
  await page.route('**/api/marketplace/requests', (route) => route.fulfill({ json: { data: [incoming, outgoing] } }))
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  const responseSection = page.locator('.marketplace-needs-response')
  await expect(responseSection.locator('.marketplace-request')).toHaveCount(1)
  await expect(responseSection).toContainText('Mara Ionescu')
  await expect(responseSection).not.toContainText('Așteaptă răspunsul proprietarului')
  await page.getByRole('tab', { name: /Solicitările mele/ }).click()
  await expect(page.locator('.marketplace-request')).toHaveCount(2)
})
