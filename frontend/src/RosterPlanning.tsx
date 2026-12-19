import { Fragment, useEffect, useMemo, useRef, useState } from 'react'
import type { PointerEvent } from 'react'
import { CalendarClock, CalendarDays, CalendarOff, CalendarX, ChevronLeft, ChevronRight, Eraser, MousePointer2, Save, Undo2 } from 'lucide-react'
import type { CalendarDate, ClosurePeriod, ClosureWarning, EmployeeProfile, MonthlyRoster, RosterConflictPreview, RosterInput, RosterInputMark, RosterInputResponse, ShiftDefinition, ShiftOccurrence } from './types'

type CalendarDay = CalendarDate
type ShiftResponse = { data: ShiftOccurrence[]; meta?: { calendar?: CalendarDay[] } }
type DialogName = 'shifts' | 'closures' | 'clear' | 'correct' | 'publish' | 'conflict' | null
const shiftLabels: Record<string, string> = { weekday_morning: 'Dimineață', weekday_afternoon: 'După-amiază', weekday_night: 'Noapte', weekend_morning: 'Zi weekend', weekend_night: 'Noapte weekend' }
const shiftInstruments = [
  { code: 'weekday_morning', category: 'Zile lucrătoare', name: 'Tură de zi', time: '07:00–15:00', segments: [{ label: '8', tone: 'blue' }] },
  { code: 'weekday_afternoon', category: 'Zile lucrătoare', name: 'Tură de după-amiază', time: '15:00–23:00', segments: [{ label: '8', tone: 'green' }] },
  { code: 'weekday_night', category: 'Zile lucrătoare', name: 'Tură de noapte', time: '23:00–07:00', segments: [{ label: '8', tone: 'red' }] },
  { code: 'weekend_morning', category: 'Weekend și sărbători legale', name: 'Tură de zi', time: '07:00–19:00', segments: [{ label: '8', tone: 'blue' }, { label: '4', tone: 'green' }] },
  { code: 'weekend_night', category: 'Weekend și sărbători legale', name: 'Tură de noapte', time: '19:00–07:00', segments: [{ label: '8', tone: 'red' }, { label: '4', tone: 'green' }] },
] as const
const warningLabels: Record<string, (details: Record<string, string | number | boolean | null>) => string> = {
  'rest.consecutive_workdays': () => 'Peste cinci zile lucrătoare consecutive.',
  'rest.after_five_days': () => 'Nu s-au respectat cele 48 de ore de repaus după a cincea zi.',
  'hours.weekly_cap': (details) => `${String(details.hours ?? 0)} de ore programate în săptămâna ${String(details.week ?? '')}, peste limita de 48 de ore.`,
}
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
const closureLabel = (dateMeta?: CalendarDay) => dateMeta?.closure.is_closed ? `Perioadă de închidere: ${dateLabel(dateMeta.closure.start_date)} – ${dateLabel(dateMeta.closure.end_date)}` : 'Perioadă de închidere'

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

type RosterData = { employees: EmployeeProfile[]; occurrences: ShiftOccurrence[]; calendar: CalendarDay[]; inputs: RosterInput[]; lifecycle: MonthlyRoster }

const inputTools: { mark: RosterInputMark; label: string }[] = [
  { mark: 'C', label: 'Concediu' }, { mark: 'L', label: 'Liber' }, { mark: 'E', label: 'Eveniment' },
  { mark: 'PD', label: 'Preferință dimineață' }, { mark: 'PA', label: 'Preferință după-amiază' }, { mark: 'PN', label: 'Preferință noapte' },
]
const inputToolGroups = [
  { id: 'availability', title: 'Disponibilitate', marks: ['C', 'L', 'E'] },
  { id: 'preferences', title: 'Preferințe de tură', marks: ['PD', 'PA', 'PN'] },
] as const
const markStyles: Record<RosterInputMark, { tone: 'red' | 'blue' | 'green'; preference: boolean }> = {
  C: { tone: 'red', preference: false }, L: { tone: 'blue', preference: false }, E: { tone: 'red', preference: false },
  PD: { tone: 'blue', preference: true }, PA: { tone: 'green', preference: true }, PN: { tone: 'red', preference: true },
}
const markBadgeClass = (mark: RosterInputMark) => `roster-mark-badge roster-mark-badge--${markStyles[mark].tone}${markStyles[mark].preference ? ' roster-mark-badge--soft' : ''}`

function RosterMarkBadge({ mark }: { mark: RosterInputMark }) {
  return <span aria-hidden="true" className={markBadgeClass(mark)}>{mark}</span>
}

function RosterShiftBadge({ shiftCode }: { shiftCode: string }) {
  const instrument = shiftInstruments.find((item) => item.code === shiftCode)
  if (!instrument) return null
  return <span aria-hidden="true" className={`roster-shift-badge${instrument.segments.length > 1 ? ' roster-shift-badge--paired' : ''}`}>{instrument.segments.map((segment) => <i key={segment.label} className={`roster-shift-badge-segment roster-shift-badge-segment--${segment.tone}`}>{segment.label}</i>)}</span>
}

const rosterRoleGroups: Record<string, { order: number; group: string }> = {
  'asistent-medical': { order: 0, group: 'nursing' },
  'asistenta-sefa': { order: 0, group: 'nursing' },
  registrator: { order: 1, group: 'registrar' },
  infirmier: { order: 2, group: 'care' },
  ingrijitor: { order: 2, group: 'care' },
  brancardier: { order: 3, group: 'porter' },
}
const rosterRoleGroup = (code: string) => rosterRoleGroups[code]?.group ?? `other:${code}`
const romanianNameCollator = new Intl.Collator('ro-RO', { sensitivity: 'accent', ignorePunctuation: true })

function compareRosterNames(left: string, right: string) {
  // The directory API exposes one full-name field: treat its last token as surname and preceding tokens as given names.
  const parts = (name: string) => name.trim().split(/\s+/).filter(Boolean)
  const leftParts = parts(left)
  const rightParts = parts(right)
  const surnameOrder = romanianNameCollator.compare(leftParts.at(-1) ?? '', rightParts.at(-1) ?? '')
  if (surnameOrder !== 0) return surnameOrder
  const firstNameOrder = romanianNameCollator.compare(leftParts.slice(0, -1).join(' '), rightParts.slice(0, -1).join(' '))
  return firstNameOrder || romanianNameCollator.compare(left, right)
}

function compareRosterEmployees(left: EmployeeProfile, right: EmployeeProfile) {
  const leftRole = rosterRoleGroups[left.professional_role.code] ?? { order: 4, group: `other:${left.professional_role.code}` }
  const rightRole = rosterRoleGroups[right.professional_role.code] ?? { order: 4, group: `other:${right.professional_role.code}` }
  return leftRole.order - rightRole.order || leftRole.group.localeCompare(rightRole.group) || compareRosterNames(left.name, right.name) || left.id - right.id
}

function validRosterInputs(value: unknown, month: string, employeeIds: Set<number>): value is RosterInputResponse {
  if (!value || typeof value !== 'object' || !Array.isArray((value as RosterInputResponse).data)) return false
  const seen = new Set<string>()
  return (value as RosterInputResponse).data.every((entry) => {
    if (!entry || !Number.isInteger(entry.employee_id) || !employeeIds.has(entry.employee_id) ||
      !/^(C|L|E|PD|PA|PN)$/.test(entry.mark) || !/^\d{4}-\d{2}-\d{2}$/.test(entry.date) || !entry.date.startsWith(`${month}-`)) return false
    const date = new Date(`${entry.date}T12:00:00Z`)
    if (date.toISOString().slice(0, 10) !== entry.date) return false
    const key = `${entry.employee_id}:${entry.date}`
    if (seen.has(key)) return false
    seen.add(key)
    return true
  })
}

