import { useCallback, useEffect, useMemo, useState } from 'react'
import './monthly-payroll-report.css'

type ReportRow = {
  employee: { id: number; name: string; professional_role: string }
  assignment: { id: number; roster_date: string; shift: string; starts_at: string; ends_at: string }
  attendance: { clocked_in_at: string | null; clocked_out_at: string | null; estimated: boolean; verified: boolean } | null
  classified_absence: { classification: 'CO' | 'CM' | 'E' | 'Ab.'; original_employee_id: number } | null
  status: string
  planned_minutes: number
  worked_minutes: number | null
}
type Summary = {
  employee: { id: number; name: string; professional_role: string }
  planned_minutes: number
  worked_minutes: number
  difference_minutes: number | null
  incomplete_count: number
  estimated_minutes: number
  shift_counts: { morning: number; afternoon: number; night: number }
  leave_hours: { CO: number; CM: number }
  absence_days: { E: number; 'Ab.': number }
  premium_eligible: boolean
}
type Snapshot = {
  month: string
  rows: ReportRow[]
  summary: Summary[]
  submission_blockers: string[]
  sources: { classified_days: Record<string, { date: string; classification: 'CO' | 'CM' | 'E' | 'Ab.' }[]>; roster_inputs: { employee_id: number; date: string; mark: string }[] }
}
type Report = { month: string; status: 'preparation' | 'submitted' | 'returned' | 'approved'; current_version: number; snapshot: Snapshot; versions: { version: number; status: string; submitted_at: string; returns: { reason: string }[]; approved_by_user_id: number | null; approved_at: string | null }[] }

const statusNames: Record<Report['status'], string> = { preparation: 'În pregătire', submitted: 'Trimis spre aprobare', returned: 'Returnat pentru corectare', approved: 'Aprobat' }
const months = (year: number, month: number) => new Date(year, month + 1, 0).getDate()
const minutesLabel = (value: number | null) => value === null ? '—' : `${Math.floor(Math.abs(Math.round(value)) / 60)}:${String(Math.abs(Math.round(value)) % 60).padStart(2, '0')}`
const isoDay = (month: string, day: number) => `${month}-${String(day).padStart(2, '0')}`
const shiftTone = (shift: string) => /afternoon|după-amiază/i.test(shift) ? 'green' : /night|noapte/i.test(shift) ? 'red' : 'blue'

async function csrf(): Promise<Record<string, string>> {
  await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
  const token = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=')
  return token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}
}

async function api<T>(url: string, init?: RequestInit): Promise<T> {
  const headers = { Accept: 'application/json', ...(init?.method ? await csrf() : {}), ...init?.headers }
  const response = await fetch(url, { credentials: 'same-origin', ...init, headers })
  const body = await response.json() as { data?: T; message?: string }
  if (!response.ok) throw new Error(body.message ?? 'Cererea nu a putut fi finalizată.')
  return body.data as T
}

