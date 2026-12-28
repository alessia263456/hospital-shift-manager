import { expect, test, type Page } from '@playwright/test'
import { mkdirSync } from 'node:fs'
import { resolve } from 'node:path'

const designScreenshots = resolve(process.cwd(), '../docs/design/screens/implementation')

const shift = { id: 41, roster_date: '2027-01-22', shift_code: 'weekday_morning', shift_name: 'Tura de dimineață', starts_local: '08:00:00', ends_local: '16:00:00', colleagues: [{ employee_id: 7, place_id: 'p-7', name: 'Ana Popescu' }, { employee_id: 8, place_id: 'p-8', name: 'Mara Ionescu' }] }
const offer = { id: 'offer-1', kind: 'illness_transfer', state: 'open', owner: { id: 8, name: 'Mara Ionescu' }, occurrence_id: 41, place_id: 'p-8', date: '2027-01-22', shift_code: 'weekday_morning', shift_name: 'Tura de dimineață', starts_local: '08:00:00', ends_local: '16:00:00', deadline_at: '2027-01-22T08:00:00+02:00', eligible_for_offered_place: null }
const request = { id: 'request-1', offer_id: null, kind: 'named_swap', state: 'pending_approval', owner_employee_id: 7, proposer_employee_id: null, participants: [{ employee_id: 7, role: 'owner', consent: 'accepted' }, { employee_id: 8, role: 'recipient', consent: 'accepted' }], legs: [{ occurrence_id: 41, place_id: 'p-7', from_employee_id: 7, to_employee_id: 8, date: '2027-01-22', shift_name: 'Tura de dimineață', starts_local: '08:00:00', ends_local: '16:00:00' }], deadline_at: '2027-01-22T08:00:00+02:00', manual_review_required: false }

async function mockMarketplace(page: Page, role: 'employee' | 'head_nurse') {
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204, headers: { 'set-cookie': 'XSRF-TOKEN=market-token; Path=/' } }))
  await page.route('**/api/user', (route) => route.fulfill({ json: { data: { id: role === 'employee' ? 70 : 71, employee_id: role === 'employee' ? 7 : null, name: role === 'employee' ? 'Ana Popescu' : 'Asistenta șefă', email: 'test@example.test', application_role: role } } }))
  await page.route('**/api/shifts?month=*', (route) => route.fulfill({ json: { data: [shift], meta: { calendar: [] } } }))
  await page.route('**/api/employees', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/absences**', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/rosters?month=*', (route) => route.fulfill({ json: { data: { assignments: [], vacancies: [] } } }))
  await page.route('**/api/replacement-searches?absence_id=*', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/replacement-offers/mine', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/replacement-searches/overview', (route) => route.fulfill({ json: { data: [] } }))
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
  for (const width of [320, 390, 430, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: width < 500 ? 844 : 1000 })
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
      if (width === 320 || width === 430) {
        const capturePath = resolve('/tmp/p47-responsive-captures', `DS-010.replacement.employee.${width}.${theme}.png`)
        mkdirSync('/tmp/p47-responsive-captures', { recursive: true })
        await page.screenshot({ path: capturePath, fullPage: true })
      }
    }
    if (width === 320) {
      await expect(page.getByRole('heading', { name: 'Schimburi de ture' })).toHaveCSS('white-space', 'nowrap')
      await expect(page.getByRole('tab', { name: /Schimburile mele/ })).toHaveCSS('white-space', 'nowrap')
    }
    if (width === 390) await expect(page.locator('.marketplace-date-tile').first()).toHaveCSS('width', '52px')
  }
  await page.evaluate(() => { localStorage.setItem('theme', 'light'); document.documentElement.dataset.theme = 'light' })
  await page.getByRole('tab', { name: /Schimburile mele/ }).click()
  await expect(page.getByText('În așteptarea aprobării')).toBeVisible()
  await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
  await page.screenshot({ path: testInfo.outputPath('marketplace-employee-mobile-dark.png'), fullPage: true })
})

