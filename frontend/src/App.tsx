import { useCallback, useEffect, useState, type FormEvent } from 'react'
import StaffDirectory from './StaffDirectory'
import RosterPlanning from './RosterPlanning'
import ShiftMarketplace from './ShiftMarketplace'
import EmployeeCalendar from './EmployeeCalendar'
import AdminDashboard from './AdminDashboard'
import HeadDoctorDashboard from './HeadDoctorDashboard'
import EmployeeDashboard from './EmployeeDashboard'
import HeadNurseDashboard from './HeadNurseDashboard'
import AttendanceReview from './AttendanceReview'
import MonthlyPayrollReport from './MonthlyPayrollReport'
import './admin-dashboard.css'
import type { ApplicationRole } from './types'

type Role = ApplicationRole
type User = { id: number; employeeId: number | null; name: string; email: string; role: Role }
type CurrentUserResponse = { data: { id: number; employee_id?: number | null; name: string; email: string; application_role: Role } }

const navigation: Record<Role, string[]> = {
  employee: ['Acasă', 'Calendar', 'Schimburi'],
  head_nurse: ['Panou', 'Calendar', 'Planificare', 'Personal', 'Schimburi', 'Prezență', 'Pontaj lunar'],
  head_doctor: ['Panou', 'Graficul secției', 'Personal', 'Pontaj lunar'],
  admin: ['Panou', 'Personal', 'Conturi'],
}
const roleNames: Record<Role, string> = {
  employee: 'Angajat',
  head_nurse: 'Asistentă șefă',
  head_doctor: 'Medic șef',
  admin: 'Administrator',
}
const applicationPath = (role: Role) => `/app/${role}`

async function readCurrentUser(response: Response): Promise<User> {
  const { data } = await response.json() as CurrentUserResponse
  let employeeId = data.employee_id ?? null
  if (employeeId === null && (data.application_role === 'employee' || data.application_role === 'head_nurse')) {
    const context = await fetch('/api/marketplace/context', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    if (context.ok) employeeId = (await context.json() as { data: { employee_id: number | null } }).data.employee_id
  }
  return { id: data.id, employeeId, name: data.name, email: data.email, role: data.application_role }
}

function readCookie(name: string) {
  return document.cookie.split('; ').find((cookie) => cookie.startsWith(`${name}=`))?.split('=').slice(1).join('=')
}

async function csrfHeaders(): Promise<Record<string, string>> {
  await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
  const token = readCookie('XSRF-TOKEN')
  return token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}
}

function ThemeButton({ onClick }: { onClick: () => void }) {
  const [dark, setDark] = useState(document.documentElement.dataset.theme === 'dark')
  const toggle = () => {
    setDark((current) => {
      const next = !current
      document.documentElement.dataset.theme = next ? 'dark' : 'light'
      localStorage.setItem('theme', next ? 'dark' : 'light')
      return next
    })
    onClick()
  }
  return <button className="icon-button theme-button" type="button" aria-label="Schimbă tema" aria-pressed={dark} onClick={toggle}>
    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/></svg>
  </button>
}

