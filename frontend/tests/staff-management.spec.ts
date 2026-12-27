import { expect, test } from '@playwright/test'
import { mkdirSync } from 'node:fs'
import { resolve } from 'node:path'
import type { EmployeeProfile } from '../src/types'

const directoryFixture: EmployeeProfile[] = [
  {
    id: 1, name: 'Elena Popescu', email: 'elena@example.test', application_role: 'head_nurse',
    shift_premium_eligible: false, professional_role: { id: 1, code: 'asistenta-sefa', name: 'Asistentă șefă' },
    qualifications: [], contracts: [{ id: 11, weekly_hours: '40.00', effective_from: '2026-01-01', effective_to: null }],
  },
  {
    id: 2, name: 'Maria Popescu', email: 'maria@example.test', application_role: 'employee',
    shift_premium_eligible: false, professional_role: { id: 3, code: 'asistent-medical', name: 'Asistent medical' },
    qualifications: [{ id: 1, code: 'head_nurse_substitute', name: 'Înlocuitor asistentă șefă' }], contracts: [],
  },
]
const professionalRoles = [
  { id: 1, code: 'asistenta-sefa', name: 'Asistentă șefă' },
  { id: 3, code: 'asistent-medical', name: 'Asistent medical' },
]
const qualifications = [
  { id: 1, code: 'head_nurse_substitute', name: 'Înlocuitor asistentă șefă' },
  { id: 2, code: 'registrar_substitute', name: 'Înlocuitor registrator' },
]

async function signInAs(page: import('@playwright/test').Page, role: 'head_nurse' | 'head_doctor' | 'admin') {
  let authenticated = false
  const roster = structuredClone(directoryFixture)
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204, headers: { 'set-cookie': 'XSRF-TOKEN=test-token; Path=/; SameSite=Lax' } }))
  await page.route('**/login', async (route) => { authenticated = true; await route.fulfill({ status: 204 }) })
  await page.route('**/api/user', (route) => route.fulfill(authenticated
    ? { status: 200, contentType: 'application/json', body: JSON.stringify({ data: { id: 9, name: 'Elena Popescu', email: 'elena@example.test', application_role: role } }) }
    : { status: 401, contentType: 'application/json', body: JSON.stringify({ message: 'Unauthenticated.' }) }))
  await page.route(/\/api\/employees/, async (route) => {
    if (route.request().url().includes('/contracts')) {
      roster[0].contracts = [
        { id: 11, weekly_hours: '40.00', effective_from: '2026-01-01', effective_to: '2026-06-30' },
        { id: 12, weekly_hours: '32.00', effective_from: '2026-07-01', effective_to: null },
      ]
      await route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ data: { id: 12, weekly_hours: '32.00', effective_from: '2026-07-01', effective_to: null } }) })
      return
    }
    if (route.request().url().endsWith('/password-reset')) { await route.fulfill({ status: 204 }); return }
    if (route.request().url().endsWith('/shift-premium')) {
      const employeeId = Number(route.request().url().split('/').at(-2))
      const index = roster.findIndex((employee) => employee.id === employeeId)
      roster[index].shift_premium_eligible = route.request().postDataJSON().shift_premium_eligible
      await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: roster[index] }) }); return
    }
    if (route.request().method() === 'DELETE') {
      const employeeId = Number(route.request().url().split('/').pop())
      const index = roster.findIndex((employee) => employee.id === employeeId)
      if (index >= 0) roster.splice(index, 1)
      await route.fulfill({ status: 204 }); return
    }
    if (route.request().method() === 'POST') {
      const body = route.request().postDataJSON()
      const professionalRole = professionalRoles.find((item) => item.id === body.professional_role_id)!
      const profile: EmployeeProfile = { id: 30, name: body.name, email: body.email, application_role: professionalRole.code === 'medic-sef' ? 'head_doctor' : professionalRole.code === 'asistenta-sefa' ? 'head_nurse' : 'employee', shift_premium_eligible: false, professional_role: professionalRole, qualifications: qualifications.filter((item) => body.qualification_ids.includes(item.id)), contracts: [] }
      roster.push(profile)
      await route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ data: profile }) }); return
    }
    if (route.request().method() === 'PATCH') {
      const body = route.request().postDataJSON()
      const index = Number(route.request().url().split('/').pop())
      const employeeIndex = roster.findIndex((employee) => employee.id === index)
      const current = roster[employeeIndex]
      const professionalRole = professionalRoles.find((item) => item.id === body.professional_role_id)!
      const profile = { ...current, ...(body.name ? { name: body.name } : {}), ...(body.email ? { email: body.email } : {}), application_role: professionalRole.code === 'medic-sef' ? 'head_doctor' as const : professionalRole.code === 'asistenta-sefa' ? 'head_nurse' as const : 'employee' as const, professional_role: professionalRole, qualifications: qualifications.filter((item) => body.qualification_ids.includes(item.id)) }
      roster[employeeIndex] = profile
      await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: profile }) })
      return
    }
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: roster }) })
  })
  await page.route('**/api/professional-roles', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: professionalRoles }) }))
  await page.route('**/api/qualifications', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: qualifications }) }))
  await page.goto('/')
  await page.getByLabel('Adresă de e-mail').fill(`${role}@spital.ro`)
  await page.getByLabel('Parolă', { exact: true }).fill('parola-test')
  await page.getByRole('button', { name: 'Autentificare' }).click()
  await page.getByRole('link', { name: 'Personal' }).click()
  await expect(page.getByRole('heading', { name: 'Personal', exact: true })).toBeVisible()
}

