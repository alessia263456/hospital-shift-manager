import { useEffect, useRef, useState } from 'react'
import { bucharestDate, bucharestGreeting, eligibleAttendanceAction, romanianDate } from './dashboardAttendance'
import type { CalendarDate } from './types'
import './employee-dashboard.css'

type User = { employeeId: number | null; name: string; role: string }
type Shift = { id: number; roster_date: string; shift_code: string; shift_name: string; starts_local: string; ends_local: string; colleagues?: { employee_id: number; name: string | null; professional_role?: string }[] }
type Assignment = { occurrence_id: number; employee_id: number; employee_name?: string; professional_role?: string }
type AttendanceRow = { assignment: { id: number; roster_date: string; shift: string; starts_at: string; ends_at: string }; attendance: { clocked_in_at?: string | null; clocked_out_at?: string | null } | null; status: string }
type Offer = { id: string; date?: string; shift_name?: string; owner?: { name?: string } }
type Activity = { id: string; state?: string; kind?: string; created_at?: string; decided_at?: string | null; participants?: { employee_id: number; name: string | null }[] }
type PersonalMark = { date: string; mark: 'C' | 'L' }
type ShiftResponse = { data: Shift[]; meta?: { calendar?: CalendarDate[] } }
type RosterResponse = { data: { status: string; assignments: Assignment[]; personal_marks?: PersonalMark[] } }
const activityStateLabels: Record<string, string> = { awaiting_recipient: 'Așteaptă răspunsul colegului', awaiting_participants: 'Așteaptă acordul participanților', awaiting_owner: 'Așteaptă răspunsul proprietarului', pending_approval: 'În așteptarea aprobării', approved: 'Aprobată', rejected: 'Respinsă', cancelled: 'Anulată', withdrawn: 'Retrasă', expired: 'Expirată', invalid: 'Invalidată' }
const monthNow = () => bucharestDate(new Date()).slice(0, 7)
async function read<T>(path: string): Promise<T> { const response = await fetch(path, { credentials: 'same-origin', headers: { Accept: 'application/json' } }); const body = await response.json().catch(() => ({})); if (!response.ok) throw new Error(body.message || 'Datele nu au putut fi încărcate. Încearcă din nou.'); return body }
function dayLabel(date: string) { return romanianDate(new Date(`${date}T12:00:00`), { weekday: 'long', day: 'numeric', month: 'long' }) }
function offerCountDescriptor(count: number) { return count === 1 ? 'schimb disponibil' : count >= 20 ? 'de schimburi disponibile' : 'schimburi disponibile' }
function shiftTone(code: string) { return code.includes('afternoon') ? 'green' : code.includes('night') ? 'red' : 'blue' }
async function csrf(): Promise<Record<string, string>> { await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' }); const token = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('='); return token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {} }

export default function EmployeeDashboard({ user }: { user: User }) {
  const [month] = useState(monthNow)
  const [now] = useState(() => new Date())
  const [today] = useState(() => bucharestDate(new Date()))
  const [displayDate] = useState(() => romanianDate(now, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }))
  const [shifts, setShifts] = useState<Shift[] | null>(null)
  const [calendarDates, setCalendarDates] = useState<CalendarDate[]>([])
  const [rosterStatus, setRosterStatus] = useState('')
  const [assignments, setAssignments] = useState<Assignment[] | null>(null)
  const [personalMarks, setPersonalMarks] = useState<PersonalMark[]>([])
  const [offers, setOffers] = useState<Offer[] | null>(null)
  const [requests, setRequests] = useState<Activity[] | null>(null)
  const [attendance, setAttendance] = useState<AttendanceRow[]>([])
  const [errors, setErrors] = useState({ shifts: false, roster: false, offers: false, requests: false, attendance: false })
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [dialog, setDialog] = useState<'clock-in' | 'clock-out' | null>(null)
  const attendanceDialog = useRef<HTMLDialogElement>(null)
  const [code, setCode] = useState('')
  const [feedback, setFeedback] = useState('')
  useEffect(() => {
    let alive = true
    Promise.allSettled([
      read<ShiftResponse>(`/api/shifts?month=${month}`), read<RosterResponse>(`/api/rosters?month=${month}`), read<{ data: Offer[] }>('/api/marketplace/offers'), read<{ data: Activity[] }>('/api/marketplace/requests'),
      read<{ data: AttendanceRow[] }>(`/api/attendance?month=${month}`),
    ]).then(([shiftResult, rosterResult, offerResult, requestResult, attendanceResult]) => {
      if (!alive) return
      setErrors({ shifts: shiftResult.status === 'rejected', roster: rosterResult.status === 'rejected', offers: offerResult.status === 'rejected', requests: requestResult.status === 'rejected', attendance: attendanceResult.status === 'rejected' })
      if (shiftResult.status === 'fulfilled') {
        setShifts(shiftResult.value.data)
        setCalendarDates(shiftResult.value.meta?.calendar ?? [])
      }
      if (rosterResult.status === 'fulfilled') {
        setRosterStatus(rosterResult.value.data.status)
        setAssignments(rosterResult.value.data.status === 'published' ? rosterResult.value.data.assignments : [])
        setPersonalMarks(rosterResult.value.data.status === 'published' ? rosterResult.value.data.personal_marks ?? [] : [])
      }
      if (offerResult.status === 'fulfilled') setOffers(offerResult.value.data)
      if (requestResult.status === 'fulfilled') setRequests(requestResult.value.data)
      if (attendanceResult.status === 'fulfilled') setAttendance(attendanceResult.value.data)
    }).finally(() => { if (alive) setLoading(false) })
    return () => { alive = false }
  }, [month])
  useEffect(() => {
    const element = attendanceDialog.current
    if (!element) return
    if (dialog && !element.open) element.showModal()
    if (!dialog && element.open) element.close()
  }, [dialog])
  const assigned = shifts?.filter((shift) => assignments?.some((item) => item.occurrence_id === shift.id && item.employee_id === user.employeeId)) ?? []
  const marksByDate = new Map(personalMarks.map((mark) => [mark.date, mark.mark]))
  const calendarByDate = new Map(calendarDates.map((date) => [date.date, date]))
  const nextShift = assigned.find((shift) => shift.roster_date > today)
  const activeOvernight = attendance.find((row) => row.assignment.roster_date < today && row.assignment.ends_at.startsWith(today) && row.attendance?.clocked_in_at && !row.attendance.clocked_out_at)
  const current = assigned.find((shift) => shift.roster_date === today) ?? (activeOvernight ? assigned.find((shift) => shift.roster_date === activeOvernight.assignment.roster_date && shift.shift_name === activeOvernight.assignment.shift) : undefined)
  const state = loading ? 'loading' : !current ? 'dayoff' : current.shift_code.includes('night') ? 'night' : current.shift_code.includes('afternoon') ? 'afternoon' : 'morning'
  const attendanceAction = !loading && !errors.attendance ? eligibleAttendanceAction(attendance, user.employeeId, new Date()) : null
  const weekStart = new Date(`${today}T12:00:00`); weekStart.setDate(weekStart.getDate() - ((weekStart.getDay() + 6) % 7))
  const week = Array.from({ length: 7 }, (_, index) => { const date = new Date(weekStart); date.setDate(date.getDate() + index); return date.toLocaleDateString('sv-SE') })
  async function submitAttendance(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); if (!attendanceAction) return
    setBusy(true); setFeedback('')
    try {
      const headers = await csrf()
      const response = await fetch(`/api/attendance/${attendanceAction.type}`, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...headers }, body: JSON.stringify({ assignment_id: attendanceAction.assignmentId, code }) })
      const result = await response.json().catch(() => ({}))
      if (!response.ok) throw new Error(result.message || 'Pontarea nu a putut fi înregistrată. Verifică codul și încearcă din nou.')
      const savedAt = new Date().toISOString()
      setAttendance((rows) => rows.map((row) => row.assignment.id !== attendanceAction.assignmentId ? row : { ...row, attendance: { ...row.attendance, ...(attendanceAction.type === 'clock-in' ? { clocked_in_at: savedAt } : { clocked_out_at: savedAt }) } }))
      setFeedback(attendanceAction.type === 'clock-in' ? 'Pontarea de intrare a fost înregistrată.' : 'Pontarea de ieșire a fost înregistrată.'); setCode(''); setDialog(null)
    } catch (reason) { setFeedback(reason instanceof Error ? reason.message : 'Pontarea nu a putut fi înregistrată.') } finally { setBusy(false) }
  }
  const scheduleUnavailable = errors.shifts || errors.roster
  const hasErrors = Object.values(errors).some(Boolean)
  return <section className="employee-home" aria-labelledby="employee-home-title">
    <header className="employee-home-welcome"><div><h1 id="employee-home-title">Bună, {user.name.split(' ')[0]}!</h1></div><p className="employee-home-date">{displayDate}</p></header>
    {hasErrors && <p className="employee-home-error" role="alert">Unele informații nu au putut fi încărcate. Datele disponibile sunt afișate.</p>}
    <div className="employee-home-grid">
      <section className={`employee-home-card employee-home-hero hero-${state}`} aria-labelledby="employee-home-shift-title" aria-live="polite" aria-busy={loading}>
        <div className="employee-home-hero-copy">
          {loading ? <div className="employee-home-skeleton" aria-label="Se încarcă programul" role="status"><i/><i/><i/><i/></div> : <>
            <p className="employee-home-kicker">{scheduleUnavailable ? 'Program indisponibil' : current ? current.roster_date === today ? 'Tura de astăzi' : 'Tura de noapte în desfășurare' : rosterStatus === 'published' ? 'Astăzi ești liberă' : 'Grafic nepublicat'}</p>
            <h2 id="employee-home-shift-title">{scheduleUnavailable ? 'Tura nu este disponibilă' : bucharestGreeting(now)}</h2>
            <p className="employee-home-time">{scheduleUnavailable ? 'Încearcă din nou mai târziu.' : current ? `${current.starts_local.slice(0, 5)} – ${current.ends_local.slice(0, 5)}` : rosterStatus === 'published' ? 'Nu ai ture programate astăzi.' : 'Verifică din nou după publicarea graficului.'}</p>
            {current && <><p className="employee-home-dept">{dayLabel(current.roster_date)}</p><div className="employee-home-meta"><span>{current.shift_name}</span></div></>}
            {attendanceAction && <div className="employee-home-actions"><button className={attendanceAction.type === 'clock-out' ? 'secondary' : ''} type="button" onClick={() => { setDialog(attendanceAction.type); setFeedback('') }}>{attendanceAction.type === 'clock-in' ? 'Înregistrează intrarea' : 'Înregistrează ieșirea'}</button></div>}
            {errors.attendance && <p className="employee-home-note">Starea pontării nu a putut fi verificată. Reîncarcă pagina înainte de a înregistra prezența.</p>}
            {current && !errors.attendance && <p className="employee-home-note">Codul de prezență este disponibil la sosire.</p>}
          </>}
        </div>
        {!loading && <div className="employee-home-art" role="img" aria-label="Ilustrație papercraft geometrică pentru tura de lucru"/>}
      </section>
      <section className="employee-home-card employee-home-week" aria-busy={loading}>
        <header className="employee-home-card-head"><div><h2>Săptămâna ta</h2><p>Ture și zile libere</p></div><a href="#calendar" aria-label="Deschide programul personal" onClick={(event) => { event.preventDefault(); document.querySelector<HTMLAnchorElement>('.sidebar-nav a[aria-label="Calendar"]')?.click() }}>Calendar</a></header>
        {loading ? <div className="employee-home-skeleton week" aria-label="Se încarcă săptămâna" role="status"><i/><i/><i/><i/><i/><i/><i/></div> : scheduleUnavailable ? <p>Programul săptămânal nu este disponibil.</p> : <>
          <div className="employee-home-days">{week.map((date) => {
            const shift = assigned.find((item) => item.roster_date === date)
            const mark = marksByDate.get(date)
            const calendarDate = calendarByDate.get(date)
            const notices = [calendarDate?.is_public_holiday ? `Sărbătoare legală: ${calendarDate.public_holiday_name ?? 'sărbătoare legală'}` : null, calendarDate?.closure.is_closed ? 'Zi de închidere a secției' : null].filter((notice): notice is string => notice !== null)
            const day = new Date(`${date}T12:00:00`)
            const weekday = romanianDate(day, { weekday: 'short' })
            const fullDate = romanianDate(day, { weekday: 'long', day: 'numeric', month: 'long' })
            return <div className={`employee-home-day${date === today ? ' today' : ''}${shift ? ` tone-${shiftTone(shift.shift_code)}` : ''}${mark ? ` mark-${mark}` : ''}`} key={date} role="group" aria-label={`${fullDate}${notices.length ? `, ${notices.join(', ')}` : ''}`}><span aria-hidden="true">{weekday.slice(0, 2)}</span><b>{Number(date.slice(-2))}{notices.length > 0 && <sup className="calendar-special-marker" aria-hidden="true">*</sup>}</b></div>
          })}</div>
          <div className="employee-home-legend"><span><i className="legend-morning"/>Zi</span><span><i className="legend-afternoon"/>După-amiază</span><span><i className="legend-night"/>Noapte</span><span><i className="legend-free"/>Liber</span></div>
          {nextShift && <p className="employee-home-week-detail">Următoarea tură: {dayLabel(nextShift.roster_date)} · {nextShift.starts_local.slice(0, 5)}–{nextShift.ends_local.slice(0, 5)}</p>}
        </>}
      </section>
      <section className="employee-home-card employee-home-market" aria-busy={loading}>
        <header><div><h2>Piața de schimburi</h2></div><a href="#schimburi" onClick={(event) => { event.preventDefault(); document.querySelector<HTMLAnchorElement>('.sidebar-nav a[aria-label="Schimburi"]')?.click() }}>Deschide →</a></header>
        {loading ? <div className="employee-home-skeleton market" aria-label="Se încarcă ofertele" role="status"><i/><i/></div> : <>
          <div className="employee-home-count"><strong>{errors.offers ? '—' : offers?.length ?? 0}</strong>{!errors.offers && <> <span>{offerCountDescriptor(offers?.length ?? 0)}</span></>}</div>
          {errors.offers && <p>Ofertele nu au putut fi încărcate. Încearcă din nou.</p>}
        </>}
      </section>
      <section className="employee-home-card employee-home-activity" aria-busy={loading}>
        <header><div><h2>Solicitări de schimb recente</h2></div></header>
        {loading ? <div className="employee-home-skeleton activity" aria-label="Se încarcă solicitările" role="status"><i/><i/><i/></div> : requests === null ? <p>Solicitările de schimb nu au putut fi încărcate.</p> : requests.length ? <ul>{requests.slice(0, 2).map((request) => {
          const partners = (request.participants ?? []).filter((participant) => participant.employee_id !== user.employeeId && participant.name).map((participant) => participant.name as string)
          const partner = partners.length ? `Schimb cu ${partners.join(', ')}` : request.kind === 'chain_swap' ? 'Schimb în lanț' : 'Solicitare de schimb'
          return <li key={request.id}><span>{partner}</span><b>{request.state ? activityStateLabels[request.state] ?? 'Înregistrată' : 'Înregistrată'}</b>{request.state === 'approved' && request.decided_at && <time dateTime={request.decided_at}>Aprobată pe {romanianDate(new Date(request.decided_at), { day: 'numeric', month: 'long' })}</time>}</li>
        })}</ul> : <p>Nu ai solicitări recente de schimburi.</p>}
      </section>
    </div>
    {!dialog && feedback && <p className="employee-attendance-result" role="status">{feedback}</p>}<dialog ref={attendanceDialog} className="employee-attendance-dialog" onCancel={() => setDialog(null)} onClose={() => setDialog(null)}><form onSubmit={submitAttendance}><h2>{dialog === 'clock-in' ? 'Înregistrează intrarea' : 'Înregistrează ieșirea'}</h2><p>Introdu codul numeric comun al secției pentru a înregistra prezența.</p><label htmlFor="employee-attendance-code">Cod numeric</label><input id="employee-attendance-code" aria-label="Cod numeric" value={code} onChange={(event) => setCode(event.target.value.replace(/\D/g, '').slice(0, 6))} inputMode="numeric" autoComplete="off" required/><p>Codul este furnizat de secție.</p>{dialog && feedback && <div role="status">{feedback}</div>}<footer><button type="button" onClick={() => setDialog(null)}>Anulează</button><button type="submit" disabled={busy || code.length !== 6}>{busy ? 'Se înregistrează…' : 'Confirmă'}</button></footer></form></dialog>
  </section>
}