function NavigationIcon({ label }: { label: string }) {
  return <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
    {label === 'Acasă' ? <path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-6v-7h-4v7H4a1 1 0 0 1-1-1z"/> : null}
    {label === 'Calendar' || label === 'Planificare' || label === 'Graficul secției' ? <><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M7 2v4m10-4v4M3 9h18"/>{label === 'Planificare' ? <path d="M7 13h3m-3 4h6"/> : null}</> : null}
    {label === 'Personal' ? <><circle cx="9" cy="8" r="3"/><path d="M3 20v-1a6 6 0 0 1 12 0v1m1-14a3 3 0 0 1 0 6m2 3a5 5 0 0 1 3 5v1"/></> : null}
    {label === 'Schimburi' ? <><path d="M4 5h16M4 12h16M4 19h16"/><circle cx="8" cy="5" r="2" fill="currentColor"/><circle cx="16" cy="12" r="2" fill="currentColor"/><circle cx="10" cy="19" r="2" fill="currentColor"/></> : null}
    {label === 'Prezență' ? <path d="M4 19V5m0 14h16M8 15l3-4 3 2 5-7"/> : null}
    {label === 'Pontaj lunar' ? <><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18m-13 5h4"/></> : null}
    {label === 'Conturi' ? <><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8m-8 4h8m-8 4h5"/></> : null}
    {label === 'Panou' ? <><rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="5" rx="1"/><rect x="13" y="10" width="8" height="11" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/></> : null}
  </svg>
}

function SignIn({ onSignedIn }: { onSignedIn: (user: User) => void }) {
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState(false)
  const [busy, setBusy] = useState(false)
  const [showPassword, setShowPassword] = useState(false)

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setBusy(true)
    setError(false)
    try {
      const headers = await csrfHeaders()
      const response = await fetch('/login', {
        method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...headers },
        body: JSON.stringify({ email, password }),
      })
      if (!response.ok) throw new Error('Sign-in failed')
      const userResponse = await fetch('/api/user', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      if (!userResponse.ok) throw new Error('Session could not be loaded')
      onSignedIn(await readCurrentUser(userResponse))
    } catch {
      setError(true)
    } finally {
      setBusy(false)
    }
  }

  return <main className="sign-in-page">
    <section className="auth-card" aria-label="Autentificare Grafic Smart">
      <aside className="brand-panel" aria-label="Planificarea turelor, într-un singur loc">
        <p className="brand-name">Grafic Smart</p>
        <div className="calendar-wrap" aria-hidden="true"><div className="calendar-card">
          <strong>Planificarea turelor</strong><div className="calendar-grid">{'L M M J V S D'.split(' ').map((day, index) => <span className="weekday" key={`${day}-${index}`}>{day}</span>)}{Array.from({ length: 30 }, (_, index) => <span className={index === 0 || index === 4 || index === 8 || index === 12 || index === 15 ? 'day marked' : 'day'} key={index}>{index + 1}</span>)}</div>
        </div><div className="calendar-status"><span className="status-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round"><path d="m5 12 4 4L19 6"/></svg></span><span>Ture organizate</span></div></div>
        <p className="promo">Planificarea turelor,<br/><strong>într-un singur loc</strong></p>
      </aside>
      <div className="form-panel">
        <div className="panel-top"><ThemeButton onClick={() => undefined}/></div>
        <div className="form-content">
          <p className="mobile-brand">Grafic <strong>Smart</strong></p>
          <h1>Bine ai venit!</h1>
          <p className="intro">Autentifică-te în contul tău.</p>
          <form onSubmit={submit}>
            <div className="fields">
              <label className="field"><span className="field-label">Adresă de e-mail</span><input className="text-input" name="email" type="email" autoComplete="username" placeholder="nume@spital.ro" value={email} onChange={(event) => setEmail(event.target.value)} required aria-invalid={error}/></label>
              <label className="field"><span className="field-label">Parolă</span><span className="input-wrap"><input className="text-input password-input" name="password" type={showPassword ? 'text' : 'password'} autoComplete="current-password" placeholder="Introdu parola" value={password} onChange={(event) => setPassword(event.target.value)} required aria-invalid={error}/><button className="password-toggle" type="button" aria-label={showPassword ? 'Ascunde parola' : 'Afișează parola'} aria-pressed={showPassword} onClick={() => setShowPassword((value) => !value)}><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8"><path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="3"/></svg></button></span></label>
            </div>
            {error && <p className="feedback error" role="alert"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v5m0 3h.01"/></svg><span>Datele de autentificare nu sunt corecte. Verifică adresa de e-mail și parola și încearcă din nou.</span></p>}
            <button className="submit" type="submit" disabled={busy}>{busy && <span className="spinner" aria-hidden="true"/>}{busy ? 'Se verifică datele…' : 'Autentificare'}</button>
          </form>
          <p className="help">Ai nevoie de ajutor? <a href="mailto:administrator@grafic-smart.ro">Contactează administratorul.</a></p>
        </div>
        <footer className="footer">© Grafic Smart</footer>
      </div>
    </section>
  </main>
}

function ApplicationShell({ user, onLogout }: { user: User; onLogout: () => void }) {
  const [collapsed, setCollapsed] = useState(false)
  const [activePage, setActivePage] = useState(navigation[user.role][0])
  const [openCreateOnConturi, setOpenCreateOnConturi] = useState(false)
  const [replacementFocus, setReplacementFocus] = useState<{ absenceId: number; assignmentId: number } | null>(null)
  const acknowledgeCreateDialog = useCallback(() => setOpenCreateOnConturi(false), [])
  const items = navigation[user.role]
  const mobileItems = user.role === 'head_nurse' ? [items[0], items[1], items[2], items[5], items[6]] : user.role === 'head_doctor' ? [items[0], items[1], items[3]] : items.slice(0, 3)
  const initials = user.name.split(' ').map((part) => part[0]).slice(0, 2).join('').toLocaleUpperCase('ro')
  return <div className={`application-shell${collapsed ? ' is-collapsed' : ''}`}>
    <header className="desktop-header"><div className="header-brand"><span className="product-name">Grafic Smart</span><span className="header-divider"/><span className="department-name">Secția de chirurgie</span></div><div className="header-actions"><ThemeButton onClick={() => undefined}/><button className="icon-button" type="button" aria-label="Notificări"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12h4"/></svg></button><details className="account-menu"><summary className="icon-button account-avatar" aria-label={`Contul meu, ${user.name}`}><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><circle cx="12" cy="8" r="4"/><path d="M5 21v-2a7 7 0 0 1 14 0v2"/></svg></summary><div className="account-popover"><div className="popover-identity"><span className="avatar" aria-hidden="true">{initials}</span><div className="account-copy"><div className="account-name">{user.name}</div><div className="account-role">{roleNames[user.role]}</div></div></div><button className="popover-action" type="button" aria-label="Schimbă tema din meniul contului" onClick={() => { document.querySelector<HTMLButtonElement>('.header-actions [aria-label="Schimbă tema"]')?.click() }}>Schimbă tema</button><button className="popover-action" type="button" onClick={onLogout}>Deconectare</button></div></details></div></header>
    <div className="desktop-workspace">
      <aside className="desktop-sidebar" aria-label="Navigare principală"><div className="sidebar-menu-heading"><span>MENIU</span><button className="icon-button collapse-button" type="button" aria-label={collapsed ? 'Extinde meniul' : 'Restrânge meniul'} aria-expanded={!collapsed} aria-controls="role-navigation" onClick={() => setCollapsed((value) => !value)}><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">{collapsed ? <><path d="m8 5 7 7-7 7"/><path d="m14 5 7 7-7 7"/></> : <><path d="m16 5-7 7 7 7"/><path d="m10 5-7 7 7 7"/></>}</svg></button></div>
        <nav className="sidebar-nav" id="role-navigation" aria-label="Navigare principală">{items.map((item) => <a className="nav-link" href="#" key={item} aria-label={item} aria-current={activePage === item ? 'page' : undefined} onClick={(event) => { event.preventDefault(); setActivePage(item) }}><span className="nav-glyph"><NavigationIcon label={item}/></span><span className="nav-text">{item}</span></a>)}</nav>
        <div className="sidebar-spacer"/><div className="sidebar-account"><span className="avatar" aria-hidden="true">{initials}</span><div className="account-copy"><div className="account-name" title={user.name}>{user.name}</div><div className="account-role">{roleNames[user.role]}</div></div></div><button className="sidebar-logout" type="button" onClick={onLogout}><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg><span className="logout-label">Deconectare</span></button>
      </aside>
      <main className="desktop-main" aria-label="Conținut principal">{activePage === navigation[user.role][0] && user.role === 'employee' ? <EmployeeDashboard user={user}/> : null}{activePage === navigation[user.role][0] && user.role === 'head_nurse' ? <HeadNurseDashboard user={user} onOpenReplacementDecision={(focus) => { setReplacementFocus(focus); setActivePage('Schimburi') }}/> : null}{activePage === navigation[user.role][0] && user.role === 'admin' ? <AdminDashboard name={user.name} onNavigate={(page) => { if (page === 'Conturi') setOpenCreateOnConturi(true); setActivePage(page) }}/> : null}{activePage === navigation[user.role][0] && user.role === 'head_doctor' ? <HeadDoctorDashboard name={user.name} onNavigate={setActivePage}/> : null}{activePage === 'Calendar' && (user.role === 'employee' || user.role === 'head_nurse') ? <EmployeeCalendar user={user}/> : null}{activePage === 'Graficul secției' && user.role === 'head_doctor' ? <EmployeeCalendar user={user}/> : null}{(activePage === 'Personal' && user.role !== 'employee') || (activePage === 'Conturi' && user.role === 'admin') ? <StaffDirectory role={user.role} mode={activePage === 'Conturi' ? 'accounts' : 'staff'} openCreateOnMount={user.role === 'admin' && openCreateOnConturi} onCreateDialogOpened={acknowledgeCreateDialog}/> : null}{activePage === 'Planificare' && user.role === 'head_nurse' ? <RosterPlanning/> : null}{activePage === 'Schimburi' && (user.role === 'employee' || user.role === 'head_nurse') ? <ShiftMarketplace user={user} replacementFocus={replacementFocus} onReplacementFocusHandled={() => setReplacementFocus(null)}/> : null}{activePage === 'Prezență' && user.role === 'head_nurse' ? <AttendanceReview/> : null}{activePage === 'Pontaj lunar' && (user.role === 'head_nurse' || user.role === 'head_doctor') ? <MonthlyPayrollReport role={user.role}/> : null}<footer className="desktop-footer">© 2026 Grafic Smart.</footer></main>
      <nav className="mobile-bottom-nav" aria-label="Navigare pe mobil" style={{ gridTemplateColumns: `repeat(${mobileItems.length}, minmax(0, 1fr))` }}>{mobileItems.map((item) => <a className="mobile-nav-link" href="#" key={item} aria-label={item} aria-current={activePage === item ? 'page' : undefined} onClick={(event) => { event.preventDefault(); setActivePage(item) }}><span className="mobile-nav-icon"><NavigationIcon label={item}/></span><span>{item}</span></a>)}</nav>
    </div>
    <button className="mobile-logout" type="button" onClick={onLogout}>Deconectare</button>
  </div>
}

function App() {
  const [user, setUser] = useState<User | null>(null)
  const [checking, setChecking] = useState(true)
  function signIn(user: User) {
    setUser(user)
    window.history.replaceState(null, '', applicationPath(user.role))
  }
  useEffect(() => {
    const savedTheme = localStorage.getItem('theme')
    if (savedTheme === 'light' || savedTheme === 'dark') document.documentElement.dataset.theme = savedTheme
    fetch('/api/user', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(async (response) => {
        if (!response.ok) {
          window.history.replaceState(null, '', '/')
          return
        }
        const authenticatedUser = await readCurrentUser(response)
        setUser(authenticatedUser)
        window.history.replaceState(null, '', applicationPath(authenticatedUser.role))
      })
      .catch(() => { window.history.replaceState(null, '', '/') })
      .finally(() => setChecking(false))
  }, [])
  async function logout() {
    const headers = await csrfHeaders()
    await fetch('/logout', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', ...headers } })
    setUser(null)
    window.history.replaceState(null, '', '/')
  }
  if (checking) return <main className="app-loading" aria-live="polite">Se încarcă…</main>
  return user ? <ApplicationShell user={user} onLogout={() => void logout()}/> : <SignIn onSignedIn={signIn}/>
}

export default App