test('Head Nurse can view, edit and save a staff profile after confirmation', async ({ page }) => {
  await signInAs(page, 'head_nurse')
  const employeeRow = page.getByRole('row', { name: /Elena Popescu/ })
  await expect(employeeRow).toContainText('Asistentă șefă')
  await employeeRow.click()
  await expect(page.locator('.staff-close')).toBeFocused()
  await page.keyboard.press('Escape')
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await expect(employeeRow).toBeFocused()
  await employeeRow.press('Enter')
  await expect(page.getByRole('heading', { name: 'Elena Popescu' })).toBeVisible()
  await expect(page.getByText('Înlocuitori')).toBeVisible()
  await expect(page.getByText('Maria Popescu').last()).toBeVisible()
  await page.getByRole('button', { name: 'Editează', exact: true }).last().click()
  await expect(page.getByLabel('Profesie')).toBeFocused()
  await page.getByLabel('Profesie').selectOption('3')
  await page.getByLabel('Înlocuitor registrator').check()
  await page.getByLabel('Angajat eligibil pentru spor de tură').check()
  await page.getByRole('button', { name: 'Salvează' }).click()
  await expect(page.getByRole('alertdialog')).toContainText('Salvezi modificările?')
  await expect(page.getByRole('button', { name: 'Înapoi la editare' })).toBeFocused()
  await page.keyboard.press('Shift+Tab')
  await expect(page.getByRole('button', { name: 'Confirmă salvarea' })).toBeFocused()
  await page.keyboard.press('Tab')
  await expect(page.getByRole('button', { name: 'Înapoi la editare' })).toBeFocused()
  await page.getByRole('button', { name: 'Confirmă salvarea' }).click()
  await expect(page.getByRole('alertdialog')).toContainText('Modificările au fost salvate')
  await page.getByRole('button', { name: 'Închide' }).click()
  await expect(employeeRow).toBeFocused()
  await expect(page.getByRole('row', { name: /Elena Popescu/ })).toContainText('Asistent medical')
  await expect(page.getByRole('row', { name: /Elena Popescu/ })).toContainText('Înlocuitor registrator')
})

test('Head Doctor sees the directory read-only', async ({ page }) => {
  await signInAs(page, 'head_doctor')
  await expect(page.getByRole('button', { name: 'Editează' })).toHaveCount(0)
  await expect(page.locator('.staff-table tbody tr[tabindex="0"]')).toHaveCount(2)
})

test('Admin Personal keeps employee actions and opens details from the row', async ({ page }) => {
  await signInAs(page, 'admin')
  await expect(page.getByLabel('Filtru profesii')).toBeVisible()
  await expect(page.getByLabel('Filtru rol aplicație')).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Resetează parola' })).toHaveCount(0)
  await expect(page.getByText('Nicio atribuție suplimentară')).toHaveCount(0)
  const employeeRow = page.getByRole('row', { name: /Elena Popescu/ })
  await expect(employeeRow.getByRole('button', { name: 'Editează' })).toBeVisible()
  await expect(employeeRow.getByRole('button', { name: 'Elimină' })).toBeVisible()
  await employeeRow.click()
  await expect(page.getByRole('heading', { name: 'Elena Popescu' })).toBeVisible()
})

