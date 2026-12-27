import { expect, test } from '@playwright/test'
import { mkdirSync } from 'node:fs'
import { resolve } from 'node:path'

const employees = [{ id: 1, name: 'Maria Popescu', email: 'maria@test', shift_premium_eligible: false, professional_role: { id: 1, code: 'asistent-medical', name: 'Asistent medical' }, qualifications: [], contracts: [] }, { id: 2, name: 'Medic Șef Test', email: 'doctor@test', shift_premium_eligible: false, professional_role: { id: 2, code: 'medic-sef', name: 'Medic șef' }, qualifications: [], contracts: [] }]
const fixedPatterns = [
  { code: 'weekday_morning', name: 'Zi lucrătoare', starts_local: '07:00:00', ends_local: '15:00:00', ends_next_day: false, shift_period: 'morning', day_class: 'weekday' },
  { code: 'weekday_afternoon', name: 'După-amiază lucrătoare', starts_local: '15:00:00', ends_local: '23:00:00', ends_next_day: false, shift_period: 'afternoon', day_class: 'weekday' },
  { code: 'weekday_night', name: 'Noapte lucrătoare', starts_local: '23:00:00', ends_local: '07:00:00', ends_next_day: true, shift_period: 'night', day_class: 'weekday' },
  { code: 'weekend_morning', name: 'Zi de weekend / sărbătoare', starts_local: '07:00:00', ends_local: '19:00:00', ends_next_day: false, shift_period: 'morning', day_class: 'weekend_holiday' },
  { code: 'weekend_night', name: 'Noapte de weekend / sărbătoare', starts_local: '19:00:00', ends_local: '07:00:00', ends_next_day: true, shift_period: 'night', day_class: 'weekend_holiday' },
] as const

async function openRoster(page: import('@playwright/test').Page, calendarAvailable = true, withOccurrence = false, requested: string[] = [], shiftHandler?: (route: import('@playwright/test').Route) => Promise<void>, inputHandler?: (route: import('@playwright/test').Route) => Promise<void>, employeeData: typeof employees = employees) {
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }))
  await page.route('**/api/user', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: { id: 1, name: 'Elena', email: 'e@test', application_role: 'head_nurse' } }) }))
  await page.route('**/api/employees', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: employeeData }) }))
  await page.route('**/api/absences?*', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) }))
  await page.route('**/api/rosters?*', (route) => {
    const month = new URL(route.request().url()).searchParams.get('month') ?? '2026-12'
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: { month, status: 'empty', stale: false, generation_result_cleared: false, version: 0, assignments: [], vacancies: [], monthly_scheduled_hours: Object.fromEntries(employeeData.map((employee) => [String(employee.id), 0])), vacancies_fingerprint: null, warnings_fingerprint: null, findings: { hard_violations: [], warnings: [], shortages: [], preferences: [], context_findings: [] }, provenance: null, source_provenance: null, context_complete: false } }) })
  })
  await page.route('**/api/roster-inputs?*', inputHandler ?? ((route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) })))
  await page.route('**/api/rosters/*/preparation', inputHandler ?? ((route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) })))
  await page.route('**/api/shifts?*', shiftHandler ?? (async (route) => {
    const month = new URL(route.request().url()).searchParams.get('month') ?? '2026-12'
    requested.push(month)
    const count = new Date(Number(month.slice(0, 4)), Number(month.slice(5, 7)), 0).getDate()
    const calendar = Array.from({ length: count }, (_, index) => ({ date: `${month}-${String(index + 1).padStart(2, '0')}`, classification: 'weekday', underlying_day_class: 'weekday', is_public_holiday: false, public_holiday_name: null, closure: { is_closed: false }, automatic_generation_allowed: true }))
    const occurrence = { id: 2, roster_date: `${month}-01`, end_date: `${month}-01`, shift_code: 'weekday_morning', status: 'draft', starts_local: '07:00:00', ends_local: '15:00:00', staffing_requirements: [{ role_code: 'asistent-medical', role_name: 'Asistent medical', required_count: 1, qualification_codes: [], places: [{ id: 3, number: 1, status: 'vacant', assignee: null }] }], calendar: { classification: 'weekday', underlying_day_class: 'weekday', is_public_holiday: false, public_holiday_name: null, closure: { is_closed: false }, automatic_generation_allowed: true } }
    return route.fulfill({ status: calendarAvailable ? 200 : 503, contentType: 'application/json', body: JSON.stringify(calendarAvailable ? { data: withOccurrence ? [occurrence] : [], meta: { calendar } } : { message: 'Clasificarea calendarului nu este disponibilă.' }) })
  }))
  await page.goto('/')
  await page.getByRole('link', { name: 'Planificare' }).click()
}

test('planning marks replace, erase, undo and save the complete month', async ({ page }) => {
  let stored: { employee_id: number; date: string; mark: string }[] = [{ employee_id: 1, date: '2026-12-01', mark: 'PN' }]
  let putCount = 0
  const inputHandler = async (route: import('@playwright/test').Route) => {
    if (route.request().method() === 'PUT') { putCount++; stored = route.request().postDataJSON().entries }
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: stored }) })
  }
  await openRoster(page, true, false, [], undefined, inputHandler)
  const firstCell = page.locator('[data-roster-employee="1"] td[data-roster-date]').first()
  await expect(firstCell.getByRole('button', { name: /PN/ })).toBeVisible()
  await page.getByRole('button', { name: 'PA · Preferință după-amiază' }).click()
  await firstCell.getByRole('button', { name: /PN/ }).click()
  await expect(firstCell.getByRole('button', { name: /PA/ })).toBeVisible()
  await page.getByRole('button', { name: 'Anulează' }).click()
  await expect(firstCell.getByRole('button', { name: /PN/ })).toBeVisible()
  await page.getByRole('button', { name: 'Șterge' }).click()
  await firstCell.getByRole('button', { name: /PN/ }).click()
  await expect(firstCell.getByRole('button', { name: /fără marcaj/ })).toBeVisible()
  await page.getByRole('button', { name: 'Salvează marcajele' }).click()
  await expect.poll(() => putCount).toBe(1)
  expect(stored).toEqual([])
})

