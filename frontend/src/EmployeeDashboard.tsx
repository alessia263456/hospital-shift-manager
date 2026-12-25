import { useEffect, useState } from 'react'
import './employee-dashboard.css'

type User = { employeeId: number | null; name: string; role: string }
type Shift = { id: number; roster_date: string; shift_code: string; shift_name: string; starts_local: string; ends_local: string; colleagues?: { employee_id: number; name: string | null; professional_role?: string }[] }
type Assignment = { occurrence_id: number; employee_id: number; employee_name?: string; professional_role?: string }
type AttendanceRow = { assignment: { id: number; roster_date: string; shift: string; starts_at: string; ends_at: string }; attendance: { clocked_in_at?: string | null; clocked_out_at?: string | null } | null; status: string }
type Offer = { id: string; date?: string; shift_name?: string; owner?: { name?: string } }
type Activity = { id: string; state?: string; kind?: string; created_at?: string }
const activityStateLabels: Record<string, string> = { awaiting_recipient: 'Așteaptă răspunsul colegului', awaiting_participants: 'Așteaptă acordul participanților', awaiting_owner: 'Așteaptă răspunsul proprietarului', pending_approval: 'În așteptarea aprobării', approved: 'Aprobată', rejected: 'Respinsă', cancelled: 'Anulată', withdrawn: 'Retrasă', expired: 'Expirată', invalid: 'Invalidată' }
const monthNow = () => new Date().toLocaleDateString('sv-SE').slice(0, 7)
async function read<T>(path: string): Promise<T> { const response = await fetch(path, { credentials: 'same-origin', headers: { Accept: 'application/json' } }); const body = await response.json().catch(() => ({})); if (!response.ok) throw new Error(body.message || 'Datele nu au putut fi încărcate. Încearcă din nou.'); return body }
function dayLabel(date: string) { return new Date(`${date}T12:00:00`).toLocaleDateString('ro-RO', { weekday: 'long', day: 'numeric', month: 'long' }) }
function initials(name: string) { return name.split(/\s+/).slice(0, 2).map((part) => part[0] ?? '').join('').toLocaleUpperCase('ro') }
function heroState(shift?: Shift) { if (!shift) return 'dayoff'; if (shift.shift_code.includes('night')) return 'night'; if (shift.shift_code.includes('afternoon')) return 'afternoon'; return 'morning' }
async function csrf(): Promise<Record<string, string>> { await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' }); const token = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('='); return token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {} }

export default function EmployeeDashboard({ user }: { user: User }) {
  const [month] = useState(monthNow)
  const [today] = useState(() => new Date().toLocaleDateString('sv-SE'))
  const [displayDate] = useState(() => new Date().toLocaleDateString('ro-RO', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }))
  const [shifts, setShifts] = useState<Shift[] | null>(null)
  const [rosterStatus, setRosterStatus] = useState('')
  const [assignments, setAssignments] = useState<Assignment[] | null>(null)
  const [offers, setOffers] = useState<Offer[] | null>(null)
  const [requests, setRequests] = useState<Activity[] | null>(null)
  const [attendance, setAttendance] = useState<AttendanceRow[]>([])
  const [errors, setErrors] = useState({ shifts: false, roster: false, offers: false, requests: false, attendance: false })
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [dialog, setDialog] = useState<'clock-in' | 'clock-out' | null>(null)
  const [code, setCode] = useState('')
  const [feedback, setFeedback] = useState('')
  const [clockState, setClockState] = useState<'out' | 'in' | 'done'>('out')
  useEffect(() => {
    let alive = true
    Promise.allSettled([
      read<{ data: Shift[] }>(`/api/shifts?month=${month}`), read<{ data: { status: string; assignments: Assignment[] } }>(`/api/rosters?month=${month}`), read<{ data: Offer[] }>('/api/marketplace/offers'), read<{ data: Activity[] }>('/api/marketplace/requests'),
      read<{ data: AttendanceRow[] }>(`/api/attendance?month=${month}`),
    ]).then(([shiftResult, rosterResult, offerResult, requestResult, attendanceResult]) => {
      if (!alive) return
      setErrors({ shifts: shiftResult.status === 'rejected', roster: rosterResult.status === 'rejected', offers: offerResult.status === 'rejected', requests: requestResult.status === 'rejected', attendance: attendanceResult.status === 'rejected' })
      if (shiftResult.status === 'fulfilled') setShifts(shiftResult.value.data)
      if (rosterResult.status === 'fulfilled') {
        setRosterStatus(rosterResult.value.data.status)
        setAssignments(rosterResult.value.data.status === 'published' ? rosterResult.value.data.assignments : [])
      }
      if (offerResult.status === 'fulfilled') setOffers(offerResult.value.data)
      if (requestResult.status === 'fulfilled') setRequests(requestResult.value.data)
      if (attendanceResult.status === 'fulfilled') setAttendance(attendanceResult.value.data)
    }).finally(() => { if (alive) setLoading(false) })
    return () => { alive = false }
  }, [month])
  const assigned = shifts?.filter((shift) => assignments?.some((item) => item.occurrence_id === shift.id && item.employee_id === user.employeeId)) ?? []
  const current = assigned.find((shift) => shift.roster_date === today) ?? assigned.find((shift) => shift.roster_date >= today)
  const currentRow = attendance.find((row) => row.assignment.roster_date === current?.roster_date && row.assignment.shift === current.shift_name)
  const state = heroState(current)
  const colleagues = current ? (current.colleagues ?? []).filter((person) => person.employee_id !== user.employeeId) : []
  const weekStart = new Date(`${today}T12:00:00`); weekStart.setDate(weekStart.getDate() - ((weekStart.getDay() + 6) % 7))
  const week = Array.from({ length: 7 }, (_, index) => { const date = new Date(weekStart); date.setDate(date.getDate() + index); return date.toLocaleDateString('sv-SE') })
  async function submitAttendance(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); if (!current) return
    setBusy(true); setFeedback('')
    try {
      const headers = await csrf()
      const response = await fetch(`/api/attendance/${dialog}`, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...headers }, body: JSON.stringify({ assignment_id: current.id, code }) })
      const result = await response.json().catch(() => ({}))
      if (!response.ok) throw new Error(result.message || 'Pontarea nu a putut fi înregistrată. Verifică codul și încearcă din nou.')
      setClockState(dialog === 'clock-in' ? 'in' : 'done'); setFeedback(dialog === 'clock-in' ? 'Pontarea de intrare a fost înregistrată.' : 'Pontarea de ieșire a fost înregistrată.'); setCode(''); setDialog(null)
    } catch (reason) { setFeedback(reason instanceof Error ? reason.message : 'Pontarea nu a putut fi înregistrată.') } finally { setBusy(false) }
  }
  const showActions = !loading && !errors.attendance && !!current && current.roster_date === today && (clockState === 'out' || !!currentRow?.attendance?.clocked_in_at || clockState === 'in')
  const scheduleUnavailable = errors.shifts || errors.roster
  const hasErrors = Object.values(errors).some(Boolean)
  return <section className="employee-home" aria-labelledby="employee-home-title">
    <header className="employee-home-welcome"><div><p className="employee-home-eyebrow">Bun venit în Grafic Smart</p><h1 id="employee-home-title">Bună, {user.name.split(' ')[0]}!</h1></div><p className="employee-home-date">{displayDate}</p></header>
    {hasErrors && <p className="employee-home-error" role="alert">Unele informații nu au putut fi încărcate. Datele disponibile sunt afișate.</p>}
    <div className="employee-home-grid">
      <section className={`employee-home-card employee-home-hero hero-${state}`} aria-labelledby="employee-home-shift-title"><div className="employee-home-hero-copy"><p className="employee-home-kicker">{loading ? 'Programul tău' : scheduleUnavailable ? 'Program indisponibil' : current ? current.roster_date === today ? 'Tura de astăzi' : 'Următoarea tură' : rosterStatus === 'published' ? 'Astăzi ești liberă' : 'Grafic nepublicat'}</p><h2 id="employee-home-shift-title">{loading ? 'Se încarcă tura…' : scheduleUnavailable ? 'Tura nu este disponibilă' : current ? (state === 'morning' ? 'Bună dimineața!' : state === 'afternoon' ? 'Ne vedem după prânz' : 'Tură de noapte') : rosterStatus === 'published' ? 'Bucură-te de pauză' : 'Programul publicat nu este disponibil'}</h2><p className="employee-home-time">{loading ? 'Se încarcă programul publicat…' : scheduleUnavailable ? 'Încearcă din nou mai târziu.' : current ? `${current.starts_local.slice(0, 5)} – ${current.ends_local.slice(0, 5)}` : rosterStatus === 'published' ? 'Nu ai ture programate astăzi.' : 'Verifică din nou după publicarea graficului.'}</p>{current && <><p className="employee-home-dept">{dayLabel(current.roster_date)}</p><div className="employee-home-meta"><span>{current.shift_name}</span>{colleagues.slice(0, 2).map((person) => <span key={person.employee_id} title={person.name ?? 'Colega'} aria-label={`Coleg în tură: ${person.name ?? 'Angajat'}`}>{initials(person.name ?? 'Angajat')}</span>)}{colleagues.length > 2 && <span>+{colleagues.length - 2}</span>}</div></>}{showActions && <div className="employee-home-actions"><button type="button" disabled={!!currentRow?.attendance?.clocked_in_at || clockState === 'in' || clockState === 'done'} onClick={() => { setDialog('clock-in'); setFeedback('') }}>Înregistrează intrarea</button><button className="secondary" type="button" disabled={!(currentRow?.attendance?.clocked_in_at || clockState === 'in') || !!currentRow?.attendance?.clocked_out_at || clockState === 'done'} onClick={() => { setDialog('clock-out'); setFeedback('') }}>Înregistrează ieșirea</button></div>}<p className="employee-home-note">{errors.attendance ? 'Starea pontării nu a putut fi verificată. Reîncarcă pagina înainte de a înregistra prezența.' : current ? 'Codul de prezență este disponibil la sosire.' : 'Programul tău este la zi.'}</p></div><div className="employee-home-art" role="img" aria-label="Ilustrație papercraft geometrică pentru tura de lucru"/></section>
      <section className="employee-home-card employee-home-week"><header className="employee-home-card-head"><div><h2>Săptămâna ta</h2><p>Ture și zile libere</p></div><a href="#calendar" aria-label="Deschide programul personal" onClick={(event) => { event.preventDefault(); document.querySelector<HTMLAnchorElement>('.sidebar-nav a[aria-label="Calendar"]')?.click() }}>Calendar</a></header>{scheduleUnavailable ? <p>Programul săptămânal nu este disponibil.</p> : <><div className="employee-home-days">{week.map((date) => { const work = assigned.some((shift) => shift.roster_date === date); return <div className={`employee-home-day${date === today ? ' today' : ''}${work ? ' work' : ''}`} key={date}><span>{new Date(`${date}T12:00:00`).toLocaleDateString('ro-RO', { weekday: 'short' })}</span><b>{Number(date.slice(-2))}</b></div> })}</div><div className="employee-home-legend"><span>Tură</span><span>Liber</span></div>{current && <p className="employee-home-week-detail">{dayLabel(current.roster_date)} · {current.starts_local.slice(0, 5)}–{current.ends_local.slice(0, 5)}</p>}</>}</section>
      <section className="employee-home-card employee-home-market"><header><div><h2>Piața de schimburi</h2><p>Oportunități în secție</p></div><a href="#schimburi" onClick={(event) => { event.preventDefault(); document.querySelector<HTMLAnchorElement>('.sidebar-nav a[aria-label="Schimburi"]')?.click() }}>Deschide →</a></header><div className="employee-home-count"><strong>{errors.offers ? '—' : offers?.length ?? '—'}</strong><span>schimburi disponibile</span></div><p>{loading ? 'Se încarcă oportunitățile…' : errors.offers ? 'Ofertele nu au putut fi încărcate. Încearcă din nou.' : `${offers?.length ?? 0} oferte disponibile`}</p></section>
      <section className="employee-home-card employee-home-activity"><header><div><h2>Solicitări de schimb recente</h2><p>Piața de schimburi</p></div></header>{requests === null ? <p>{loading ? 'Se încarcă solicitările…' : 'Solicitările de schimb nu au putut fi încărcate.'}</p> : requests.length ? <ul>{requests.slice(0, 2).map((request) => <li key={request.id}><span>{request.kind === 'chain_swap' ? 'Schimb în lanț' : 'Solicitare de schimb'}</span><b>{request.state ? activityStateLabels[request.state] ?? 'Înregistrată' : 'Înregistrată'}</b></li>)}</ul> : <p>Nu ai solicitări recente de schimburi.</p>}</section>
    </div>
    {!dialog && feedback && <p className="employee-attendance-result" role="status">{feedback}</p>}<dialog open={!!dialog} className="employee-attendance-dialog" onCancel={() => setDialog(null)}><form onSubmit={submitAttendance}><h2>{dialog === 'clock-in' ? 'Înregistrează intrarea' : 'Înregistrează ieșirea'}</h2><p>Introdu codul numeric comun al secției pentru a înregistra prezența.</p><label htmlFor="employee-attendance-code">Cod numeric</label><input id="employee-attendance-code" aria-label="Cod numeric" value={code} onChange={(event) => setCode(event.target.value.replace(/\D/g, '').slice(0, 6))} inputMode="numeric" autoComplete="off" required/><p>Codul este furnizat de secție.</p>{dialog && feedback && <div role="status">{feedback}</div>}<footer><button type="button" onClick={() => setDialog(null)}>Anulează</button><button type="submit" disabled={busy || code.length !== 6}>{busy ? 'Se înregistrează…' : 'Confirmă'}</button></footer></form></dialog>
  </section>
}
