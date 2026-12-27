import { expect, test } from '@playwright/test'
import { resolve } from 'node:path'

const e2ePassword = process.env.E2E_HEAD_NURSE_PASSWORD ?? ''
const screenshots = resolve(process.cwd(), '../docs/design/screens/implementation')

async function signIn(page: import('@playwright/test').Page, email: string) {
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill(email)
  await page.getByLabel('Parolă').fill(e2ePassword)
  await page.getByRole('button', { name: 'Autentificare' }).click()
  const marketplaceData = page.waitForResponse((response) => {
    const path = new URL(response.url()).pathname
    return (path === '/api/marketplace/offers' || path === '/api/marketplace/requests') && response.status() === 200
  })
  await page.getByRole('link', { name: 'Schimburi' }).click()
  await marketplaceData
  await expect(page.getByRole('heading', { name: 'Schimburi de ture' })).toBeVisible()
  await expect(page.getByText('Se încarcă schimburile…')).toHaveCount(0, { timeout: 30_000 })
}

async function captureTheme(page: import('@playwright/test').Page, theme: 'light' | 'dark', filename: string) {
  await page.evaluate((nextTheme) => {
    document.documentElement.dataset.theme = nextTheme
    localStorage.setItem('theme', nextTheme)
  }, theme)
  await expect(page.locator('html')).toHaveAttribute('data-theme', theme)
  await page.screenshot({ path: resolve(screenshots, filename), fullPage: true })
}

test('Employee marketplace reads the published calendar and marketplace from the isolated API @marketplace-real', async ({ page }) => {
  expect(e2ePassword).not.toBe('')
  const startedAt = Date.now()
  const apiTimings: { path: string; durationMs: number }[] = []
  page.on('requestfinished', (request) => {
    const url = new URL(request.url())
    if (!url.pathname.startsWith('/api/')) return
    const timing = request.timing()
    apiTimings.push({ path: `${url.pathname}${url.search}`, durationMs: Math.max(0, Math.round(timing.responseEnd - timing.responseStart)) })
  })
  await signIn(page, 'roster-source-asistent-2@example.test')
  await expect(page.getByRole('heading', { name: 'Schimburi de ture' })).toBeVisible()
  await expect(page.getByText('Nu sunt oferte disponibile').first()).toBeVisible()
  await expect(page.getByRole('tab', { name: /Oferte/ })).toBeVisible()
  await expect(page.getByText('Nu sunt oferte disponibile').first()).toBeVisible()
  await expect(page.getByText('Solicitare nouă')).toBeVisible()
  console.log(`MARKETPLACE_REAL_PAGELOAD ${JSON.stringify({ role: 'employee', wallMs: Date.now() - startedAt, requestCount: apiTimings.length, endpointTimings: apiTimings })}`)
})

test('Head Nurse marketplace reads approval history from the isolated API without requesting the employee calendar @marketplace-real', async ({ page }) => {
  expect(e2ePassword).not.toBe('')
  const employeeCalendarRequests: string[] = []
  const startedAt = Date.now()
  const apiTimings: { path: string; durationMs: number }[] = []
  page.on('requestfinished', (request) => {
    const url = new URL(request.url())
    if (!url.pathname.startsWith('/api/')) return
    const timing = request.timing()
    apiTimings.push({ path: `${url.pathname}${url.search}`, durationMs: Math.max(0, Math.round(timing.responseEnd - timing.responseStart)) })
  })
  page.on('request', (request) => { if (request.url().includes('/api/shifts?month=')) employeeCalendarRequests.push(request.url()) })
  await signIn(page, 'head-nurse-e2e@example.test')
  await expect(page.getByRole('heading', { name: 'Schimburi de ture' })).toBeVisible()
  employeeCalendarRequests.length = 0
  await page.getByRole('tab', { name: /Aprobări/ }).click()
  await expect(page.getByRole('tab', { name: /Aprobări/ })).toBeVisible()
  await expect(page.getByRole('tab', { name: /Aprobări/ })).toHaveAttribute('aria-selected', 'true')
  await expect.poll(() => employeeCalendarRequests).toHaveLength(0)
  console.log(`MARKETPLACE_REAL_PAGELOAD ${JSON.stringify({ role: 'head_nurse', wallMs: Date.now() - startedAt, requestCount: apiTimings.length, endpointTimings: apiTimings })}`)
})

