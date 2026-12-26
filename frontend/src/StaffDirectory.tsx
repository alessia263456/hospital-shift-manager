import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent } from 'react'
import { Eye, EyeOff } from 'lucide-react'
import type { ApplicationRole, EmployeeProfile, ProfessionalRole, Qualification } from './types'

type Props = { role: ApplicationRole; mode?: 'staff' | 'accounts'; openCreateOnMount?: boolean; onCreateDialogOpened?: () => void }
type Dialog = { kind: 'edit' | 'details' | 'reset' | 'remove'; employee: EmployeeProfile } | { kind: 'confirm'; employee: EmployeeProfile } | { kind: 'create' | 'bulk' | 'bulk-confirm' } | { kind: 'success'; employee: EmployeeProfile } | { kind: 'bulk-success'; updatedEmployees: number } | null
type BulkAssignment = { employee_id: number; qualification_ids: number[] }

function StaffDirectory({ role, mode = 'staff', openCreateOnMount = false, onCreateDialogOpened }: Props) {
  const [employees, setEmployees] = useState<EmployeeProfile[]>([])
  const [roles, setRoles] = useState<ProfessionalRole[]>([])
  const [qualifications, setQualifications] = useState<Qualification[]>([])
  const [search, setSearch] = useState('')
  const [professionFilter, setProfessionFilter] = useState('')
  const [applicationRoleFilter, setApplicationRoleFilter] = useState('')
  const [dialog, setDialog] = useState<Dialog>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [saving, setSaving] = useState(false)
  const [dialogError, setDialogError] = useState('')
  const [editorRoleId, setEditorRoleId] = useState('')
  const [editorQualificationIds, setEditorQualificationIds] = useState<number[]>([])
  const [editorPremiumEligible, setEditorPremiumEligible] = useState(false)
  const [bulkQualificationIds, setBulkQualificationIds] = useState<Record<number, number[]>>({})
  const [bulkSelections, setBulkSelections] = useState<Record<number, string>>({})
  const [contractHours, setContractHours] = useState('')
  const [contractStart, setContractStart] = useState('')
  const [editorName, setEditorName] = useState('')
  const [editorEmail, setEditorEmail] = useState('')
  const [newPassword, setNewPassword] = useState('')
  const [confirmPassword, setConfirmPassword] = useState('')
  const [showNewPassword, setShowNewPassword] = useState(false)
  const [showConfirmPassword, setShowConfirmPassword] = useState(false)
  const dialogOpener = useRef<{ employeeId?: number; action?: 'edit' | 'details'; element: HTMLElement | null } | null>(null)
  const bulkDialogOpener = useRef<HTMLElement | null>(null)
  const canEdit = role === 'admin' || role === 'head_nurse'
  const isAdmin = role === 'admin'

  async function fetchDirectory() {
      const headers = { Accept: 'application/json' }
      const [staffResponse, rolesResponse, qualificationsResponse] = await Promise.all([
        fetch('/api/employees', { credentials: 'same-origin', headers }),
        fetch('/api/professional-roles', { credentials: 'same-origin', headers }),
        fetch('/api/qualifications', { credentials: 'same-origin', headers }),
      ])
      if (!staffResponse.ok || !rolesResponse.ok || !qualificationsResponse.ok) throw new Error('Datele personalului nu au putut fi încărcate.')
      const [staffData, roleData, qualificationData] = await Promise.all([staffResponse.json(), rolesResponse.json(), qualificationsResponse.json()])
      setEmployees(staffData.data as EmployeeProfile[])
      setRoles(roleData.data as ProfessionalRole[])
      setQualifications(qualificationData.data as Qualification[])
  }

  async function load() {
    setLoading(true)
    setError('')
    try {
      await fetchDirectory()
    } catch (loadError) {
      setError(loadError instanceof Error ? loadError.message : 'Datele personalului nu au putut fi încărcate.')
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    let active = true
    void (async () => {
      try {
        await fetchDirectory()
      } catch (loadError) {
        if (active) setError(loadError instanceof Error ? loadError.message : 'Datele personalului nu au putut fi încărcate.')
      } finally {
        if (active) setLoading(false)
      }
    })()
    return () => { active = false }
  }, [])

  useEffect(() => {
    if (!dialog) {
      const opener = dialogOpener.current
      const refreshedOpener = opener?.employeeId && opener.action ? document.querySelector<HTMLElement>(`[data-staff-employee-id="${opener.employeeId}"][data-staff-action="${opener.action}"]`) : null
      ;(refreshedOpener ?? opener?.element ?? bulkDialogOpener.current)?.focus()
      dialogOpener.current = null
      bulkDialogOpener.current = null
      return
    }
    const activeDialog = document.querySelector<HTMLElement>('.staff-dialog[role="dialog"], .staff-dialog[role="alertdialog"]')
    const focusable = () => [...(activeDialog?.querySelectorAll<HTMLElement>('button:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])') ?? [])]
    const initialFocus = activeDialog?.querySelector<HTMLElement>('[data-dialog-autofocus]') ?? focusable()[0]
    initialFocus?.focus()
    const keepFocusInDialog = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        event.preventDefault()
        if (!saving) setDialog(null)
      }
      if (event.key === 'Tab') {
        const elements = focusable()
        if (!elements.length) return
        const first = elements[0]
        const last = elements[elements.length - 1]
        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault()
          last.focus()
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault()
          first.focus()
        }
      }
    }
    document.addEventListener('keydown', keepFocusInDialog)
    return () => document.removeEventListener('keydown', keepFocusInDialog)
  }, [dialog, saving])

  const visibleEmployees = useMemo(() => {
    const query = search.trim().toLocaleLowerCase('ro')
    return employees.filter((employee) => {
      const matchesSearch = `${employee.name} ${employee.email}`.toLocaleLowerCase('ro').includes(query)
      const matchesProfession = !professionFilter || String(employee.professional_role.id) === professionFilter
      return matchesSearch && matchesProfession && (!applicationRoleFilter || employee.application_role === applicationRoleFilter)
    })
  }, [applicationRoleFilter, employees, professionFilter, search])

  const bulkAssignments = useMemo<BulkAssignment[]>(() => employees.flatMap((employee) => {
    const qualificationIds = bulkQualificationIds[employee.id] ?? employee.qualifications.map((item) => item.id)
    const currentIds = employee.qualifications.map((item) => item.id)
    if (qualificationIds.length === currentIds.length && qualificationIds.every((id) => currentIds.includes(id))) return []
    return [{ employee_id: employee.id, qualification_ids: qualificationIds }]
  }), [employees, bulkQualificationIds])

  function openEdit(employee: EmployeeProfile) {
    if (!dialog) dialogOpener.current = { employeeId: employee.id, action: 'edit', element: document.activeElement instanceof HTMLElement ? document.activeElement : null }
    setEditorRoleId(String(employee.professional_role.id))
    setEditorName(employee.name)
    setEditorEmail(employee.email)
    setEditorQualificationIds(employee.qualifications.map((item) => item.id))
    setEditorPremiumEligible(employee.shift_premium_eligible)
    setContractHours('')
    setContractStart('')
    setDialogError('')
    setDialog({ kind: 'edit', employee })
  }

  const openCreate = useCallback(() => {
    setEditorName(''); setEditorEmail(''); setEditorRoleId(''); setEditorQualificationIds([])
    setNewPassword(''); setConfirmPassword(''); setContractHours(''); setContractStart(''); setDialogError('')
    setDialog({ kind: 'create' })
  }, [])

  useEffect(() => {
    if (!openCreateOnMount) return
    openCreate()
    onCreateDialogOpened?.()
  }, [onCreateDialogOpened, openCreate, openCreateOnMount])

  async function submitAccountAction(kind: 'create' | 'reset' | 'remove', employee?: EmployeeProfile) {
    if (kind === 'remove' && !employee) return
    setSaving(true); setDialogError('')
    try {
      const csrf = await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
      const token = decodeURIComponent(document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '')
      const headers: Record<string, string> = { Accept: 'application/json', 'Content-Type': 'application/json' }
      if (token) headers['X-XSRF-TOKEN'] = token
      if (!csrf.ok) throw new Error('Sesiunea nu a putut fi verificată. Reîncarcă pagina și încearcă din nou.')
      const url = kind === 'create' ? '/api/employees' : `/api/employees/${employee?.id}${kind === 'reset' ? '/password-reset' : ''}`
      const response = await fetch(url, { method: kind === 'remove' ? 'DELETE' : 'POST', credentials: 'same-origin', headers,
        body: kind === 'create' ? JSON.stringify({ name: editorName, email: editorEmail, professional_role_id: Number(editorRoleId), qualification_ids: editorQualificationIds, password: newPassword, password_confirmation: confirmPassword, ...(contractHours && contractStart ? { weekly_hours: contractHours, effective_from: contractStart } : {}) }) : kind === 'reset' ? JSON.stringify({ password: newPassword, password_confirmation: confirmPassword }) : undefined })
      if (!response.ok) {
        if (response.status === 422) throw new Error('Verifică datele introduse, unicitatea adresei și cerințele parolei (minimum 15 caractere).')
        if (response.status === 409) throw new Error('Operația ar elimina ultimul lider activ sau primul Medic șef este administrat de administratorul serverului.')
        throw new Error(kind === 'remove' ? 'Angajatul nu a putut fi eliminat.' : 'Datele contului nu au putut fi salvate.')
      }
      await load()
      setDialog(null); setNewPassword(''); setConfirmPassword('')
    } catch (actionError) { setDialogError(actionError instanceof Error ? actionError.message : 'Operația nu a putut fi finalizată.') }
    finally { setSaving(false) }
  }

  function openDetails(employee: EmployeeProfile) {
    dialogOpener.current = { employeeId: employee.id, action: 'details', element: document.activeElement instanceof HTMLElement ? document.activeElement : null }
    setDialog({ kind: 'details', employee })
  }

  function openBulkEditor() {
    bulkDialogOpener.current = document.activeElement instanceof HTMLElement ? document.activeElement : null
    setBulkQualificationIds(Object.fromEntries(employees.map((employee) => [employee.id, employee.qualifications.map((item) => item.id)])))
    setBulkSelections({})
    setDialogError('')
    setDialog({ kind: 'bulk' })
  }

  function addBulkQualification(qualificationId: number) {
    const employeeId = Number(bulkSelections[qualificationId])
    if (!employeeId) return
    setBulkQualificationIds((current) => ({
      ...current,
      [employeeId]: [...new Set([...(current[employeeId] ?? []), qualificationId])],
    }))
    setBulkSelections((current) => ({ ...current, [qualificationId]: '' }))
  }

  function removeBulkQualification(employeeId: number, qualificationId: number) {
    setBulkQualificationIds((current) => ({
      ...current,
      [employeeId]: (current[employeeId] ?? []).filter((id) => id !== qualificationId),
    }))
  }

  async function saveBulkQualifications() {
    if (dialog?.kind !== 'bulk-confirm' || !bulkAssignments.length) return
    setSaving(true)
    setDialogError('')
    try {
      const csrf = await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
      const token = decodeURIComponent(document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '')
      const headers: Record<string, string> = { Accept: 'application/json', 'Content-Type': 'application/json' }
      if (token) headers['X-XSRF-TOKEN'] = token
      if (!csrf.ok) throw new Error('Sesiunea nu a putut fi verificată. Reîncarcă pagina și încearcă din nou.')
      const response = await fetch('/api/employee-qualifications', {
        method: 'PATCH', credentials: 'same-origin', headers,
        body: JSON.stringify({ assignments: bulkAssignments }),
      })
      if (!response.ok) throw new Error(response.status === 422 ? 'Verifică angajații și atribuțiile selectate.' : 'Atribuțiile suplimentare nu au putut fi salvate.')
      const saved = await response.json() as { data: BulkAssignment[] }
      const savedByEmployee = new Map(saved.data.map((assignment) => [assignment.employee_id, assignment.qualification_ids] as const))
      setEmployees((current) => current.map((employee) => {
        const qualificationIds = savedByEmployee.get(employee.id)
        return qualificationIds ? { ...employee, qualifications: qualifications.filter((item) => qualificationIds.includes(item.id)) } : employee
      }))
      setDialog({ kind: 'bulk-success', updatedEmployees: saved.data.length })
    } catch (saveError) {
      setDialogError(saveError instanceof Error ? saveError.message : 'Atribuțiile suplimentare nu au putut fi salvate.')
      setDialog({ kind: 'bulk' })
    } finally {
      setSaving(false)
    }
  }

  async function save(event?: FormEvent) {
    event?.preventDefault()
    if (!dialog || dialog.kind !== 'confirm') return
    const employee = dialog.employee
    setSaving(true)
    setError('')
    try {
      const csrf = await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
      const token = decodeURIComponent(document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '')
      const headers: Record<string, string> = { Accept: 'application/json', 'Content-Type': 'application/json' }
      if (token) headers['X-XSRF-TOKEN'] = token
      if (!csrf.ok) throw new Error('Sesiunea nu a putut fi verificată. Reîncarcă pagina și încearcă din nou.')
      const profileResponse = await fetch(`/api/employees/${employee.id}`, {
        method: 'PATCH', credentials: 'same-origin', headers,
        body: JSON.stringify({ name: isAdmin ? editorName : undefined, email: isAdmin ? editorEmail : undefined, professional_role_id: Number(editorRoleId), qualification_ids: editorQualificationIds }),
      })
      if (!profileResponse.ok) throw new Error(profileResponse.status === 422 ? 'Verifică profesia și atribuțiile selectate.' : 'Modificările profilului nu au putut fi salvate.')
      let profile = (await profileResponse.json()).data as EmployeeProfile
      if (role === 'head_nurse' && editorPremiumEligible !== employee.shift_premium_eligible) {
        const premiumResponse = await fetch(`/api/employees/${employee.id}/shift-premium`, { method: 'PATCH', credentials: 'same-origin', headers, body: JSON.stringify({ shift_premium_eligible: editorPremiumEligible }) })
        if (!premiumResponse.ok) throw new Error('Eligibilitatea pentru sporul de tură nu a putut fi salvată.')
        profile = (await premiumResponse.json()).data as EmployeeProfile
      }
      if (isAdmin && contractHours && contractStart) {
        const contractResponse = await fetch(`/api/employees/${employee.id}/contracts`, {
          method: 'POST', credentials: 'same-origin', headers,
          body: JSON.stringify({ weekly_hours: contractHours, effective_from: contractStart }),
        })
        if (!contractResponse.ok) throw new Error(contractResponse.status === 422 ? 'Verifică orele săptămânale și data de început a contractului.' : 'Orele contractuale nu au putut fi salvate.')
      }
      await load()
      setDialog({ kind: 'success', employee: profile })
    } catch (saveError) {
      setError(saveError instanceof Error ? saveError.message : 'Modificările nu au putut fi salvate.')
      setDialogError(saveError instanceof Error ? saveError.message : 'Modificările nu au putut fi salvate.')
      setDialog({ kind: 'edit', employee })
    } finally {
      setSaving(false)
    }
  }

  const toggleQualification = (id: number) => setEditorQualificationIds((current) => current.includes(id) ? current.filter((value) => value !== id) : [...current, id])
  const currentContract = (employee: EmployeeProfile) => employee.contracts.find((item) => item.effective_to === null)
  const replacementCode = (employee: EmployeeProfile) => employee.professional_role.code === 'asistenta-sefa' ? 'head_nurse_substitute' : employee.professional_role.code === 'registrator' ? 'registrar_substitute' : null

  return <section className={`staff-page${mode === 'accounts' ? ' staff-page--accounts' : ''}`} aria-labelledby="staff-title">
    <div className="staff-heading"><div><p className="staff-eyebrow">Administrare</p><h1 id="staff-title">{mode === 'accounts' ? 'Gestionare conturi' : 'Personal'}</h1><p className="staff-intro">{mode === 'accounts' ? 'Gestionează parolele conturilor active ale personalului.' : 'Consultă și administrează conturile, profesiile și atribuțiile suplimentare.'}</p></div>{canEdit && <div className="staff-heading-actions">{isAdmin && <button className="staff-button staff-button-primary" type="button" onClick={openCreate}>Adaugă angajat</button>}{mode !== 'accounts' && <button className="staff-button staff-button-secondary" data-staff-action="bulk" type="button" onClick={openBulkEditor}><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><circle cx="12" cy="8" r="3"/><path d="M5 20a7 7 0 0 1 14 0M19 3v5m-2.5-2.5h5"/></svg>Gestionare atribuții suplimentare</button>}</div>}</div>
    <div className="staff-toolbar"><label className="staff-search"><span>{mode === 'accounts' ? 'Caută după nume sau e-mail' : 'Caută angajați'}</span><input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Caută după nume sau e-mail..." type="search"/></label>{mode !== 'accounts' && <label className="staff-profession-filter"><span>Profesie</span><select aria-label="Filtru profesii" value={professionFilter} onChange={(event) => setProfessionFilter(event.target.value)}><option value="">Toate profesiile</option>{roles.map((item) => <option value={item.id} key={item.id}>{item.name}</option>)}</select></label>}{isAdmin && mode === 'accounts' && <label className="staff-profession-filter"><span>Rol în aplicație</span><select aria-label="Filtru rol aplicație" value={applicationRoleFilter} onChange={(event) => setApplicationRoleFilter(event.target.value)}><option value="">Toate rolurile</option><option value="employee">Angajat</option><option value="head_nurse">Asistentă șefă</option><option value="head_doctor">Medic șef</option></select></label>}{mode !== 'accounts' && <span className="staff-count">{visibleEmployees.length} angajați</span>}</div>
    {error && <div className="staff-alert" role="alert">{error}</div>}
    {loading ? <div className="staff-state" aria-live="polite">Se încarcă personalul…</div> : visibleEmployees.length === 0 ? <div className="staff-state"><strong>{employees.length === 0 ? 'Nu există angajați înregistrați' : 'Nu au fost găsiți angajați'}</strong><span>{employees.length === 0 ? 'Angajații vor apărea aici după înregistrare.' : 'Încearcă alt nume, e-mail sau profesie.'}</span></div> : <div className="staff-table-wrap"><table className="staff-table"><thead><tr>{mode === 'accounts' ? <><th>Nume și e-mail</th><th>Rol în aplicație</th></> : <><th>Angajat</th><th>Profesie și atribuții suplimentare</th>{isAdmin && <th>Ore contractate</th>}</>}<th>Acțiuni</th></tr></thead><tbody>{visibleEmployees.map((employee) => <tr key={employee.id} data-staff-employee-id={mode === 'staff' ? employee.id : undefined} data-staff-action={mode === 'staff' ? 'details' : undefined} tabIndex={mode === 'staff' ? 0 : undefined} onClick={(event) => { if (mode === 'staff' && !(event.target as HTMLElement).closest('button')) openDetails(employee) }} onKeyDown={(event) => { if (mode === 'staff' && event.target === event.currentTarget && (event.key === 'Enter' || event.key === ' ')) { event.preventDefault(); openDetails(employee) } }}>
      <td><div className="staff-person"><span className="staff-avatar" aria-hidden="true">{employee.name.split(' ').map((part) => part[0]).slice(0, 2).join('').toLocaleUpperCase('ro')}</span><span><strong>{employee.name}</strong><small>{employee.email}</small></span></div></td>
      {mode === 'accounts' ? <td data-label="Rol în aplicație"><span className="staff-chip">{({ employee: 'Angajat', head_nurse: 'Asistentă șefă', head_doctor: 'Medic șef', admin: 'Administrator' } satisfies Record<ApplicationRole, string>)[employee.application_role]}</span></td> : <td data-label="Profesie și atribuții suplimentare"><strong>{employee.professional_role.name}</strong>{isAdmin && <div className="staff-muted">{({ employee: 'Angajat', head_nurse: 'Asistentă șefă', head_doctor: 'Medic șef', admin: 'Administrator' } satisfies Record<ApplicationRole, string>)[employee.application_role]}</div>}<div className="staff-chips">{employee.qualifications.map((qualification) => <span className="staff-chip" key={qualification.id}>{qualification.name}</span>)}</div></td>}
      {mode !== 'accounts' && isAdmin && <td data-label="Ore contractate">{currentContract(employee) ? `${Number(currentContract(employee)?.weekly_hours)} ore / săptămână` : <span className="staff-muted">Nespecificat</span>}</td>}
      <td data-label="Acțiuni"><div className="staff-actions">{mode === 'accounts' ? <><button className="staff-button staff-button-quiet" type="button" onClick={() => { setNewPassword(''); setConfirmPassword(''); setShowNewPassword(false); setShowConfirmPassword(false); setDialogError(''); setDialog({ kind: 'reset', employee }) }}>Resetează parola</button><details className="staff-account-actions"><summary aria-label={`Mai multe acțiuni pentru ${employee.name}`}>•••</summary><div><button type="button" onClick={() => openEdit(employee)}>Editează profilul</button><button type="button" onClick={() => { setDialogError(''); setDialog({ kind: 'remove', employee }) }}>Elimină angajatul</button></div></details></> : <>{canEdit && <button className="staff-button staff-button-secondary" data-staff-employee-id={employee.id} data-staff-action="edit" type="button" onClick={() => openEdit(employee)}>Editează</button>}{isAdmin && <button className="staff-button staff-button-quiet" type="button" onClick={() => { setDialogError(''); setDialog({ kind: 'remove', employee }) }}>Elimină</button>}</>}</div></td>
    </tr>)}</tbody></table></div>}{mode === 'accounts' && !loading && <p className="staff-account-password-note">Parolele au cel puțin 15 caractere; sunt acceptate fraze-parolă.</p>}

    {dialog && <div className="staff-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget && !saving) setDialog(null) }}>
      {dialog.kind === 'bulk' && <section className="staff-dialog staff-dialog-wide staff-dialog-bulk" role="dialog" aria-modal="true" aria-labelledby="staff-bulk-title"><header className="staff-dialog-header"><div><p className="staff-eyebrow">Personal</p><h2 id="staff-bulk-title">Gestionare atribuții suplimentare</h2></div><button className="staff-close" type="button" disabled={saving} onClick={() => setDialog(null)} aria-label="Închide">×</button></header>
        <div className="staff-dialog-body"><p className="staff-help">Atribuie angajați atribuțiilor suplimentare existente; un angajat poate avea mai multe simultan. Lista fixă conține cele două responsabilități de înlocuire aprobate.</p>
          {dialogError && <p className="staff-alert" role="alert">{dialogError}</p>}
          <div className="staff-bulk-sections">{qualifications.map((qualification) => {
            const assignedEmployees = employees.filter((employee) => (bulkQualificationIds[employee.id] ?? employee.qualifications.map((item) => item.id)).includes(qualification.id))
            const availableEmployees = employees.filter((employee) => !(bulkQualificationIds[employee.id] ?? employee.qualifications.map((item) => item.id)).includes(qualification.id))
            return <section className="staff-bulk-section" key={qualification.id} aria-labelledby={`bulk-qualification-${qualification.id}`}>
              <h3 id={`bulk-qualification-${qualification.id}`}>{qualification.name}</h3>
              <p className="staff-bulk-count">{assignedEmployees.length} {assignedEmployees.length === 1 ? 'angajat' : 'angajați'}</p>
              {assignedEmployees.length ? <ul className="staff-qualified-list">{assignedEmployees.map((employee) => <li className="staff-qualified-person" key={employee.id}><span><strong>{employee.name}</strong><small>{employee.professional_role.name}</small></span><button className="staff-button staff-button-quiet" type="button" disabled={saving} onClick={() => removeBulkQualification(employee.id, qualification.id)}>Elimină</button></li>)}</ul> : <p className="staff-muted">Niciun angajat atribuit.</p>}
              <div className="staff-bulk-add"><label>Adaugă angajat<select value={bulkSelections[qualification.id] ?? ''} disabled={saving || availableEmployees.length === 0} onChange={(event) => setBulkSelections((current) => ({ ...current, [qualification.id]: event.target.value }))}><option value="">{availableEmployees.length ? 'Selectați un angajat' : 'Toți angajații sunt deja atribuiți'}</option>{availableEmployees.map((employee) => <option value={employee.id} key={employee.id}>{employee.name} · {employee.professional_role.name}</option>)}</select></label><button className="staff-button staff-button-secondary" type="button" disabled={saving || !bulkSelections[qualification.id]} onClick={() => addBulkQualification(qualification.id)}>Adaugă</button></div>
            </section>
          })}</div>
        </div><footer className="staff-dialog-footer"><button className="staff-button staff-button-quiet" type="button" disabled={saving} onClick={() => setDialog(null)}>Anulează</button><button className="staff-button staff-button-primary" type="button" disabled={saving || bulkAssignments.length === 0} onClick={() => { setDialogError(''); setDialog({ kind: 'bulk-confirm' }) }}>Salvează</button></footer>
      </section>}
      {dialog.kind === 'edit' && <section className="staff-dialog" role="dialog" aria-modal="true" aria-labelledby="staff-dialog-title"><header className="staff-dialog-header"><div><p className="staff-eyebrow">Profil angajat</p><h2 id="staff-dialog-title">Editează profilul</h2></div><button className="staff-close" type="button" onClick={() => setDialog(null)} aria-label="Închide">×</button></header>
        <form onSubmit={(event) => { event.preventDefault(); if (isAdmin && contractHours && !contractStart) { setDialogError('Alege data de la care se aplică noul contract.'); return } setDialogError(''); setDialog({ kind: 'confirm', employee: dialog.employee }) }}><div className="staff-dialog-body">
          {dialogError && <p className="staff-alert" role="alert">{dialogError}</p>}
          {isAdmin && <div className="staff-section"><h3>Date de identificare și autentificare</h3><div className="staff-form-grid"><label>Nume complet<input data-dialog-autofocus value={editorName} onChange={(event) => setEditorName(event.target.value)} required maxLength={255}/></label><label>Adresă de e-mail pentru autentificare<input type="email" value={editorEmail} onChange={(event) => setEditorEmail(event.target.value)} required maxLength={255}/></label></div><p className="staff-help">Schimbarea adresei de e-mail deconectează toate sesiunile existente ale angajatului.</p></div>}
          <div className="staff-section"><h3>Date profesionale</h3><div className="staff-form-grid"><label>Profesie<select data-dialog-autofocus={!isAdmin} value={editorRoleId} onChange={(event) => setEditorRoleId(event.target.value)} required>{roles.map((item) => <option value={item.id} key={item.id}>{item.name}</option>)}</select></label></div><p className="staff-help">Rolul aplicației se actualizează automat în funcție de profesie: Medic șef, Asistentă șefă sau angajat.</p></div>
          <fieldset className="staff-section staff-fieldset"><legend>Atribuții suplimentare</legend>{qualifications.length ? <div className="staff-check-list">{qualifications.map((item) => <label className="staff-check" key={item.id}><input type="checkbox" checked={editorQualificationIds.includes(item.id)} onChange={() => toggleQualification(item.id)}/><span>{item.name}</span></label>)}</div> : <p className="staff-muted">Nicio atribuție suplimentară disponibilă.</p>}</fieldset>
          {role === 'head_nurse' && <fieldset className="staff-section staff-fieldset"><legend>Spor de tură</legend><label className="staff-check"><input type="checkbox" checked={editorPremiumEligible} onChange={(event) => setEditorPremiumEligible(event.target.checked)}/><span>Angajat eligibil pentru spor de tură</span></label><p className="staff-help">Eligibilitatea se aplică la generările viitoare. Graficul existent rămâne neschimbat.</p></fieldset>}
          {isAdmin && <div className="staff-section"><h3>Ore contractate</h3>{dialog.employee.contracts.length ? <ul className="staff-contract-history">{dialog.employee.contracts.map((contract) => <li key={contract.id}><strong>{contract.effective_to === null ? 'Perioada curentă' : `${contract.effective_from} – ${contract.effective_to}`}</strong><span>{Number(contract.weekly_hours)} ore / săptămână</span></li>)}</ul> : <p className="staff-muted">Nu există perioade contractuale înregistrate.</p>}<div className="staff-form-grid"><label>Ore pe săptămână pentru noua perioadă<input type="number" min="0.01" max="999.99" step="0.01" value={contractHours} onChange={(event) => setContractHours(event.target.value)} placeholder="Ex.: 40"/></label><label>Valabil de la<input type="date" value={contractStart} onChange={(event) => setContractStart(event.target.value)}/></label></div><p className="staff-help">O nouă perioadă păstrează istoricul contractului. Orele contractuale nu stabilesc limitele de planificare sau plata suplimentară.</p></div>}
        </div><footer className="staff-dialog-footer"><button className="staff-button staff-button-quiet" type="button" onClick={() => setDialog(null)}>Anulează</button><button className="staff-button staff-button-primary" type="submit">Salvează</button></footer></form>
      </section>}
      {dialog.kind === 'details' && <section className="staff-dialog staff-dialog-wide" role="dialog" aria-modal="true" aria-labelledby="staff-dialog-title"><header className="staff-dialog-header"><div><p className="staff-eyebrow">Detalii angajat</p><h2 id="staff-dialog-title">{dialog.employee.name}</h2><p className="staff-muted">{dialog.employee.email}</p></div><button className="staff-close" type="button" onClick={() => setDialog(null)} aria-label="Închide">×</button></header><div className="staff-dialog-body"><div className="staff-detail-grid"><div className="staff-detail-card"><span>Profesie</span><strong>{dialog.employee.professional_role.name}</strong></div><div className="staff-detail-card"><span>Spor de tură</span><strong>{dialog.employee.shift_premium_eligible ? 'Eligibil' : 'Neeligibil'}</strong></div><div className="staff-detail-card"><span>Atribuții suplimentare</span>{dialog.employee.qualifications.length ? dialog.employee.qualifications.map((item) => <strong key={item.id}>{item.name}</strong>) : <strong className="staff-muted">Nicio atribuție suplimentară</strong>}</div>{isAdmin && <div className="staff-detail-card"><span>Contract curent</span><strong>{currentContract(dialog.employee) ? `${Number(currentContract(dialog.employee)?.weekly_hours)} ore / săptămână` : 'Nespecificat'}</strong>{currentContract(dialog.employee) && <small>De la {currentContract(dialog.employee)?.effective_from}</small>}</div>}</div>
          {replacementCode(dialog.employee) && <div className="staff-section"><h3>Înlocuitori</h3>{(() => { const code = replacementCode(dialog.employee); const substitutes = employees.filter((person) => person.id !== dialog.employee.id && person.qualifications.some((item) => item.code === code)); return substitutes.length ? <ul className="staff-replacement-list">{substitutes.map((person) => <li key={person.id}><strong>{person.name}</strong><span>{person.professional_role.name}</span></li>)}</ul> : <p className="staff-muted">Niciun înlocuitor desemnat</p> })()}</div>}
          {dialog.employee.contracts.length > 0 && <div className="staff-section"><h3>Istoric contractual</h3><ul className="staff-contract-history">{dialog.employee.contracts.map((contract) => <li key={contract.id}><strong>{Number(contract.weekly_hours)} ore / săptămână</strong><span>{contract.effective_from} – {contract.effective_to ?? 'În vigoare'}</span></li>)}</ul></div>}
        </div><footer className="staff-dialog-footer"><button className="staff-button staff-button-quiet" type="button" onClick={() => setDialog(null)}>Închide</button>{canEdit && <button className="staff-button staff-button-primary" type="button" onClick={() => openEdit(dialog.employee)}>Editează</button>}</footer></section>}
      {dialog.kind === 'confirm' && <section className="staff-dialog staff-dialog-confirm" role="alertdialog" aria-modal="true" aria-labelledby="staff-confirm-title" aria-describedby="staff-confirm-copy"><h2 id="staff-confirm-title">Salvezi modificările?</h2><p id="staff-confirm-copy">Se vor salva profesia și atribuțiile suplimentare pentru {dialog.employee.name}{isAdmin && contractHours ? ', împreună cu noua perioadă contractuală' : ''}.</p><footer className="staff-dialog-footer"><button className="staff-button staff-button-quiet" data-dialog-autofocus type="button" disabled={saving} onClick={() => setDialog({ kind: 'edit', employee: dialog.employee })}>Înapoi la editare</button><button className="staff-button staff-button-primary" type="button" disabled={saving} onClick={() => void save()}>{saving ? 'Se salvează…' : 'Confirmă salvarea'}</button></footer></section>}
      {dialog.kind === 'success' && <section className="staff-dialog staff-dialog-confirm" role="alertdialog" aria-modal="true" aria-labelledby="staff-success-title"><h2 id="staff-success-title">Modificările au fost salvate</h2><p>Profilul {dialog.employee.name} a fost actualizat.</p><footer className="staff-dialog-footer"><button className="staff-button staff-button-primary" type="button" onClick={() => setDialog(null)}>Închide</button></footer></section>}
      {dialog.kind === 'create' && <section className="staff-dialog staff-dialog-wide" role="dialog" aria-modal="true" aria-labelledby="staff-create-title"><header className="staff-dialog-header"><div><p className="staff-eyebrow">Cont nou</p><h2 id="staff-create-title">Adaugă angajat</h2></div><button className="staff-close" type="button" disabled={saving} onClick={() => setDialog(null)} aria-label="Închide">×</button></header><form onSubmit={(event) => { event.preventDefault(); if (newPassword !== confirmPassword) { setDialogError('Parolele nu coincid.'); return } if (Boolean(contractHours) !== Boolean(contractStart)) { setDialogError('Completează atât orele săptămânale, cât și data de început a contractului.'); return } void submitAccountAction('create') }}><div className="staff-dialog-body">{dialogError && <p className="staff-alert" role="alert">{dialogError}</p>}<div className="staff-section"><h3>Date de identificare</h3><div className="staff-form-grid"><label>Nume complet<input data-dialog-autofocus value={editorName} onChange={(event) => setEditorName(event.target.value)} required maxLength={255}/></label><label>Adresă de e-mail pentru autentificare<input type="email" value={editorEmail} onChange={(event) => setEditorEmail(event.target.value)} required maxLength={255}/></label><label>Profesie<select value={editorRoleId} onChange={(event) => setEditorRoleId(event.target.value)} required><option value="">Selectează profesia</option>{roles.map((item) => <option value={item.id} key={item.id}>{item.name}</option>)}</select></label></div><p className="staff-help">Angajatul și contul se creează împreună. Rolul aplicației este derivat automat din profesie; primul Medic șef este administrat de administratorul serverului.</p></div><fieldset className="staff-section staff-fieldset"><legend>Atribuții suplimentare</legend><div className="staff-check-list">{qualifications.map((item) => <label className="staff-check" key={item.id}><input type="checkbox" checked={editorQualificationIds.includes(item.id)} onChange={() => toggleQualification(item.id)}/><span>{item.name}</span></label>)}</div></fieldset><div className="staff-section"><h3>Parola inițială</h3><div className="staff-form-grid"><label>Parolă<input type="password" autoComplete="new-password" minLength={15} value={newPassword} onChange={(event) => setNewPassword(event.target.value)} required/></label><label>Confirmă parola<input type="password" autoComplete="new-password" minLength={15} value={confirmPassword} onChange={(event) => setConfirmPassword(event.target.value)} required/></label></div><p className="staff-help">Minimum 15 caractere. Comunică parola direct și în mod privat angajatului; nu este necesară schimbarea ei la prima autentificare.</p></div>{isAdmin && <div className="staff-section"><h3>Contract (opțional)</h3><div className="staff-form-grid"><label>Ore pe săptămână<input type="number" min="0.01" max="999.99" step="0.01" value={contractHours} onChange={(event) => setContractHours(event.target.value)}/></label><label>Valabil de la<input type="date" value={contractStart} onChange={(event) => setContractStart(event.target.value)}/></label></div></div>}</div><footer className="staff-dialog-footer"><button className="staff-button staff-button-quiet" type="button" disabled={saving} onClick={() => setDialog(null)}>Anulează</button><button className="staff-button staff-button-primary" type="submit" disabled={saving}>{saving ? 'Se creează…' : 'Creează angajatul și contul'}</button></footer></form></section>}
      {dialog.kind === 'reset' && <section className="staff-dialog staff-dialog-confirm staff-dialog-reset" role="dialog" aria-modal="true" aria-labelledby="staff-reset-title"><h2 id="staff-reset-title">Resetează parola?</h2>
        <div className="staff-dialog-body">
          <div className="staff-reset-identity"><span className="staff-avatar" aria-hidden="true">{dialog.employee.name.split(' ').map((part) => part[0]).slice(0, 2).join('').toLocaleUpperCase('ro')}</span><span className="staff-reset-identity-copy"><strong>{dialog.employee.name}</strong><small>{dialog.employee.email}</small><small className="staff-muted">{({ employee: 'Angajat', head_nurse: 'Asistentă șefă', head_doctor: 'Medic șef', admin: 'Administrator' } satisfies Record<ApplicationRole, string>)[dialog.employee.application_role]}</small></span></div>
          <p>Angajatul va fi deconectat de pe toate dispozitivele. Comunică-i noua parolă în mod privat.</p>
          {dialogError && <p className="staff-alert" role="alert">{dialogError}</p>}
          <div className="staff-reset-fields">
            <label className="staff-password-field"><span>Parolă nouă</span><span className="staff-password-control"><input id="staff-new-password" data-dialog-autofocus type={showNewPassword ? 'text' : 'password'} minLength={15} autoComplete="new-password" aria-invalid={newPassword.length > 0 && newPassword.length < 15} aria-describedby="staff-new-password-help" value={newPassword} onChange={(event) => setNewPassword(event.target.value)}/><button className="staff-password-toggle" type="button" aria-label={showNewPassword ? 'Ascunde parola nouă' : 'Arată parola nouă'} aria-pressed={showNewPassword} onClick={() => setShowNewPassword((visible) => !visible)}>{showNewPassword ? <EyeOff aria-hidden="true"/> : <Eye aria-hidden="true"/>}</button></span>{newPassword.length > 0 && newPassword.length < 15 && <small className="staff-field-error" role="alert">Parola trebuie să aibă cel puțin 15 caractere.</small>}<small id="staff-new-password-help" className="staff-muted">Cel puțin 15 caractere; sunt acceptate fraze-parolă.</small></label>
            <label className="staff-password-field"><span>Confirmă parola</span><span className="staff-password-control"><input id="staff-confirm-password" type={showConfirmPassword ? 'text' : 'password'} minLength={15} autoComplete="new-password" aria-invalid={confirmPassword.length > 0 && confirmPassword !== newPassword} aria-describedby={confirmPassword.length > 0 && confirmPassword !== newPassword ? 'staff-confirm-password-error' : undefined} value={confirmPassword} onChange={(event) => setConfirmPassword(event.target.value)}/><button className="staff-password-toggle" type="button" aria-label={showConfirmPassword ? 'Ascunde confirmarea parolei' : 'Arată confirmarea parolei'} aria-pressed={showConfirmPassword} onClick={() => setShowConfirmPassword((visible) => !visible)}>{showConfirmPassword ? <EyeOff aria-hidden="true"/> : <Eye aria-hidden="true"/>}</button></span>{confirmPassword.length > 0 && confirmPassword !== newPassword && <small id="staff-confirm-password-error" className="staff-field-error" role="alert">Parolele nu coincid.</small>}</label>
          </div>
        </div>
        <footer className="staff-dialog-footer"><button className="staff-button staff-button-quiet" type="button" disabled={saving} onClick={() => setDialog(null)}>Anulează</button><button className="staff-button staff-button-primary" type="button" disabled={saving || newPassword.length < 15 || !confirmPassword || newPassword !== confirmPassword} onClick={() => void submitAccountAction('reset', dialog.employee)}>{saving ? 'Se salvează…' : 'Resetează parola'}</button></footer>
      </section>}
      {dialog.kind === 'remove' && <section className="staff-dialog staff-dialog-confirm" role="alertdialog" aria-modal="true" aria-labelledby="staff-remove-title"><h2 id="staff-remove-title">Confirmă eliminarea</h2><p>Dorești să elimini angajatul {dialog.employee.name} din lista personalului? Accesul la aplicație va fi retras, iar istoricul și repartizările existente vor fi păstrate. Această acțiune nu poate fi anulată.</p>{dialogError && <p className="staff-alert" role="alert">{dialogError}</p>}<footer className="staff-dialog-footer"><button className="staff-button staff-button-quiet" type="button" disabled={saving} onClick={() => setDialog(null)}>Anulează</button><button className="staff-button staff-button-danger" type="button" disabled={saving} onClick={() => void submitAccountAction('remove', dialog.employee)}>{saving ? 'Se elimină…' : 'Elimină angajatul'}</button></footer></section>}
      {dialog.kind === 'bulk-confirm' && <section className="staff-dialog staff-dialog-confirm" role="alertdialog" aria-modal="true" aria-labelledby="staff-bulk-confirm-title" aria-describedby="staff-bulk-confirm-copy"><h2 id="staff-bulk-confirm-title">Salvezi modificările?</h2><p id="staff-bulk-confirm-copy">Se vor actualiza atribuțiile suplimentare pentru {bulkAssignments.length} {bulkAssignments.length === 1 ? 'angajat' : 'angajați'}.</p><footer className="staff-dialog-footer"><button className="staff-button staff-button-quiet" data-dialog-autofocus type="button" disabled={saving} onClick={() => setDialog({ kind: 'bulk' })}>Înapoi la listă</button><button className="staff-button staff-button-primary" type="button" disabled={saving} onClick={() => void saveBulkQualifications()}>{saving ? 'Se salvează…' : 'Confirmă salvarea'}</button></footer></section>}
      {dialog.kind === 'bulk-success' && <section className="staff-dialog staff-dialog-confirm" role="alertdialog" aria-modal="true" aria-labelledby="staff-bulk-success-title"><h2 id="staff-bulk-success-title">Modificările au fost salvate</h2><p>Atribuțiile suplimentare au fost actualizate pentru {dialog.updatedEmployees} {dialog.updatedEmployees === 1 ? 'angajat' : 'angajați'}.</p><footer className="staff-dialog-footer"><button className="staff-button staff-button-primary" type="button" onClick={() => setDialog(null)}>Închide</button></footer></section>}
    </div>}
  </section>
}

export default StaffDirectory