function validEmployeeResponse(value: unknown): value is { data: EmployeeProfile[] } {
  if (!value || typeof value !== 'object' || !Array.isArray((value as { data?: unknown }).data)) return false
  return (value as { data: EmployeeProfile[] }).data.every((employee) => employee && Number.isInteger(employee.id) && employee.id > 0 &&
    typeof employee.name === 'string' && typeof employee.email === 'string' &&
    employee.professional_role && Number.isInteger(employee.professional_role.id) &&
    typeof employee.professional_role.code === 'string' && typeof employee.professional_role.name === 'string' &&
    Array.isArray(employee.qualifications) && Array.isArray(employee.contracts))
}

function validCalendarResponse(value: unknown, month: string): value is CalendarDay[] {
  if (!Array.isArray(value) || value.length !== daysInMonth(month)) return false
  const expectedDates = new Set(Array.from({ length: daysInMonth(month) }, (_, index) => `${month}-${String(index + 1).padStart(2, '0')}`))
  const classifications = new Set(['weekday', 'weekend', 'public_holiday', 'closure', 'hospital_closure', 'weekend_holiday'])
  const seen = new Set<string>()
  return value.every((item) => item && typeof item === 'object' && expectedDates.has(item.date) &&
    classifications.has(item.classification) && typeof item.is_public_holiday === 'boolean' &&
    (item.public_holiday_name === null || typeof item.public_holiday_name === 'string') &&
    item.closure && typeof item.closure === 'object' &&
    ((item.closure.is_closed === false) || (item.closure.is_closed === true && Number.isInteger(item.closure.id) && typeof item.closure.start_date === 'string' && typeof item.closure.end_date === 'string')) &&
    typeof item.automatic_generation_allowed === 'boolean' && !seen.has(item.date) && Boolean(seen.add(item.date)))
}

async function fetchRoster(month: string): Promise<RosterData> {
  const [staff, shifts, inputResponse, lifecycleResponse] = await Promise.all([
    json<{ data: EmployeeProfile[] }>('/api/employees'),
    json<ShiftResponse>(`/api/shifts?month=${month}`),
    json<RosterInputResponse>(`/api/roster-inputs?month=${month}`),
    json<{ data: MonthlyRoster }>(`/api/rosters?month=${month}`),
  ])
  if (!validEmployeeResponse(staff) || !Array.isArray(shifts.data) || !validRosterInputs(inputResponse, month, new Set(staff.data.map((employee) => employee.id)))) throw new Error('Datele lunii sunt incomplete sau invalide. Reîncarcă luna înainte de a salva.')
  const calendar = shifts.meta?.calendar
  if (!validCalendarResponse(calendar, month)) throw new Error('Clasificarea calendarului nu este disponibilă pentru toate zilele acestei luni. Reîncearcă mai târziu.')
  const occurrenceIds = new Set(shifts.data.map((occurrence) => occurrence.id))
  const employeeIds = new Set(staff.data.map((employee) => employee.id))
  const hours = lifecycleResponse.data.monthly_scheduled_hours
  if (!hours || typeof hours !== 'object' || Object.entries(hours).some(([employeeId, assignedHours]) => !employeeIds.has(Number(employeeId)) || !Number.isFinite(assignedHours) || assignedHours < 0)) throw new Error('Orele repartizate nu sunt disponibile pentru luna selectată. Reîncarcă luna înainte de a continua.')
  const malformedVacancy = lifecycleResponse.data.vacancies.find((vacancy) => !vacancy || typeof vacancy.place_id !== 'string' || !Number.isInteger(vacancy.occurrence_id) || !/^\d{4}-\d{2}-\d{2}$/.test(vacancy.date) || typeof vacancy.shift_code !== 'string' || typeof vacancy.role_code !== 'string' || typeof vacancy.role_name !== 'string')
  if (malformedVacancy) throw new Error('Locurile neacoperite nu corespund turelor și rolurilor lunii. Reîncarcă luna înainte de a continua.')
  const unrenderableAssignment = lifecycleResponse.data.assignments.find((assignment) => assignment.employee_id !== null &&
    (!occurrenceIds.has(assignment.occurrence_id) || !employeeIds.has(assignment.employee_id)))
  if (unrenderableAssignment) throw new Error('Atribuirile registrului nu corespund turelor și angajaților încărcați. Reîncarcă luna înainte de a continua.')
  return { employees: staff.data, occurrences: shifts.data, calendar, inputs: inputResponse.data, lifecycle: lifecycleResponse.data }
}