test('planning tools use accessible shared mark badges and a full-width save action', async ({ page }) => {
  await openRoster(page)
  const panel = page.getByRole('complementary', { name: 'Instrumente' })
  await expect(panel.getByRole('heading', { name: 'Instrumente', level: 2 })).toBeVisible()
  const expected = [
    ['C', 'Concediu', 'red', false], ['L', 'Liber', 'blue', false], ['E', 'Eveniment', 'red', false],
    ['PD', 'Preferință dimineață', 'blue', true], ['PA', 'Preferință după-amiază', 'green', true], ['PN', 'Preferință noapte', 'red', true],
  ] as const
  for (const theme of ['light', 'dark'] as const) {
    await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
    const badgeStyles: Record<string, { color: string; background: string; width: number; height: number; borderWidth: string; placeItems: string; contrast: number; tint: number; backgroundMatchesTone: boolean }> = {}
    for (const [mark, label, tone, soft] of expected) {
    const tool = panel.getByRole('button', { name: `${mark} · ${label}` })
    await expect(tool).toBeVisible()
    await expect(tool.locator('.roster-mark-badge')).toHaveClass(new RegExp(`roster-mark-badge--${tone}`))
    await expect(tool.locator('.roster-mark-badge')).toHaveClass(soft ? /roster-mark-badge--soft/ : /roster-mark-badge--red|roster-mark-badge--blue/)
    const metrics = await tool.locator('.roster-mark-badge').evaluate((badge) => {
      const style = getComputedStyle(badge)
      const workspace = document.querySelector('.roster-workspace')!
      const toneName = [...badge.classList].find((name) => ['red', 'blue', 'green'].some((tone) => name.endsWith(`--${tone}`)))!.split('--').at(-1)!
      const toneColor = getComputedStyle(workspace).getPropertyValue(`--color-roster-${toneName}`).trim()
      const colorProbe = document.createElement('span')
      colorProbe.style.color = toneColor
      document.body.append(colorProbe)
      const toneRgb = getComputedStyle(colorProbe).color.match(/[\d.]+/g)!.slice(0, 3).map(Number)
      colorProbe.remove()
      const surfaceProbe = document.createElement('span')
      surfaceProbe.style.backgroundColor = getComputedStyle(workspace).getPropertyValue('--color-surface').trim()
      document.body.append(surfaceProbe)
      const surfaceRgb = getComputedStyle(surfaceProbe).backgroundColor.match(/[\d.]+/g)!.slice(0, 3).map(Number)
      surfaceProbe.remove()
      const parse = (value: string) => {
        const values = value.match(/[\d.]+/g)!.slice(0, 3).map(Number)
        return Math.max(...values) <= 1 ? values.map((component) => component * 255) : values
      }
      const luminance = (rgb: number[]) => rgb.map((value) => value / 255).map((value) => value <= .04045 ? value / 12.92 : ((value + .055) / 1.055) ** 2.4).reduce((sum, value, index) => sum + value * [.2126, .7152, .0722][index], 0)
      const foreground = parse(style.color)
      const background = parse(style.backgroundColor)
      const foregroundLuminance = luminance(foreground)
      const backgroundLuminance = luminance(background)
      return {
        color: style.color,
        background: style.backgroundColor,
        width: badge.getBoundingClientRect().width,
        height: badge.getBoundingClientRect().height,
        borderWidth: style.borderWidth,
        placeItems: style.placeItems,
        contrast: (Math.max(foregroundLuminance, backgroundLuminance) + .05) / (Math.min(foregroundLuminance, backgroundLuminance) + .05),
        tint: Math.hypot(...background.map((value, index) => value - surfaceRgb[index])) / Math.hypot(...toneRgb.map((value, index) => value - surfaceRgb[index])),
        backgroundMatchesTone: background.every((value, index) => Math.abs(value - toneRgb[index]) < 1),
      }
    })
    expect(metrics.width).toBe(28)
    expect(metrics.height).toBe(28)
    expect(metrics.borderWidth).toBe('0px')
    expect(metrics.placeItems).toBe('center')
    expect(metrics.backgroundMatchesTone).toBe(false)
    expect(metrics.contrast).toBeGreaterThanOrEqual(4.5)
    badgeStyles[mark] = metrics
    }
    expect(badgeStyles.C.color).toBe(badgeStyles.E.color)
    expect(badgeStyles.C.color).toBe(badgeStyles.PN.color)
    expect(badgeStyles.L.color).toBe(badgeStyles.PD.color)
    expect(badgeStyles.PA.color).not.toBe(badgeStyles.PD.color)
    expect(badgeStyles.C.tint).toBeGreaterThan(badgeStyles.PN.tint)
    expect(badgeStyles.L.tint).toBeGreaterThan(badgeStyles.PD.tint)
    expect(badgeStyles.C.tint).toBeGreaterThan(badgeStyles.PA.tint)
  }
  const save = panel.getByRole('button', { name: 'Salvează marcajele' })
  const [saveAreaBox, saveBox] = await Promise.all([panel.locator('.roster-save-area').boundingBox(), save.boundingBox()])
  expect(saveAreaBox).not.toBeNull()
  expect(saveBox).not.toBeNull()
  expect(Math.abs(saveBox!.width - saveAreaBox!.width)).toBeLessThanOrEqual(1)
  const cTool = panel.getByRole('button', { name: 'C · Concediu' })
  const toolBadge = cTool.locator('.roster-mark-badge')
  const toolBadgeBeforeFocus = await toolBadge.boundingBox()
  await cTool.focus()
  await page.keyboard.press('Enter')
  await expect(cTool).toHaveAttribute('aria-pressed', 'true')
  const toolBadgeAfterFocus = await toolBadge.boundingBox()
  expect(toolBadgeAfterFocus).toEqual(toolBadgeBeforeFocus)
  const cell = page.locator('[data-roster-employee="1"] td[data-roster-date]').first().getByRole('button')
  await cell.click()
  const calendarBadge = cell.locator('.roster-mark-badge')
  await expect(calendarBadge).toHaveClass(/roster-mark-badge--red/)
  const [cellBox, calendarBadgeBox] = await Promise.all([page.locator('[data-roster-employee="1"] td[data-roster-date]').first().boundingBox(), calendarBadge.boundingBox()])
  expect(cellBox).not.toBeNull()
  expect(calendarBadgeBox).not.toBeNull()
  expect(Math.abs(calendarBadgeBox!.x + calendarBadgeBox!.width / 2 - (cellBox!.x + cellBox!.width / 2))).toBeLessThanOrEqual(1)
  expect(Math.abs(calendarBadgeBox!.y + calendarBadgeBox!.height / 2 - (cellBox!.y + cellBox!.height / 2))).toBeLessThanOrEqual(1)
  const status = panel.getByRole('status')
  await expect(status).toContainText('Modificări nesalvate')
  const [saveAfterEditBox, statusBox] = await Promise.all([save.boundingBox(), status.boundingBox()])
  expect(saveAfterEditBox).not.toBeNull()
  expect(statusBox).not.toBeNull()
  expect(statusBox!.y).toBeGreaterThanOrEqual(saveAfterEditBox!.y + saveAfterEditBox!.height)
})