test('employee replacement offer shows its shift and moves to own requests after accepting', async ({ page }) => {
  await mockMarketplace(page, 'employee')
  let state = 'offered'
  const replacement = { id: 501, chain_id: 44, candidate_employee_id: 7, candidate_name: 'Ana Popescu', position: 1, state, offered_at: '2027-01-03T09:00:00+02:00', deadline_at: '2027-01-03T09:10:00+02:00', version: 2, roster_date: '2027-01-04', absent_employee_name: 'Mara Ionescu', shift_name: 'Tură de dimineață', starts_local: '08:00:00', ends_local: '16:00:00' }
  await page.route('**/api/replacement-offers/mine', (route) => route.fulfill({ json: { data: [{ ...replacement, state }] } }))
  await page.route('**/api/replacement-offers/501/respond', async (route) => { state = 'accepted'; await route.fulfill({ json: { data: { chain: { status: 'awaiting_head_nurse' } } } }) })
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  const responseSection = page.locator('.marketplace-needs-response')
  await expect(responseSection).toContainText('Tură de dimineață')
  await expect(responseSection).toContainText('4IAN')
  await expect(responseSection).toContainText('08:00–16:00')
  await expect(responseSection).toContainText('Răspunde până la 09:10')
  await expect(responseSection).not.toContainText('poziția 1')
  for (const width of [390, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: width < 500 ? 844 : 1000 })
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { localStorage.setItem('theme', value); document.documentElement.dataset.theme = value }, theme)
      await page.screenshot({ path: resolve(designScreenshots, `DS-010.replacement.employee.${width}.${theme}.png`), fullPage: true })
    }
  }
  await page.setViewportSize({ width: 390, height: 844 })
  await page.evaluate(() => { localStorage.setItem('theme', 'light'); document.documentElement.dataset.theme = 'light' })
  await responseSection.getByRole('button', { name: 'Acceptă' }).click()
  await page.getByRole('tab', { name: /Schimburile mele/ }).click()
  await expect(page.getByText('Nu ai solicitări')).toHaveCount(0)
  const history = page.locator('.marketplace-list')
  await expect(history).toContainText('Așteaptă decizia asistentei șefe')
  await expect(history).toContainText('Tură de dimineață')
  await expect(history).not.toContainText('Răspunde până la')
})