test('Admin sees contract hours and confirms contract updates', async ({ page }) => {
  await signInAs(page, 'admin')
  await expect(page.getByRole('columnheader', { name: 'Ore contractate' })).toBeVisible()
  await expect(page.getByText('40 ore / săptămână')).toBeVisible()
  await page.getByRole('button', { name: 'Editează' }).first().click()
  await page.getByLabel('Ore pe săptămână pentru noua perioadă').fill('32')
  await page.getByRole('button', { name: 'Salvează' }).click()
  await expect(page.getByRole('alert')).toContainText('Alege data de la care se aplică noul contract.')
  await page.getByLabel('Valabil de la').fill('2026-07-01')
  await page.getByRole('button', { name: 'Salvează' }).click()
  await page.getByRole('button', { name: 'Confirmă salvarea' }).click()
  await expect(page.getByRole('alertdialog')).toContainText('Modificările au fost salvate')
  await page.getByRole('button', { name: 'Închide' }).click()
  await expect(page.getByRole('row', { name: /Elena Popescu/ })).toContainText('32 ore / săptămână')
})

test('Admin manages identity, derived account role, password reset and logical removal in Conturi', async ({ page }) => {
  await signInAs(page, 'admin')
  await page.getByRole('link', { name: 'Conturi' }).click()
  await expect(page.getByRole('heading', { name: 'Gestionare conturi', exact: true })).toBeVisible()
  await expect(page.getByLabel('Filtru rol aplicație')).toBeVisible()
  await page.getByRole('button', { name: 'Adaugă angajat' }).click()
  await page.getByLabel('Nume complet').last().fill('Ioana Marin')
  await page.getByLabel('Adresă de e-mail pentru autentificare').last().fill('ioana@example.test')
  await page.getByLabel('Profesie').last().selectOption('3')
  await page.getByLabel('Parolă').last().fill('o parola initiala foarte lunga')
  await page.getByLabel('Confirmă parola').last().fill('o parola initiala foarte lunga')
  await page.getByRole('button', { name: 'Creează angajatul și contul' }).click()
  await expect(page.getByRole('row', { name: /Ioana Marin/ })).toContainText('Angajat')
  await page.locator('.staff-account-actions summary').last().click()
  await page.getByRole('button', { name: 'Editează profilul' }).click()
  await page.getByLabel('Nume complet').fill('Ioana Marin Pop')
  await page.getByLabel('Adresă de e-mail pentru autentificare').fill('ioana.pop@example.test')
  await page.getByRole('button', { name: 'Salvează' }).click()
  await page.getByRole('button', { name: 'Confirmă salvarea' }).click()
  await page.getByRole('button', { name: 'Închide' }).click()
  await expect(page.getByRole('row', { name: /Ioana Marin Pop/ })).toContainText('ioana.pop@example.test')
  await page.getByRole('button', { name: 'Resetează parola' }).last().click()
  const resetDialog = page.getByRole('dialog', { name: 'Resetează parola?' })
  await expect(resetDialog).toContainText('Ioana Marin Pop')
  await expect(resetDialog).toContainText('ioana.pop@example.test')
  await expect(resetDialog).toContainText('Angajatul va fi deconectat de pe toate dispozitivele. Comunică-i noua parolă în mod privat.')
  await expect(resetDialog).toContainText('Cel puțin 15 caractere')
  await resetDialog.getByRole('button', { name: 'Arată parola nouă' }).click()
  await expect(page.getByLabel('Parolă nouă')).toHaveAttribute('type', 'text')
  await resetDialog.getByRole('button', { name: 'Ascunde parola nouă' }).click()
  await expect(page.getByLabel('Parolă nouă')).toHaveAttribute('type', 'password')
  await resetDialog.getByRole('button', { name: 'Arată confirmarea parolei' }).click()
  await expect(page.getByLabel('Confirmă parola').last()).toHaveAttribute('type', 'text')
  await resetDialog.getByRole('button', { name: 'Ascunde confirmarea parolei' }).click()
  await expect(page.getByLabel('Confirmă parola').last()).toHaveAttribute('type', 'password')
  await page.getByLabel('Parolă nouă').fill('scurta')
  await expect(resetDialog.getByText('Parola trebuie să aibă cel puțin 15 caractere.')).toBeVisible()
  await page.getByLabel('Parolă nouă').fill('o parola resetata foarte lunga')
  await page.getByLabel('Confirmă parola').last().fill('alta parola diferita')
  await expect(resetDialog.getByText('Parolele nu coincid.')).toBeVisible()
  await page.getByLabel('Confirmă parola').last().fill('o parola resetata foarte lunga')
  await resetDialog.getByRole('button', { name: 'Resetează parola' }).click()
  await page.locator('.staff-account-actions summary').last().click()
  await page.getByRole('button', { name: 'Elimină angajatul' }).click()
  const removalDialog = page.getByRole('alertdialog')
  await expect(removalDialog).toContainText('Dorești să elimini angajatul Ioana Marin Pop din lista personalului? Accesul la aplicație va fi retras, iar istoricul și repartizările existente vor fi păstrate. Această acțiune nu poate fi anulată.')
  await removalDialog.getByRole('button', { name: 'Elimină angajatul' }).click()
  await expect(page.getByRole('row', { name: /Ioana Marin Pop/ })).toHaveCount(0)
})