test('active tool indicator and cursor preview follow selection without editing on hover', async ({ page }) => {
  let putCount = 0
  const inputHandler = async (route: import('@playwright/test').Route) => {
    if (route.request().method() === 'PUT') putCount++
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) })
  }
  await openRoster(page, true, false, [], undefined, inputHandler)
  const panel = page.getByRole('complementary', { name: 'Instrumente' })
  const active = panel.getByRole('button', { name: 'PD · Preferință dimineață' })
  await expect(active).toHaveAttribute('aria-pressed', 'true')
  const cursor = page.locator('.roster-tool-cursor')
  const cell = page.locator('[data-roster-employee="1"] td[data-roster-date]').first().getByRole('button')
  const cellBox = await cell.boundingBox()
  expect(cellBox).not.toBeNull()
  await page.mouse.move(cellBox!.x + cellBox!.width / 2, cellBox!.y + cellBox!.height / 2)
  await expect(cursor).toBeVisible()
  await expect(cursor.locator('.roster-mark-badge')).toHaveText('PD')
  const pointerTip = await cursor.locator('.roster-tool-cursor-pointer').evaluate((icon) => {
    const bounds = icon.getBoundingClientRect()
    const tip = icon.querySelector('path')!.getBBox()
    return { x: bounds.left + tip.x * bounds.width / 24, y: bounds.top + tip.y * bounds.height / 24 }
  })
  expect(Math.abs(pointerTip.x - (cellBox!.x + cellBox!.width / 2))).toBeLessThanOrEqual(1)
  expect(Math.abs(pointerTip.y - (cellBox!.y + cellBox!.height / 2))).toBeLessThanOrEqual(1)
  const beforeHover = await cell.getAttribute('aria-label')
  await page.mouse.move(cellBox!.x + cellBox!.width / 2 + 2, cellBox!.y + cellBox!.height / 2 + 2)
  await expect(cell).toHaveAttribute('aria-label', beforeHover!)
  expect(putCount).toBe(0)

  const cTool = panel.getByRole('button', { name: 'C · Concediu' })
  await cTool.focus()
  await page.keyboard.press('Enter')
  await expect(active).toHaveAttribute('aria-pressed', 'false')
  await expect(cTool).toHaveAttribute('aria-pressed', 'true')
  await expect(cursor.locator('.roster-mark-badge')).toHaveText('C')
  const erase = panel.getByRole('button', { name: 'Șterge' })
  await erase.focus()
  await page.keyboard.press('Enter')
  await expect(active).toHaveAttribute('aria-pressed', 'false')
  await expect(erase).toHaveAttribute('aria-pressed', 'true')
  await expect(cursor.locator('.roster-tool-cursor-eraser')).toBeVisible()
  await expect(cursor.locator('.roster-mark-badge')).toHaveCount(0)

  const header = page.locator('.roster-grid thead th[scope="col"]').nth(1)
  const headerBox = await header.boundingBox()
  expect(headerBox).not.toBeNull()
  await page.mouse.move(headerBox!.x + headerBox!.width / 2, headerBox!.y + headerBox!.height / 2)
  await expect(cursor).toBeHidden()
  expect(await header.evaluate((element) => getComputedStyle(element).cursor)).not.toBe('none')
  expect(putCount).toBe(0)
})

test('all planning badges are centered on their full calendar cells in both themes and interaction states', async ({ page }) => {
  await openRoster(page)
  const marks = [
    ['C', 'Concediu'], ['L', 'Liber'], ['E', 'Eveniment'],
    ['PD', 'Preferință dimineață'], ['PA', 'Preferință după-amiază'], ['PN', 'Preferință noapte'],
  ] as const
  const cell = page.locator('[data-roster-employee="1"] td[data-roster-date]').first().getByRole('button')
  for (const theme of ['light', 'dark'] as const) {
    await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
    for (const [mark, label] of marks) {
      await page.getByRole('button', { name: `${mark} · ${label}` }).click()
      await cell.click()
      const measure = async () => cell.evaluate((button) => {
        const badge = button.querySelector<HTMLElement>('.roster-mark-badge')!
        const td = button.closest('td')!
        const cellRect = td.getBoundingClientRect()
        const badgeRect = badge.getBoundingClientRect()
        const buttonRect = button.getBoundingClientRect()
        const cellStyle = getComputedStyle(td)
        const buttonStyle = getComputedStyle(button)
        return {
          dx: badgeRect.left + badgeRect.width / 2 - (cellRect.left + cellRect.width / 2),
          dy: badgeRect.top + badgeRect.height / 2 - (cellRect.top + cellRect.height / 2),
          badgeWidth: badgeRect.width, badgeHeight: badgeRect.height,
          buttonWidth: buttonRect.width, buttonHeight: buttonRect.height,
          padding: [cellStyle.paddingTop, cellStyle.paddingRight, cellStyle.paddingBottom, cellStyle.paddingLeft],
          margin: [buttonStyle.marginTop, buttonStyle.marginRight, buttonStyle.marginBottom, buttonStyle.marginLeft],
        }
      })
      const beforeFocus = await measure()
      await cell.focus()
      const focused = await measure()
      expect(Math.abs(beforeFocus.dx)).toBeLessThanOrEqual(1)
      expect(Math.abs(beforeFocus.dy)).toBeLessThanOrEqual(1)
      expect(focused.badgeWidth).toBe(28)
      expect(focused.badgeHeight).toBe(28)
      expect(focused.dx).toBe(beforeFocus.dx)
      expect(focused.dy).toBe(beforeFocus.dy)
      expect(focused.buttonWidth).toBeGreaterThanOrEqual(44)
      expect(focused.padding).toEqual(['0px', '0px', '0px', '0px'])
      expect(focused.margin).toEqual(['0px', '0px', '0px', '0px'])
    }
  }
})