test('Head Nurse replacement decision persists across refresh and can be reversed', async ({ page }) => {
  await mockMarketplace(page, 'head_nurse')
  let replacementNotNeeded = false
  let absenceVersion = 1
  const group = () => ({ id: 21, version: absenceVersion, employee_id: 7, classification: 'Ab.', start_date: '2027-01-04', end_date: '2027-01-04', status: 'active', days: [{ id: 22, date: '2027-01-04', classification: 'Ab.', version: 1, status: 'active' }], assignments: [{ absence_assignment_id: 31, assignment_id: 41, monthly_roster_id: 1, roster_version: 3, occurrence_id: 41, place_id: 'p-7', roster_date: '2027-01-04', original_employee_id: 7, effective_employee_id: null, assignment_history_id: null, replacement_not_needed: replacementNotNeeded, replacement_decided_by_user_id: replacementNotNeeded ? 71 : null, replacement_decided_at: replacementNotNeeded ? '2027-01-03T10:00:00+02:00' : null, version: absenceVersion }] })
  await page.route('**/api/absences', (route) => route.fulfill({ json: { data: [group()] } }))
  await page.route('**/api/shifts?month=*', (route) => route.fulfill({ json: { data: [{ ...shift, staffing_requirements: [{ required_count: 0, role_name: 'Asistent medical', places: [{ id: 'p-7' }] }] }], meta: { calendar: [] } } }))
  await page.route('**/api/rosters?month=*', (route) => route.fulfill({ json: { data: { assignments: [] } } }))
  await page.route('**/api/absences/21/assignments/31/replacement-decision', async (route) => {
    const requestBody = route.request().postDataJSON() as { decision: 'not_needed' | 'search'; expected_version: number }
    expect(requestBody.expected_version).toBe(absenceVersion)
    replacementNotNeeded = requestBody.decision === 'not_needed'
    absenceVersion += 1
    await route.fulfill({ json: { data: group() } })
  })
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await expect(page.getByRole('combobox', { name: 'Filtru de afișare' })).toHaveValue('')
  const card = page.locator('[data-absence-id="21"]')
  await expect(card).toBeVisible()
  await card.getByRole('button', { name: /Extinde absența/ }).click()
  await card.getByRole('button', { name: 'Nu necesită înlocuire' }).click()
  await expect(card).toContainText('Nu necesită înlocuire')
  await expect(card.getByRole('checkbox', { name: /Căutare multiplă/ })).toBeDisabled()
  await page.reload()
  await page.getByRole('link', { name: 'Schimburi' }).click()
  const refreshedCard = page.locator('[data-absence-id="21"]')
  await refreshedCard.getByRole('button', { name: /Extinde absența/ }).click()
  await expect(refreshedCard).toContainText('Nu necesită înlocuire')
  for (const width of [320, 390, 430, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: width < 500 ? 844 : 1000 })
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { localStorage.setItem('theme', value); document.documentElement.dataset.theme = value }, theme)
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
      const capturePath = width === 320 || width === 430
        ? resolve('/tmp/p47-responsive-captures', `DS-010.absence.decision.${width}.${theme}.png`)
        : resolve(designScreenshots, `DS-010.absence.decision.${width}.${theme}.png`)
      if (width === 320 || width === 430) mkdirSync('/tmp/p47-responsive-captures', { recursive: true })
      await page.screenshot({ path: capturePath, fullPage: true })
    }
  }
  await refreshedCard.getByRole('button', { name: 'Caută înlocuitor' }).click()
  await expect(refreshedCard.getByRole('button', { name: 'Nu necesită înlocuire' })).toBeVisible()
  await expect(refreshedCard.getByRole('checkbox', { name: /Căutare multiplă/ })).toBeEnabled()
})

test('Head Nurse can open a cross-month replacement approval directly from Aprobări', async ({ page }) => {
  await mockMarketplace(page, 'head_nurse')
  let pending = true
  const replacement = { id: 44, absence_id: 21, absence_assignment_id: 31, assignment_id: 41, roster_date: '2027-02-04', shift_starts_at: '2027-02-04T08:00:00+02:00', status: 'awaiting_head_nurse', version: 3, current_position: 1, absent_employee_name: 'Mara Ionescu', shift_name: 'Tură de dimineață', starts_local: '08:00:00', ends_local: '16:00:00', current_offer: { id: 501, chain_id: 44, candidate_employee_id: 9, candidate_name: 'Ioana Matei', position: 1, state: 'accepted', offered_at: null, deadline_at: null, version: 3 }, offers: [] }
  await page.route('**/api/replacement-searches/overview', (route) => route.fulfill({ json: { data: pending ? [replacement] : [] } }))
  await page.route('**/api/absences**', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/replacement-offers/501/decision', async (route) => { pending = false; await route.fulfill({ json: { data: { chain: { status: 'filled' } } } }) })
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await page.getByRole('tab', { name: /Aprobări/ }).click()
  await page.getByRole('button', { name: /Mara Ionescu · Tură de dimineață/ }).getByText('Revizuiește aprobarea').click()
  const dialog = page.getByRole('dialog', { name: 'Revizuiește aprobarea' })
  await expect(dialog).toContainText('4 februarie')
  await expect(dialog).toContainText('Ioana Matei')
  for (const width of [320, 390, 430, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: width === 390 ? 844 : 1000 })
    const dialogBounds = await dialog.boundingBox()
    expect(dialogBounds).not.toBeNull()
    expect(dialogBounds!.x).toBeGreaterThanOrEqual(0)
    expect(dialogBounds!.x + dialogBounds!.width).toBeLessThanOrEqual(width)
    for (const theme of ['light', 'dark'] as const) {
      await page.evaluate((value) => { localStorage.setItem('theme', value); document.documentElement.dataset.theme = value }, theme)
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
      const capturePath = width === 320 || width === 430
        ? resolve('/tmp/p47-responsive-captures', `DS-010.replacement.approval.${width}.${theme}.png`)
        : resolve(designScreenshots, `DS-010.replacement.approval.${width}.${theme}.png`)
      if (width === 320 || width === 430) mkdirSync('/tmp/p47-responsive-captures', { recursive: true })
      await page.screenshot({ path: capturePath, fullPage: true })
    }
  }
  await page.setViewportSize({ width: 390, height: 844 })
  await page.evaluate(() => { localStorage.setItem('theme', 'light'); document.documentElement.dataset.theme = 'light' })
  await dialog.getByRole('button', { name: 'Aprobă înlocuitorul' }).click()
  await expect(dialog).toContainText('Rezolvată')
  await expect(dialog).toContainText('Ioana Matei')
})

