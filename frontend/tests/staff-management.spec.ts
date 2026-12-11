import { expect, test } from '@playwright/test'
import { resolve } from 'node:path'
import type { EmployeeProfile } from '../src/types'

const directoryFixture: EmployeeProfile[] = [
  {
    id: 1, name: 'Elena Popescu', email: 'elena@example.test',
    professional_role: { id: 1, code: 'asistenta-sefa', name: 'Asistentă șefă' },
    qualifications: [], contracts: [{ id: 11, weekly_hours: '40.00', effective_from: '2026-01-01', effective_to: null }],
  },
  {
    id: 2, name: 'Maria Popescu', email: 'maria@example.test',
    professional_role: { id: 3, code: 'asistent-medical', name: 'Asistent medical' },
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
    if (route.request().method() === 'PATCH') {
      const body = route.request().postDataJSON()
      const profile = { ...roster[0], professional_role: professionalRoles.find((item) => item.id === body.professional_role_id)!, qualifications: qualifications.filter((item) => body.qualification_ids.includes(item.id)) }
      roster[0] = profile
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
  await page.getByRole('button', { name: 'Detalii' }).first().click()
  await expect(page.locator('.staff-close')).toBeFocused()
  await page.keyboard.press('Escape')
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Detalii' }).first()).toBeFocused()
  await page.getByRole('button', { name: 'Detalii' }).first().click()
  await expect(page.getByRole('heading', { name: 'Elena Popescu' })).toBeVisible()
  await expect(page.getByText('Înlocuitori')).toBeVisible()
  await expect(page.getByText('Maria Popescu').last()).toBeVisible()
  await page.getByRole('button', { name: 'Editează', exact: true }).last().click()
  await expect(page.getByLabel('Profesie')).toBeFocused()
  await page.getByLabel('Profesie').selectOption('3')
  await page.getByLabel('Înlocuitor registrator').check()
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
  await expect(page.getByRole('button', { name: 'Detalii' }).first()).toBeFocused()
  await expect(page.getByRole('row', { name: /Elena Popescu/ })).toContainText('Asistent medical')
  await expect(page.getByRole('row', { name: /Elena Popescu/ })).toContainText('Înlocuitor registrator')
})

test('Head Doctor sees the directory read-only', async ({ page }) => {
  await signInAs(page, 'head_doctor')
  await expect(page.getByRole('button', { name: 'Editează' })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Detalii' })).toHaveCount(2)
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

test('captures DS-007 directory and profile dialogs in light and dark at compact and wide sizes', async ({ page }) => {
  await signInAs(page, 'admin')
  const screenshot = async (view: 'directory' | 'details' | 'edit', theme: 'light' | 'dark', size: 'small' | 'large') => {
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    await page.screenshot({
      path: resolve(process.cwd(), `../docs/design/screens/implementation/DS-007.${view}.${theme}.${size}.png`),
      fullPage: false,
    })
  }

  for (const [size, viewport] of [['large', { width: 1280, height: 900 }], ['small', { width: 390, height: 844 }]] as const) {
    await page.setViewportSize(viewport)
    for (const theme of ['light', 'dark'] as const) {
      const currentTheme = (await page.locator('html').getAttribute('data-theme')) === 'dark' ? 'dark' : 'light'
      if (currentTheme !== theme) await page.getByRole('button', { name: 'Schimbă tema' }).first().click()
      if (theme === 'dark') await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')
      else await expect(page.locator('html')).not.toHaveAttribute('data-theme', 'dark')
      await screenshot('directory', theme, size)
      await page.getByRole('button', { name: 'Detalii' }).first().click()
      await screenshot('details', theme, size)
      await page.getByRole('button', { name: 'Editează', exact: true }).last().click()
      await screenshot('edit', theme, size)
      await page.locator('.staff-close').click()
    }
  }
})