test('calendar groups professional roles in Romanian name order with full-width empty separators and stable marks', async ({ page }) => {
  const employee = (id: number, name: string, code: string, roleName: string) => ({ id, name, email: `${id}@test`, shift_premium_eligible: false, professional_role: { id, code, name: roleName }, qualifications: [], contracts: [] })
  const groupedEmployees = [
    employee(10, 'Maria Popescu', 'asistent-medical', 'Asistent medical'),
    employee(11, 'Elena Dumitru', 'asistenta-sefa', 'Asistentă șefă'),
    employee(12, 'Ana Avram', 'asistent-medical', 'Asistent medical'),
    employee(13, 'Ana Dumitru', 'asistent-medical', 'Asistent medical'),
    employee(20, 'Ioan Ionescu', 'registrator', 'Registrator'),
    employee(21, 'Mihai Ababei', 'registrator', 'Registrator'),
    employee(30, 'Laura Bălan', 'infirmier', 'Infirmier'),
    employee(31, 'Andrei Albu', 'ingrijitor', 'Îngrijitor'),
    employee(32, 'Ana Albu', 'infirmier', 'Infirmier'),
    employee(33, 'Ana Banu', 'infirmier', 'Infirmier'),
    employee(40, 'Vlad Zaharia', 'brancardier', 'Brancardier'),
    employee(41, 'Ana Ciobanu', 'brancardier', 'Brancardier'),
    employee(99, 'Medic Șef Test', 'medic-sef', 'Medic șef'),
  ]
  const month = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Bucharest', year: 'numeric', month: '2-digit' }).format(new Date()).slice(0, 7)
  const storedMarks = [
    { employee_id: 12, date: `${month}-01`, mark: 'C' },
    { employee_id: 21, date: `${month}-01`, mark: 'PA' },
    { employee_id: 31, date: `${month}-01`, mark: 'L' },
    { employee_id: 40, date: `${month}-01`, mark: 'PN' },
  ]
  const inputHandler = async (route: import('@playwright/test').Route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: storedMarks }) })
  await openRoster(page, true, false, [], undefined, inputHandler, groupedEmployees)
  const expectedNames = ['Ana Avram', 'Ana Dumitru', 'Elena Dumitru', 'Maria Popescu', 'Mihai Ababei', 'Ioan Ionescu', 'Ana Albu', 'Andrei Albu', 'Ana Banu', 'Laura Bălan', 'Ana Ciobanu', 'Vlad Zaharia']
  const rows = page.locator('.roster-grid tbody tr[data-roster-employee]')
  await expect(rows).toHaveCount(expectedNames.length)
  await expect(rows.locator('th[scope="row"] strong')).toHaveText(expectedNames)
  await expect(page.locator('.roster-role-separator')).toHaveCount(3)
  await expect(page.locator('.roster-grid tbody tr').first()).not.toHaveClass(/roster-role-separator/)
  await expect(page.locator('.roster-grid tbody tr').last()).not.toHaveClass(/roster-role-separator/)

  for (const [employeeId, mark] of [[12, 'C'], [21, 'PA'], [31, 'L'], [40, 'PN']] as const) {
    await expect(page.locator(`[data-roster-employee="${employeeId}"] td[data-roster-date]`).first().getByRole('button')).toHaveAttribute('aria-label', new RegExp(`; ${mark}$`))
  }

  const separatorColors: string[] = []
  for (const [width, height, size] of [[390, 844, 'compact'], [1440, 1000, 'wide']] as const) {
    await page.setViewportSize({ width, height })
    for (const theme of ['light', 'dark']) {
      await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
      await expect(rows.locator('th[scope="row"] strong')).toHaveText(expectedNames)
      for (const [employeeId, mark] of [[12, 'C'], [21, 'PA'], [31, 'L'], [40, 'PN']] as const) {
        await expect(page.locator(`[data-roster-employee="${employeeId}"] td[data-roster-date]`).first().getByRole('button')).toHaveAttribute('aria-label', new RegExp(`; ${mark}$`))
      }
      const table = page.locator('.roster-grid')
      const separators = page.locator('.roster-role-separator')
      const tableWidth = (await table.boundingBox())!.width
      for (const separator of await separators.all()) {
        const cell = separator.locator('td')
        await expect(cell).toHaveText('')
        await expect(cell.locator('button, a, input, select')).toHaveCount(0)
        await expect(cell).toHaveAttribute('colspan', String(new Date(Number(month.slice(0, 4)), Number(month.slice(5, 7)), 0).getDate() + 1))
        const metrics = await cell.evaluate((element) => {
          const rect = element.getBoundingClientRect()
          const style = getComputedStyle(element)
          return { width: rect.width, height: rect.height, background: style.backgroundColor, borderRight: style.borderRightStyle, borderLeft: style.borderLeftStyle }
        })
        expect(Math.abs(metrics.width - tableWidth)).toBeLessThanOrEqual(1)
        expect(metrics.height).toBe(8)
        expect(metrics.borderRight).toBe('none')
        expect(metrics.borderLeft).toBe('none')
        separatorColors.push(`${theme}:${metrics.background}`)
      }
      const cursor = page.locator('.roster-tool-cursor')
      const editable = page.locator('[data-roster-employee="12"] .roster-input-cell').first()
      const editableBox = (await editable.boundingBox())!
      await page.mouse.move(editableBox.x + editableBox.width / 2, editableBox.y + editableBox.height / 2)
      await expect(cursor).toBeVisible()
      const separatorBox = (await page.locator('.roster-role-separator').first().boundingBox())!
      const separatorBackground = await page.locator('.roster-role-separator td').first().evaluate((element) => getComputedStyle(element).backgroundColor)
      await page.mouse.move(separatorBox.x + separatorBox.width / 2, separatorBox.y + separatorBox.height / 2)
      await expect(cursor).toBeHidden()
      await expect(page.locator('.roster-role-separator td').first()).toHaveCSS('background-color', separatorBackground)
      if (size === 'compact') await page.locator('.roster-role-separator').first().evaluate((element) => element.scrollIntoView({ block: 'center', inline: 'nearest' }))
      else await page.evaluate(() => window.scrollTo(0, 0))
      await page.screenshot({ path: resolve(process.cwd(), `../docs/design/screens/implementation/DS-008.monthly-inputs.${theme}.${size}.png`), fullPage: false })
    }
  }
  const lightSeparatorColors = new Set(separatorColors.filter((color) => color.startsWith('light:')).map((color) => color.slice('light:'.length)))
  const darkSeparatorColors = new Set(separatorColors.filter((color) => color.startsWith('dark:')).map((color) => color.slice('dark:'.length)))
  expect(lightSeparatorColors.size).toBe(1)
  expect(darkSeparatorColors.size).toBe(1)
  expect([...lightSeparatorColors][0]).not.toBe([...darkSeparatorColors][0])
})

test('failed or malformed planning input loads never enable an empty month replacement', async ({ page }) => {
  let putCount = 0
  const inputHandler = async (route: import('@playwright/test').Route) => {
    if (route.request().method() === 'PUT') putCount++
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [{ employee_id: 999, date: '2026-12-01', mark: 'C' }] }) })
  }
  await openRoster(page, true, false, [], undefined, inputHandler)
  await expect(page.getByRole('alert')).toContainText('incomplete sau invalide')
  await expect(page.getByRole('button', { name: 'Salvează marcajele' })).toHaveCount(0)
  expect(putCount).toBe(0)
})