test('Head Nurse can review and approve a pending exchange', async ({ page }, testInfo) => {
  await mockMarketplace(page, 'head_nurse')
  let approved = false
  const pendingChain = {
    ...request,
    kind: 'chain_swap',
    state: 'pending_approval',
    participants: [
      { employee_id: 7, name: 'Ana Popescu', role: 'owner', consent: 'accepted' },
      { employee_id: 8, name: 'Mara Ionescu', role: 'participant', consent: 'accepted' },
      { employee_id: 9, name: 'Ioana Matei', role: 'participant', consent: 'accepted' },
    ],
    legs: [
      { ...request.legs[0], from_employee_id: 7, to_employee_id: 8 },
      { ...request.legs[0], occurrence_id: 42, place_id: 'p-9', from_employee_id: 8, to_employee_id: 9, date: '2027-01-24' },
      { ...request.legs[0], occurrence_id: 43, place_id: 'p-10', from_employee_id: 9, to_employee_id: 7, date: '2027-01-26' },
    ],
    validation: { status: 'passed_at_submission', checked_at: '2027-01-21T08:00:00+02:00', checks: ['Repausul și limitele de programare'] },
  }
  const shiftReads: string[] = []
  page.on('request', (request) => { if (request.url().includes('/api/shifts?month=')) shiftReads.push(request.url()) })
  await page.route('**/api/rosters?month=*', (route) => route.fulfill({ json: { data: { status: 'published' } } }))
  await page.route('**/api/attendance?month=*', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/marketplace/requests?view=review', (route) => route.fulfill({ json: { data: [approved ? { ...pendingChain, state: 'approved' } : pendingChain] } }))
  await page.route('**/api/marketplace/requests/request-1/approve', async (route) => {
    approved = true
    await route.fulfill({ json: { data: { ...request, state: 'approved' } } })
  })
  await page.goto('/')
  await expect(page.getByRole('heading', { name: 'Grafic publicat' })).toBeVisible()
  const dashboardShiftReadCount = shiftReads.length
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await expect(page.getByRole('heading', { name: 'Schimburi de ture' })).toBeVisible()
  await page.getByRole('tab', { name: /Aprobări/ }).click()
  await expect(page.getByRole('heading', { name: 'Schimb în lanț · 3 participanți' })).toBeVisible()
  expect(shiftReads).toHaveLength(dashboardShiftReadCount)
  await expect(page.locator('.marketplace-comparison-row')).toHaveCount(3)
  await expect(page.locator('.marketplace-validation')).toContainText('Validare la trimitere: reușită')
  await page.screenshot({ path: testInfo.outputPath('marketplace-head-nurse-desktop.png'), fullPage: true })
  await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
  await page.screenshot({ path: testInfo.outputPath('marketplace-head-nurse-desktop-dark.png'), fullPage: true })
  await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
  await page.getByRole('button', { name: 'Aprobă schimbul' }).click()
  await expect.poll(() => approved).toBe(true)
  await expect(page.getByRole('status')).toContainText('graficul actualizat')
  expect(shiftReads).toHaveLength(dashboardShiftReadCount)
  await page.getByRole('tab', { name: 'Istoric' }).click()
  await page.getByRole('button', { name: /Schimb în lanț · 3 participanți/ }).click()
  await expect(page.locator('.marketplace-validation')).toHaveCount(0)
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
  await page.getByRole('tab', { name: /Schimburile mele/ }).click()
  await expect(page.locator('.marketplace-request-summary-header')).toContainText('Așteaptă răspuns de la: Mara Ionescu și Ioana Matei')
  await page.locator('.marketplace-request-summary').click()
  await expect(page.locator('.marketplace-comparison-row')).toHaveCount(3)
  await expect(page.locator('.marketplace-request')).not.toContainText('Alternativa validă')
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
  await expect(page.getByText('Eligibilitatea se verifică atunci când cauți un schimb.')).toHaveCount(0)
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
  await page.getByRole('tab', { name: /Schimburile mele/ }).click()
  await expect(page.getByRole('tab', { name: /Schimburile mele/ })).toHaveAttribute('aria-selected', 'true')
  await expect(page.locator('.marketplace-request-summary')).toHaveCount(1)
  await expect(page.locator('.marketplace-offer-row')).toHaveCount(0)
  await expect(page.getByText('Așteaptă răspunsul tău')).toBeVisible()
  await page.locator('.marketplace-request-summary').click()
  await expect(page.getByRole('dialog')).toBeVisible()
  await expect(page.getByRole('dialog').getByRole('button', { name: 'Acceptă propunerea' })).toBeVisible()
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
  await expect(page.getByText('Eligibilitatea se verifică atunci când cauți un schimb.')).toHaveCount(0)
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
  let acceptedInline = false
  await page.route('**/api/marketplace/requests/incoming/consent', async (route) => { acceptedInline = true; await route.fulfill({ json: { data: incoming } }) })
  await page.route('**/api/marketplace/requests', (route) => route.fulfill({ json: { data: [incoming, outgoing] } }))
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  const responseSection = page.locator('.marketplace-needs-response')
  await expect(responseSection.locator('.marketplace-request-summary')).toHaveCount(1)
  await expect(responseSection.locator('.marketplace-request-card.needs-response')).toHaveCount(1)
  await expect(responseSection).toContainText('Mara Ionescu')
  await expect(responseSection).toContainText('Așteaptă răspunsul tău')
  await expect(responseSection.getByRole('button', { name: 'Acceptă' })).toBeVisible()
  await expect(responseSection.getByRole('button', { name: 'Respinge' })).toBeVisible()
  await responseSection.getByRole('button', { name: 'Acceptă' }).click()
  await expect.poll(() => acceptedInline).toBe(true)
  await page.getByRole('tab', { name: /Schimburile mele/ }).click()
  await expect(page.locator('.marketplace-request-summary')).toHaveCount(2)
  await expect(page.locator('.marketplace-request-card.needs-response').first()).toBeVisible()
  const responseCard = page.locator('.marketplace-request-card.needs-response').first()
  await expect(responseCard).toHaveCSS('border-top-color', 'rgb(183, 121, 31)')
  await expect(responseCard).toHaveCSS('background-color', 'rgb(255, 255, 255)')
  await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
  await expect(responseCard).toHaveCSS('border-top-color', 'rgb(229, 180, 84)')
  const darkSurface = await page.locator('html').evaluate((element) => { const probe = document.createElement('span'); probe.style.backgroundColor = 'var(--color-surface)'; element.append(probe); const color = getComputedStyle(probe).backgroundColor; probe.remove(); return color })
  await expect(responseCard).toHaveCSS('background-color', darkSurface)
  await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'light')
  const details = page.locator('.marketplace-summary-detail').first()
  await expect(details).toBeVisible()
  const cardBox = await page.locator('.marketplace-request-card').first().boundingBox()
  const detailsBox = await details.boundingBox()
  expect(cardBox).not.toBeNull()
  expect(detailsBox).not.toBeNull()
  expect(Math.abs(cardBox!.x + cardBox!.width - detailsBox!.x - detailsBox!.width - 12)).toBeLessThan(3)
  expect(Math.abs(cardBox!.y + cardBox!.height - detailsBox!.y - detailsBox!.height - 12)).toBeLessThan(3)
  await expect(page.locator('.marketplace-request-card').first()).toContainText('Schimb cu Mara Ionescu')
  await expect(page.locator('.marketplace-request-summary').first()).toHaveCSS('cursor', 'pointer')
  const statusRight = await page.locator('.marketplace-request-summary-header .marketplace-status').evaluateAll((statuses) => statuses.map((status) => status.getBoundingClientRect().right))
  expect(Math.abs(statusRight[0] - statusRight[1])).toBeLessThan(2)
  await page.locator('.marketplace-request-summary').first().click()
  await expect(page.getByRole('dialog')).toBeVisible()
  await expect(page.locator('.marketplace-comparison-row')).toHaveCount(2)
  await expect(page.getByRole('dialog').getByRole('button', { name: 'Acceptă' })).toBeVisible()
})