export default function MonthlyPayrollReport({ role }: { role: 'head_nurse' | 'head_doctor' }) {
  const now = new Date()
  const [month, setMonth] = useState(`${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`)
  const [report, setReport] = useState<Report | null>(null)
  const [reason, setReason] = useState('')
  const [returning, setReturning] = useState(false)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const refresh = useCallback(async () => {
    setLoading(true)
    setError('')
    try { setReport(await api<Report>(`/api/payroll-reports?month=${month}`)) }
    catch (caught) { setError(caught instanceof Error ? caught.message : 'Pontajul nu a putut fi încărcat.') }
    finally { setLoading(false) }
  }, [month])
  useEffect(() => { void refresh() }, [refresh])

  const dayCount = months(Number(month.slice(0, 4)), Number(month.slice(5, 7)) - 1)
  const snapshot = report?.snapshot
  const isPastMonth = month < `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`
  const currentVersion = report?.versions.find((version) => version.version === report.current_version)
  const returnedReason = currentVersion?.returns.at(-1)?.reason
  const rowsByEmployee = useMemo(() => {
    const map = new Map<number, ReportRow[]>()
    for (const row of snapshot?.rows ?? []) map.set(row.employee.id, [...(map.get(row.employee.id) ?? []), row])
    return map
  }, [snapshot])

  const run = async (action: 'submit' | 'approve' | 'return') => {
    setSaving(true); setError(''); setNotice('')
    try {
      const data = await api<Report>(`/api/payroll-reports/${action}`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ month, ...(action === 'return' ? { reason } : {}) }) })
      setReport(data); setReturning(false); setReason('')
      setNotice(action === 'submit' ? 'Pontajul a fost trimis spre aprobare.' : action === 'approve' ? 'Pontajul a fost aprobat.' : 'Pontajul a fost returnat pentru corectare.')
    } catch (caught) { setError(caught instanceof Error ? caught.message : 'Acțiunea nu a putut fi finalizată.') }
    finally { setSaving(false) }
  }

  const cellFor = (employeeId: number, date: string) => {
    const row = rowsByEmployee.get(employeeId)?.find((item) => item.assignment.roster_date === date)
    if (row) {
      if (row.classified_absence?.original_employee_id === employeeId) return row.classified_absence.classification
      if (row.status === 'scheduled' || (row.attendance?.clocked_in_at && row.attendance.clocked_out_at)) {
        const hours = Math.round(row.planned_minutes / 60)
        const detail = `${row.assignment.shift} · ${new Date(row.assignment.starts_at).toLocaleTimeString('ro-RO', { hour: '2-digit', minute: '2-digit' })}–${new Date(row.assignment.ends_at).toLocaleTimeString('ro-RO', { hour: '2-digit', minute: '2-digit' })} · ${hours} ore planificate${row.attendance?.clocked_in_at && row.attendance.clocked_out_at ? ` · ${minutesLabel(row.worked_minutes)} lucrate` : ''}`
        return <span className={`pontaj-shift tone-${shiftTone(row.assignment.shift)}`} tabIndex={0} aria-label={detail} title={detail}>{hours}</span>
      }
      return '—'
    }
    const classified = snapshot?.sources.classified_days[String(employeeId)]?.find((day) => day.date === date)
    if (classified) return classified.classification
    const mark = snapshot?.sources.roster_inputs.find((item) => item.employee_id === employeeId && item.date === date && item.mark === 'C')
    return mark ? 'C' : '—'
  }

  return <section className="pontaj-page" aria-labelledby="pontaj-title">
    <header className="pontaj-heading"><div><h1 id="pontaj-title">Pontaj lunar</h1></div><div className="pontaj-actions">
      <button className="pontaj-button" type="button" onClick={() => window.print()}>Exportă PDF</button>
      {role === 'head_nurse' && report && report.status !== 'submitted' && report.status !== 'approved' && <button className="pontaj-button primary" type="button" disabled={saving || loading || !isPastMonth || (snapshot?.submission_blockers.length ?? 1) > 0} onClick={() => void run('submit')}>{report.status === 'returned' ? 'Retrimite spre aprobare' : 'Trimite spre aprobare'}</button>}
      {role === 'head_doctor' && report?.status === 'submitted' && <><button className="pontaj-button" type="button" disabled={saving} onClick={() => setReturning(true)}>Returnează</button><button className="pontaj-button primary" type="button" disabled={saving} onClick={() => void run('approve')}>Aprobă pontajul</button></>}
    </div></header>
    <div className="pontaj-meta"><label htmlFor="pontaj-month">Luna raportată</label><input id="pontaj-month" type="month" value={month} onChange={(event) => setMonth(event.target.value)}/><span className={`pontaj-status state-${report?.status ?? 'preparation'}`}><i aria-hidden="true"/>{report ? statusNames[report.status] : 'Se încarcă'}</span><span className="pontaj-version">Versiunea {report?.current_version ?? 0}</span></div>
    {notice && <p className="pontaj-notice" role="status">{notice}</p>}{error && <p className="pontaj-error" role="alert">{error}</p>}
    {returnedReason && report?.status === 'returned' && <div className="pontaj-return-reason"><strong>Motivul returnării</strong><p>{returnedReason}</p><a href="#pontaj-title">Corectați prezența în DS-011 înainte de retrimitere.</a></div>}
    {role === 'head_nurse' && report?.status !== 'submitted' && report?.status !== 'approved' && (snapshot?.submission_blockers.length ?? 0) > 0 && <div className="pontaj-blockers"><strong>Pontajul nu poate fi trimis încă</strong><ul>{snapshot?.submission_blockers.map((item) => <li key={item}>{item}</li>)}</ul></div>}
    {loading && <p className="pontaj-loading" role="status">Se încarcă pontajul…</p>}
    {!loading && snapshot && <>
      {report?.status !== 'approved' && <p className="pontaj-print-label">Document neaprobat</p>}
      {report?.status === 'approved' && currentVersion?.submitted_at && <p className="pontaj-approval">Versiunea {currentVersion.version} · trimisă {new Date(currentVersion.submitted_at).toLocaleString('ro-RO')}{currentVersion.approved_at ? ` · aprobată ${new Date(currentVersion.approved_at).toLocaleString('ro-RO')}` : ''}</p>}
      <div className="pontaj-summary-strip"><span>{snapshot.summary.length} angajați</span><span>{snapshot.rows.length} ture publicate</span><span>{snapshot.summary.reduce((sum, item) => sum + item.incomplete_count, 0)} înregistrări incomplete</span><span>Orele și diferențele sunt informative</span></div>
      <div className="pontaj-table-frame"><table className="pontaj-table"><colgroup><col className="pontaj-employee-column"/><col className="pontaj-day-column" span={dayCount}/><col className="pontaj-plan-column"/><col className="pontaj-worked-column"/><col className="pontaj-difference-column"/><col className="pontaj-morning-column"/><col className="pontaj-afternoon-column"/><col className="pontaj-night-column"/><col className="pontaj-co-column"/><col className="pontaj-cm-column"/><col className="pontaj-absence-column"/><col className="pontaj-premium-column"/></colgroup><thead><tr><th className="employee-column" rowSpan={2}>Angajat</th><th className="group-head" colSpan={dayCount}>Zilele lunii</th><th className="summary-column" colSpan={10}>Total lunar</th></tr><tr>{Array.from({ length: dayCount }, (_, index) => <th className="day-column" key={index + 1}>{index + 1}</th>)}<th className="sum-head">Plan</th><th className="sum-head">Lucrat</th><th className="sum-head">Diferență</th><th className="sum-head">Dimineață</th><th className="sum-head">După-amiază</th><th className="sum-head">Noapte</th><th className="sum-head">CO</th><th className="sum-head">CM</th><th className="sum-head">E / Ab.</th><th className="sum-head">Spor</th></tr></thead>
        <tbody>{snapshot.summary.map((item) => <tr key={item.employee.id}><th className="employee-column" scope="row">{item.employee.name}<small>{item.employee.professional_role}</small></th>{Array.from({ length: dayCount }, (_, index) => { const date = isoDay(month, index + 1); return <td className="day-column" key={date} data-label={String(index + 1)}>{cellFor(item.employee.id, date)}</td> })}<td className="sum-cell plan">{minutesLabel(item.planned_minutes)}</td><td className="sum-cell worked">{minutesLabel(item.worked_minutes)}</td><td className="sum-cell difference">{minutesLabel(item.difference_minutes)}</td><td className="sum-cell morning">{item.shift_counts.morning}</td><td className="sum-cell afternoon">{item.shift_counts.afternoon}</td><td className="sum-cell night">{item.shift_counts.night}</td><td className="sum-cell co">{item.leave_hours.CO}</td><td className="sum-cell cm">{item.leave_hours.CM}</td><td className="sum-cell absence">{item.absence_days.E} / {item.absence_days['Ab.']}</td><td className="sum-cell premium">{item.premium_eligible ? 'DA' : 'NU'}</td></tr>)}</tbody>
      </table></div>
      <p className="pontaj-footnote">CO și CM sunt raportate separat de orele lucrate. Orele planificate și lucrate sunt atribuite datei de început a turei. Diferența nu reprezintă automat ore suplimentare, plată sau rețineri.</p>
    </>}
    {returning && <div className="pontaj-dialog-backdrop"><form className="pontaj-dialog" onSubmit={(event) => { event.preventDefault(); void run('return') }}><h2>Returnați pontajul</h2><p>Motivul va fi păstrat în istoricul versiunii.</p><label htmlFor="return-reason">Motivul returnării</label><textarea id="return-reason" minLength={8} maxLength={2000} required value={reason} onChange={(event) => setReason(event.target.value)}/><div><button className="pontaj-button" type="button" onClick={() => setReturning(false)}>Anulează</button><button className="pontaj-button primary" type="submit" disabled={saving || reason.trim().length < 8}>Returnează</button></div></form></div>}
  </section>
}