test('a failed month-input request keeps save disabled and never sends an empty replacement', async ({ page }) => {
  let putCount = 0
  const inputHandler = async (route: import('@playwright/test').Route) => {
    if (route.request().method() === 'PUT') putCount++
    await route.fulfill({ status: route.request().method() === 'GET' ? 503 : 200, contentType: 'application/json', body: JSON.stringify({ message: 'Datele lunii nu sunt disponibile.' }) })
  }
  await openRoster(page, true, false, [], undefined, inputHandler)
  await expect(page.getByRole('alert')).toContainText('Datele lunii nu sunt disponibile.')
  await expect(page.getByRole('button', { name: 'Salvează marcajele' })).toHaveCount(0)
  expect(putCount).toBe(0)
})

test('a stale month response cannot replace the selected month input set', async ({ page }) => {
  const initialMonth = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Bucharest', year: 'numeric', month: '2-digit' }).format(new Date())
  const nextDate = new Date(`${initialMonth}-01T12:00:00`)
  nextDate.setMonth(nextDate.getMonth() + 1)
  const nextMonth = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Bucharest', year: 'numeric', month: '2-digit' }).format(nextDate)
  const nextTitle = new Date(`${nextMonth}-01T12:00:00`).toLocaleDateString('ro-RO', { month: 'long', year: 'numeric', timeZone: 'Europe/Bucharest' })
  const shiftHandler = async (route: import('@playwright/test').Route) => {
    const month = new URL(route.request().url()).searchParams.get('month') ?? initialMonth
    const calendar = Array.from({ length: new Date(Number(month.slice(0, 4)), Number(month.slice(5, 7)), 0).getDate() }, (_, index) => ({ date: `${month}-${String(index + 1).padStart(2, '0')}`, classification: 'weekday', underlying_day_class: 'weekday', is_public_holiday: false, public_holiday_name: null, closure: { is_closed: false }, automatic_generation_allowed: true }))
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [], meta: { calendar } }) })
  }
  const inputHandler = async (route: import('@playwright/test').Route) => {
    const requestedMonth = new URL(route.request().url()).searchParams.get('month') ?? ''
    if (requestedMonth === initialMonth) {
      await new Promise((resolve) => setTimeout(resolve, 700))
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [{ employee_id: 1, date: `${initialMonth}-01`, mark: 'C' }] }) })
    }
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [{ employee_id: 1, date: `${requestedMonth}-02`, mark: 'PA' }] }) })
  }
  const initialRequest = page.waitForRequest((request) => request.url().includes('/api/roster-inputs?month=' + initialMonth))
  await openRoster(page, true, false, [], shiftHandler, inputHandler)
  await initialRequest
  await page.getByRole('button', { name: 'Luna următoare' }).click()
  await expect(page.locator('.roster-monthbar h2')).toHaveText(nextTitle)
  const employeeRow = page.locator('[data-roster-employee="1"]')
  await expect(employeeRow.locator('td[data-roster-date]').nth(1).getByRole('button', { name: /PA/ })).toBeVisible()
  await page.waitForTimeout(800)
  await expect(employeeRow.locator('td[data-roster-date]').nth(1).getByRole('button', { name: /PA/ })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Salvează marcajele' })).toBeDisabled()
})

test('a late save and undo snapshot from the previous month cannot overwrite the selected month', async ({ page }) => {
  const initialMonth = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Bucharest', year: 'numeric', month: '2-digit' }).format(new Date())
  const nextDate = new Date(`${initialMonth}-01T12:00:00`)
  nextDate.setMonth(nextDate.getMonth() + 1)
  const nextMonth = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Bucharest', year: 'numeric', month: '2-digit' }).format(nextDate)
  const nextTitle = new Date(`${nextMonth}-01T12:00:00`).toLocaleDateString('ro-RO', { month: 'long', year: 'numeric', timeZone: 'Europe/Bucharest' })
  const shiftHandler = async (route: import('@playwright/test').Route) => {
    const month = new URL(route.request().url()).searchParams.get('month') ?? initialMonth
    const calendar = Array.from({ length: new Date(Number(month.slice(0, 4)), Number(month.slice(5, 7)), 0).getDate() }, (_, index) => ({ date: `${month}-${String(index + 1).padStart(2, '0')}`, classification: 'weekday', underlying_day_class: 'weekday', is_public_holiday: false, public_holiday_name: null, closure: { is_closed: false }, automatic_generation_allowed: true }))
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [], meta: { calendar } }) })
  }
  const inputHandler = async (route: import('@playwright/test').Route) => {
    const requestedMonth = new URL(route.request().url()).searchParams.get('month') ?? ''
    if (route.request().method() === 'PUT') {
      const entries = route.request().postDataJSON().entries
      await new Promise((resolve) => setTimeout(resolve, 700))
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: entries }) })
    }
    const data = requestedMonth === nextMonth ? [{ employee_id: 1, date: `${nextMonth}-02`, mark: 'PA' }] : []
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data }) })
  }
  await openRoster(page, true, false, [], shiftHandler, inputHandler)
  const row = page.locator('[data-roster-employee="1"]')
  const firstMonthCell = row.locator('td[data-roster-date]').first().getByRole('button')
  await expect(firstMonthCell).toBeEnabled()
  await page.getByRole('button', { name: 'C · Concediu' }).click()
  await firstMonthCell.click()
  await expect(page.getByRole('button', { name: 'Anulează' })).toBeEnabled()
  await page.getByRole('button', { name: 'Salvează marcajele' }).click()
  await page.getByRole('button', { name: 'Luna următoare' }).click()
  await expect(page.locator('.roster-monthbar h2')).toHaveText(nextTitle)
  await expect(row.locator('td[data-roster-date]').nth(1).getByRole('button', { name: /PA/ })).toBeVisible()
  await page.waitForTimeout(800)
  await expect(row.locator('td[data-roster-date]').nth(1).getByRole('button', { name: /PA/ })).toBeVisible()
  await expect(row.locator('td[data-roster-date]').first().getByRole('button', { name: /fără marcaj/ })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Anulează' })).toBeDisabled()
  await expect(page.getByRole('button', { name: 'Salvează marcajele' })).toBeDisabled()
})

test('Head Nurse sees the roster without inferred assignments and can navigate months', async ({ page }) => {
  const requested: string[] = []
  await openRoster(page, true, true, requested)
  await expect(page.getByRole('heading', { name: 'Planificare' })).toBeVisible()
  await expect(page.getByText('Maria Popescu')).toBeVisible()
  await expect(page.getByText('Medic Șef Test')).toHaveCount(0)
  await expect(page.locator('[data-roster-employee="1"]')).not.toContainText('07:00')
  await expect(page.getByText(/locuri libere|posturi neocupate/i)).toHaveCount(0)
  await page.getByRole('button', { name: 'Luna următoare' }).click()
  await expect.poll(() => requested.at(-1)).toBe('2027-01')
})