test('Personal and Conturi fit responsive widths in both themes', async ({ page }) => {
  await signInAs(page, 'admin')
  for (const width of [320, 360, 390, 430, 768, 1024, 1280]) {
    await page.setViewportSize({ width, height: 900 })
    for (const theme of ['light', 'dark'] as const) {
      const currentTheme = (await page.locator('html').getAttribute('data-theme')) === 'dark' ? 'dark' : 'light'
      if (currentTheme !== theme) await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
      if (theme === 'dark') await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
      else await expect(page.locator('html')).not.toHaveAttribute('data-theme', 'dark')

      const personal = page.locator('.staff-page')
      await expect(personal).toBeVisible()
      await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
      const personalBounds = await personal.boundingBox()
      expect(personalBounds).not.toBeNull()
      expect(personalBounds!.x).toBeGreaterThanOrEqual(0)
      expect(personalBounds!.x + personalBounds!.width).toBeLessThanOrEqual(width)
      expect(personalBounds!.width).toBeGreaterThan(width * 0.65)
      const lastEmployee = page.locator('.staff-table tbody tr').last()
      await page.locator('.desktop-main').evaluate((main) => { main.scrollTop = main.scrollHeight })
      if (width <= 639) {
        const [rowBounds, navigationBounds] = await Promise.all([lastEmployee.boundingBox(), page.locator('.mobile-bottom-nav').boundingBox()])
        expect(rowBounds).not.toBeNull()
        expect(navigationBounds).not.toBeNull()
        expect(rowBounds!.y + rowBounds!.height).toBeLessThanOrEqual(navigationBounds!.y)
      }

      await page.getByRole('link', { name: 'Conturi' }).click()
      await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
      const accounts = page.locator('.staff-page')
      const accountBounds = await accounts.boundingBox()
      expect(accountBounds).not.toBeNull()
      expect(accountBounds!.x).toBeGreaterThanOrEqual(0)
      expect(accountBounds!.x + accountBounds!.width).toBeLessThanOrEqual(width)
      expect(accountBounds!.width).toBeGreaterThan(width * 0.65)
      await page.getByRole('button', { name: 'Resetează parola' }).first().click()
      const resetBounds = await page.getByRole('dialog').boundingBox()
      expect(resetBounds).not.toBeNull()
      expect(resetBounds!.x).toBeGreaterThanOrEqual(0)
      expect(resetBounds!.y).toBeGreaterThanOrEqual(0)
      expect(resetBounds!.x + resetBounds!.width).toBeLessThanOrEqual(width)
      expect(resetBounds!.y + resetBounds!.height).toBeLessThanOrEqual(900)
      const [newPasswordBounds, confirmPasswordBounds] = await Promise.all([page.getByLabel('Parolă nouă').boundingBox(), page.getByLabel('Confirmă parola').last().boundingBox()])
      expect(newPasswordBounds).not.toBeNull()
      expect(confirmPasswordBounds).not.toBeNull()
      const dialogWidth = resetBounds!.width
      expect(newPasswordBounds!.width).toBeGreaterThan(dialogWidth * 0.8)
      expect(confirmPasswordBounds!.width).toBeGreaterThan(dialogWidth * 0.8)
      expect(confirmPasswordBounds!.y).toBeGreaterThan(newPasswordBounds!.y)
      await page.getByRole('button', { name: 'Anulează' }).click()
      await page.getByRole('link', { name: 'Personal' }).click()
    }
  }
})