function RosterPlanning() {
  const [month, setMonth] = useState(currentMonth)
  const [employees, setEmployees] = useState<EmployeeProfile[]>([])
  const [occurrences, setOccurrences] = useState<ShiftOccurrence[]>([])
  const [calendar, setCalendar] = useState<CalendarDay[]>([])
  const [rosterInputs, setRosterInputs] = useState<RosterInput[]>([])
  const [savedRosterInputs, setSavedRosterInputs] = useState<RosterInput[]>([])
  const [lifecycle, setLifecycle] = useState<MonthlyRoster | null>(null)
  const [loadedMonth, setLoadedMonth] = useState('')
  const [selectedMark, setSelectedMark] = useState<RosterInputMark | null>('PD')
  const [selectedShiftCode, setSelectedShiftCode] = useState<string | null>(null)
  const [selectedVacancyPlaceId, setSelectedVacancyPlaceId] = useState<string | null>(null)
  const [vacancyInspector, setVacancyInspector] = useState<MonthlyRoster['vacancies'][number] | null>(null)
  const [lastEdit, setLastEdit] = useState<{ key: string; previous?: RosterInput } | null>(null)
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
  const toolCursorRef = useRef<HTMLSpanElement>(null)
  const monthLoadGeneration = useRef(0)
  const [editingClosure, setEditingClosure] = useState<number | null>(null)
  const [confirmingDelete, setConfirmingDelete] = useState<number | null>(null)
  const [lifecycleBusy, setLifecycleBusy] = useState(false)
  const [resetMonth, setResetMonth] = useState('')
  const [correction, setCorrection] = useState<{ placeId: string; employeeId: number | null; confirmAvailability: boolean } | null>(null)
  const [conflictPreview, setConflictPreview] = useState<RosterConflictPreview | null>(null)
  const [mutationError, setMutationError] = useState('')
  const opener = useRef<HTMLElement | null>(null)
  const dialogRef = useRef<HTMLDivElement>(null)

  function moveToolCursor(event: PointerEvent<HTMLDivElement>) {
    const cursor = toolCursorRef.current
    if (!cursor) return
    const target = event.target instanceof Element ? event.target.closest<HTMLButtonElement>('.roster-input-cell') : null
    if (event.pointerType !== 'mouse' || !target || target.disabled) {
      cursor.style.visibility = 'hidden'
      return
    }
    // MousePointer2's path tip is at (3.08, 3.08) in its 24px viewBox.
    const pointerTipOffset = 16 * 3.08 / 24
    cursor.style.left = `${event.clientX - pointerTipOffset}px`
    cursor.style.top = `${event.clientY - pointerTipOffset}px`
    cursor.style.visibility = 'visible'
  }

  function hideToolCursor() {
    if (toolCursorRef.current) toolCursorRef.current.style.visibility = 'hidden'
  }

  async function loadRoster(target = month) {
    try {
      const roster = await fetchRoster(target)
      setEmployees(roster.employees); setOccurrences(roster.occurrences); setCalendar(roster.calendar); setRosterInputs(roster.inputs); setSavedRosterInputs(roster.inputs); setLifecycle(roster.lifecycle); setLoadedMonth(target); setLastEdit(null)
    } catch (error) {
      setEmployees([]); setOccurrences([]); setCalendar([]); setRosterInputs([]); setSavedRosterInputs([]); setLifecycle(null); setLoadedMonth(''); setLoadError(error instanceof Error ? error.message : 'Calendarul nu a putut fi încărcat.'); setLastEdit(null)
    } finally { setLoading(false) }
  }
  function refreshRoster(target = month) {
    monthLoadGeneration.current += 1
    setLoading(true); setLoadError(''); setLoadedMonth(''); setLastEdit(null)
    return loadRoster(target)
  }
  function showMonth(target: string) {
    setMutationError(''); setDialogError(''); setStatus(''); setDialog(null); setConflictPreview(null)
    if (target === month) { void refreshRoster(target); return }
    monthLoadGeneration.current += 1
    setLoading(true); setLoadError(''); setLoadedMonth(''); setLastEdit(null); setMonth(target)
  }
  function moveMonth(offset: number) {
    setMutationError(''); setDialogError(''); setStatus(''); setDialog(null); setConflictPreview(null)
    monthLoadGeneration.current += 1
    setLoading(true); setLoadError(''); setLoadedMonth(''); setLastEdit(null)
    setMonth((value) => { const date = new Date(`${value}-01T12:00:00`); date.setMonth(date.getMonth() + offset); return iso(date) })
  }
  useEffect(() => {
    let active = true
    void fetchRoster(month).then((roster) => {
      if (!active) return
      setEmployees(roster.employees); setOccurrences(roster.occurrences); setCalendar(roster.calendar); setRosterInputs(roster.inputs); setSavedRosterInputs(roster.inputs); setLifecycle(roster.lifecycle); setLoadedMonth(month); setLoadError(''); setLastEdit(null)
    }).catch((error: unknown) => {
      if (!active) return
      setEmployees([]); setOccurrences([]); setCalendar([]); setRosterInputs([]); setSavedRosterInputs([]); setLifecycle(null); setLoadedMonth(''); setLoadError(error instanceof Error ? error.message : 'Calendarul nu a putut fi încărcat.'); setLastEdit(null)
    }).finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [month])
  useEffect(() => {
    if (!dialog) { opener.current?.focus(); opener.current = null; return }
    const focusables = () => [...(dialogRef.current?.querySelectorAll<HTMLElement>('button:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])') ?? [])]
    focusables()[0]?.focus()
    const trap = (event: KeyboardEvent) => {
      if (event.key === 'Escape' && !saving && !lifecycleBusy) { setDialog(null); return }
      if (event.key === 'Tab') {
        const items = focusables(); if (!items.length) return
        if (event.shiftKey && document.activeElement === items[0]) { event.preventDefault(); items.at(-1)?.focus() }
        else if (!event.shiftKey && document.activeElement === items.at(-1)) { event.preventDefault(); items[0].focus() }
      }
    }
    document.addEventListener('keydown', trap)
    return () => document.removeEventListener('keydown', trap)
  }, [dialog, saving, lifecycleBusy])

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
  function editRosterInput(employeeId: number, date: string) {
    if (loadedMonth !== month || loading || loadError) return
    const key = `${employeeId}:${date}`
    const previous = rosterInputs.find((entry) => entry.employee_id === employeeId && entry.date === date)
    setLastEdit({ key, previous })
    setRosterInputs((entries) => entries.filter((entry) => `${entry.employee_id}:${entry.date}` !== key).concat(activeMark ? [{ employee_id: employeeId, date, mark: activeMark }] : []))
    setStatus('Modificări nesalvate.')
  }
  function undoRosterInput() {
    if (!lastEdit || loadedMonth !== month || loading) return
    setRosterInputs((entries) => entries.filter((entry) => `${entry.employee_id}:${entry.date}` !== lastEdit.key).concat(lastEdit.previous ? [lastEdit.previous] : []))
    setLastEdit(null)
    setStatus('Modificarea a fost anulată. Salvează pentru a păstra această versiune.')
  }
  async function saveRosterInputs() {
    if (loadedMonth !== month || loading || loadError) return
    const saveMonth = month
    const saveGeneration = monthLoadGeneration.current
    setSaving(true); setLoadError(''); setStatus('')
    try {
      const saved = await json<RosterInputResponse>(`/api/roster-inputs?month=${saveMonth}`, { method: 'PUT', body: JSON.stringify({ entries: rosterInputs }) })
      if (saveGeneration !== monthLoadGeneration.current || saveMonth !== month) return
      if (!validRosterInputs(saved, saveMonth, new Set(employees.map((employee) => employee.id)))) throw new Error('Răspunsul de salvare este invalid. Reîncarcă luna înainte de a continua.')
      setRosterInputs(saved.data); setSavedRosterInputs(saved.data); setLastEdit(null); setLoadedMonth(saveMonth); setLifecycle((current) => current?.status === 'draft' ? { ...current, stale: true } : current); setStatus('Marcajele lunii au fost salvate.')
    } catch (error) {
      if (saveGeneration === monthLoadGeneration.current && saveMonth === month) setLoadError(error instanceof Error ? error.message : 'Marcajele lunii nu au putut fi salvate.')
    }
    finally { setSaving(false) }
  }
  const cutoffOpen = month >= currentMonth()
  const canGenerate = Boolean(lifecycle && lifecycle.status !== 'published' && cutoffOpen && !loading && !saving && !lifecycleBusy)
  const canCorrect = Boolean(lifecycle && lifecycle.status !== 'empty' && !lifecycle.stale && cutoffOpen && (lifecycle.status === 'draft' || month === currentMonth()) && !lifecycleBusy)
  const inputSignature = (entries: RosterInput[]) => entries.map((entry) => `${entry.employee_id}:${entry.date}:${entry.mark}`).sort().join('|')
  const inputsDirty = inputSignature(rosterInputs) !== inputSignature(savedRosterInputs)
  async function generateRoster() {
    setLifecycleBusy(true); setMutationError(''); setStatus('')
    try {
      const generatedMonth = month
      if (inputsDirty) {
        setSaving(true)
        try {
          const saved = await json<RosterInputResponse>(`/api/roster-inputs?month=${generatedMonth}`, { method: 'PUT', body: JSON.stringify({ entries: rosterInputs }) })
          if (!validRosterInputs(saved, generatedMonth, new Set(employees.map((employee) => employee.id)))) throw new Error('Răspunsul de salvare a marcajelor este invalid.')
          setRosterInputs(saved.data); setSavedRosterInputs(saved.data); setLastEdit(null)
        } catch (error) {
          const reason = error instanceof Error ? error.message : 'Marcajele lunii nu au putut fi salvate.'
          throw new Error(`Marcajele nu au putut fi salvate. Graficul nu a fost generat; modificările nesalvate au fost păstrate. ${reason}`)
        } finally { setSaving(false) }
      }
      await json<{ data: MonthlyRoster }>('/api/rosters/generate', { method: 'POST', body: JSON.stringify({ month: generatedMonth }) })
      await refreshRoster(generatedMonth); setResetMonth(''); setStatus('Registrul a fost generat.')
    }
    catch (error) { setMutationError(error instanceof Error ? error.message : 'Registrul nu a putut fi generat.') }
    finally { setLifecycleBusy(false) }
  }
  async function clearGenerated() {
    setLifecycleBusy(true); setMutationError('')
    try { const result = await json<{ data: MonthlyRoster }>(`/api/rosters/${month}/clear-generated`, { method: 'POST', body: JSON.stringify({}) }); setLifecycle(result.data); setResetMonth(month); setDialog(null); setStatus('Generarea a fost resetată. Marcajele de planificare și atribuirile protejate au fost păstrate.'); }
    catch (error) { setMutationError(error instanceof Error ? error.message : 'Generarea nu a putut fi resetată.') }
    finally { setLifecycleBusy(false) }
  }
  function employeeCanFillVacancy(employee: EmployeeProfile, vacancy: MonthlyRoster['vacancies'][number]) {
    const occurrence = occurrenceById.get(vacancy.occurrence_id)
    const requirement = occurrence?.staffing_requirements.find((item) => item.places.some((place) => String(place.id) === vacancy.place_id)) ??
      (vacancy.place_id.startsWith('fallback-') ? undefined : occurrence?.staffing_requirements.find((item) => item.role_code === vacancy.role_code))
    if (!requirement && vacancy.place_id.startsWith('fallback-')) return rosterRoleGroup(employee.professional_role.code) === 'care'
    if (!requirement || !requirement.eligible_role_codes.includes(employee.professional_role.code)) return false
    if (!requirement.qualification_codes.every((code) => employee.qualifications.some((qualification) => qualification.code === code))) return false
    if (requirement.substitute_role_code === employee.professional_role.code) {
      const designated = employees.filter((person) => person.professional_role.code === requirement.designated_role_code)
      const markedUnavailable = designated.length === 1 && rosterInputs.some((entry) => entry.employee_id === designated[0].id && entry.date === vacancy.date && ['C', 'L', 'E'].includes(entry.mark))
      const assignedToAnotherShift = designated.length === 1 && (lifecycle?.assignments ?? []).some((assignment) => {
        if (assignment.employee_id !== designated[0].id) return false
        const assignedOccurrence = occurrenceById.get(assignment.occurrence_id)
        return assignedOccurrence?.roster_date === vacancy.date && assignedOccurrence.id !== occurrence?.id && assignedOccurrence.shift_code !== occurrence?.shift_code
      })
      if (designated.length !== 1 || (!markedUnavailable && !assignedToAnotherShift)) return false
      if (requirement.substitute_qualification_code && !employee.qualifications.some((qualification) => qualification.code === requirement.substitute_qualification_code)) return false
    }
    return true
  }
  function selectVacancy(vacancy: MonthlyRoster['vacancies'][number]) {
    setVacancyInspector(vacancy)
    setSelectedVacancyPlaceId(vacancy.place_id)
  }
  function clickRosterCell(employee: EmployeeProfile, date: string) {
    if (!selectedShiftCode || !lifecycle || !canCorrect) return
    const matchingOccurrence = occurrences.find((occurrence) => occurrence.roster_date === date && occurrence.shift_code === selectedShiftCode)
    if (!matchingOccurrence) {
      setMutationError('Nu există o tură de acest tip în data selectată.')
      return
    }
    const selectedVacancy = selectedVacancyPlaceId ? lifecycle.vacancies.find((item) => item.place_id === selectedVacancyPlaceId) : undefined
    if (selectedVacancy && (selectedVacancy.occurrence_id !== matchingOccurrence.id || selectedVacancy.date !== date || selectedVacancy.shift_code !== selectedShiftCode)) {
      setMutationError('Selectează un angajat în aceeași dată și tură ca locul neacoperit ales.')
      return
    }
    const vacancy = (lifecycle.vacancies ?? []).find((item) => item.occurrence_id === matchingOccurrence.id && (!selectedVacancyPlaceId || item.place_id === selectedVacancyPlaceId) && employeeCanFillVacancy(employee, item))
    if (vacancy) {
      const unavailableMark = rosterInputs.find((entry) => entry.employee_id === employee.id && entry.date === date && ['C', 'L', 'E'].includes(entry.mark))
      if (unavailableMark) {
        setCorrection({ placeId: vacancy.place_id, employeeId: employee.id, confirmAvailability: false })
        setMutationError(''); setStatus(''); setConflictPreview(null); setDialog('correct')
      } else {
        void saveAssignment(vacancy.place_id, employee.id)
      }
      return
    }
    const assigned = byCell(employee.id, date).find(({ occurrence }) => occurrence.id === matchingOccurrence.id)
    if (assigned) {
      setStatus('Angajatul este deja repartizat pe această tură.')
      return
    }
    setMutationError('Angajatul nu este eligibil pentru un loc liber în această tură sau data are deja necesarul acoperit.')
  }
  const correctionAssignment = lifecycle?.assignments.find((assignment) => assignment.place_id === correction?.placeId)
  const correctionOccurrence = occurrences.find((occurrence) => occurrence.id === correctionAssignment?.occurrence_id)
  const correctionMark = correction && correctionOccurrence ? rosterInputs.find((entry) => entry.employee_id === correction.employeeId && entry.date === correctionOccurrence.roster_date && ['C', 'L', 'E'].includes(entry.mark))?.mark : undefined
  async function saveAssignment(placeId: string, employeeId: number | null, confirmAvailability = false) {
    setLifecycleBusy(true); setMutationError('')
    try {
      const nextMonthDate = new Date(`${month}-01T12:00:00`); nextMonthDate.setMonth(nextMonthDate.getMonth() + 1)
      const nextMonth = iso(nextMonthDate)
      const next = await json<{ data: MonthlyRoster }>(`/api/rosters?month=${nextMonth}`)
      if (next.data.status === 'published') {
        const preview = await json<{ data: RosterConflictPreview }>(`/api/rosters/${month}/conflicts/preview`, { method: 'POST', body: JSON.stringify({ place_id: placeId, employee_id: employeeId }) })
        setCorrection({ placeId, employeeId, confirmAvailability }); setConflictPreview(preview.data); setDialog('conflict'); return
      }
      const result = await json<{ data: MonthlyRoster }>(`/api/rosters/${month}/assignments/${encodeURIComponent(placeId)}`, { method: 'PATCH', body: JSON.stringify({ employee_id: employeeId, ...(confirmAvailability ? { confirm_availability: true } : {}) }) })
      setLifecycle(result.data); setDialog(null); setCorrection(null); setStatus(employeeId === null ? 'Atribuirea a fost eliminată.' : 'Corectarea manuală a fost salvată.')
    } catch (error) { setMutationError(error instanceof Error ? error.message : 'Corectarea nu a putut fi salvată.') }
    finally { setLifecycleBusy(false) }
  }
  async function saveCorrection(event: React.FormEvent) {
    event.preventDefault()
    if (!correction) return
    await saveAssignment(correction.placeId, correction.employeeId, correction.confirmAvailability)
  }
  async function eraseAssignment(employeeId: number, date: string) {
    const assigned = byCell(employeeId, date)
    if (assigned.length === 0) return
    if (assigned.length > 1) {
      setMutationError('Celula conține mai multe atribuiri. Selectează instrumentul turei pentru a o modifica pe cea dorită.')
      return
    }
    await saveAssignment(assigned[0].assignment.place_id, null)
  }
  function editGridCell(employeeId: number, date: string) {
    if (selectedShiftCode) {
      const employee = employees.find((item) => item.id === employeeId)
      if (employee) clickRosterCell(employee, date)
      return
    }
    if (!planningState && activeMark === null) {
      void eraseAssignment(employeeId, date)
      return
    }
    editRosterInput(employeeId, date)
  }
  async function resolveConflict() {
    if (!conflictPreview) return
    setLifecycleBusy(true); setMutationError('')
    try {
      const result = await json<{ data: { current: MonthlyRoster; following: MonthlyRoster } }>(`/api/rosters/${month}/conflicts/resolve`, { method: 'POST', body: JSON.stringify({ preview_token: conflictPreview.preview_token }) })
      setLifecycle(result.data.current); setDialog(null); setCorrection(null); setConflictPreview(null); setStatus('Corectarea și modificările lunii următoare au fost salvate împreună.')
    } catch (error) { setMutationError(error instanceof Error ? error.message : 'Rezolvarea conflictului nu a putut fi salvată.') }
    finally { setLifecycleBusy(false) }
  }
  async function publishRoster() {
    if (!lifecycle?.vacancies_fingerprint || !lifecycle.warnings_fingerprint) return
    setLifecycleBusy(true); setMutationError('')
    try {
      const result = await json<{ data: MonthlyRoster }>('/api/rosters/publish', { method: 'POST', body: JSON.stringify({ month, confirmed_vacancies_fingerprint: lifecycle.vacancies_fingerprint, confirmed_warnings_fingerprint: lifecycle.warnings_fingerprint }) })
      setLifecycle(result.data); setDialog(null); setStatus('Registrul a fost publicat.')
    } catch (error) { setMutationError(error instanceof Error ? error.message : 'Registrul nu a putut fi publicat.') }
    finally { setLifecycleBusy(false) }
  }
  const days = useMemo(() => Array.from({ length: daysInMonth(month) }, (_, index) => {
    const day = `${month}-${String(index + 1).padStart(2, '0')}`
    const dateMeta = calendar.find((item) => item.date === day)
    return { day, dateMeta, weekday: new Date(`${day}T12:00:00`).getDay() }
  }), [month, calendar])
  const canSaveInputs = loadedMonth === month && !loading && !loadError && !saving && cutoffOpen && lifecycle?.status !== 'published'
  const planningState = Boolean(lifecycle && (lifecycle.status === 'empty' || resetMonth === month || (lifecycle.status === 'draft' && !lifecycle.provenance && !lifecycle.source_provenance)))
  const activeMark = planningState || !selectedMark || ['C', 'L', 'E'].includes(selectedMark) ? selectedMark : null
  const canClear = Boolean(lifecycle?.status === 'draft' && !planningState && !lifecycle.stale && lifecycle.provenance && 'run_number' in lifecycle.provenance && cutoffOpen && !lifecycleBusy)
  const cellMark = (employeeId: number, date: string) => rosterInputs.find((entry) => entry.employee_id === employeeId && entry.date === date)?.mark
  const rosterEmployees = useMemo(() => employees.filter((employee) => employee.professional_role.code !== 'medic-sef').sort(compareRosterEmployees), [employees])
  const occurrenceById = useMemo(() => new Map(occurrences.map((occurrence) => [occurrence.id, occurrence])), [occurrences])
  const assignmentsByCell = useMemo(() => {
    const grouped = new Map<string, { assignment: MonthlyRoster['assignments'][number]; occurrence: ShiftOccurrence }[]>()
    for (const assignment of lifecycle?.assignments ?? []) {
      if (assignment.employee_id === null) continue
      const occurrence = occurrenceById.get(assignment.occurrence_id)
      if (!occurrence) continue
      const key = `${assignment.employee_id}:${occurrence.roster_date}`
      grouped.set(key, [...(grouped.get(key) ?? []), { assignment, occurrence }])
    }
    return grouped
  }, [lifecycle, occurrenceById])
  const byCell = (employeeId: number, date: string) => assignmentsByCell.get(`${employeeId}:${date}`) ?? []
  const vacanciesByDate = useMemo(() => {
    const groups = new Map<string, MonthlyRoster['vacancies']>()
    for (const vacancy of lifecycle?.vacancies ?? []) groups.set(vacancy.date, [...(groups.get(vacancy.date) ?? []), vacancy])
    return groups
  }, [lifecycle?.vacancies])
  const vacancySummaries = useMemo(() => {
    const groups = new Map<string, { date: string; shift_name: string; role_name: string; count: number }>()
    for (const vacancy of lifecycle?.vacancies ?? []) {
      const key = `${vacancy.date}:${vacancy.shift_code}:${vacancy.role_code}`
      const current = groups.get(key)
      groups.set(key, current ? { ...current, count: current.count + 1 } : { date: vacancy.date, shift_name: vacancy.shift_name, role_name: vacancy.role_name, count: 1 })
    }
    return [...groups.values()]
  }, [lifecycle?.vacancies])
  return <section className="roster-workspace" aria-labelledby="roster-title">
    <header className="roster-heading"><div><p className="roster-eyebrow">Program lunar</p><h1 id="roster-title">Planificare</h1></div></header>
    <div className="roster-calendar-shell"><div className="roster-toolbar">
      <div className="roster-monthbar" aria-label="Luna graficului"><button className="roster-nav-button" type="button" aria-label="Luna anterioară" onClick={() => moveMonth(-1)}><ChevronLeft aria-hidden="true" size={18}/></button><h2 data-roster-month={month}>{monthTitle(month)}</h2><button className="roster-nav-button" type="button" aria-label="Luna următoare" onClick={() => moveMonth(1)}><ChevronRight aria-hidden="true" size={18}/></button><button className="staff-button staff-button-quiet roster-today" type="button" onClick={() => showMonth(currentMonth())}>Luna curentă</button></div>
      <div className="roster-tools"><button className="staff-button staff-button-secondary" type="button" onClick={(event) => void openDialog('shifts', event.currentTarget)}><CalendarClock aria-hidden="true" size={16}/>Necesar de personal</button><button className="staff-button staff-button-secondary" type="button" onClick={(event) => void openDialog('closures', event.currentTarget)}><CalendarOff aria-hidden="true" size={16}/>Perioade de închidere</button></div>
    </div>
    <div className="roster-month-status" aria-busy={loading || lifecycleBusy}>
      {loading ? <p role="status">Se încarcă starea registrului…</p> : lifecycle && <>
        {lifecycle.status === 'published' && <strong>Registru publicat</strong>}
        {lifecycle.stale && <p className="roster-lifecycle-alert" role="alert">Datele lunii s-au schimbat. Regenerează registrul înainte de publicare sau corectare.</p>}
        {lifecycle.source_provenance && <span aria-label="Proveniența datelor">Sursă de date · {lifecycle.source_provenance.source}</span>}
        {!cutoffOpen && <span className="roster-cutoff-note">Termen lunar depășit · Registru doar pentru citire</span>}
        {lifecycle.provenance && 'run_number' in lifecycle.provenance && <span>{lifecycle.provenance.optimality_proven ? 'Acoperirea maximă a fost confirmată' : 'S-a găsit o variantă validă; acoperirea maximă nu a putut fi confirmată.'}</span>}
        {lifecycle.provenance && 'run_number' in lifecycle.provenance && !lifecycle.context_complete && <span className="roster-context-warning">Nu au fost disponibile toate datele pentru verificarea lunilor alăturate.</span>}
        {!planningState && lifecycle.findings.hard_violations.length > 0 && <span className="roster-lifecycle-alert" role="alert">Registrul necesită verificări suplimentare.</span>}
        {!planningState && lifecycle.findings.preferences.length > 0 && <span>{lifecycle.findings.preferences.length} preferințe de tură neîndeplinite</span>}
        {mutationError && <p className="roster-lifecycle-alert" role="alert">{mutationError}</p>}
      </>}
    </div>
    <aside className="roster-input-toolbar" aria-label="Instrumente">
      <h2 className="roster-input-heading">Instrumente</h2>
      <div className="roster-active-tool" aria-live="polite"><span className="roster-active-tool-label">Activ:</span>{selectedShiftCode ? <><RosterShiftBadge shiftCode={selectedShiftCode}/><strong>{shiftInstruments.find((item) => item.code === selectedShiftCode)?.name}</strong></> : activeMark ? <><RosterMarkBadge mark={activeMark}/><strong>{inputTools.find((tool) => tool.mark === activeMark)?.label}</strong></> : <><Eraser aria-hidden="true" size={16}/><strong>Șterge</strong></>}</div>
      <div className="roster-mark-groups">
        {inputToolGroups.filter(({ id }) => id === 'availability' || planningState).map(({ id, title, marks }) => <section key={id} className="roster-mark-group" aria-labelledby={`roster-mark-group-${id}`}>
          <h3 id={`roster-mark-group-${id}`}>{title}</h3>
          <div className="roster-mark-list" role="group" aria-label={title}>
            {marks.map((mark) => {
              const { label } = inputTools.find((tool) => tool.mark === mark)!
              return <button key={mark} className="roster-mark-tool" type="button" aria-label={`${mark} · ${label}`} aria-pressed={activeMark === mark} onClick={() => { setSelectedMark(mark); setSelectedShiftCode(null); setSelectedVacancyPlaceId(null); setVacancyInspector(null) }}><RosterMarkBadge mark={mark}/><span className="roster-mark-label">{label}</span></button>
            })}
          </div>
        </section>)}
      </div>
      {!planningState && canCorrect && <div className="roster-shift-tools">
        {['Zile lucrătoare', 'Weekend și sărbători legale'].map((category) => <section key={category} className="roster-mark-group" aria-label={category}>
          <h3>{category}</h3>
          <div className="roster-shift-tool-list" role="group" aria-label={category}>
            {shiftInstruments.filter((instrument) => instrument.category === category).map((instrument) => <button key={instrument.code} className="roster-shift-tool" data-shift-code={instrument.code} type="button" aria-pressed={selectedShiftCode === instrument.code} onClick={() => { setSelectedShiftCode(instrument.code); setSelectedMark(null); setSelectedVacancyPlaceId(null); setVacancyInspector(null); setMutationError('') }}>
              <RosterShiftBadge shiftCode={instrument.code}/><span><strong>{instrument.name}</strong><small>{instrument.time}</small></span>
            </button>)}
          </div>
        </section>)}
        <p>Marcajele duble reprezintă 12 ore: 8 + 4.</p>
      </div>}
      <div className="roster-input-actions">
        <button className="roster-input-secondary" type="button" aria-pressed={activeMark === null && !selectedShiftCode} onClick={() => { setSelectedMark(null); setSelectedShiftCode(null); setSelectedVacancyPlaceId(null); setVacancyInspector(null) }}><Eraser aria-hidden="true" size={16}/>Șterge</button>
        <button className="roster-input-secondary" type="button" disabled={!lastEdit || !canSaveInputs} onClick={undoRosterInput}><Undo2 aria-hidden="true" size={16}/>Anulează</button>
      </div>
      <div className="roster-save-area">
        <button className="staff-button staff-button-primary roster-save-button" type="button" disabled={!canSaveInputs} onClick={() => void saveRosterInputs()}><Save aria-hidden="true" size={16}/>{saving ? 'Se salvează…' : 'Salvează marcajele'}</button>
        {status && <span className="roster-input-status" role="status">{status}</span>}
      </div>
    </aside>
    {loading ? <div className="roster-state" role="status">Se încarcă graficul…</div> : loadError ? <div className="roster-state roster-error" role="alert"><p>{loadError}</p><button className="staff-button staff-button-primary" type="button" onClick={() => void refreshRoster()}>Încearcă din nou</button></div> : rosterEmployees.length === 0 ? <div className="roster-state">Nu există angajați în director.</div> : <div className="roster-calendar" onPointerMove={moveToolCursor} onPointerLeave={hideToolCursor}><div className="roster-grid-wrap" tabIndex={0} role="region" aria-label={`Graficul lunar, ${monthTitle(month)}`}><table className="roster-grid" style={{ width: `${320 + days.length * 46}px` }}><colgroup><col className="roster-employee-col"/><col className="roster-hours-col"/><col className="roster-day-col" span={days.length}/></colgroup><thead><tr><th scope="col">Personal</th><th className="roster-hours-heading" scope="col">Ore repartizate</th>{days.map(({ day, dateMeta }) => <th key={day} scope="col" data-roster-date={day} data-calendar-class={dateMeta?.classification} className={dateMeta?.classification === 'hospital_closure' ? 'roster-closure' : dateMeta?.is_public_holiday ? 'roster-holiday' : dateMeta?.classification === 'weekend_holiday' || dateMeta?.classification === 'weekend' ? 'roster-weekend' : ''}><strong>{day.slice(-2)}</strong><span className="roster-weekday">{new Date(`${day}T12:00:00`).toLocaleDateString('ro-RO', { weekday: 'short', timeZone: 'Europe/Bucharest' }).replace(/\.$/, '')}</span><span className="roster-day-markers">{dateMeta?.is_public_holiday && <span className="roster-holiday-marker" tabIndex={0} title={`Sărbătoare legală: ${dateMeta.public_holiday_name ?? 'sărbătoare legală'}`} aria-label={`Sărbătoare legală: ${dateMeta.public_holiday_name ?? 'sărbătoare legală'}`}>★</span>}{dateMeta?.classification === 'hospital_closure' && <span className="roster-closure-marker" tabIndex={0} title={closureLabel(dateMeta)} aria-label={closureLabel(dateMeta)}><CalendarX aria-hidden="true" size={14}/></span>}{(vacanciesByDate.get(day) ?? []).filter((vacancy, index, list) => list.findIndex((item) => item.occurrence_id === vacancy.occurrence_id && item.role_code === vacancy.role_code) === index).map((vacancy) => { const count = (vacanciesByDate.get(day) ?? []).filter((item) => item.occurrence_id === vacancy.occurrence_id && item.role_code === vacancy.role_code).length; return <button key={`${vacancy.occurrence_id}:${vacancy.role_code}`} className="roster-vacancy-marker" type="button" aria-label={`${dateLabel(day)} · ${vacancy.shift_name} · ${vacancy.role_name} · ${count} ${count === 1 ? 'loc neacoperit' : 'locuri neacoperite'}`} title={`${vacancy.shift_name} · ${vacancy.role_name}`} onClick={() => selectVacancy(vacancy)}>!</button> })}</span></th>)}</tr></thead><tbody>{rosterEmployees.map((employee, employeeIndex) => <Fragment key={employee.id}>{employeeIndex > 0 && rosterRoleGroup(rosterEmployees[employeeIndex - 1].professional_role.code) !== rosterRoleGroup(employee.professional_role.code) && <tr aria-hidden="true" className="roster-role-separator"><td colSpan={days.length + 2}/></tr>}<tr data-roster-employee={employee.id} data-professional-role={employee.professional_role.code}><th scope="row" title={`${employee.name}, ${employee.professional_role.name}`}><strong>{employee.name}</strong><span>{employee.professional_role.name}</span></th><td className="roster-hours-cell" data-roster-hours={employee.id}>{(lifecycle?.monthly_scheduled_hours[employee.id] ?? 0).toLocaleString('ro-RO', { maximumFractionDigits: 2 })}</td>{days.map(({ day, dateMeta }) => {
      const assigned = byCell(employee.id, day)
      const mark = assigned.length === 0 ? cellMark(employee.id, day) : undefined
      const cellLabel = assigned.length > 0
        ? assigned.map(({ occurrence }) => shiftLabels[occurrence.shift_code] ?? occurrence.shift_code).join(', ')
        : mark ?? 'fără marcaj'
      const toolLabel = selectedShiftCode
        ? `Atribuie ${shiftLabels[selectedShiftCode]}`
        : !planningState && activeMark === null
          ? 'Șterge atribuirea'
          : activeMark
            ? `Marchează ${activeMark}`
            : 'Șterge marcajul'
      const disabled = selectedShiftCode || (!planningState && activeMark === null) ? !canCorrect : !canSaveInputs
      return <td key={day} data-roster-date={day} data-calendar-class={dateMeta?.classification} className={`roster-input-cell-container ${dateMeta?.classification === 'hospital_closure' ? 'roster-closure' : dateMeta?.is_public_holiday ? 'roster-holiday' : dateMeta?.classification === 'weekend_holiday' || dateMeta?.classification === 'weekend' ? 'roster-weekend' : ''}`}>
        <button className={`roster-input-cell${selectedShiftCode ? ' roster-assignment-target' : ''}${!planningState && activeMark === null ? ' roster-erase-target' : ''}`} type="button" disabled={disabled} aria-label={`${employee.name}, ${dateLabel(day)}: ${toolLabel}; ${cellLabel}`} onClick={() => editGridCell(employee.id, day)}>
          {assigned.map(({ occurrence }) => {
            const shiftLabel = shiftLabels[occurrence.shift_code] ?? occurrence.shift_code
            const content = occurrence.shift_code.startsWith('weekend_')
              ? <span className="roster-shift-segments" aria-hidden="true"><i>8</i><i>4</i></span>
              : <b aria-hidden="true">8</b>
            return <span className={`roster-shift roster-${occurrence.shift_code}`} key={occurrence.id} title={`${shiftLabel}, ${occurrence.starts_local}–${occurrence.ends_local}`}>{content}</span>
          })}
          {assigned.length === 0 && mark ? <RosterMarkBadge mark={mark}/> : null}
        </button>
      </td>
    })}</tr></Fragment>)}</tbody></table></div>{vacancyInspector && <aside className="roster-vacancy-inspector" role="status" aria-label="Loc neacoperit"><strong>{dateLabel(vacancyInspector.date)} · {vacancyInspector.shift_name}</strong><span>{vacancyInspector.role_name}</span><button type="button" className="staff-button staff-button-secondary" disabled={!canCorrect} onClick={() => { setSelectedShiftCode(vacancyInspector.shift_code); setSelectedVacancyPlaceId(vacancyInspector.place_id); setSelectedMark(null); setVacancyInspector(null) }}>Selectează instrumentul turei</button><button type="button" className="roster-vacancy-dismiss" aria-label="Închide detaliile locului neacoperit" onClick={() => setVacancyInspector(null)}>×</button></aside>}</div>}
    {employees.length > 0 && !loading && !loadError && <span ref={toolCursorRef} aria-hidden="true" className="roster-tool-cursor" style={{ visibility: 'hidden' }}><MousePointer2 className="roster-tool-cursor-pointer" size={16}/>{selectedShiftCode ? <RosterShiftBadge shiftCode={selectedShiftCode}/> : activeMark ? <RosterMarkBadge mark={activeMark}/> : <span className="roster-tool-cursor-eraser"><Eraser aria-hidden="true" size={16}/></span>}</span>}
    </div>
    {!loading && !loadError && lifecycle && <div className="roster-action-row">
      {planningState && <button className="staff-button staff-button-primary" type="button" disabled={!canGenerate} onClick={() => void generateRoster()}>{lifecycleBusy ? 'Se generează…' : 'Generează grafic'}</button>}
      {!planningState && lifecycle.status === 'draft' && <>
        <button className="staff-button staff-button-primary" type="button" disabled={!canGenerate} onClick={() => void generateRoster()}>{lifecycleBusy ? 'Se generează…' : 'Regenerează'}</button>
        <button className="staff-button staff-button-secondary" type="button" disabled={!canClear} onClick={() => { setStatus(''); setDialog('clear') }}>Resetează</button>
        {!lifecycle.stale && <button className="staff-button staff-button-secondary" type="button" onClick={() => setDialog('publish')}>Publică graficul</button>}
      </>}
    </div>}
    {dialog && <div className="staff-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget && !saving && !lifecycleBusy) setDialog(null) }}><div ref={dialogRef} className="staff-dialog roster-dialog" role="dialog" aria-modal="true" aria-label={dialog === 'shifts' ? 'Necesar de personal' : dialog === 'closures' ? 'Perioade de închidere' : dialog === 'clear' ? 'Resetează generarea?' : dialog === 'correct' ? 'Corectare manuală' : dialog === 'conflict' ? 'Rezolvare conflict lunar' : 'Confirmă publicarea'}><header className="staff-dialog-header"><div><h2>{dialog === 'shifts' ? 'Necesar de personal' : dialog === 'closures' ? 'Perioade de închidere' : dialog === 'clear' ? 'Resetezi generarea?' : dialog === 'correct' ? 'Corectează atribuirea' : dialog === 'conflict' ? 'Rezolvare conflict lunar' : 'Confirmi publicarea registrului?'}</h2><p className="staff-muted">{dialog === 'clear' ? `Atribuirile generate pentru ${monthTitle(month)} vor fi eliminate.` : dialog === 'conflict' ? `Modificările pentru ${monthTitle(month)} și luna următoare vor fi validate și salvate împreună.` : dialog === 'publish' ? 'Verifică registrul și confirmă publicarea pentru luna selectată.' : dialog === 'shifts' ? 'Tipurile și orele turelor sunt fixe.' : dialog === 'closures' ? 'Datele de început și sfârșit sunt incluse.' : ''}</p></div><button className="staff-close" type="button" aria-label="Închide" onClick={() => setDialog(null)}>×</button></header>
      {dialogError && <p className="roster-dialog-alert" role="alert">{dialogError}</p>}{status && <p className="roster-dialog-status" role="status">{status}</p>}
      {dialog === 'shifts' ? <form onSubmit={saveDefinitions}><div className="roster-dialog-body">{definitions.map((definition) => <fieldset className="roster-definition" key={definition.code}><legend>{definition.name || shiftLabels[definition.code] || definition.code} · {definition.starts_local.slice(0, 5)}–{definition.ends_local.slice(0, 5)}</legend>{roles.map((role) => { const requirement = definition.requirements.find((item) => item.role_code === role.code); if (!requirement) return null; const label = requirement.role_name; return <div className="roster-requirement" key={role.code}><label>{label}<input aria-label={`${definition.code}: ${label}`} type="number" min="0" max={['asistenta-sefa', 'registrator'].includes(role.code) ? 1 : undefined} value={requirement.required_count} onChange={(event) => setDefinitions((current) => current.map((item) => item.code !== definition.code ? item : { ...item, requirements: item.requirements.map((entry) => entry.role_code === role.code ? { ...entry, required_count: Number(event.target.value) } : entry) }))}/></label></div> })}</fieldset>)}</div><footer className="staff-dialog-footer"><button className="staff-button staff-button-primary" type="submit" disabled={saving || definitions.length !== 5}>{saving ? 'Se salvează…' : 'Salvează configurația'}</button></footer></form> : dialog === 'closures' ? <><form className="roster-dialog-body" onSubmit={saveClosure}><label>Data de început<span className="roster-date-field"><input aria-label="Data de început" type="text" inputMode="numeric" placeholder="dd/mm/yyyy" required value={closureText.start_date} onChange={(event) => { setClosureText({ ...closureText, start_date: formatClosureInput(event.target.value) }); setClosureForm({ ...closureForm, start_date: closureDateIso(formatClosureInput(event.target.value)) }) }}/><button className="roster-date-picker-button" type="button" aria-label="Alege data de început din calendar" onClick={() => startPickerRef.current?.showPicker()}><CalendarDays aria-hidden="true" size={18}/></button><input ref={startPickerRef} className="roster-native-date-picker" type="date" aria-label="Calendar pentru data de început" value={closureForm.start_date} onChange={(event) => { setClosureForm({ ...closureForm, start_date: event.target.value }); setClosureText({ ...closureText, start_date: event.target.value ? closureDateLabel(event.target.value) : '' }) }}/></span></label><label>Data de sfârșit<span className="roster-date-field"><input aria-label="Data de sfârșit" type="text" inputMode="numeric" placeholder="dd/mm/yyyy" required value={closureText.end_date} onChange={(event) => { setClosureText({ ...closureText, end_date: formatClosureInput(event.target.value) }); setClosureForm({ ...closureForm, end_date: closureDateIso(formatClosureInput(event.target.value)) }) }}/><button className="roster-date-picker-button" type="button" aria-label="Alege data de sfârșit din calendar" onClick={() => endPickerRef.current?.showPicker()}><CalendarDays aria-hidden="true" size={18}/></button><input ref={endPickerRef} className="roster-native-date-picker" type="date" aria-label="Calendar pentru data de sfârșit" min={closureForm.start_date} value={closureForm.end_date} onChange={(event) => { setClosureForm({ ...closureForm, end_date: event.target.value }); setClosureText({ ...closureText, end_date: event.target.value ? closureDateLabel(event.target.value) : '' }) }}/></span></label><button className="staff-button staff-button-primary" type="submit" disabled={saving}>{editingClosure ? 'Salvează modificările' : 'Adaugă perioada'}</button></form><ul className="roster-closure-list">{closures.map((period) => <li key={period.id}><span>{closureDateLabel(period.start_date)} – {closureDateLabel(period.end_date)}</span><button className="staff-button staff-button-quiet" type="button" onClick={() => { setEditingClosure(period.id); setClosureForm({ start_date: period.start_date, end_date: period.end_date }); setClosureText({ start_date: closureDateLabel(period.start_date), end_date: closureDateLabel(period.end_date) }) }}>Editează</button>{confirmingDelete === period.id ? <><span role="alert">Elimini această perioadă?</span><button className="staff-button staff-button-quiet" type="button" onClick={() => setConfirmingDelete(null)}>Păstrează</button><button className="staff-button staff-button-quiet" type="button" disabled={saving} onClick={() => void removeClosure(period.id)}>Confirmă eliminarea</button></> : <button className="staff-button staff-button-quiet" type="button" disabled={saving} onClick={() => setConfirmingDelete(period.id)}>Elimină</button>}</li>)}</ul></> : dialog === 'clear' ? <div className="roster-confirm-body"><p>Marcajele de planificare, atribuirile protejate și necesarul de personal vor fi păstrate.</p><div className="staff-dialog-footer"><button className="staff-button staff-button-quiet" type="button" onClick={() => setDialog(null)}>Păstrează registrul</button><button className="staff-button staff-button-primary" type="button" disabled={lifecycleBusy} onClick={() => void clearGenerated()}>{lifecycleBusy ? 'Se resetează…' : 'Confirmă resetarea'}</button></div></div> : dialog === 'correct' ? <form className="roster-dialog-body" onSubmit={saveCorrection}><label>Angajat<select aria-label="Angajat" value={correction?.employeeId ?? ''} onChange={(event) => setCorrection((value) => value ? { ...value, employeeId: event.target.value ? Number(event.target.value) : null, confirmAvailability: false } : value)}><option value="">Loc neacoperit</option>{employees.map((employee) => <option key={employee.id} value={employee.id}>{employee.name} · {employee.professional_role.name}</option>)}</select></label>{correctionMark ? <label className="roster-availability-confirm"><input type="checkbox" checked={correction?.confirmAvailability ?? false} onChange={(event) => setCorrection((value) => value ? { ...value, confirmAvailability: event.target.checked } : value)}/>Confirm că angajatul este disponibil și înlocuiesc marcajul {correctionMark}.</label> : null}<div className="staff-dialog-footer"><button className="staff-button staff-button-quiet" type="button" onClick={() => setDialog(null)}>Anulează</button><button className="staff-button staff-button-primary" type="submit" disabled={lifecycleBusy || Boolean(correctionMark && !correction?.confirmAvailability)}>{lifecycleBusy ? 'Se validează…' : 'Salvează corectarea'}</button></div></form> : dialog === 'conflict' && conflictPreview ? <div className="roster-confirm-body"><p>Rezolvarea va actualiza luna selectată și registrul publicat pentru {monthTitle(conflictPreview.following_month)} într-o singură operație.</p><p>{conflictPreview.following_assignment_changes.length} atribuiri propuse pentru luna următoare.</p><ul>{conflictPreview.following_assignment_changes.map((change) => <li key={change.place_id}>{change.place_id}: {change.employee_id ? employees.find((employee) => employee.id === change.employee_id)?.name ?? `Angajat #${change.employee_id}` : 'Loc neacoperit'}</li>)}</ul><div className="staff-dialog-footer"><button className="staff-button staff-button-quiet" type="button" onClick={() => { setDialog('correct'); setConflictPreview(null) }}>Înapoi la corectare</button><button className="staff-button staff-button-primary" type="button" disabled={lifecycleBusy} onClick={() => void resolveConflict()}>{lifecycleBusy ? 'Se salvează…' : 'Confirmă rezolvarea'}</button></div></div> : <div className="roster-confirm-body"><p>{lifecycle?.vacancies.length ? 'Registrul conține locuri neacoperite. Confirmarea publică registrul cu aceste lipsuri afișate.' : 'Publicarea blochează planificarea pentru acest registru.'}</p>{lifecycle?.vacancies.length ? <ul className="roster-vacancy-list">{vacancySummaries.map((vacancy) => <li key={`${vacancy.date}:${vacancy.shift_name}:${vacancy.role_name}`}><strong>{dateLabel(vacancy.date)} · {vacancy.shift_name}</strong><span>{vacancy.role_name} · {vacancy.count} {vacancy.count === 1 ? 'loc' : 'locuri'}</span></li>)}</ul> : null}{lifecycle?.findings.warnings.length ? <section className="roster-publication-warnings" aria-labelledby="roster-warning-title"><h3 id="roster-warning-title">Avertismente pentru publicare</h3><ul>{lifecycle.findings.warnings.map((warning, index) => { const occurrence = occurrences.find((item) => item.id === warning.occurrence_id); const employee = employees.find((item) => item.id === warning.employee_id); return <li key={`${warning.code}:${warning.occurrence_id}:${warning.employee_id}:${index}`}><strong>{employee?.name ?? 'Angajat'}</strong><span>{occurrence ? dateLabel(occurrence.roster_date) : 'Data turei indisponibilă'} · {warningLabels[warning.code]?.(warning.details) ?? 'Abatere de planificare permisă prin corectare manuală.'}</span></li> })}</ul><p>Confirm că am verificat avertismentele și public registrul în această formă.</p></section> : null}<div className="staff-dialog-footer"><button className="staff-button staff-button-quiet" type="button" onClick={() => setDialog(null)}>Revino la registru</button><button className="staff-button staff-button-primary" type="button" disabled={lifecycleBusy} onClick={() => void publishRoster()}>{lifecycleBusy ? 'Se publică…' : lifecycle?.vacancies.length ? 'Confirmă publicarea cu lipsuri' : 'Confirmă publicarea'}</button></div></div>}
    </div></div>}
  </section>
}

export default RosterPlanning
