import { useEffect, useMemo, useState, type FormEvent } from 'react'
import { ChevronLeft, ChevronRight, Clock3, Search, ShieldCheck } from 'lucide-react'
import { formatDuration, summarizeAttendance, type AttendanceRow, type ClassifiedAbsenceMonth, type EmployeeIdentity, type RosterInputMonth } from './attendance-month'
import './attendance-review.css'

type AttendanceResponse = { month: string; data: AttendanceRow[] }
type Editor = { row: AttendanceRow; clockIn: string; clockOut: string; verified: boolean }
type AttendanceReviewSources = { absences: ClassifiedAbsenceMonth[]; rosterInputs: RosterInputMonth[]; employees: EmployeeIdentity[] }
const attendanceLoadError = 'Înregistrările de prezență nu au putut fi încărcate. Încearcă din nou.'

async function fetchMonthRows(month: string) {
  const response = await fetch(`/api/attendance?month=${month}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
  if (!response.ok) throw new Error(attendanceLoadError)
  return (await response.json() as AttendanceResponse).data
}

async function fetchReviewSources(month: string): Promise<AttendanceReviewSources | null> {
  async function optionalData<T>(url: string): Promise<T[] | null> {
    try {
      const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      if (!response.ok) return null
      return (await response.json() as { data: T[] }).data
    } catch { return null }
  }
  const [absences, rosterInputs, employees] = await Promise.all([
    optionalData<ClassifiedAbsenceMonth>(`/api/absences?month=${month}`),
    optionalData<RosterInputMonth>(`/api/roster-inputs?month=${month}`),
    optionalData<EmployeeIdentity>('/api/employees'),
  ])
  return absences && rosterInputs && employees ? { absences, rosterInputs, employees } : null
}

async function csrfHeaders(): Promise<Record<string, string>> {
  await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
  const token = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=')
  return token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}
}

function localInput(value: string | null | undefined) {
  if (!value) return ''
  const date = new Date(value)
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}T${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`
}

function localIso(value: string) {
  return new Date(value).toISOString()
}

function monthNow() {
  return new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Bucharest', year: 'numeric', month: '2-digit' }).format(new Date())
}

function shiftMonth(value: string, delta: number) {
  const [year, month] = value.split('-').map(Number)
  const date = new Date(Date.UTC(year, month - 1 + delta, 1))
  return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}`
}

function monthLabel(value: string) {
  const [year, month] = value.split('-').map(Number)
  return new Intl.DateTimeFormat('ro-RO', { month: 'long', year: 'numeric', timeZone: 'Europe/Bucharest' }).format(new Date(Date.UTC(year, month - 1, 15)))
}

function dateLabel(value: string) {
  return new Intl.DateTimeFormat('ro-RO', { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date(value))
}

function timeLabel(value: string | null | undefined) {
  return value ? new Intl.DateTimeFormat('ro-RO', { hour: '2-digit', minute: '2-digit' }).format(new Date(value)) : '—'
}

function correctionPair(values: Record<string, unknown>) {
  return `${timeLabel(typeof values.clocked_in_at === 'string' ? values.clocked_in_at : null)} → ${timeLabel(typeof values.clocked_out_at === 'string' ? values.clocked_out_at : null)}`
}

function reviewLabel(row: AttendanceRow, now: number) {
  if (row.classified_absence) return `Absență ${row.classified_absence.classification}`
  if (row.absence) return 'Absență raportată'
  if (Date.parse(row.assignment.ends_at) > now) return 'Planificată'
  if (!row.attendance || !row.attendance.clocked_in_at || !row.attendance.clocked_out_at) return 'Incompletă'
  if (row.attendance.clock_out_estimated && !row.attendance.verified) return 'Estimată'
  if (row.attendance.corrections.length) return 'Corectată'
  return 'Completă'
}

export default function AttendanceReview() {
  const [month, setMonth] = useState(monthNow)
  const [rows, setRows] = useState<AttendanceRow[]>([])
  const [sources, setSources] = useState<AttendanceReviewSources | null>(null)
  const [loading, setLoading] = useState(true)
  const [now, setNow] = useState(0)
  const [error, setError] = useState('')
  const [query, setQuery] = useState('')
  const [onlyReview, setOnlyReview] = useState(false)
  const [selectedEmployee, setSelectedEmployee] = useState<number | null>(null)
  const [editor, setEditor] = useState<Editor | null>(null)
  const [saving, setSaving] = useState(false)
  const [feedback, setFeedback] = useState('')

  async function load(nextMonth = month) {
    try {
      setRows(await fetchMonthRows(nextMonth))
      setSources(await fetchReviewSources(nextMonth))
      setNow(Date.now())
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Înregistrările de prezență nu au putut fi încărcate.')
    } finally { setLoading(false) }
  }

  useEffect(() => {
    let active = true
    void Promise.all([fetchMonthRows(month), fetchReviewSources(month)]).then(([result, reviewSources]) => {
      if (active) { setRows(result); setSources(reviewSources); setNow(Date.now()) }
    }).catch((reason: unknown) => {
      if (active) setError(reason instanceof Error ? reason.message : attendanceLoadError)
    }).finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [month])

  const employees = useMemo(() => summarizeAttendance(rows, now, sources ?? undefined), [rows, now, sources])
  const filtered = employees.filter((person) => person.employee.name.toLocaleLowerCase('ro').includes(query.toLocaleLowerCase('ro')) && (!onlyReview || person.reviewCount > 0))
  const selected = selectedEmployee === null ? null : employees.find((person) => person.employee.id === selectedEmployee) ?? null

  function openEditor(row: AttendanceRow) {
    setEditor({ row, clockIn: localInput(row.attendance?.clocked_in_at), clockOut: localInput(row.attendance?.clocked_out_at), verified: row.attendance?.verified ?? false })
    setFeedback('')
  }

  async function saveEditor(event: FormEvent) {
    event.preventDefault()
    if (!editor || !editor.clockIn || !editor.clockOut || new Date(editor.clockOut) <= new Date(editor.clockIn)) return
    setSaving(true)
    setFeedback('')
    try {
      const headers = await csrfHeaders()
      const isManual = editor.row.attendance === null
      const url = isManual ? '/api/attendance/manual' : `/api/attendance/${editor.row.attendance?.id}`
      const response = await fetch(url, { method: isManual ? 'POST' : 'PATCH', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...headers }, body: JSON.stringify({ assignment_id: editor.row.assignment.id, clocked_in_at: localIso(editor.clockIn), clocked_out_at: localIso(editor.clockOut), verified: editor.verified }) })
      const result = await response.json().catch(() => ({})) as { message?: string }
      if (!response.ok) throw new Error(result.message || 'Pontarea nu a putut fi salvată.')
      setEditor(null)
      setFeedback(isManual ? 'Pontarea a fost introdusă și verificată.' : 'Corecția a fost salvată cu istoric.')
      setLoading(true)
      await load()
    } catch (reason) {
      setFeedback(reason instanceof Error ? reason.message : 'Pontarea nu a putut fi salvată.')
    } finally { setSaving(false) }
  }

  return <section className="attendance-review" aria-label="Revizuire lunară a prezenței">
    <header className="attendance-review-header">
      <div><p className="attendance-review-eyebrow">Secția ATI · Pontaj și prezență</p><h1>Prezență</h1></div>
      <div className="attendance-month-picker"><button type="button" aria-label="Luna anterioară" onClick={() => { setSelectedEmployee(null); setLoading(true); setError(''); setMonth(shiftMonth(month, -1)) }}><ChevronLeft aria-hidden="true"/></button><strong aria-live="polite">{monthLabel(month)}</strong><button type="button" aria-label="Luna următoare" onClick={() => { setSelectedEmployee(null); setLoading(true); setError(''); setMonth(shiftMonth(month, 1)) }}><ChevronRight aria-hidden="true"/></button></div>
    </header>

    {feedback && !editor && <p className="attendance-review-feedback" role="status">{feedback}</p>}
    {error && <div className="attendance-review-error" role="alert"><p>{error}</p><button type="button" onClick={() => { setLoading(true); setError(''); void load() }}>Încearcă din nou</button></div>}
    {loading && <div className="attendance-review-loading" role="status" aria-label="Se încarcă prezențele">Se încarcă înregistrările lunii…</div>}
    {!loading && !error && !selected && <>
      <div className="attendance-review-toolbar"><label className="attendance-search"><Search aria-hidden="true"/><span className="sr-only">Caută angajat</span><input type="search" placeholder="Caută angajat" value={query} onChange={(event) => setQuery(event.target.value)}/></label><div className="attendance-review-filters" role="group" aria-label="Filtrează angajații"><button type="button" aria-pressed={!onlyReview} onClick={() => setOnlyReview(false)}>Toți</button><button type="button" aria-pressed={onlyReview} onClick={() => setOnlyReview(true)}>Necesită verificare <span>{employees.reduce((sum, person) => sum + person.reviewCount, 0)}</span></button></div></div>
      {filtered.length === 0 ? <div className="attendance-review-empty">{employees.length ? 'Niciun angajat nu corespunde filtrului.' : 'Nu există ture publicate sau absențe clasificate pentru această lună.'}</div> : <div className="attendance-summary-list"><div className="attendance-summary-heading" aria-hidden="true"><span>Angajat</span><span>Planificat</span><span>Lucrat</span><span>Diferență</span><span>CO</span><span>CM</span><span>E</span><span>Ab.</span><span>Spor tură</span></div>{filtered.map((person) => <button className="attendance-summary-row" type="button" key={person.employee.id} onClick={() => { setSelectedEmployee(person.employee.id); setFeedback('') }}><span className="attendance-summary-name"><strong>{person.employee.name}</strong><small>{person.employee.professional_role}</small>{person.reviewCount > 0 && <em>{person.reviewCount} de verificat</em>}</span><span data-label="Planificat">{formatDuration(person.planned)}</span><span data-label="Lucrat">{formatDuration(person.worked)}{person.estimated > 0 && <small className="attendance-estimated-mark">*</small>}</span><span data-label="Diferență">{formatDuration(person.difference)}</span><span data-label="CO">{person.leaveHours ? formatDuration(person.leaveHours.CO) : '—'}</span><span data-label="CM">{person.leaveHours ? formatDuration(person.leaveHours.CM) : '—'}</span><span data-label="E">{person.absenceDays?.E ?? '—'}</span><span data-label="Ab.">{person.absenceDays?.['Ab.'] ?? '—'}</span><span data-label="Spor tură">{person.premiumEligible === null ? '—' : person.premiumEligible ? 'Da' : 'Nu'}</span></button>)}</div>}
      <p className="attendance-review-note">* Include ore estimate. Înregistrările incomplete nu sunt tratate ca zero; diferența rămâne necalculată până la completare. CO și CM reprezintă 8 ore separate pe dată; E și Ab. sunt afișate ca număr de date. Sporul urmează D-012 și se bazează pe graficul publicat și marcajele C.</p>
    </>}

    {!loading && !error && selected && <section className="attendance-person-review" aria-label={`Înregistrările lunare ale angajatului ${selected.employee.name}`}>
      <button className="attendance-back" type="button" onClick={() => setSelectedEmployee(null)}>‹ Înapoi la listă</button><header><div><p className="attendance-review-eyebrow">Prezență · {monthLabel(month)}</p><h2>{selected.employee.name}</h2><p>{selected.employee.professional_role}</p></div><div className="attendance-person-totals"><span>Planificat <strong>{formatDuration(selected.planned)} h</strong></span><span>Lucrat <strong>{formatDuration(selected.worked)} h</strong></span><span>Diferență <strong>{formatDuration(selected.difference)} h</strong></span><span>CO <strong>{selected.leaveHours ? formatDuration(selected.leaveHours.CO) : '—'} h</strong></span><span>CM <strong>{selected.leaveHours ? formatDuration(selected.leaveHours.CM) : '—'} h</strong></span><span>E <strong>{selected.absenceDays?.E ?? '—'} zile</strong></span><span>Ab. <strong>{selected.absenceDays?.['Ab.'] ?? '—'} zile</strong></span><span>Spor tură <strong>{selected.premiumEligible === null ? '—' : selected.premiumEligible ? 'Da' : 'Nu'}</strong></span></div></header>
      <h3>Înregistrări zilnice</h3>
      {selected.rows.length === 0 ? <div className="attendance-review-empty">Nu există înregistrări pentru această lună.</div> : <div className="attendance-record-list">{selected.rows.map((row) => {
        const ended = Date.parse(row.assignment.ends_at) <= now
        const canEdit = ended && !row.absence && !row.classified_absence
        const duration = row.attendance?.clocked_in_at && row.attendance.clocked_out_at ? (Date.parse(row.attendance.clocked_out_at) - Date.parse(row.attendance.clocked_in_at)) / 60_000 : null
        return <article className="attendance-record" key={row.assignment.id}><div className="attendance-record-main"><div><strong>{dateLabel(`${row.assignment.roster_date}T12:00:00`)}</strong><small>{row.assignment.shift}</small></div><span><small>Intrare</small>{timeLabel(row.attendance?.clocked_in_at)}</span><span><small>Ieșire</small>{timeLabel(row.attendance?.clocked_out_at)}{row.attendance?.clock_out_estimated && <em>estimată</em>}</span><span><small>Planificat</small>{formatDuration((Date.parse(row.assignment.ends_at) - Date.parse(row.assignment.starts_at)) / 60_000)} h</span><span><small>Lucrat</small>{formatDuration(duration)} h</span><span className="attendance-record-status"><small>Stare</small>{reviewLabel(row, now)}</span></div>
          {row.attendance?.corrections.length ? <details className="attendance-history"><summary>Istoric corecții ({row.attendance.corrections.length})</summary>{row.attendance.corrections.map((correction) => <div className="attendance-history-entry" key={correction.version}><strong>Versiunea {correction.version} · {timeLabel(correction.created_at)}</strong><span>Anterior: {correctionPair(correction.previous)}</span><span>Corectat: {correctionPair(correction.replacement)}</span></div>)}</details> : null}
          {canEdit && <button className="attendance-record-action" type="button" onClick={() => openEditor(row)}>{row.attendance ? 'Corectează și verifică' : 'Introdu pontarea lipsă'}</button>}
        </article>
      })}</div>}
    </section>}

    {editor && <div className="attendance-editor-overlay" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget && !saving) setEditor(null) }}><form className="attendance-editor" role="dialog" aria-modal="true" aria-labelledby="attendance-editor-title" onSubmit={saveEditor}><header><div><h2 id="attendance-editor-title">{editor.row.attendance ? 'Corectează pontajul' : 'Introdu pontarea lipsă'}</h2><p>{editor.row.employee.name} · {dateLabel(`${editor.row.assignment.roster_date}T12:00:00`)}</p></div><button type="button" aria-label="Închide" onClick={() => setEditor(null)}>×</button></header><div className="attendance-editor-planned"><span>{editor.row.assignment.shift}</span><strong>{timeLabel(editor.row.assignment.starts_at)}–{timeLabel(editor.row.assignment.ends_at)} · {formatDuration((Date.parse(editor.row.assignment.ends_at) - Date.parse(editor.row.assignment.starts_at)) / 60_000)} h</strong></div><div className="attendance-editor-fields"><label>Intrare<input type="datetime-local" required value={editor.clockIn} onChange={(event) => setEditor({ ...editor, clockIn: event.target.value })}/></label><label>Ieșire<input type="datetime-local" required value={editor.clockOut} onChange={(event) => setEditor({ ...editor, clockOut: event.target.value })}/></label></div><p className="attendance-editor-preview"><Clock3 aria-hidden="true"/> Durată calculată: <strong>{editor.clockIn && editor.clockOut && new Date(editor.clockOut) > new Date(editor.clockIn) ? `${formatDuration((new Date(editor.clockOut).getTime() - new Date(editor.clockIn).getTime()) / 60_000)} h` : '—'}</strong></p><label className="attendance-verification"><input type="checkbox" checked={editor.verified} onChange={(event) => setEditor({ ...editor, verified: event.target.checked })}/> Verificată de asistenta șefă</label>{feedback && <p className="attendance-editor-error" role="alert">{feedback}</p>}<footer><button type="button" disabled={saving} onClick={() => setEditor(null)}>Anulează</button><button type="submit" disabled={saving || !editor.verified || !editor.clockIn || !editor.clockOut || new Date(editor.clockOut) <= new Date(editor.clockIn)}><ShieldCheck aria-hidden="true"/>{saving ? 'Se salvează…' : 'Salvează verificarea'}</button></footer></form></div>}
  </section>
}