test('captures DS-014 account management and reset dialog across sizes and themes', async ({ page }) => {
  test.setTimeout(120_000)
  await signInAs(page, 'admin')
  await page.getByRole('link', { name: 'Conturi' }).click()
  for (const [size, viewport] of [['320', { width: 320, height: 900 }], ['360', { width: 360, height: 900 }], ['small', { width: 390, height: 900 }], ['430', { width: 430, height: 900 }], ['768', { width: 768, height: 900 }], ['1024', { width: 1024, height: 900 }], ['large', { width: 1280, height: 900 }]] as const) {
    await page.setViewportSize(viewport)
    for (const theme of ['light', 'dark'] as const) {
      const currentTheme = (await page.locator('html').getAttribute('data-theme')) === 'dark' ? 'dark' : 'light'
      if (currentTheme !== theme) await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
      if (theme === 'dark') await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
      else await expect(page.locator('html')).not.toHaveAttribute('data-theme', 'dark')
      const capturePath = size === '320' || size === '430'
        ? resolve('/tmp/p47-responsive-captures', `DS-014.accounts.${theme}.${size}.png`)
        : resolve(process.cwd(), `../docs/design/screens/implementation/DS-014.accounts.${theme}.${size}.png`)
      if (size === '320' || size === '430') mkdirSync('/tmp/p47-responsive-captures', { recursive: true })
      await page.screenshot({ path: capturePath, fullPage: false })
      if (viewport.width === 360 || viewport.width === 1280) {
        await page.getByRole('button', { name: 'Resetează parola' }).first().click()
        await page.screenshot({ path: resolve(process.cwd(), `../docs/design/screens/implementation/DS-014.reset.${theme}.${size}.png`), fullPage: false })
        await page.getByRole('button', { name: 'Anulează' }).click()
      }
    }
  }
})

test('captures DS-007 directory and profile dialogs in light and dark across sizes and themes', async ({ page }) => {
  await signInAs(page, 'admin')
  const screenshot = async (view: 'directory' | 'details' | 'edit' | 'remove', theme: 'light' | 'dark', size: string) => {
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    const capturePath = size === '320' || size === '430'
      ? resolve('/tmp/p47-responsive-captures', `DS-007.${view}.${theme}.${size}.png`)
      : resolve(process.cwd(), `../docs/design/screens/implementation/DS-007.${view}.${theme}.${size}.png`)
    if (size === '320' || size === '430') mkdirSync('/tmp/p47-responsive-captures', { recursive: true })
    await page.screenshot({
      path: capturePath,
      fullPage: false,
    })
  }

  for (const [size, viewport] of [['320', { width: 320, height: 900 }], ['360', { width: 360, height: 900 }], ['small', { width: 390, height: 900 }], ['430', { width: 430, height: 900 }], ['768', { width: 768, height: 900 }], ['1024', { width: 1024, height: 900 }], ['large', { width: 1280, height: 900 }]] as const) {
    await page.setViewportSize(viewport)
    for (const theme of ['light', 'dark'] as const) {
      const currentTheme = (await page.locator('html').getAttribute('data-theme')) === 'dark' ? 'dark' : 'light'
      if (currentTheme !== theme) await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
      if (theme === 'dark') await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
      else await expect(page.locator('html')).not.toHaveAttribute('data-theme', 'dark')
      await screenshot('directory', theme, size)
      if (viewport.width === 360 || viewport.width === 1280) {
        await page.getByRole('row', { name: /Elena Popescu/ }).click()
        await screenshot('details', theme, size)
        await page.getByRole('button', { name: 'Editează', exact: true }).last().click()
        await screenshot('edit', theme, size)
        await page.locator('.staff-close').click()
        await page.getByRole('row', { name: /Elena Popescu/ }).getByRole('button', { name: 'Elimină' }).click()
        await screenshot('remove', theme, size)
        await page.getByRole('button', { name: 'Anulează' }).click()
      }
    }
  }
})