test('Head Nurse history filters by shift date and shows participant exchange details', async ({ page }) => {
  await mockMarketplace(page, 'head_nurse')
  const chainRequest = {
    ...request,
    id: 'history-chain',
    kind: 'chain_swap',
    state: 'approved',
    validation: { status: 'passed_at_submission', checked_at: '2027-01-21T08:00:00+02:00', checks: ['Repausul și limitele de programare'] },
    participants: [
      { employee_id: 7, name: 'Ana Popescu', role: 'owner', consent: 'accepted' },
      { employee_id: 8, name: 'Mara Ionescu', role: 'participant', consent: 'accepted' },
      { employee_id: 9, name: 'Ioana Matei', role: 'participant', consent: 'accepted' },
    ],
    legs: [
      { ...request.legs[0], from_employee_id: 7, to_employee_id: 8 },
      { ...request.legs[0], occurrence_id: 42, place_id: 'p-9', from_employee_id: 8, to_employee_id: 9, date: '2027-01-24', shift_name: 'Tura de seară', starts_local: '15:00:00', ends_local: '23:00:00' },
      { ...request.legs[0], occurrence_id: 43, place_id: 'p-10', from_employee_id: 9, to_employee_id: 7, date: '2027-01-26', shift_name: 'Tura de noapte', starts_local: '23:00:00', ends_local: '07:00:00' },
    ],
  }
  const laterRequest = { ...request, id: 'history-later', state: 'rejected', legs: [{ ...request.legs[0], date: '2027-02-02' }] }
  await page.route('**/api/marketplace/requests*', (route) => route.fulfill({ json: { data: [chainRequest, laterRequest] } }))
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await page.getByRole('tab', { name: 'Istoric' }).click()
  await expect(page.locator('.marketplace-review-item')).toHaveCount(2)
  await expect(page.locator('.marketplace-native-date-picker')).toHaveCount(2)
  await page.getByRole('button', { name: 'Alege data: De la' }).click()
  await page.keyboard.press('Escape')
  await page.getByLabel('De la', { exact: true }).fill('20.01.2027')
  await expect(page.getByLabel('De la', { exact: true })).toHaveAttribute('placeholder', 'zz.ll.aaaa')
  await expect(page.getByLabel('De la', { exact: true })).toHaveCSS('min-height', '44px')
  await page.getByLabel('Până la', { exact: true }).fill('31.01.2027')
  await expect(page.locator('.marketplace-review-item')).toHaveCount(1)
  await page.locator('.marketplace-review-item').click()
  await expect(page.locator('.marketplace-request')).toContainText('Mara Ionescu')
  await expect(page.locator('.marketplace-request')).toContainText('Tura de noapte')
  await expect(page.locator('.marketplace-request')).toContainText('Aprobată')
  await expect(page.locator('.marketplace-validation')).toHaveCount(0)
  await expect(page.locator('.marketplace-request')).not.toContainText('Angajat #')
  await expect(page.locator('.marketplace-shift-tile.shift-morning')).toHaveCount(2)
  await expect(page.locator('.marketplace-shift-tile.shift-afternoon')).toHaveCount(2)
  await expect(page.locator('.marketplace-shift-tile.shift-night')).toHaveCount(2)
})