test('Employee marketplace captures responsive light and dark real-API states @marketplace-real', async ({ page, browser }) => {
  test.setTimeout(60_000)
  expect(e2ePassword).not.toBe('')
  await signIn(page, 'roster-source-asistent-3@example.test')
  await expect(page.getByRole('heading', { name: 'Schimburi de ture' })).toBeVisible()
  const transferResult = await page.evaluate(async () => {
    const contextResponse = await fetch('/api/marketplace/context', { credentials: 'same-origin' }).then((response) => response.json())
    const shiftsResponse = await fetch('/api/shifts?month=2027-04', { credentials: 'same-origin' }).then((response) => response.json())
    const employeeId = contextResponse.data.employee_id as number
    const recipientId = employeeId + 1
    const submissionCutoff = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Bucharest', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(Date.now() + 24 * 60 * 60 * 1000))
    const shift = shiftsResponse.data.find((item: { roster_date: string; colleagues: { employee_id: number; place_id: string }[] }) => item.roster_date > submissionCutoff && item.colleagues.some((person) => person.employee_id === employeeId) && !item.colleagues.some((person) => person.employee_id === recipientId))
    if (!shift) throw new Error('No future published assignment in E2E fixture')
    const place = shift.colleagues.find((person: { employee_id: number }) => person.employee_id === employeeId)
    const token = decodeURIComponent(document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.slice('XSRF-TOKEN='.length) ?? '')
    const response = await fetch('/api/marketplace/offers', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify({ kind: 'illness_transfer', occurrence_id: shift.id, place_id: place.place_id }) })
    return { status: response.status, data: await response.json(), shiftDate: shift.roster_date as string }
  })
  expect(transferResult.status, JSON.stringify(transferResult.data)).toBe(201)
  const transferOfferId = transferResult.data.data.id as string
  const transferShiftDay = new Date(`${transferResult.shiftDate}T12:00:00Z`).getUTCDay()
  const expectedShiftDayLabel = transferShiftDay === 0 || transferShiftDay === 6 ? 'Zi de weekend / sărbătoare' : 'Zi lucrătoare'

  const recipientContext = await browser.newContext()
  const nurseContext = await browser.newContext()
  const recipientPage = await recipientContext.newPage()
  const nursePage = await nurseContext.newPage()
  try {
    await signIn(recipientPage, 'roster-source-asistent-4@example.test')
    const transferCard = recipientPage.locator('.marketplace-card').filter({ hasText: 'Transfer pentru boală' }).first()
    await expect(transferCard).toContainText('Asistent 3')
    await transferCard.getByRole('button', { name: 'Propune preluarea' }).click()
    await expect(recipientPage.getByRole('status')).toContainText('Propunerea a fost trimisă proprietarului.')

    const responseEntry = page.locator('.marketplace-needs-response')
    await expect(responseEntry).toContainText('Așteaptă răspunsul tău')
    await expect(responseEntry.getByRole('button', { name: 'Respinge' })).toBeVisible()
    await responseEntry.getByRole('button', { name: 'Acceptă propunerea' }).click()
    await expect(page.getByRole('status')).toContainText('Propunerea a fost acceptată.')
    await page.getByRole('tab', { name: /Solicitările mele/ }).click()
    await page.locator('.marketplace-request-summary').click()
    await expect(page.getByRole('dialog')).toContainText(expectedShiftDayLabel)
    await page.getByRole('dialog').getByRole('button', { name: 'Închide' }).click()

    await recipientPage.getByRole('tab', { name: /Solicitările mele/ }).click()
    await expect(recipientPage.locator('.marketplace-request-summary-header')).toContainText('În așteptarea aprobării')

    await signIn(nursePage, 'head-nurse-e2e@example.test')
    await expect(nursePage.getByRole('heading', { name: 'Schimburi de ture' })).toBeVisible()
    await expect(nursePage.getByText('Se încarcă schimburile…')).toHaveCount(0, { timeout: 30_000 })
    await nursePage.getByRole('tab', { name: /Aprobări/ }).click()
    await expect(nursePage.getByRole('button', { name: /Schimb cu Asistent 4/ })).toBeVisible()
    await nursePage.getByRole('button', { name: /Schimb cu Asistent 4/ }).click()
    await expect(nursePage.getByRole('button', { name: 'Aprobă schimbul' })).toBeVisible()

    for (const [label, width, height] of [['compact', 390, 844], ['medium', 768, 1024], ['wide', 1440, 1000]] as const) {
      await page.setViewportSize({ width, height })
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width)
      await captureTheme(page, 'light', `DS-010.marketplace-employee.${label}.light.png`)
      await captureTheme(page, 'dark', `DS-010.marketplace-employee.${label}.dark.png`)
      await nursePage.setViewportSize({ width, height })
      expect(await nursePage.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width)
      await captureTheme(nursePage, 'light', `DS-010.marketplace-head-nurse.${label}.light.png`)
      await captureTheme(nursePage, 'dark', `DS-010.marketplace-head-nurse.${label}.dark.png`)
    }

    for (const width of [390, 630, 639, 640, 700, 720, 721, 768, 960, 961, 1024, 1440]) {
      for (const responsivePage of [page, nursePage]) {
        await responsivePage.setViewportSize({ width, height: 900 })
        const layout = await responsivePage.evaluate(() => {
          const main = document.querySelector('.desktop-main')!.getBoundingClientRect()
          const element = document.querySelector('.marketplace-heading > button')
          const marketplace = document.querySelector('.marketplace-page')!
          const button = element?.getBoundingClientRect()
          return { documentWidth: document.documentElement.scrollWidth, mainLeft: main.left, mainRight: main.right, buttonLeft: button?.left, buttonRight: button?.right, buttonHeight: button?.height, fixed: element ? getComputedStyle(element).position === 'fixed' : false, reservedBottom: Number.parseFloat(getComputedStyle(marketplace).paddingBottom) }
        })
        expect(layout.documentWidth, `document overflow at ${width}px`).toBeLessThanOrEqual(width)
        if (layout.buttonLeft !== undefined && layout.buttonRight !== undefined && layout.buttonHeight !== undefined) {
          expect(layout.buttonLeft, `button overlaps sidebar at ${width}px`).toBeGreaterThanOrEqual(layout.mainLeft)
          expect(layout.buttonRight, `button leaves main content at ${width}px`).toBeLessThanOrEqual(layout.mainRight)
          if (layout.fixed) expect(layout.reservedBottom, `button lacks content clearance at ${width}px`).toBeGreaterThanOrEqual(layout.buttonHeight)
        }
      }
    }

    await nursePage.getByRole('button', { name: 'Respinge' }).click()
    await expect(nursePage.getByRole('status')).toContainText('Solicitarea a fost respinsă.')
    await nursePage.getByRole('tab', { name: 'Istoric' }).click()
    await nursePage.getByLabel('De la', { exact: true }).fill('01.04.2027')
    await nursePage.getByLabel('Până la', { exact: true }).fill('30.04.2027')
    await expect(nursePage.locator('.marketplace-review-item')).toHaveCount(1)
    await nursePage.locator('.marketplace-review-item').click()
    await expect(nursePage.locator('.marketplace-history-filters input[type="date"]')).toHaveCount(2)
    await expect(nursePage.locator('.marketplace-validation')).toHaveCount(0)
    await nursePage.setViewportSize({ width: 768, height: 1024 })
    await captureTheme(nursePage, 'light', 'DS-010.marketplace-head-nurse-history.medium.light.png')
    await captureTheme(nursePage, 'dark', 'DS-010.marketplace-head-nurse-history.medium.dark.png')
  } finally {
    expect(transferOfferId).not.toBe('')
    await recipientContext.close()
    await nurseContext.close()
  }
})

