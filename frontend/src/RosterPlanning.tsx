import { useEffect, useMemo, useRef, useState } from 'react'
import { CalendarClock, CalendarDays, CalendarOff, CalendarX, ChevronLeft, ChevronRight } from 'lucide-react'
import type { CalendarDate, ClosurePeriod, ClosureWarning, EmployeeProfile, ShiftDefinition, ShiftOccurrence } from './types'

type CalendarDay = CalendarDate
type ShiftResponse = { data: ShiftOccurrence[]; meta?: { calendar?: CalendarDay[] } }
type DialogName = 'shifts' | 'closures' | null
const shiftLabels: Record<string, string> = { weekday_morning: 'Dimineață', weekday_afternoon: 'După-amiază', weekday_night: 'Noapte', weekend_morning: 'Zi weekend', weekend_night: 'Noapte weekend' }
const monthTitle = (month: string) => new Date(`${month}-01T12:00:00`).toLocaleDateString('ro-RO', { month: 'long', year: 'numeric', timeZone: 'Europe/Bucharest' })
const iso = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`
const currentMonth = () => {
  const parts = new Intl.DateTimeFormat('en', { timeZone: 'Europe/Bucharest', year: 'numeric', month: '2-digit' }).formatToParts(new Date())
  return `${parts.find((part) => part.type === 'year')?.value}-${parts.find((part) => part.type === 'month')?.value}`
}
const daysInMonth = (month: string) => new Date(Number(month.slice(0, 4)), Number(month.slice(5, 7)), 0).getDate()
const dateLabel = (date: string) => new Date(`${date}T12:00:00`).toLocaleDateString('ro-RO', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Europe/Bucharest' })
const closureDateLabel = (date: string) => { const [year, month, day] = date.split('-'); return `${day}/${month}/${year}` }
const formatClosureInput = (value: string) => { const digits = value.replace(/\D/g, '').slice(0, 8); return `${digits.slice(0, 2)}${digits.length >= 2 ? '/' : ''}${digits.length > 2 ? digits.slice(2, 4) : ''}${digits.length >= 4 ? '/' : ''}${digits.length > 4 ? digits.slice(4) : ''}` }
const closureDateIso = (value: string) => { const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(value); if (!match) return ''; const [, day, month, year] = match; const date = new Date(Number(year), Number(month) - 1, Number(day)); return date.getFullYear() === Number(year) && date.getMonth() === Number(month) - 1 && date.getDate() === Number(day) ? `${year}-${month}-${day}` : '' }
const closureLabel = (dateMeta?: CalendarDay) => dateMeta?.closure ? `Perioadă de închidere: ${dateLabel(dateMeta.closure.start_date)} – ${dateLabel(dateMeta.closure.end_date)}` : 'Perioadă de închidere'

async function csrfHeaders(): Promise<Record<string, string>> {
  await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
  const token = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=')
  return token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}
}

async function json<T>(url: string, init?: RequestInit): Promise<T> {
  const method = init?.method?.toUpperCase() ?? 'GET'
  const csrf = method === 'GET' || method === 'HEAD' ? {} : await csrfHeaders()
  const response = await fetch(url, { credentials: 'same-origin', ...init, headers: { Accept: 'application/json', ...(init?.body ? { 'Content-Type': 'application/json' } : {}), ...csrf, ...init?.headers } })
  const body = await response.json().catch(() => ({}))
  if (!response.ok) {
    const errors = body.errors ? Object.values(body.errors).flat().join(' ') : body.message
    throw new Error(errors || 'Solicitarea nu a putut fi efectuată.')
  }
  return body as T
}

type RosterData = { employees: EmployeeProfile[]; occurrences: ShiftOccurrence[]; calendar: CalendarDay[] }

async function fetchRoster(month: string): Promise<RosterData> {
  const [staff, shifts] = await Promise.all([
    json<{ data: EmployeeProfile[] }>('/api/employees'),
    json<ShiftResponse>(`/api/shifts?month=${month}`),
  ])
  const expectedDates = Array.from({ length: daysInMonth(month) }, (_, index) => `${month}-${String(index + 1).padStart(2, '0')}`)
  const calendar = shifts.meta?.calendar
  const classifiedDates = new Set((calendar ?? []).filter((item) => typeof item.classification === 'string').map((item) => item.date))
  if (!Array.isArray(calendar) || expectedDates.some((date) => !classifiedDates.has(date))) throw new Error('Clasificarea calendarului nu este disponibilă pentru toate zilele acestei luni. Reîncearcă mai târziu.')
  return { employees: staff.data, occurrences: shifts.data, calendar }
}

function RosterPlanning() {
  const [month, setMonth] = useState(currentMonth)
  const [employees, setEmployees] = useState<EmployeeProfile[]>([])
  const [occurrences, setOccurrences] = useState<ShiftOccurrence[]>([])
  const [calendar, setCalendar] = useState<CalendarDay[]>([])
  const [loading, setLoading] = useState(true)
  const [loadError, setLoadError] = useState('')
  const [dialog, setDialog] = useState<DialogName>(null)
  const [definitions, setDefinitions] = useState<ShiftDefinition[]>([])
  const [roles, setRoles] = useState<{ id: number; code: string; name: string }[]>([])
  const [saving, setSaving] = useState(false)
  const [dialogError, setDialogError] = useState('')
  const [status, setStatus] = useState('')
  const [closures, setClosures] = useState<ClosurePeriod[]>([])
  const [closureForm, setClosureForm] = useState({ start_date: '', end_date: '' })
  const [closureText, setClosureText] = useState({ start_date: '', end_date: '' })
  const startPickerRef = useRef<HTMLInputElement>(null)
  const endPickerRef = useRef<HTMLInputElement>(null)
  const [editingClosure, setEditingClosure] = useState<number | null>(null)
  const [confirmingDelete, setConfirmingDelete] = useState<number | null>(null)
  const opener = useRef<HTMLElement | null>(null)
  const dialogRef = useRef<HTMLDivElement>(null)

  async function loadRoster(target = month) {
    try {
      const roster = await fetchRoster(target)
      setEmployees(roster.employees); setOccurrences(roster.occurrences); setCalendar(roster.calendar)
    } catch (error) {
      setOccurrences([]); setCalendar([]); setLoadError(error instanceof Error ? error.message : 'Calendarul nu a putut fi încărcat.')
    } finally { setLoading(false) }
  }
  function refreshRoster(target = month) {
    setLoading(true); setLoadError('')
    return loadRoster(target)
  }
  function showMonth(target: string) {
    if (target === month) { void refreshRoster(target); return }
    setLoading(true); setLoadError(''); setMonth(target)
  }
  function moveMonth(offset: number) {
    setLoading(true); setLoadError('')
    setMonth((value) => { const date = new Date(`${value}-01T12:00:00`); date.setMonth(date.getMonth() + offset); return iso(date) })
  }
  useEffect(() => {
    let active = true
    void fetchRoster(month).then((roster) => {
      if (!active) return
      setEmployees(roster.employees); setOccurrences(roster.occurrences); setCalendar(roster.calendar); setLoadError('')
    }).catch((error: unknown) => {
      if (!active) return
      setOccurrences([]); setCalendar([]); setLoadError(error instanceof Error ? error.message : 'Calendarul nu a putut fi încărcat.')
    }).finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [month])
  useEffect(() => {
    if (!dialog) { opener.current?.focus(); opener.current = null; return }
    const focusables = () => [...(dialogRef.current?.querySelectorAll<HTMLElement>('button:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])') ?? [])]
    focusables()[0]?.focus()
    const trap = (event: KeyboardEvent) => {
      if (event.key === 'Escape' && !saving) { setDialog(null); return }
      if (event.key === 'Tab') {
        const items = focusables(); if (!items.length) return
        if (event.shiftKey && document.activeElement === items[0]) { event.preventDefault(); items.at(-1)?.focus() }
        else if (!event.shiftKey && document.activeElement === items.at(-1)) { event.preventDefault(); items[0].focus() }
      }
    }
    document.addEventListener('keydown', trap)
    return () => document.removeEventListener('keydown', trap)
  }, [dialog, saving])

  async function openDialog(name: Exclude<DialogName, null>, button: HTMLElement) {
    opener.current = button; setDialog(name); setDialogError(''); setStatus('')
    try {
      if (name === 'shifts') {
        const result = await json<{ data: ShiftDefinition[]; meta: { professional_roles: typeof roles } }>('/api/shift-definitions')
        setDefinitions(result.data.map((definition) => ({ ...definition, requirements: definition.requirements.map((requirement) => requirement.role_code === 'medic-sef' ? { ...requirement, required_count: 0 } : requirement) }))); setRoles(result.meta.professional_roles.filter((role) => !['medic-sef', 'infirmier'].includes(role.code)))
      } else await loadClosures()
    } catch (error) { setDialogError(error instanceof Error ? error.message : 'Datele nu au putut fi încărcate.') }
  }
  async function loadClosures() {
    const years = [Number(month.slice(0, 4))]
    const responses = await Promise.all(years.map((year) => json<{ data: ClosurePeriod[] }>(`/api/hospital-closure-periods?year=${year}`)))
    setClosures([...new Map(responses.flatMap((response) => response.data).map((period) => [period.id, period])).values()])
  }

  async function saveDefinitions(event: React.FormEvent) {
    event.preventDefault(); setSaving(true); setDialogError(''); setStatus('')
    try {
      const payload = { definitions: definitions.map((definition) => ({ code: definition.code, requirements: definition.requirements.map((requirement) => ({ role_code: requirement.role_code, required_count: requirement.required_count, qualification_codes: [] })) })) }
      const result = await json<{ data: ShiftDefinition[] }>('/api/shift-definitions', { method: 'PUT', body: JSON.stringify(payload) })
      setDefinitions(result.data)
      const effective = result.data[0]?.version?.effective_from ?? result.data[0]?.effective_from
      if (effective) {
        setStatus(`Configurația este salvată și se aplică din ${dateLabel(effective)}.`)
        try {
          const check = await json<ShiftResponse>(`/api/shifts?month=${effective.slice(0, 7)}`)
          if (check.data.length === 0) setStatus(`Configurația este salvată și se aplică din ${dateLabel(effective)}. Nu s-au creat sau modificat ture.`)
        } catch { /* Save remains confirmed; availability of the occurrence check is unknown. */ }
      } else setStatus('Configurația turelor a fost salvată.')
      await refreshRoster()
    } catch (error) { setDialogError(error instanceof Error ? error.message : 'Configurația nu a putut fi salvată.') }
    finally { setSaving(false) }
  }

  async function saveClosure(event: React.FormEvent) {
    event.preventDefault(); setSaving(true); setDialogError(''); setStatus('')
    try {
      const payload = { start_date: closureDateIso(closureText.start_date), end_date: closureDateIso(closureText.end_date) }
      if (!payload.start_date || !payload.end_date || payload.end_date < payload.start_date) throw new Error('Introdu date valide în formatul zz/ll/aaaa, iar data de sfârșit să nu fie înaintea datei de început.')
      const url = editingClosure ? `/api/hospital-closure-periods/${editingClosure}` : '/api/hospital-closure-periods'
      const result = await json<{ warnings?: ClosureWarning[] }>(url, { method: editingClosure ? 'PATCH' : 'POST', body: JSON.stringify(payload) })
      setStatus(result.warnings?.length ? `Perioada a fost salvată. Turele existente pentru ${result.warnings.map((warning) => `${dateLabel(warning.date)} (${warning.shift_code})`).join(', ')} au rămas neschimbate.` : 'Perioada de închidere a fost salvată.')
      setClosureForm({ start_date: '', end_date: '' }); setClosureText({ start_date: '', end_date: '' }); setEditingClosure(null)
      await loadClosures(); await refreshRoster()
    } catch (error) { setDialogError(error instanceof Error ? error.message : 'Perioada nu a putut fi salvată.') }
    finally { setSaving(false) }
  }
  async function removeClosure(id: number) {
    setSaving(true); setDialogError(''); setStatus('')
    try { await json(`/api/hospital-closure-periods/${id}`, { method: 'DELETE' }); setStatus('Perioada de închidere a fost eliminată.'); await loadClosures(); await refreshRoster() }
    catch (error) { setDialogError(error instanceof Error ? error.message : 'Perioada nu a putut fi eliminată.') }
    finally { setSaving(false) }
  }
  const days = useMemo(() => Array.from({ length: daysInMonth(month) }, (_, index) => {
    const day = `${month}-${String(index + 1).padStart(2, '0')}`
    const dateMeta = calendar.find((item) => item.date === day)
    return { day, dateMeta, weekday: new Date(`${day}T12:00:00`).getDay() }
  }), [month, calendar])
  const byCell = (employeeId: number, date: string) => occurrences.filter((item) => item.roster_date === date && item.staffing_requirements.some((requirement) => requirement.places.some((place) => place.assignee?.id === employeeId)))

  return <section className="roster-workspace" aria-labelledby="roster-title">
    <header className="roster-heading"><div><p className="roster-eyebrow">Program lunar</p><h1 id="roster-title">Planificare</h1></div></header>
    <div className="roster-calendar-shell"><div className="roster-toolbar">
      <div className="roster-monthbar" aria-label="Luna graficului"><button className="roster-nav-button" type="button" aria-label="Luna anterioară" onClick={() => moveMonth(-1)}><ChevronLeft aria-hidden="true" size={18}/></button><h2>{monthTitle(month)}</h2><button className="roster-nav-button" type="button" aria-label="Luna următoare" onClick={() => moveMonth(1)}><ChevronRight aria-hidden="true" size={18}/></button><button className="staff-button staff-button-quiet roster-today" type="button" onClick={() => showMonth(currentMonth())}>Luna curentă</button></div>
      <div className="roster-tools"><button className="staff-button staff-button-secondary" type="button" onClick={(event) => void openDialog('shifts', event.currentTarget)}><CalendarClock aria-hidden="true" size={16}/>Necesar de personal</button><button className="staff-button staff-button-secondary" type="button" onClick={(event) => void openDialog('closures', event.currentTarget)}><CalendarOff aria-hidden="true" size={16}/>Perioade de închidere</button></div>
    </div>
    {loading ? <div className="roster-state" role="status">Se încarcă graficul…</div> : loadError ? <div className="roster-state roster-error" role="alert"><p>{loadError}</p><button className="staff-button staff-button-primary" type="button" onClick={() => void refreshRoster()}>Încearcă din nou</button></div> : employees.filter((employee) => employee.professional_role.code !== 'medic-sef').length === 0 ? <div className="roster-state">Nu există angajați în director.</div> : <div className="roster-calendar"><div className="roster-grid-wrap" tabIndex={0} role="region" aria-label={`Graficul lunar, ${monthTitle(month)}`}><table className="roster-grid" style={{ width: `${220 + days.length * 46}px` }}><colgroup><col className="roster-employee-col"/><col className="roster-day-col" span={days.length}/></colgroup><thead><tr><th scope="col">Personal</th>{days.map(({ day, dateMeta }) => <th key={day} scope="col" data-calendar-class={dateMeta?.classification} className={dateMeta?.classification === 'hospital_closure' ? 'roster-closure' : dateMeta?.is_public_holiday ? 'roster-holiday' : dateMeta?.classification === 'weekend_holiday' || dateMeta?.classification === 'weekend' ? 'roster-weekend' : ''}><strong>{day.slice(-2)}</strong><span className="roster-weekday">{new Date(`${day}T12:00:00`).toLocaleDateString('ro-RO', { weekday: 'short', timeZone: 'Europe/Bucharest' }).replace(/\.$/, '')}</span><span className="roster-day-markers">{dateMeta?.is_public_holiday && <span className="roster-holiday-marker" tabIndex={0} title={`Sărbătoare legală: ${dateMeta.public_holiday_name ?? 'sărbătoare legală'}`} aria-label={`Sărbătoare legală: ${dateMeta.public_holiday_name ?? 'sărbătoare legală'}`}>★</span>}{dateMeta?.classification === 'hospital_closure' && <span className="roster-closure-marker" tabIndex={0} title={closureLabel(dateMeta)} aria-label={closureLabel(dateMeta)}><CalendarX aria-hidden="true" size={14}/></span>}</span></th>)}</tr></thead><tbody>{employees.filter((employee) => employee.professional_role.code !== 'medic-sef').map((employee) => <tr key={employee.id} data-roster-employee={employee.id}><th scope="row" title={`${employee.name}, ${employee.professional_role.name}`}><strong>{employee.name}</strong><span>{employee.professional_role.name}</span></th>{days.map(({ day, dateMeta }) => <td key={day} data-calendar-class={dateMeta?.classification} className={dateMeta?.classification === 'hospital_closure' ? 'roster-closure' : dateMeta?.is_public_holiday ? 'roster-holiday' : dateMeta?.classification === 'weekend_holiday' || dateMeta?.classification === 'weekend' ? 'roster-weekend' : ''}>{byCell(employee.id, day).map((occurrence) => <span className={`roster-shift roster-${occurrence.shift_code}`} key={occurrence.id} title={`${shiftLabels[occurrence.shift_code] ?? occurrence.shift_code}, ${occurrence.starts_local}–${occurrence.ends_local}`}><b>{shiftLabels[occurrence.shift_code] ?? occurrence.shift_code}</b>{occurrence.shift_code.startsWith('weekend_') ? <span className="roster-shift-segments" aria-label="Tura de 12 ore, segment de 8 ore și segment de 4 ore"><i>8h</i><i>4h</i></span> : null}<small>{occurrence.starts_local.slice(0, 5)}–{occurrence.ends_local.slice(0, 5)}</small></span>)}</td>)}</tr>)}</tbody></table></div></div>}
    </div>
    {dialog && <div className="staff-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget && !saving) setDialog(null) }}><div ref={dialogRef} className="staff-dialog roster-dialog" role="dialog" aria-modal="true" aria-label={dialog === 'shifts' ? 'Necesar de personal' : 'Perioade de închidere'}><header className="staff-dialog-header"><div><h2>{dialog === 'shifts' ? 'Necesar de personal' : 'Perioade de închidere'}</h2><p className="staff-muted">{dialog === 'shifts' ? 'Tipurile și orele turelor sunt fixe.' : 'Datele de început și sfârșit sunt incluse.'}</p></div><button className="staff-close" type="button" aria-label="Închide" onClick={() => setDialog(null)}>×</button></header>
      {dialogError && <p className="roster-dialog-alert" role="alert">{dialogError}</p>}{status && <p className="roster-dialog-status" role="status">{status}</p>}
      {dialog === 'shifts' ? <form onSubmit={saveDefinitions}><div className="roster-dialog-body">{definitions.map((definition) => <fieldset className="roster-definition" key={definition.code}><legend>{definition.name || shiftLabels[definition.code] || definition.code} · {definition.starts_local.slice(0, 5)}–{definition.ends_local.slice(0, 5)}</legend>{roles.map((role) => { const requirement = definition.requirements.find((item) => item.role_code === role.code); if (!requirement) return null; const label = requirement.role_name; return <div className="roster-requirement" key={role.code}><label>{label}<input aria-label={`${definition.code}: ${label}`} type="number" min="0" max={['asistenta-sefa', 'registrator'].includes(role.code) ? 1 : undefined} value={requirement.required_count} onChange={(event) => setDefinitions((current) => current.map((item) => item.code !== definition.code ? item : { ...item, requirements: item.requirements.map((entry) => entry.role_code === role.code ? { ...entry, required_count: Number(event.target.value) } : entry) }))}/></label></div> })}</fieldset>)}</div><footer className="staff-dialog-footer"><button className="staff-button staff-button-primary" type="submit" disabled={saving || definitions.length !== 5}>{saving ? 'Se salvează…' : 'Salvează configurația'}</button></footer></form> : <><form className="roster-dialog-body" onSubmit={saveClosure}><label>Data de început<span className="roster-date-field"><input aria-label="Data de început" type="text" inputMode="numeric" placeholder="dd/mm/yyyy" required value={closureText.start_date} onChange={(event) => { setClosureText({ ...closureText, start_date: formatClosureInput(event.target.value) }); setClosureForm({ ...closureForm, start_date: closureDateIso(formatClosureInput(event.target.value)) }) }}/><button className="roster-date-picker-button" type="button" aria-label="Alege data de început din calendar" onClick={() => startPickerRef.current?.showPicker()}><CalendarDays aria-hidden="true" size={18}/></button><input ref={startPickerRef} className="roster-native-date-picker" type="date" aria-label="Calendar pentru data de început" value={closureForm.start_date} onChange={(event) => { setClosureForm({ ...closureForm, start_date: event.target.value }); setClosureText({ ...closureText, start_date: event.target.value ? closureDateLabel(event.target.value) : '' }) }}/></span></label><label>Data de sfârșit<span className="roster-date-field"><input aria-label="Data de sfârșit" type="text" inputMode="numeric" placeholder="dd/mm/yyyy" required value={closureText.end_date} onChange={(event) => { setClosureText({ ...closureText, end_date: formatClosureInput(event.target.value) }); setClosureForm({ ...closureForm, end_date: closureDateIso(formatClosureInput(event.target.value)) }) }}/><button className="roster-date-picker-button" type="button" aria-label="Alege data de sfârșit din calendar" onClick={() => endPickerRef.current?.showPicker()}><CalendarDays aria-hidden="true" size={18}/></button><input ref={endPickerRef} className="roster-native-date-picker" type="date" aria-label="Calendar pentru data de sfârșit" min={closureForm.start_date} value={closureForm.end_date} onChange={(event) => { setClosureForm({ ...closureForm, end_date: event.target.value }); setClosureText({ ...closureText, end_date: event.target.value ? closureDateLabel(event.target.value) : '' }) }}/></span></label><button className="staff-button staff-button-primary" type="submit" disabled={saving}>{editingClosure ? 'Salvează modificările' : 'Adaugă perioada'}</button></form><ul className="roster-closure-list">{closures.map((period) => <li key={period.id}><span>{closureDateLabel(period.start_date)} – {closureDateLabel(period.end_date)}</span><button className="staff-button staff-button-quiet" type="button" onClick={() => { setEditingClosure(period.id); setClosureForm({ start_date: period.start_date, end_date: period.end_date }); setClosureText({ start_date: closureDateLabel(period.start_date), end_date: closureDateLabel(period.end_date) }) }}>Editează</button>{confirmingDelete === period.id ? <><span role="alert">Elimini această perioadă?</span><button className="staff-button staff-button-quiet" type="button" onClick={() => setConfirmingDelete(null)}>Păstrează</button><button className="staff-button staff-button-quiet" type="button" disabled={saving} onClick={() => void removeClosure(period.id)}>Confirmă eliminarea</button></> : <button className="staff-button staff-button-quiet" type="button" disabled={saving} onClick={() => setConfirmingDelete(period.id)}>Elimină</button>}</li>)}</ul></>}
    </div></div>}
  </section>
}

export default RosterPlanning
