import { useEffect, useRef, useState } from 'react'
import { bucharestDate, eligibleAttendanceAction, romanianDate } from './dashboardAttendance'
import './head-nurse-dashboard.css'

type User = { employeeId: number | null; name: string }
type AttendanceRow = { employee: { id: number; name: string }; assignment: { id: number; roster_date: string; shift: string; starts_at: string; ends_at: string }; attendance: { clocked_in_at?: string | null; clocked_out_at?: string | null; clock_out_estimated?: boolean; verified?: boolean } | null; status: string }
type Roster = { status: string; assignments: { occurrence_id: number; employee_id: number; employee_name?: string; professional_role?: string }[]; vacancies?: { roster_date?: string; shift_code?: string; shift_name?: string }[] }
type Shift = { id: number; roster_date: string; shift_code: string; shift_name: string; starts_local: string; ends_local: string }
type Request = { id: string; state: string; kind: string }
type Replacement = { id: number; absence_id: number; assignment_id: number; roster_date: string; status: string; absent_employee_name: string | null; shift_name: string | null; starts_local: string | null; ends_local: string | null; current_offer: { id: number; candidate_name: string | null } | null }
const monthNow = () => bucharestDate(new Date()).slice(0, 7)
async function read<T>(path: string): Promise<T> { const response = await fetch(path, { credentials: 'same-origin', headers: { Accept: 'application/json' } }); const body = await response.json().catch(() => ({})); if (!response.ok) throw new Error(body.message || 'Datele nu au putut fi încărcate. Încearcă din nou.'); return body }
async function csrf(): Promise<Record<string, string>> { await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' }); const token = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('='); return token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {} }
export default function HeadNurseDashboard({ user, onOpenReplacementDecision }: { user: User; onOpenReplacementDecision: (focus: { absenceId: number; assignmentId: number }) => void }) {
  const [month] = useState(monthNow)
  const [now] = useState(() => new Date())
  const [today] = useState(() => bucharestDate(now))
  const [displayDate] = useState(() => romanianDate(now, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }))
  const [monthDisplay] = useState(() => romanianDate(new Date(`${month}-15T12:00:00`), { month: 'long', year: 'numeric' }))
  const [todayShort] = useState(() => romanianDate(now, { day: 'numeric', month: 'long' }))
  const [roster, setRoster] = useState<Roster | null>(null)
  const [shifts, setShifts] = useState<Shift[] | null>(null)
  const [attendance, setAttendance] = useState<AttendanceRow[] | null>(null)
  const [requests, setRequests] = useState<Request[] | null>(null)
  const [replacements, setReplacements] = useState<Replacement[]>([])
  const [errors, setErrors] = useState({ roster: false, shifts: false, attendance: false, requests: false, replacements: false })
  const [loading, setLoading] = useState(true)
  const [dialog, setDialog] = useState<'clock-in' | 'clock-out' | null>(null)
  const attendanceDialog = useRef<HTMLDialogElement>(null)
  const [code, setCode] = useState('')
  const [busy, setBusy] = useState(false)
  const [feedback, setFeedback] = useState('')
  useEffect(() => {
    let alive = true
    Promise.allSettled([read<{ data: Roster }>(`/api/rosters?month=${month}`), read<{ data: Shift[] }>(`/api/shifts?month=${month}`), read<{ data: AttendanceRow[] }>(`/api/attendance?month=${month}`), read<{ data: Request[] }>('/api/marketplace/requests?view=review'), read<{ data: Replacement[] }>('/api/replacement-searches/overview')]).then(([rosterResult, shiftsResult, attendanceResult, requestsResult, replacementResult]) => {
      if (!alive) return
      setErrors({ roster: rosterResult.status === 'rejected', shifts: shiftsResult.status === 'rejected', attendance: attendanceResult.status === 'rejected', requests: requestsResult.status === 'rejected', replacements: replacementResult.status === 'rejected' })
      if (rosterResult.status === 'fulfilled') setRoster(rosterResult.value.data)
      if (shiftsResult.status === 'fulfilled') setShifts(shiftsResult.value.data)
      if (attendanceResult.status === 'fulfilled') {
        setAttendance(attendanceResult.value.data)
      }
      if (requestsResult.status === 'fulfilled') setRequests(requestsResult.value.data)
      if (replacementResult.status === 'fulfilled') setReplacements(replacementResult.value.data)
    }).finally(() => { if (alive) setLoading(false) })
    return () => { alive = false }
  }, [month, today, user.employeeId])
  useEffect(() => {
    const element = attendanceDialog.current
    if (!element) return
    if (dialog && !element.open) element.showModal()
    if (!dialog && element.open) element.close()
  }, [dialog])
  const todayShifts = shifts?.filter((shift) => shift.roster_date === today) ?? []
  const attendanceAction = !loading && !errors.attendance && attendance ? eligibleAttendanceAction(attendance.map((row) => ({ ...row, employeeId: row.employee.id })), user.employeeId, new Date()) : null
  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); if (!attendanceAction) return
    setBusy(true); setFeedback('')
    try { const headers = await csrf(); const response = await fetch(`/api/attendance/${attendanceAction.type}`, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...headers }, body: JSON.stringify({ assignment_id: attendanceAction.assignmentId, code }) }); const result = await response.json().catch(() => ({})); if (!response.ok) throw new Error(result.message || 'Pontarea nu a putut fi înregistrată. Verifică codul și încearcă din nou.'); const savedAt = new Date().toISOString(); setAttendance((rows) => rows?.map((row) => row.assignment.id !== attendanceAction.assignmentId ? row : { ...row, attendance: { ...row.attendance, ...(attendanceAction.type === 'clock-in' ? { clocked_in_at: savedAt } : { clocked_out_at: savedAt }) } }) ?? null); setFeedback(attendanceAction.type === 'clock-in' ? 'Pontarea de intrare a fost înregistrată.' : 'Pontarea de ieșire a fost înregistrată.'); setDialog(null); setCode('') } catch (reason) { setFeedback(reason instanceof Error ? reason.message : 'Pontarea nu a putut fi înregistrată.') } finally { setBusy(false) }
  }
  const pendingReplacementDecisions = replacements.filter((chain) => chain.status === 'awaiting_head_nurse').length
  const waiting = requests?.filter((request) => ['pending_review', 'pending_approval', 'awaiting_head_nurse', 'awaiting_approval'].includes(request.state)).length
  const needingReview = attendance?.filter((row) => row.status === 'requires_verification').length
  const statusText = errors.roster ? 'Graficul nu a putut fi încărcat' : roster?.status === 'published' ? 'Grafic publicat' : roster?.status === 'draft' ? 'Proiect de grafic' : 'Nu există un grafic salvat'
  const hasErrors = Object.values(errors).some(Boolean)
  return <section className="head-home" aria-labelledby="head-home-title"><header className="head-home-welcome"><h1 id="head-home-title">Bună, {user.name.split(' ')[0]}!</h1><p>{displayDate}</p></header>{hasErrors && <p className="head-home-error" role="alert">Unele informații nu au putut fi încărcate. Datele disponibile sunt afișate.</p>}
    <div className="head-home-grid"><section className="head-home-card head-home-hero" aria-busy={loading}><div className="head-home-hero-copy">{loading ? <div className="head-home-skeleton hero" aria-label="Se încarcă planificarea" role="status"><i/><i/><i/></div> : <><p className="head-home-eyebrow">Planificare · {monthDisplay}</p><h2>{statusText}</h2><p>Revizuiește acoperirea și continuă planificarea.</p><a href="#planificare" aria-label="Continuă în editorul de ture" onClick={(event) => { event.preventDefault(); document.querySelector<HTMLAnchorElement>('.sidebar-nav a[aria-label="Planificare"]')?.click() }}>Continuă planificarea <span aria-hidden="true">→</span></a></>}</div><img src="/DS-004-calendar.png" alt="Calendar de hârtie geometrică cu o zi evidențiată"/></section>
      <div className="head-home-stack"><article className="head-home-summary head-home-honey" aria-busy={loading}>{loading ? <div className="head-home-skeleton summary" aria-label="Se încarcă solicitările" role="status"><i/><i/></div> : <><p>{requests === null ? '—' : (waiting ?? 0) + pendingReplacementDecisions}</p><h2>Schimburi de aprobat</h2>{errors.requests || errors.replacements ? <p className="head-home-unavailable">Aprobările nu au putut fi încărcate.</p> : <a href="#schimburi" onClick={(event) => { event.preventDefault(); document.querySelector<HTMLAnchorElement>('.sidebar-nav a[aria-label="Schimburi"]')?.click() }}>Deschide cererile →</a>}</>}</article><article className="head-home-summary head-home-lavender" aria-busy={loading}>{loading ? <div className="head-home-skeleton summary" aria-label="Se încarcă prezențele" role="status"><i/><i/></div> : <><p>{needingReview === undefined ? '—' : needingReview}</p><h2>Prezențe de verificat</h2><p className="head-home-unavailable">{errors.attendance ? 'Datele de prezență nu au putut fi încărcate.' : 'Revizuirea detaliată nu este disponibilă încă.'}</p><div className="head-home-own-clock">{errors.attendance ? <span>Starea pontării nu a putut fi verificată.</span> : attendanceAction ? <button type="button" onClick={() => { setDialog(attendanceAction.type); setFeedback('') }}>{attendanceAction.type === 'clock-out' ? 'Înregistrează ieșirea' : 'Înregistrează intrarea'}</button> : <span>Nu ai o acțiune de pontare disponibilă acum.</span>}</div></>}</article></div>
      <section className="head-home-card head-home-coverage" aria-busy={loading}><header><div><h2>Acoperirea de azi</h2><p>{todayShort} · ture din grafic</p></div><a href="#planificare" onClick={(event) => { event.preventDefault(); document.querySelector<HTMLAnchorElement>('.sidebar-nav a[aria-label="Planificare"]')?.click() }}>Vezi graficul</a></header>{loading ? <div className="head-home-skeleton coverage" aria-label="Se încarcă acoperirea" role="status"><i/><i/><i/></div> : errors.shifts || errors.roster ? <p>Acoperirea nu a putut fi încărcată.</p> : todayShifts.length ? <div className="head-home-coverage-list">{todayShifts.map((shift) => { const count = roster?.assignments.filter((item) => item.occurrence_id === shift.id).length ?? 0; const open = roster?.vacancies?.filter((vacancy) => vacancy.roster_date === shift.roster_date && vacancy.shift_code === shift.shift_code).length ?? 0; return <div key={shift.id}><strong>{shift.shift_name}</strong><span>{shift.starts_local.slice(0, 5)} – {shift.ends_local.slice(0, 5)}</span><b>{count} {open ? `· ${open} locuri neacoperite` : 'angajați'}</b></div> })}</div> : <p>Nu sunt ture programate astăzi.</p>}</section>
      <aside className="head-home-card head-home-replacement"><span aria-hidden="true">↗</span><div><h2>Înlocuire în curs</h2>{errors.replacements ? <p>Înlocuirile nu au putut fi încărcate.</p> : replacements.length === 0 ? <p>Nu sunt căutări active sau decizii de aprobat.</p> : <ul>{replacements.slice(0, 3).map((chain) => <li key={chain.id}><span><strong>{chain.absent_employee_name ?? 'Angajat'}</strong> · {chain.shift_name ?? 'Tură'} · {new Date(`${chain.roster_date}T12:00:00`).toLocaleDateString('ro-RO', { day: 'numeric', month: 'short' })}</span><small>{chain.status === 'awaiting_head_nurse' ? `Așteaptă decizia ta · ${chain.current_offer?.candidate_name ?? 'Candidat'}` : 'Așteaptă răspunsul candidatului'}</small><button type="button" onClick={() => onOpenReplacementDecision({ absenceId: chain.absence_id, assignmentId: chain.assignment_id })}>{chain.status === 'awaiting_head_nurse' ? 'Revizuiește aprobarea' : 'Vezi căutarea'} →</button></li>)}</ul>}</div></aside></div>
    {!dialog && feedback && <p className="head-attendance-result" role="status">{feedback}</p>}<dialog ref={attendanceDialog} className="head-attendance-dialog" onCancel={() => setDialog(null)} onClose={() => setDialog(null)}><form onSubmit={submit}><h2>{dialog === 'clock-in' ? 'Înregistrează intrarea' : 'Înregistrează ieșirea'}</h2><p>Introdu codul numeric comun al secției pentru a înregistra prezența.</p><label htmlFor="head-attendance-code">Cod numeric</label><input id="head-attendance-code" aria-label="Cod numeric" value={code} onChange={(event) => setCode(event.target.value.replace(/\D/g, '').slice(0, 6))} inputMode="numeric" autoComplete="off" required/>{dialog && feedback && <div role="status">{feedback}</div>}<footer><button type="button" onClick={() => setDialog(null)}>Anulează</button><button type="submit" disabled={busy || code.length !== 6}>{busy ? 'Se înregistrează…' : 'Confirmă'}</button></footer></form></dialog>
  </section>
}