test('a live Reverb offer event refreshes another employee marketplace without eager eligibility calls @marketplace-real', async ({ browser }) => {
  test.setTimeout(60_000)
  expect(e2ePassword).not.toBe('')
  const observerContext = await browser.newContext()
  const creatorContext = await browser.newContext()
  const observer = await observerContext.newPage()
  const creator = await creatorContext.newPage()
  const offerReads: string[] = []
  const exchangeRequests: string[] = []
  let liveSocket = false
  observer.on('websocket', (socket) => { if (socket.url().includes('reverb-e2e')) liveSocket = true })
  observer.on('request', (request) => { if (request.method() === 'GET' && request.url().includes('/api/marketplace/offers')) offerReads.push(request.url()) })
  observer.on('request', (request) => { if (/eligible-shifts|chains\/discover/.test(request.url())) exchangeRequests.push(request.url()) })

  try {
    await signIn(observer, 'roster-source-asistent-3@example.test')
    await expect(observer.getByRole('heading', { name: 'Schimburi de ture' })).toBeVisible()
    await expect.poll(() => liveSocket).toBe(true)
    await expect.poll(() => offerReads.length).toBeGreaterThan(0)
    console.log('MARKETPLACE_REVERB_PHASE observer_connected')
    const listingReadsBeforeEvent = offerReads.length
    await signIn(creator, 'roster-source-asistent-4@example.test')
    console.log('MARKETPLACE_REVERB_PHASE creator_signed_in')
    await creator.getByRole('button', { name: /Solicitare nouă/ }).click()
    const shifts = creator.getByLabel('Tura ta')
    await expect.poll(() => shifts.locator('option').count()).toBeGreaterThan(1)
    const futureShift = shifts.locator('option').nth(1)
    const shiftValue = await futureShift.getAttribute('value')
    expect(shiftValue).toMatch(/^\d+\|.+/)
    await shifts.selectOption(shiftValue!)
    await expect(shifts).toHaveValue(shiftValue!)
    await creator.getByRole('button', { name: 'Publică oferta' }).click()
    console.log('MARKETPLACE_REVERB_PHASE offer_submitted')
    await expect(creator.getByRole('status')).toContainText('Oferta a fost publicată.')
    await expect.poll(() => offerReads.length).toBeGreaterThan(listingReadsBeforeEvent)
    await expect(observer.getByText('Asistent 4').first()).toBeVisible()
    await expect(observer.getByRole('button', { name: 'Caută o tură de schimb' })).toBeVisible()
    expect(exchangeRequests).toEqual([])
    console.log(`MARKETPLACE_REVERB_REFRESH offer_reads_before=${listingReadsBeforeEvent} offer_reads_after=${offerReads.length} eager_exchange_requests=${exchangeRequests.length}`)
    await creator.getByRole('tab', { name: /Solicitările mele/ }).click()
    await creator.getByRole('button', { name: 'Anulează oferta' }).click()
    await expect(creator.getByRole('status')).toContainText('Oferta a fost anulată.')
  } finally {
    await creatorContext.close()
    await observerContext.close()
  }
})