test('exchange search errors stay inside the offer that failed', async ({ page }) => {
  await mockMarketplace(page, 'employee')
  const first = { ...offer, id: 'offer-first', kind: 'open_swap' }
  const second = { ...offer, id: 'offer-second', kind: 'open_swap', date: '2027-01-24' }
  const alternateShift = { ...shift, id: 42, roster_date: '2027-01-24' }
  await page.route('**/api/marketplace/offers', (route) => route.fulfill({ json: { data: [first, second] } }))
  await page.route('**/api/shifts?month=*', (route) => route.fulfill({ json: { data: [shift, alternateShift], meta: { calendar: [] } } }))
  await page.route('**/api/marketplace/offers/offer-first/eligible-shifts', (route) => route.fulfill({ json: { data: [{ occurrence_id: shift.id, place_id: 'p-7' }, { occurrence_id: alternateShift.id, place_id: 'p-7' }] } }))
  await page.route('**/api/marketplace/offers/offer-first/proposals', (route) => route.fulfill({ status: 422, json: { message: 'Graficul s-a modificat. Reîncarcă pagina.' } }))
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  const cards = page.locator('.marketplace-card')
  await cards.nth(0).getByRole('button', { name: 'Caută o tură de schimb' }).click()
  await cards.nth(0).getByLabel('Tura oferită în schimb').selectOption('41|p-7')
  await cards.nth(0).getByRole('button', { name: 'Propune preluarea' }).click()
  await expect(cards.nth(0).getByRole('alert')).toContainText('Graficul s-a modificat. Reîncarcă pagina.')
  await expect(cards.nth(1).getByRole('alert')).toHaveCount(0)
  await cards.nth(0).getByLabel('Tura oferită în schimb').selectOption('42|p-7')
  await expect(cards.nth(0).getByRole('alert')).toHaveCount(0)
})