test('compact planning toolbar save remains unobscured and clickable after scrolling', async ({ page }) => {
  let putCount = 0
  const inputHandler = async (route: import('@playwright/test').Route) => {
    if (route.request().method() === 'PUT') putCount++
    const data = route.request().method() === 'PUT' ? route.request().postDataJSON().entries : []
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data }) })
  }
  await openRoster(page, true, false, [], undefined, inputHandler)
  await page.setViewportSize({ width: 390, height: 844 })
  await page.getByRole('button', { name: 'C · Concediu' }).click()
  const firstCell = page.locator('[data-roster-employee="1"] td[data-roster-date]').first().getByRole('button')
  await firstCell.click()
  const save = page.getByRole('button', { name: 'Salvează marcajele' })
  for (const control of await page.locator('.roster-input-toolbar button').all()) {
    await control.focus()
    const position = await control.evaluate((button) => {
      const rect = button.getBoundingClientRect()
      const hit = document.elementFromPoint(rect.left + rect.width / 2, rect.top + rect.height / 2)
      const nav = document.querySelector('.mobile-bottom-nav')?.getBoundingClientRect()
      return { unobscured: hit !== null && button.contains(hit), label: button.getAttribute('aria-label') || button.textContent, hit: hit?.tagName + (hit instanceof HTMLElement ? `.${hit.className}` : ''), buttonY: Math.round(rect.top), navY: nav ? Math.round(nav.top) : null }
    })
    expect(position.unobscured, JSON.stringify(position)).toBe(true)
  }
  await save.scrollIntoViewIfNeeded()
  await page.locator('.desktop-main').evaluate((main) => { main.scrollTop = main.scrollHeight })
  const unobscured = await save.evaluate((button) => {
    const rect = button.getBoundingClientRect()
    const hit = document.elementFromPoint(rect.left + rect.width / 2, rect.top + rect.height / 2)
    return hit !== null && button.contains(hit)
  })
  expect(unobscured).toBe(true)
  await save.click()
  await expect.poll(() => putCount).toBe(1)
})

test('unavailable calendar classification fails closed', async ({ page }) => {
  await openRoster(page, false)
  await expect(page.getByRole('alert')).toContainText('calendar')
  await expect(page.locator('[data-calendar-class="weekday"]')).toHaveCount(0)
})

test('configuration and closure tools open in separate accessible dialogs', async ({ page }) => {
  await page.route('**/api/shift-definitions', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [], meta: { professional_roles: [] } }) }))
  await page.route('**/api/hospital-closure-periods?*', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) }))
  await page.route('**/api/qualifications', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) }))
  await openRoster(page)
  await page.getByRole('button', { name: 'Necesar de personal' }).click()
  await expect(page.getByRole('dialog', { name: 'Necesar de personal' })).toBeVisible()
  await page.keyboard.press('Escape')
  await page.getByRole('button', { name: 'Perioade de închidere' }).click()
  await expect(page.getByRole('dialog', { name: 'Perioade de închidere' })).toBeVisible()
})

test('calendar metadata styles holidays and closures and keeps both labels when they overlap', async ({ page }) => {
  const shiftHandler = async (route: import('@playwright/test').Route) => {
    const month = new URL(route.request().url()).searchParams.get('month') ?? '2026-12'
    const calendar = Array.from({ length: new Date(Number(month.slice(0, 4)), Number(month.slice(5, 7)), 0).getDate() }, (_, index) => ({ date: `${month}-${String(index + 1).padStart(2, '0')}`, classification: 'weekday', underlying_day_class: 'weekday', is_public_holiday: false, public_holiday_name: null, closure: { is_closed: false }, automatic_generation_allowed: true }))
    if (month === '2026-12') {
      calendar[4] = { ...calendar[4], classification: 'weekend_holiday', underlying_day_class: 'weekend_holiday' }
      calendar[24] = { ...calendar[24], classification: 'public_holiday', is_public_holiday: true, public_holiday_name: 'Sărbătoare de iarnă' }
      calendar[25] = { ...calendar[25], classification: 'hospital_closure', is_public_holiday: true, public_holiday_name: 'Sărbătoare de iarnă', closure: { is_closed: true, id: 8, start_date: '2026-12-26', end_date: '2026-12-26' } }
    }
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [], meta: { calendar } }) })
  }
  await openRoster(page, true, false, [], shiftHandler)
  await expect(page.locator('th[data-calendar-class="weekend_holiday"]')).toHaveCount(1)
  await expect(page.locator('th[data-calendar-class="public_holiday"] [aria-label]')).toHaveAttribute('aria-label', 'Sărbătoare legală: Sărbătoare de iarnă')
  const overlap = page.locator('th[data-calendar-class="hospital_closure"]')
  await expect(overlap.locator('[aria-label="Perioadă de închidere: 26 decembrie 2026 – 26 decembrie 2026"]')).toHaveCount(1)
  await expect(overlap.locator('.roster-closure-marker svg')).toHaveAttribute('width', '14')
  await expect(overlap.locator('[aria-label="Sărbătoare legală: Sărbătoare de iarnă"]')).toHaveCount(1)
  await expect(overlap.locator('.roster-day-markers > span')).toHaveCount(2)
  const widths = await page.locator('.roster-grid thead th').evaluateAll((headers) => headers.slice(2).map((header) => Math.round(header.getBoundingClientRect().width)))
  expect(new Set(widths).size).toBe(1)
  expect(widths[0]).toBeGreaterThanOrEqual(44)
  expect(widths[0]).toBeLessThanOrEqual(48)
  await expect(page.getByLabel('Legendă calendar')).toHaveCount(0)
  await expect(overlap.locator('[aria-label^="Perioadă de închidere"]')).toHaveAttribute('title', 'Perioadă de închidere: 26 decembrie 2026 – 26 decembrie 2026')
  await expect(page.locator('.roster-grid thead th').nth(2).locator('.roster-weekday')).not.toContainText('.')
  await expect(page.locator('.roster-calendar-shell .roster-toolbar')).toBeVisible()
})



