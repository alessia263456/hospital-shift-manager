import { useCallback, useEffect, useRef, useState } from 'react'
import personnelArt from '../../docs/design/mocks/assets/DS-005-personnel.png'
import type { EmployeeProfile } from './types'

type Props = { name: string; onNavigate: (page: 'Personal' | 'Conturi') => void }
type AttendanceCode = { code: string; rotates_at: string }

const api = async (): Promise<EmployeeProfile[]> => {
  const response = await fetch('/api/employees', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
  if (!response.ok) throw new Error('Personalul nu a putut fi încărcat. Încearcă din nou.')
  const result = await response.json() as { data: EmployeeProfile[] }
  if (!Array.isArray(result.data)) throw new Error('Personalul nu a putut fi încărcat. Încearcă din nou.')
  return result.data
}

const codeApi = async (): Promise<AttendanceCode> => {
  const response = await fetch('/api/attendance/code', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
  if (!response.ok) throw new Error('Codul de prezență nu a putut fi încărcat. Încearcă din nou.')
  const result = await response.json() as { data?: AttendanceCode }
  if (!result.data || !/^\d{6}$/.test(result.data.code) || Number.isNaN(Date.parse(result.data.rotates_at))) {
    throw new Error('Codul de prezență nu a putut fi încărcat. Încearcă din nou.')
  }
  return result.data
}

const codeDate = (value: string) => {
  const date = new Date(value)
  const day = new Intl.DateTimeFormat('ro-RO', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Europe/Bucharest' }).format(date)
  const time = new Intl.DateTimeFormat('ro-RO', { hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Bucharest' }).format(date)
  return `Se rotește pe ${day} la ${time}`
}

const greetingDate = () => {
  const date = new Date().toLocaleDateString('ro-RO', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
  return date[0].toLocaleUpperCase('ro-RO') + date.slice(1)
}

export default function AdminDashboard({ name, onNavigate }: Props) {
  const [employees, setEmployees] = useState<EmployeeProfile[] | null>(null)
  const [error, setError] = useState('')
  const [attendanceCode, setAttendanceCode] = useState<AttendanceCode | null>(null)
  const [codeError, setCodeError] = useState('')
  const [codeBusy, setCodeBusy] = useState(false)
  const [codeFeedback, setCodeFeedback] = useState('')
  const [replacement, setReplacement] = useState('')
  const [editingCode, setEditingCode] = useState(false)
  const [confirmReplacement, setConfirmReplacement] = useState(false)
  const codeLoad = useRef<Promise<void> | null>(null)
  const load = useCallback(async () => {
    try { setEmployees(await api()) } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Personalul nu a putut fi încărcat. Încearcă din nou.')
    }
  }, [])
  const retry = () => {
    setError('')
    setEmployees(null)
    void load()
  }
  useEffect(() => { void Promise.resolve().then(load) }, [load])

  const loadCode = useCallback(async () => {
    if (codeLoad.current) return codeLoad.current
    setCodeError('')
    const request = codeApi().then(setAttendanceCode).catch((reason: unknown) => {
      setCodeError(reason instanceof Error ? reason.message : 'Codul de prezență nu a putut fi încărcat. Încearcă din nou.')
    }).finally(() => { codeLoad.current = null })
    codeLoad.current = request
    await request
  }, [])
  useEffect(() => { void Promise.resolve().then(loadCode) }, [loadCode])
  useEffect(() => {
    if (!attendanceCode) return
    const refreshAtBoundary = () => {
      if (document.visibilityState === 'visible' && Date.now() >= Date.parse(attendanceCode.rotates_at)) void loadCode()
    }
    const timeout = window.setTimeout(refreshAtBoundary, Math.max(0, Date.parse(attendanceCode.rotates_at) - Date.now()))
    document.addEventListener('visibilitychange', refreshAtBoundary)
    return () => {
      window.clearTimeout(timeout)
      document.removeEventListener('visibilitychange', refreshAtBoundary)
    }
  }, [attendanceCode, loadCode])

  const copyCode = async () => {
    if (!attendanceCode) return
    try {
      await navigator.clipboard.writeText(attendanceCode.code)
      setCodeFeedback('Codul a fost copiat.')
    } catch {
      setCodeFeedback('Codul nu a putut fi copiat. Selectează codul și copiază-l manual.')
    }
  }
  const saveCode = async () => {
    if (!/^\d{6}$/.test(replacement)) return
    setCodeBusy(true)
    setCodeError('')
    try {
      const response = await fetch('/api/attendance/code', {
        method: 'PUT', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({ code: replacement }),
      })
      if (!response.ok) throw new Error('Codul de prezență nu a putut fi schimbat. Încearcă din nou.')
      const result = await response.json() as { data?: AttendanceCode }
      if (!result.data || !/^\d{6}$/.test(result.data.code) || Number.isNaN(Date.parse(result.data.rotates_at))) throw new Error('Codul de prezență nu a putut fi schimbat. Încearcă din nou.')
      setAttendanceCode(result.data)
      setReplacement('')
      setEditingCode(false)
      setConfirmReplacement(false)
      setCodeFeedback('Codul de prezență a fost schimbat.')
    } catch (reason) {
      setCodeError(reason instanceof Error ? reason.message : 'Codul de prezență nu a putut fi schimbat. Încearcă din nou.')
      setConfirmReplacement(false)
    } finally { setCodeBusy(false) }
  }

  const missingContracts = employees?.filter((employee) => !employee.contracts.some((contract) => contract.effective_to === null)).length ?? 0
  const count = employees?.length
  const countLabel = count === 1 ? 'angajat' : 'angajați'

  return <section className="dashboard-page admin-dashboard" aria-labelledby="admin-dashboard-title">
    <header className="dashboard-welcome"><h1 id="admin-dashboard-title">Bună, {name.split(' ')[0]}!</h1><time>{greetingDate()}</time></header>
    <div className="dashboard-grid">
      <section className="dashboard-hero admin-hero" aria-labelledby="admin-personnel-title">
        <div className="dashboard-hero-copy">
          <p className="dashboard-eyebrow">Personal · Secția de chirurgie</p>
          <h2 id="admin-personnel-title">{count === undefined ? (error ? 'Personal indisponibil' : 'Se încarcă personalul…') : `${count} ${countLabel}`}</h2>
          <p className="dashboard-hero-subtitle">Profesiile și atribuțiile suplimentare ale personalului.</p>
          {error && <p className="dashboard-error" role="alert">{error} <button type="button" onClick={retry}>Reîncearcă</button></p>}
          {count !== undefined && <span className="dashboard-hero-status">Directorul personalului</span>}
          <button className="dashboard-primary-link" type="button" onClick={() => onNavigate('Personal')}>Gestionează personalul <span aria-hidden="true">→</span></button>
        </div>
        <div className="dashboard-hero-art"><img src={personnelArt} alt="Trei personaje din hârtie fațetată, reprezentând personalul" /></div>
      </section>
      <div className="dashboard-stack" aria-label="Acțiuni pentru personal">
        <a className="dashboard-summary account-summary" href="#conturi" onClick={(event) => { event.preventDefault(); onNavigate('Conturi') }}>
          <span className="dashboard-action-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3 20v-1a6 6 0 0 1 12 0v1m4-13v8m-4-4h8"/></svg></span>
          <span><strong>Cont nou</strong><small>Creează un cont de angajat</small></span>
        </a>
        {missingContracts > 0 && <aside className="dashboard-summary contract-summary" aria-label={`Atenție: ${missingContracts} ${missingContracts === 1 ? 'angajat fără contract curent' : 'angajați fără contract curent'}`}>
          <span className="dashboard-alert-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 8v5m0 4h.01"/><path d="M10.3 3.9 2.8 17a2 2 0 0 0 1.8 3h14.8a2 2 0 0 0 1.8-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg></span>
          <span><strong>{missingContracts} {missingContracts === 1 ? 'angajat' : 'angajați'} fără contract curent</strong><button type="button" onClick={() => onNavigate('Personal')}>Verifică personalul <span aria-hidden="true">→</span></button></span>
        </aside>}
      </div>
    </div>
    <section className="admin-attendance-code" aria-label="Codul zilnic de prezență">
      <div className="admin-attendance-code-copy">
        <p className="admin-code-eyebrow">Prezență · cod zilnic</p>
        <h2>Codul de prezență</h2>
        {attendanceCode ? <><p className="admin-daily-code" aria-label={`Cod de prezență: ${attendanceCode.code}`}>{attendanceCode.code}</p><p className="admin-code-expiry">{codeDate(attendanceCode.rotates_at)}</p></> : codeError ? <p className="admin-code-error" role="alert">{codeError}</p> : <p className="admin-code-loading" aria-live="polite">Se încarcă codul…</p>}
      </div>
      <div className="admin-code-actions">
        {attendanceCode ? <button className="admin-code-button" type="button" onClick={() => void copyCode()}>Copiază codul</button> : codeError ? <button className="admin-code-button" type="button" onClick={() => void loadCode()}>Reîncearcă</button> : null}
        {!editingCode && !confirmReplacement && <button className="admin-code-button admin-code-button-secondary" type="button" disabled={!attendanceCode || codeBusy} onClick={() => { setEditingCode(true); setReplacement(''); setCodeFeedback(''); setConfirmReplacement(false); setCodeError('') }}>Schimbă codul</button>}
        {editingCode && !confirmReplacement && <form className="admin-code-form" onSubmit={(event) => { event.preventDefault(); setConfirmReplacement(true); setCodeFeedback('') }}>
          <label htmlFor="admin-new-attendance-code">Noul cod de prezență</label>
          <input id="admin-new-attendance-code" inputMode="numeric" autoComplete="off" pattern="[0-9]{6}" maxLength={6} value={replacement} onChange={(event) => setReplacement(event.target.value.replace(/\D/g, '').slice(0, 6))} />
          <div className="admin-code-form-actions"><button className="admin-code-button admin-code-button-secondary" type="button" onClick={() => { setReplacement(''); setEditingCode(false); setConfirmReplacement(false); setCodeError(''); setCodeFeedback('') }}>Anulează</button><button className="admin-code-button" type="submit" disabled={replacement.length !== 6}>Continuă</button></div>
        </form>}
        {confirmReplacement && <div className="admin-code-confirm" role="group" aria-label="Confirmarea schimbării codului"><p>Codul actual se va înlocui. Confirmi schimbarea?</p><div className="admin-code-form-actions"><button className="admin-code-button admin-code-button-secondary" type="button" onClick={() => setConfirmReplacement(false)}>Anulează</button><button className="admin-code-button" type="button" disabled={codeBusy} onClick={() => void saveCode()}>{codeBusy ? 'Se schimbă…' : 'Confirmă schimbarea codului'}</button></div></div>}
        <p className="admin-code-feedback" role="status" aria-live="polite">{codeFeedback}</p>
      </div>
    </section>
  </section>
}