test('named exchange submission errors stay inside the request form', async ({ page }) => {
  await mockMarketplace(page, 'employee')
  await page.route('**/api/marketplace/requests', (route) => route.request().method() === 'POST' ? route.fulfill({ status: 422, json: { message: 'Schimbul propus nu respectă regulile actuale ale graficului. Reîncarcă' } }) : route.fulfill({ json: { data: [] } }))
  await page.goto('/')
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await page.getByRole('button', { name: /Solicitare nouă/ }).click()
  await expect(page.getByRole('dialog')).not.toContainText('PIAȚA SCHIMBURILOR')
  await page.getByLabel('Luna graficului').fill('2027-01')
  await page.getByLabel('Tipul solicitării').selectOption('named_swap')
  await page.getByLabel('Tura ta').selectOption('41|p-7')
  await page.getByLabel('Colegul').selectOption('8')
  await page.getByLabel('Tura colegului').selectOption('41|p-8')
  await page.getByRole('button', { name: 'Trimite solicitarea' }).click()
  const dialog = page.getByRole('dialog')
  await expect(dialog.getByRole('alert')).toContainText('Nu s-a putut finaliza.')
  await expect(dialog.getByRole('alert')).toContainText('Reîncarcă')
  await expect(page.locator('.marketplace-page > .marketplace-alert')).toHaveCount(0)
  await page.getByLabel('Luna graficului').fill('2027-02')
  await expect(dialog.getByRole('alert')).toHaveCount(0)
})