test('closure dates remain fully visible and align when populated in dd/mm/yyyy', async ({ page }) => {
  await page.route('**/api/hospital-closure-periods?*', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [{ id: 8, start_date: '2026-12-01', end_date: '2026-12-31' }] }) }))
  await openRoster(page)
  await page.getByRole('button', { name: 'Perioade de închidere' }).click()
  const dialog = page.getByRole('dialog', { name: 'Perioade de închidere' })
  await dialog.getByRole('button', { name: 'Editează' }).click()
  const start = page.getByRole('textbox', { name: 'Data de început', exact: true })
  const end = page.getByRole('textbox', { name: 'Data de sfârșit', exact: true })
  await expect(start).toHaveValue('01/12/2026')
  await expect(end).toHaveValue('31/12/2026')
  await start.fill('2')
  await expect(start).toHaveValue('2')
  await start.fill('31')
  await expect(start).toHaveValue('31/')
  await start.fill('31a/12b/2026')
  await expect(start).toHaveValue('31/12/2026')
  await page.getByLabel('Calendar pentru data de început').fill('2026-12-02')
  await expect(start).toHaveValue('02/12/2026')
  const sizes = await Promise.all([start, end].map((input) => input.evaluate((element) => { const rect = element.getBoundingClientRect(); return { x: Math.round(rect.x), width: Math.round(rect.width), scroll: element.scrollWidth, client: element.clientWidth } })))
  expect(sizes[0].x).toBe(sizes[1].x)
  for (const size of sizes) {
    expect(size.width).toBeGreaterThanOrEqual(160)
    expect(size.scroll).toBeLessThanOrEqual(size.client)
  }
  await page.screenshot({ path: resolve(process.cwd(), '../docs/design/screens/implementation/DS-008-dialog-closures.png') })
})

test('configuration saves fixed patterns and reports the effective date when no shifts exist', async ({ page }) => {
  const role = { id: 1, code: 'asistent-medical', name: 'Asistent medical' }
  const doctorRole = { id: 2, code: 'medic-sef', name: 'Medic șef' }
  const definitions = () => fixedPatterns.map((pattern, index) => ({ id: index + 1, ...pattern, version: { effective_from: '2027-01-01' }, requirements: [{ id: 1, role_code: role.code, role_name: role.name, required_count: 1, qualifications: [] }, { id: 2, role_code: doctorRole.code, role_name: doctorRole.name, required_count: 1, qualifications: [] }] }))
  let savedBody: { definitions: { code: string; requirements: { required_count: number; qualification_codes: string[] }[] }[] } | null = null
  await page.route('**/api/shift-definitions', async (route) => {
    if (route.request().method() === 'PUT') savedBody = route.request().postDataJSON()
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: definitions(), meta: { professional_roles: [role, doctorRole] } }) })
  })
  await page.route('**/api/qualifications', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [{ id: 4, code: 'head_nurse_substitute', name: 'Înlocuitor asistentă șefă' }] }) }))
  await openRoster(page)
  await page.getByRole('button', { name: 'Necesar de personal' }).click()
  await expect(page.getByRole('spinbutton', { name: /Medic șef/ })).toHaveCount(0)
  await page.getByRole('spinbutton', { name: 'weekday_morning: Asistent medical' }).fill('3')
  await expect(page.getByRole('checkbox', { name: /Înlocuitor/ })).toHaveCount(0)
  await page.getByRole('button', { name: 'Salvează configurația' }).click()
  await expect.poll(() => savedBody?.definitions.length).toBe(5)
  expect(savedBody?.definitions[0].requirements[0]).toMatchObject({ required_count: 3, qualification_codes: [] })
  expect(savedBody?.definitions[0].requirements[1]).toMatchObject({ required_count: 0, qualification_codes: [] })
  await expect(page.locator('.roster-dialog-status')).toContainText('1 ianuarie 2027')
  await expect(page.locator('.roster-dialog-status')).toContainText('Nu s-au creat sau modificat ture')
})

test('staffing form edits one Infirmier/Îngrijitor count', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 720 })
  const roles = [{ id: 3, code: 'infirmier', name: 'Infirmier' }, { id: 4, code: 'ingrijitor', name: 'Îngrijitor' }]
  const definitions = fixedPatterns.map((pattern, index) => ({ id: index + 1, ...pattern, requirements: [{ id: 7, role_code: 'ingrijitor', role_name: 'Infirmier/Îngrijitor', required_count: 2, qualifications: [], eligible_role_codes: ['infirmier', 'ingrijitor'] }] }))
  let saved: { definitions: { requirements: { role_code: string; required_count: number }[] }[] } | null = null
  await page.route('**/api/shift-definitions', async (route) => {
    if (route.request().method() === 'PUT') saved = route.request().postDataJSON()
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: definitions, meta: { professional_roles: roles } }) })
  })
  await openRoster(page)
  await page.getByRole('button', { name: 'Necesar de personal' }).click()
  const dialog = page.getByRole('dialog', { name: 'Necesar de personal' })
  await expect(dialog.getByRole('spinbutton')).toHaveCount(5)
  await expect(dialog.getByRole('spinbutton', { name: 'weekday_morning: Infirmier/Îngrijitor' })).toHaveValue('2')
  for (const pattern of fixedPatterns) {
    await expect(dialog.locator('legend', { hasText: pattern.name })).toContainText(`${pattern.starts_local.slice(0, 5)}–${pattern.ends_local.slice(0, 5)}`)
  }
  const content = dialog.locator('.roster-dialog-body')
  await expect(content).toHaveCSS('overflow-y', 'auto')
  expect(await content.evaluate((element) => element.scrollHeight > element.clientHeight)).toBe(true)
  await content.evaluate((element) => { element.scrollTop = element.scrollHeight })
  await expect(dialog.locator('.staff-dialog-header')).toBeInViewport()
  await expect(dialog.getByRole('button', { name: 'Salvează configurația' })).toBeInViewport()
  await content.evaluate((element) => { element.scrollTop = 0 })
  await page.screenshot({ path: resolve(process.cwd(), '../docs/design/screens/implementation/DS-008-dialog-staffing.png') })
  const numericBoxes = await dialog.getByRole('spinbutton').evaluateAll((inputs) => inputs.map((input) => Math.round(input.getBoundingClientRect().x)))
  expect(new Set(numericBoxes).size).toBe(1)
  await dialog.getByRole('spinbutton', { name: 'weekday_morning: Infirmier/Îngrijitor' }).fill('3')
  await dialog.getByRole('button', { name: 'Salvează configurația' }).click()
  await expect.poll(() => saved?.definitions[0].requirements).toEqual([{ role_code: 'ingrijitor', required_count: 3, qualification_codes: [] }])
})

test('account profile popover remains visible above the roster workspace', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 720 })
  await openRoster(page)
  await page.locator('.account-menu > summary').click()
  const popover = page.locator('.account-popover')
  await expect(popover).toContainText('Elena')
  const receivesPointer = await popover.evaluate((element) => {
    const rect = element.getBoundingClientRect()
    const visibleElement = document.elementFromPoint(rect.left + rect.width / 2, rect.top + rect.height / 2)
    return visibleElement !== null && element.contains(visibleElement)
  })
  expect(receivesPointer).toBe(true)
  for (const [theme, size, viewport] of [
    ['light', '320', { width: 320, height: 844 }],
    ['light', 'small', { width: 390, height: 844 }],
    ['light', '430', { width: 430, height: 844 }],
    ['light', '768', { width: 768, height: 900 }],
    ['light', '1024', { width: 1024, height: 960 }],
    ['light', 'large', { width: 1440, height: 960 }],
    ['dark', '320', { width: 320, height: 844 }],
    ['dark', 'small', { width: 390, height: 844 }],
    ['dark', '430', { width: 430, height: 844 }],
    ['dark', '768', { width: 768, height: 900 }],
    ['dark', '1024', { width: 1024, height: 960 }],
    ['dark', 'large', { width: 1440, height: 960 }],
  ] as const) {
    await page.setViewportSize(viewport)
    await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
    await expect(popover).toBeVisible()
    await page.screenshot({ path: resolve(process.cwd(), `../docs/design/screens/implementation/DS-008-account-popover.${theme}.${size}.png`) })
  }
})

test('closure periods create, edit and delete with occurrence warnings and validation', async ({ page }) => {
  let periods = [{ id: 7, start_date: '2026-12-10', end_date: '2026-12-11' }]
  let nextId = 8
  await page.route('**/api/hospital-closure-periods**', async (route) => {
    const request = route.request()
    const url = new URL(request.url())
    if (request.method() === 'GET') return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: periods }) })
    if (request.method() === 'DELETE') {
      periods = periods.filter((period) => period.id !== Number(url.pathname.split('/').at(-1)))
      return route.fulfill({ status: 204 })
    }
    const body = request.postDataJSON() as { start_date: string; end_date: string }
    if (body.start_date <= '2026-12-11' && body.end_date >= '2026-12-10') return route.fulfill({ status: 422, contentType: 'application/json', body: JSON.stringify({ message: 'Datele se suprapun cu o perioadă existentă.' }) })
    if (request.method() === 'PATCH') periods = periods.map((period) => period.id === Number(url.pathname.split('/').at(-1)) ? { ...period, ...body } : period)
    else periods = [...periods, { id: nextId++, ...body }]
    return route.fulfill({ status: request.method() === 'POST' ? 201 : 200, contentType: 'application/json', body: JSON.stringify({ data: periods.at(-1), warnings: [{ date: body.start_date, occurrence_id: 54, shift_code: 'weekday_morning', status: 'draft' }] }) })
  })
  await openRoster(page)
  await page.getByRole('button', { name: 'Perioade de închidere' }).click()
  await expect(page.getByText('10/12/2026 – 11/12/2026')).toBeVisible()
  await page.getByRole('textbox', { name: 'Data de început', exact: true }).fill('11/12/2026')
  await page.getByRole('textbox', { name: 'Data de sfârșit', exact: true }).fill('12/12/2026')
  await page.getByRole('button', { name: 'Adaugă perioada' }).click()
  await expect(page.getByRole('alert')).toContainText('se suprapun')
  await page.getByRole('textbox', { name: 'Data de început', exact: true }).fill('20/12/2026')
  await page.getByRole('textbox', { name: 'Data de sfârșit', exact: true }).fill('21/12/2026')
  await page.getByRole('button', { name: 'Adaugă perioada' }).click()
  await expect(page.locator('.roster-dialog-status')).toContainText('Turele existente')
  await expect(page.locator('.roster-dialog-status')).toContainText('au rămas neschimbate')
  const addedPeriod = page.locator('.roster-closure-list li').filter({ hasText: '20/12/2026' })
  await addedPeriod.getByRole('button', { name: 'Editează' }).click()
  await page.getByRole('textbox', { name: 'Data de sfârșit', exact: true }).fill('22/12/2026')
  await page.getByRole('button', { name: 'Salvează modificările' }).click()
  await expect(page.locator('.roster-closure-list')).toContainText('22/12/2026')
  await addedPeriod.getByRole('button', { name: 'Elimină' }).click()
  await expect(addedPeriod).toContainText('Elimini această perioadă?')
  await addedPeriod.getByRole('button', { name: 'Confirmă eliminarea' }).click()
  await expect(page.locator('.roster-closure-list')).not.toContainText('20/12/2026')
})

test('captures the scoped roster in light and dark at compact and wide viewports', async ({ page }) => {
  await openRoster(page, true, false, [], async (route) => {
    const month = new URL(route.request().url()).searchParams.get('month') ?? '2026-12'
    const count = new Date(Number(month.slice(0, 4)), Number(month.slice(5, 7)), 0).getDate()
    const calendar = Array.from({ length: count }, (_, index) => {
      const date = `${month}-${String(index + 1).padStart(2, '0')}`
      const weekend = [0, 6].includes(new Date(`${date}T12:00:00`).getDay())
      return { date, classification: weekend ? 'weekend' : 'weekday', underlying_day_class: weekend ? 'weekend_holiday' : 'weekday', is_public_holiday: false, public_holiday_name: null, closure: { is_closed: false }, automatic_generation_allowed: true }
    })
    if (month === '2026-12') {
      calendar[4] = { ...calendar[4], classification: 'public_holiday', is_public_holiday: true, public_holiday_name: 'Sărbătoare de probă' }
      calendar[5] = { ...calendar[5], classification: 'hospital_closure', closure: { is_closed: true, id: 8, start_date: '2026-12-06', end_date: '2026-12-07' } }
    }
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [], meta: { calendar } }) })
  })
  for (const [theme, size, viewport] of [
    ['light', '320', { width: 320, height: 844 }],
    ['light', 'small', { width: 390, height: 844 }],
    ['light', '430', { width: 430, height: 844 }],
    ['light', '768', { width: 768, height: 900 }],
    ['light', '1024', { width: 1024, height: 960 }],
    ['light', 'large', { width: 1440, height: 960 }],
    ['dark', '320', { width: 320, height: 844 }],
    ['dark', 'small', { width: 390, height: 844 }],
    ['dark', '430', { width: 430, height: 844 }],
    ['dark', '768', { width: 768, height: 900 }],
    ['dark', '1024', { width: 1024, height: 960 }],
    ['dark', 'large', { width: 1440, height: 960 }],
  ] as const) {
    await page.setViewportSize(viewport)
    await page.evaluate((value) => { document.documentElement.dataset.theme = value }, theme)
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    if (viewport.width === 320) {
      await expect.poll(() => page.locator('.roster-monthbar h2').evaluate((element) => element.scrollWidth <= element.clientWidth)).toBe(true)
      await expect(page.locator('.roster-today')).toBeVisible()
    }
    const capturePath = size === '320' || size === '430'
      ? resolve('/tmp/p47-responsive-captures', `DS-008.${theme}.${size}.png`)
      : resolve(process.cwd(), `../docs/design/screens/implementation/DS-008.${theme}.${size}.png`)
    if (size === '320' || size === '430') mkdirSync('/tmp/p47-responsive-captures', { recursive: true })
    await page.screenshot({ path: capturePath, fullPage: false })
  }
})
