import { Fragment, useEffect, useMemo, useRef, useState } from 'react'
import type { PointerEvent } from 'react'
import { CalendarClock, CalendarDays, CalendarOff, CalendarX, ChevronLeft, ChevronRight, Eraser, MousePointer2, Pencil, Save, Undo2 } from 'lucide-react'
import { createPortal } from 'react-dom'
import type { CalendarDate, ClosurePeriod, ClosureWarning, EmployeeProfile, MonthlyRoster, RosterConflictPreview, RosterEmployee, RosterInput, RosterInputMark, RosterInputResponse, ShiftDefinition, ShiftOccurrence } from './types'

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
const findingLabels: Record<string, (details: Record<string, string | number | boolean | null>) => string> = {
  'rest.consecutive_workdays': () => 'Depășește limita de cinci zile lucrătoare consecutive.',
  'rest.after_five_days': () => 'Nu sunt respectate cele 48 de ore de repaus după a cincea zi lucrătoare.',
  'rest.minimum_interval': () => 'Nu este respectat repausul minim între ture.',
  'hours.weekly_cap': (details) => `${String(details.hours ?? 0)} de ore programate în săptămâna ${readableWeek(details.week)}, peste limita de 48 de ore.`,
  'hours.monthly_cap': (details) => `${String(details.hours ?? 0)} de ore programate în lună, peste limita permisă.`,
  'coverage.staffing_overage': () => 'Sunt repartizați mai mulți angajați decât locurile necesare.',
  'assignment.role_mismatch': () => 'Angajatul nu este eligibil pentru acest loc.',
  'assignment.qualification_missing': (details) => `Lipsește calificarea necesară: ${qualificationLabel(details.qualification_code)}.`,
  'assignment.designated_employee_required': () => 'Este necesară persoana desemnată pentru acest loc.',
  'assignment.same_roster_date': () => 'Angajatul este repartizat la mai multe ture în aceeași zi.',
  'assignment.place_assigned_more_than_once': () => 'Acest loc are mai multe atribuiri.',
  'assignment.overlap': () => 'Turele angajatului se suprapun.',
  'planning.hard_mark': (details) => `Angajatul are marcajul „${markLabel(details.mark)}” în această zi.`,
  'night.consecutive_limit': () => 'Depășește limita de trei ture de noapte consecutive.',
  'night.monthly_limit': () => 'Depășește limita de cinci ture de noapte în această lună.',
  'context.boundary_unavailable': (details) => details.boundary === 'before' ? 'Datele lunii anterioare nu sunt disponibile pentru verificarea completă a limitei dintre luni.' : 'Datele lunii următoare nu sunt disponibile pentru verificarea completă a limitei dintre luni.',
  'coverage.place_count_mismatch': (details) => `Numărul de locuri diferă de necesar: ${String(details.actual ?? 0)} înregistrate din ${String(details.expected ?? 0)} necesare.`,
  'coverage.place_id_duplicate': () => 'Un loc apare de mai multe ori în aceeași tură.',
  'shift.pattern_mismatch': () => 'Tipul turei nu corespunde zilei. Alege o tură potrivită pentru această zi.',
  'fallback.missing': () => 'Este necesar un înlocuitor, dar nu a fost repartizat.',
  'fallback.unexpected': () => 'A fost repartizat un înlocuitor fără o absență confirmată.',
  'fallback.duplicate': () => 'Locul de înlocuire are mai multe atribuiri.',
  'fallback.invalid': () => 'Înlocuitorul nu îndeplinește condițiile pentru acest loc.',
  'preference.mismatch': (details) => `Preferința „${markLabel(details.mark)}” nu este respectată.`,
}
function qualificationLabel(value: unknown) {
  if (value === 'head_nurse_substitute') return 'Înlocuitor asistentă șefă'
  if (value === 'registrar_substitute') return 'Înlocuitor registrator'
  return 'cerută pentru tură'
}
function markLabel(value: unknown) {
  return inputTools.find(({ mark }) => mark === value)?.label ?? 'de indisponibilitate'
}
function readableWeek(value: unknown) {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}$/.test(value)) return 'selectată'
  const [year, week] = value.split('-').map(Number)
  const jan4 = new Date(Date.UTC(year, 0, 4))
  const day = jan4.getUTCDay() || 7
  const start = new Date(Date.UTC(year, 0, 4 + (week - 1) * 7 - day + 1))
  const end = new Date(start); end.setUTCDate(start.getUTCDate() + 6)
  const format = (date: Date) => new Intl.DateTimeFormat('ro-RO', { day: 'numeric', month: 'long', timeZone: 'UTC' }).format(date)
  return `${format(start)}–${format(end)}`
}
const manualPreparationFrom = (roster: MonthlyRoster) => roster.assignments
  .filter((row) => row.source === 'manual' && row.employee_id !== null)
  .map((row) => ({ occurrence_id: row.occurrence_id, employee_id: row.employee_id! }))
const publicationWarningCodes = new Set(['coverage.place_count_mismatch', 'rest.minimum_interval', 'rest.consecutive_workdays', 'rest.after_five_days', 'night.consecutive_limit', 'night.monthly_limit', 'hours.weekly_cap', 'hours.monthly_cap'])
const uniqueWarnings = (warnings: MonthlyRoster['findings']['warnings']) => [...new Map(warnings.map((warning) => [JSON.stringify(warning), warning])).values()]
function findingDescription(code: string, details: Record<string, string | number | boolean | null>, occurrence?: ShiftOccurrence) {
  if (code === 'coverage.staffing_overage') {
    const requirement = occurrence?.staffing_requirements.find((item) => item.id === Number(details.requirement_id))
    const actual = Number(details.actual ?? 0)
    const required = Number(details.required ?? 0)
    return `${requirement?.role_name ?? 'Personal'}: ${actual} repartizați pentru ${required} locuri necesare (${Math.max(0, actual - required)} în plus).`
  }
  return findingLabels[code]?.(details) ?? 'Verifică această tură și atribuirea angajatului.'
}
function dayAlertLabel(date: string, alert: { vacancies: MonthlyRoster['vacancies']; findings: MonthlyRoster['findings']['warnings'] }) {
  const vacancyCount = alert.vacancies.length
  const findingCount = uniqueWarnings(alert.findings).length
  return `${dateLabel(date)} · ${vacancyCount} ${vacancyCount === 1 ? 'loc neacoperit' : 'locuri neacoperite'} și ${findingCount} ${findingCount === 1 ? 'problemă de planificare' : 'probleme de planificare'}`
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

type ClassifiedAbsenceOverlay = { id: number; employee_id: number; days: { id: number; date: string; classification: 'CO' | 'CM' | 'E' | 'Ab.'; status: string }[] }
type RosterData = { employees: EmployeeProfile[]; occurrences: ShiftOccurrence[]; calendar: CalendarDay[]; inputs: RosterInput[]; lifecycle: MonthlyRoster; absences: ClassifiedAbsenceOverlay[] }
type RevisionAssignmentRow = { occurrence_id: number; place_key: string; employee_id: number | null; source: MonthlyRoster['assignments'][number]['source']; source_label?: string | null; is_overage?: boolean }
type RevisionData = { id: number; base_version: number; assignments: RevisionAssignmentRow[]; inputs: RosterInput[]; vacancies: MonthlyRoster['vacancies']; monthly_scheduled_hours: Record<string, number>; vacancies_fingerprint: string; warnings_fingerprint: string; findings: MonthlyRoster['findings'] }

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

function compareRosterEmployees(left: RosterEmployee, right: RosterEmployee) {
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
    typeof employee.name === 'string' && typeof employee.email === 'string' && typeof employee.shift_premium_eligible === 'boolean' &&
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
  const [staff, shifts, inputResponse, lifecycleResponse, absenceResponse] = await Promise.all([
    json<{ data: EmployeeProfile[] }>('/api/employees'),
    json<ShiftResponse>(`/api/shifts?month=${month}`),
    json<RosterInputResponse>(`/api/roster-inputs?month=${month}`),
    json<{ data: MonthlyRoster }>(`/api/rosters?month=${month}`),
    json<{ data: ClassifiedAbsenceOverlay[] }>(`/api/absences?month=${month}`),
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
  if (unrenderableAssignment) throw new Error('Atribuirile graficului nu corespund turelor și angajaților încărcați. Reîncarcă luna înainte de a continua.')
  return { employees: staff.data, occurrences: shifts.data, calendar, inputs: inputResponse.data, lifecycle: lifecycleResponse.data, absences: absenceResponse.data }
}

function RosterPlanning() {
  const [month, setMonth] = useState(currentMonth)
  const [employees, setEmployees] = useState<EmployeeProfile[]>([])
  const [occurrences, setOccurrences] = useState<ShiftOccurrence[]>([])
  const [calendar, setCalendar] = useState<CalendarDay[]>([])
  const [classifiedAbsences, setClassifiedAbsences] = useState<ClassifiedAbsenceOverlay[]>([])
  const [rosterInputs, setRosterInputs] = useState<RosterInput[]>([])
  const [preparationAssignments, setPreparationAssignments] = useState<{ occurrence_id: number; employee_id: number; confirm_availability?: boolean }[]>([])
  const [savedRosterInputs, setSavedRosterInputs] = useState<RosterInput[]>([])
  const [lifecycle, setLifecycle] = useState<MonthlyRoster | null>(null)
  const [loadedMonth, setLoadedMonth] = useState('')
  const [selectedMark, setSelectedMark] = useState<RosterInputMark | null>('PD')
  const [selectedShiftCode, setSelectedShiftCode] = useState<string | null>(null)
  const [dayWarningDate, setDayWarningDate] = useState<string | null>(null)
  const [dayWarningPosition, setDayWarningPosition] = useState({ top: 0, left: 0 })
  const [lastEdit, setLastEdit] = useState<{ key: string; previous?: RosterInput; previousAssignments?: { occurrence_id: number; employee_id: number; confirm_availability?: boolean }[] } | null>(null)
  const [loading, setLoading] = useState(true)
  const [loadError, setLoadError] = useState('')
  const [dialog, setDialog] = useState<DialogName>(null)
  const [acknowledgedFingerprint, setAcknowledgedFingerprint] = useState<string | null>(null)
  const [generating, setGenerating] = useState(false)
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
  const warningPopoverRef = useRef<HTMLElement>(null)
  const warningPopoverTimer = useRef<ReturnType<typeof setTimeout> | null>(null)
  const monthLoadGeneration = useRef(0)
  const [editingClosure, setEditingClosure] = useState<number | null>(null)
  const [confirmingDelete, setConfirmingDelete] = useState<number | null>(null)
  const [lifecycleBusy, setLifecycleBusy] = useState(false)
  const [resetMonth, setResetMonth] = useState('')
  const [correction, setCorrection] = useState<{ placeId: string; employeeId: number | null; confirmAvailability: boolean; occurrenceId?: number } | null>(null)
  const [revisionId, setRevisionId] = useState<number | null>(null)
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

  function positionWarningPopover(anchor: HTMLElement) {
    const rect = anchor.getBoundingClientRect()
    const inset = Number.parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--space-2')) || 8
    const width = warningPopoverRef.current?.getBoundingClientRect().width || Math.min(416, window.innerWidth - inset * 2)
    const height = warningPopoverRef.current?.getBoundingClientRect().height || Math.min(360, window.innerHeight / 2)
    const below = rect.bottom + inset
    const top = below + height <= window.innerHeight - inset ? below : Math.max(inset, rect.top - height - inset)
    const left = Math.max(inset, Math.min(rect.left, window.innerWidth - width - inset))
    setDayWarningPosition((current) => current.top === top && current.left === left ? current : { top, left })
  }

  function showDayWarnings(date: string, anchor: HTMLElement) {
    if (warningPopoverTimer.current) clearTimeout(warningPopoverTimer.current)
    positionWarningPopover(anchor)
    setDayWarningDate(date)
  }

  function hideDayWarningsSoon() {
    if (warningPopoverTimer.current) clearTimeout(warningPopoverTimer.current)
    warningPopoverTimer.current = setTimeout(() => setDayWarningDate(null), 140)
  }

  useEffect(() => {
    if (!dayWarningDate) return
    const updatePosition = () => {
      const marker = document.querySelector<HTMLElement>(`[data-warning-date="${dayWarningDate}"]`)
      if (marker) positionWarningPopover(marker)
    }
    const dismissOutside = (event: Event) => {
      const target = event.target
      if (target instanceof Element && (target.closest(`[data-warning-date="${dayWarningDate}"]`) || warningPopoverRef.current?.contains(target))) return
      setDayWarningDate(null)
    }
    const dismissEscape = (event: KeyboardEvent) => { if (event.key === 'Escape') setDayWarningDate(null) }
    window.addEventListener('resize', updatePosition)
    window.addEventListener('scroll', updatePosition, true)
    document.addEventListener('pointerdown', dismissOutside)
    document.addEventListener('keydown', dismissEscape)
    updatePosition()
    return () => {
      window.removeEventListener('resize', updatePosition)
      window.removeEventListener('scroll', updatePosition, true)
      document.removeEventListener('pointerdown', dismissOutside)
      document.removeEventListener('keydown', dismissEscape)
    }
  }, [dayWarningDate])

  async function loadRoster(target = month) {
    try {
      const roster = await fetchRoster(target)
      setEmployees(roster.employees); setOccurrences(roster.occurrences); setCalendar(roster.calendar); setClassifiedAbsences(roster.absences); setRosterInputs(roster.inputs); setSavedRosterInputs(roster.inputs); setLifecycle(roster.lifecycle); setLoadedMonth(target); setLastEdit(null); setPreparationAssignments(manualPreparationFrom(roster.lifecycle)); setRevisionId(null)
    } catch (error) {
      setEmployees([]); setOccurrences([]); setCalendar([]); setClassifiedAbsences([]); setRosterInputs([]); setSavedRosterInputs([]); setLifecycle(null); setLoadedMonth(''); setLoadError(error instanceof Error ? error.message : 'Calendarul nu a putut fi încărcat.'); setLastEdit(null)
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
      setEmployees(roster.employees); setOccurrences(roster.occurrences); setCalendar(roster.calendar); setClassifiedAbsences(roster.absences); setRosterInputs(roster.inputs); setSavedRosterInputs(roster.inputs); setLifecycle(roster.lifecycle); setLoadedMonth(month); setLoadError(''); setLastEdit(null); setPreparationAssignments(manualPreparationFrom(roster.lifecycle))
    }).catch((error: unknown) => {
      if (!active) return
      setEmployees([]); setOccurrences([]); setCalendar([]); setClassifiedAbsences([]); setRosterInputs([]); setSavedRosterInputs([]); setLifecycle(null); setLoadedMonth(''); setLoadError(error instanceof Error ? error.message : 'Calendarul nu a putut fi încărcat.'); setLastEdit(null)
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
    const previousAssignments = preparationAssignments.filter((row) => row.employee_id === employeeId && occurrences.find((item) => item.id === row.occurrence_id)?.roster_date === date)
    setLastEdit({ key, previous, previousAssignments })
    const next = rosterInputs.filter((entry) => `${entry.employee_id}:${entry.date}` !== key).concat(activeMark ? [{ employee_id: employeeId, date, mark: activeMark }] : [])
    setRosterInputs(next)
    if (planningState && activeMark && ['C', 'L', 'E'].includes(activeMark)) {
      setPreparationAssignments((current) => current.filter((row) => row.employee_id !== employeeId || occurrences.find((item) => item.id === row.occurrence_id)?.roster_date !== date))
    }
    if (planningState) setStatus('Modificări nesalvate.')
    else void saveRosterInputs(next)
  }
  async function undoRosterInput() {
    if (!planningState) {
      setLifecycleBusy(true); setMutationError('')
      try {
        const path = revisionId === null ? `/api/rosters/${month}/undo` : `/api/rosters/${month}/revisions/${revisionId}/undo`
        const result = await json<{ data: MonthlyRoster | RevisionData }>(path, { method: 'POST', body: JSON.stringify({}) })
        if (revisionId === null) {
          setLifecycle(result.data as MonthlyRoster)
          const restored = await json<RosterInputResponse>(`/api/roster-inputs?month=${month}`)
          setRosterInputs(restored.data); setSavedRosterInputs(restored.data)
        }
        else {
          const revisionData = result.data as RevisionData
          setLifecycle((current) => current ? { ...current, assignments: revisionData.assignments.map((row) => ({ occurrence_id: row.occurrence_id, place_id: row.place_key, employee_id: row.employee_id, source: row.source, source_label: row.source_label ?? null, is_overage: row.is_overage ?? false })), vacancies: revisionData.vacancies, monthly_scheduled_hours: revisionData.monthly_scheduled_hours, vacancies_fingerprint: revisionData.vacancies_fingerprint, warnings_fingerprint: revisionData.warnings_fingerprint, findings: revisionData.findings } : current)
          setRosterInputs(revisionData.inputs); setSavedRosterInputs(revisionData.inputs)
        }
        setStatus('Modificarea a fost anulată.')
      } catch (error) { setMutationError(error instanceof Error ? error.message : 'Modificarea nu a putut fi anulată.') }
      finally { setLifecycleBusy(false) }
      return
    }
    if (!lastEdit || loadedMonth !== month || loading) return
    setRosterInputs((entries) => entries.filter((entry) => `${entry.employee_id}:${entry.date}` !== lastEdit.key).concat(lastEdit.previous ? [lastEdit.previous] : []))
    if (lastEdit.previousAssignments) {
      const [employeeId, date] = lastEdit.key.split(':')
      const previousAssignments = lastEdit.previousAssignments
      setPreparationAssignments((current) => [...current.filter((row) => row.employee_id !== Number(employeeId) || occurrences.find((item) => item.id === row.occurrence_id)?.roster_date !== date), ...previousAssignments])
    }
    setLastEdit(null)
    setStatus('Modificarea a fost anulată. Salvează pentru a păstra această versiune.')
  }
  async function saveRosterInputs(entries = rosterInputs, manualAssignments = preparationAssignments) {
    if (loadedMonth !== month || loading || loadError) return
    const saveMonth = month
    const saveGeneration = monthLoadGeneration.current
    setSaving(true); setLoadError(''); setStatus('')
    try {
      const saved = planningState
        ? await json<{ data: { roster: MonthlyRoster; inputs: RosterInput[] } }>(`/api/rosters/${saveMonth}/preparation`, { method: 'PUT', body: JSON.stringify({ entries, manual_assignments: manualAssignments }) })
        : revisionId !== null
          ? await json<{ data: RevisionData }>(`/api/rosters/${saveMonth}/revisions/${revisionId}/inputs`, { method: 'PUT', body: JSON.stringify({ entries }) })
          : await json<RosterInputResponse>(`/api/roster-inputs?month=${saveMonth}`, { method: 'PUT', body: JSON.stringify({ entries }) })
      if (saveGeneration !== monthLoadGeneration.current || saveMonth !== month) return
      const savedInputs = 'inputs' in saved.data ? saved.data.inputs : saved.data
      if (!validRosterInputs({ data: savedInputs }, saveMonth, new Set(employees.map((employee) => employee.id)))) throw new Error('Răspunsul de salvare este invalid. Reîncarcă luna înainte de a continua.')
      setRosterInputs(savedInputs); setSavedRosterInputs(savedInputs); setPreparationAssignments(manualAssignments); setLastEdit(null); setLoadedMonth(saveMonth)
      if ('roster' in saved.data) setLifecycle(saved.data.roster)
      else if (revisionId !== null) setLifecycle((current) => current ? { ...current, assignments: (saved.data as RevisionData).assignments.map((row) => ({ occurrence_id: row.occurrence_id, place_id: row.place_key, employee_id: row.employee_id, source: row.source, source_label: row.source_label ?? null, is_overage: row.is_overage ?? false })), vacancies: (saved.data as RevisionData).vacancies, monthly_scheduled_hours: (saved.data as RevisionData).monthly_scheduled_hours, vacancies_fingerprint: (saved.data as RevisionData).vacancies_fingerprint, warnings_fingerprint: (saved.data as RevisionData).warnings_fingerprint, findings: (saved.data as RevisionData).findings } : current)
      else if (!planningState) { const fresh = await fetchRoster(saveMonth); setLifecycle(fresh.lifecycle); setRosterInputs(fresh.inputs); setSavedRosterInputs(fresh.inputs) }
      setStatus('Salvat.')
    } catch (error) {
      if (saveGeneration === monthLoadGeneration.current && saveMonth === month) setMutationError(error instanceof Error ? error.message : 'Modificările nu au putut fi salvate.')
    }
    finally { setSaving(false) }
  }
  const cutoffOpen = month >= currentMonth()
  const canGenerate = Boolean(lifecycle && lifecycle.status !== 'published' && cutoffOpen && !loading && !saving && !lifecycleBusy)
  const canCorrect = Boolean(lifecycle && lifecycle.status !== 'empty' && !lifecycle.stale && cutoffOpen && (lifecycle.status === 'draft' || (lifecycle.status === 'published' && revisionId !== null)) && !lifecycleBusy)
  const inputSignature = (entries: RosterInput[]) => entries.map((entry) => `${entry.employee_id}:${entry.date}:${entry.mark}`).sort().join('|')
  const inputsDirty = inputSignature(rosterInputs) !== inputSignature(savedRosterInputs)
  async function generateRoster() {
    if (lifecycleBusy) return
    setGenerating(true); setLifecycleBusy(true); setMutationError(''); setStatus('')
    try {
      const generatedMonth = month
      if (inputsDirty || (planningState && preparationAssignments.length > 0)) {
        setSaving(true)
        try {
          if (planningState) {
            const saved = await json<{ data: { roster: MonthlyRoster; inputs: RosterInput[] } }>(`/api/rosters/${generatedMonth}/preparation`, { method: 'PUT', body: JSON.stringify({ entries: rosterInputs, manual_assignments: preparationAssignments }) })
            setLifecycle(saved.data.roster); setRosterInputs(saved.data.inputs); setSavedRosterInputs(saved.data.inputs); setPreparationAssignments([])
          } else {
            const saved = await json<RosterInputResponse>(`/api/roster-inputs?month=${generatedMonth}`, { method: 'PUT', body: JSON.stringify({ entries: rosterInputs }) })
            if (!validRosterInputs(saved, generatedMonth, new Set(employees.map((employee) => employee.id)))) throw new Error('Răspunsul de salvare a marcajelor este invalid.')
            setRosterInputs(saved.data); setSavedRosterInputs(saved.data)
          }
          setLastEdit(null)
        } catch (error) {
          const reason = error instanceof Error ? error.message : 'Marcajele lunii nu au putut fi salvate.'
          throw new Error(`Marcajele nu au putut fi salvate. Graficul nu a fost generat; modificările nesalvate au fost păstrate. ${reason}`)
        } finally { setSaving(false) }
      }
      await json<{ data: MonthlyRoster }>('/api/rosters/generate', { method: 'POST', body: JSON.stringify({ month: generatedMonth }) })
      await refreshRoster(generatedMonth); setResetMonth(''); setStatus('Graficul a fost generat.')
    }
    catch (error) { setMutationError(error instanceof Error ? error.message : 'Graficul nu a putut fi generat.') }
    finally { setGenerating(false); setLifecycleBusy(false) }
  }
  async function clearGenerated() {
    setLifecycleBusy(true); setMutationError('')
    try { const result = await json<{ data: MonthlyRoster }>(`/api/rosters/${month}/clear-generated`, { method: 'POST', body: JSON.stringify({}) }); setLifecycle(result.data); setResetMonth(month); setDialog(null); setStatus('Generarea a fost resetată. Marcajele de planificare și atribuirile protejate au fost păstrate.'); }
    catch (error) { setMutationError(error instanceof Error ? error.message : 'Generarea nu a putut fi resetată.') }
    finally { setLifecycleBusy(false) }
  }
  async function openRosterRevision() {
    setLifecycleBusy(true); setMutationError('')
    try {
      const result = await json<{ data: RevisionData }>(`/api/rosters/${month}/revisions`, { method: 'POST', body: JSON.stringify({}) })
      setRevisionId(result.data.id); setRosterInputs(result.data.inputs); setSavedRosterInputs(result.data.inputs)
      setLifecycle((current) => current ? { ...current, assignments: result.data.assignments.map((row) => ({ occurrence_id: row.occurrence_id, place_id: row.place_key, employee_id: row.employee_id, source: row.source, source_label: row.source_label ?? null, is_overage: row.is_overage ?? false })), vacancies: result.data.vacancies, monthly_scheduled_hours: result.data.monthly_scheduled_hours, vacancies_fingerprint: result.data.vacancies_fingerprint, warnings_fingerprint: result.data.warnings_fingerprint, findings: result.data.findings } : current)
      setStatus('Revizia este salvată automat.')
    } catch (error) { setMutationError(error instanceof Error ? error.message : 'Revizia nu a putut fi deschisă.') }
    finally { setLifecycleBusy(false) }
  }
  async function discardRosterRevision() {
    if (revisionId === null) return
    setLifecycleBusy(true); setMutationError('')
    try { await json(`/api/rosters/${month}/revisions/${revisionId}`, { method: 'DELETE' }); setRevisionId(null); await refreshRoster(month); setStatus('Modificările reviziei au fost abandonate.') }
    catch (error) { setMutationError(error instanceof Error ? error.message : 'Revizia nu a putut fi abandonată.') }
    finally { setLifecycleBusy(false) }
  }
  async function clickRosterCell(employee: EmployeeProfile, date: string) {
    if (!selectedShiftCode || !lifecycle || (!canCorrect && !planningState)) return
    let matchingOccurrence = occurrences.find((occurrence) => occurrence.roster_date === date && occurrence.shift_code === selectedShiftCode)
    if (!matchingOccurrence && planningState) {
      setSaving(true); setMutationError('')
      try {
        const created = await json<{ data: ShiftOccurrence }>('/api/shifts', { method: 'POST', body: JSON.stringify({ date, shift_code: selectedShiftCode }) })
        matchingOccurrence = created.data
        setOccurrences((current) => [...current, created.data].sort((a, b) => a.roster_date.localeCompare(b.roster_date) || a.id - b.id))
      } catch (error) {
        setMutationError(error instanceof Error ? error.message : 'Tura nu a putut fi pregătită pentru repartizare.')
        return
      } finally { setSaving(false) }
    }
    if (!matchingOccurrence) {
      setMutationError('Nu există o tură de acest tip în data selectată.')
      return
    }
    if (planningState) {
      const unavailableMark = rosterInputs.find((entry) => entry.employee_id === employee.id && entry.date === date && ['C', 'L', 'E'].includes(entry.mark))
      if (unavailableMark) {
        setCorrection({ placeId: '', occurrenceId: matchingOccurrence.id, employeeId: employee.id, confirmAvailability: false })
        setMutationError(''); setStatus(''); setConflictPreview(null)
        return
      }
      setPreparationAssignments((current) => [...current.filter((row) => row.employee_id !== employee.id || occurrences.find((item) => item.id === row.occurrence_id)?.roster_date !== date), { occurrence_id: matchingOccurrence.id, employee_id: employee.id }])
      setStatus('Modificări nesalvate.')
      return
    }
    const assigned = byCell(employee.id, date).find(({ occurrence }) => occurrence.id === matchingOccurrence.id)
    if (assigned) {
      setStatus('Angajatul este deja repartizat pe această tură.')
      return
    }
    const unavailableMark = rosterInputs.find((entry) => entry.employee_id === employee.id && entry.date === date && ['C', 'L', 'E'].includes(entry.mark))
    if (unavailableMark) {
      setCorrection({ placeId: '', occurrenceId: matchingOccurrence.id, employeeId: employee.id, confirmAvailability: false })
      setMutationError(''); setStatus(''); setConflictPreview(null)
      return
    }
    void saveDirectAssignment(matchingOccurrence.id, employee.id)
  }
  const correctionAssignment = lifecycle?.assignments.find((assignment) => assignment.place_id === correction?.placeId)
  const correctionOccurrence = occurrences.find((occurrence) => occurrence.id === (correction?.occurrenceId ?? correctionAssignment?.occurrence_id))
  const correctionMark = correction && correctionOccurrence ? rosterInputs.find((entry) => entry.employee_id === correction.employeeId && entry.date === correctionOccurrence.roster_date && ['C', 'L', 'E'].includes(entry.mark))?.mark : undefined
  async function saveAssignment(placeId: string, employeeId: number | null, confirmAvailability = false) {
    setLifecycleBusy(true); setMutationError('')
    try {
      const nextMonthDate = new Date(`${month}-01T12:00:00`); nextMonthDate.setMonth(nextMonthDate.getMonth() + 1)
      const nextMonth = iso(nextMonthDate)
      const next = await json<{ data: MonthlyRoster }>(`/api/rosters?month=${nextMonth}`)
      if (next.data.status === 'published') {
        const preview = await json<{ data: RosterConflictPreview }>(`/api/rosters/${month}/conflicts/preview`, { method: 'POST', body: JSON.stringify({ place_id: placeId, employee_id: employeeId }) })
        const resolved = await json<{ data: { current: MonthlyRoster; following: MonthlyRoster } }>(`/api/rosters/${month}/conflicts/resolve`, { method: 'POST', body: JSON.stringify({ preview_token: preview.data.preview_token }) })
        setLifecycle(resolved.data.current); setCorrection(null); setStatus('Corectarea și modificările lunii următoare au fost salvate împreună.'); return
      }
      const result = await json<{ data: MonthlyRoster }>(`/api/rosters/${month}/assignments/${encodeURIComponent(placeId)}`, { method: 'PATCH', body: JSON.stringify({ employee_id: employeeId, ...(confirmAvailability ? { confirm_availability: true } : {}) }) })
      setLifecycle(result.data); setDialog(null); setCorrection(null); setStatus(employeeId === null ? 'Atribuirea a fost eliminată.' : 'Corectarea manuală a fost salvată.')
    } catch (error) { setMutationError(error instanceof Error ? error.message : 'Corectarea nu a putut fi salvată.') }
    finally { setLifecycleBusy(false) }
  }
  async function saveDirectAssignment(occurrenceId: number, employeeId: number | null, confirmAvailability = false, removeEmployeeId?: number) {
    setLifecycleBusy(true); setMutationError('')
    try {
      const path = revisionId === null ? `/api/rosters/${month}/assignments` : `/api/rosters/${month}/revisions/${revisionId}/assignments`
      const result = await json<{ data: MonthlyRoster | RevisionData }>(path, { method: 'POST', body: JSON.stringify({ occurrence_id: occurrenceId, employee_id: employeeId, ...(removeEmployeeId ? { remove_employee_id: removeEmployeeId } : {}), ...(confirmAvailability ? { confirm_availability: true } : {}) }) })
      if (revisionId === null) setLifecycle(result.data as MonthlyRoster)
      else { const revisionData = result.data as RevisionData; setLifecycle((current) => current ? { ...current, assignments: revisionData.assignments.map((row) => ({ occurrence_id: row.occurrence_id, place_id: row.place_key, employee_id: row.employee_id, source: row.source, source_label: row.source_label ?? null, is_overage: row.is_overage ?? false })), vacancies: revisionData.vacancies, monthly_scheduled_hours: revisionData.monthly_scheduled_hours, vacancies_fingerprint: revisionData.vacancies_fingerprint, warnings_fingerprint: revisionData.warnings_fingerprint, findings: revisionData.findings } : current) }
      if (confirmAvailability && employeeId !== null) {
        const date = occurrenceById.get(occurrenceId)?.roster_date
        if (date) {
          setRosterInputs((entries) => entries.filter((entry) => entry.employee_id !== employeeId || entry.date !== date))
          setSavedRosterInputs((entries) => entries.filter((entry) => entry.employee_id !== employeeId || entry.date !== date))
        }
      }
      setDialog(null); setCorrection(null); setStatus('Modificarea a fost salvată.')
    } catch (error) { setMutationError(error instanceof Error ? error.message : 'Modificarea nu a putut fi salvată.') }
    finally { setLifecycleBusy(false) }
  }
  async function applyAvailabilityCorrection() {
    if (!correction || correction.employeeId === null || correction.occurrenceId === undefined) return
    if (planningState) {
      const date = occurrenceById.get(correction.occurrenceId)?.roster_date
      if (date) {
        setLastEdit({ key: `${correction.employeeId}:${date}`, previous: rosterInputs.find((entry) => entry.employee_id === correction.employeeId && entry.date === date), previousAssignments: preparationAssignments.filter((row) => row.employee_id === correction.employeeId && occurrences.find((item) => item.id === row.occurrence_id)?.roster_date === date) })
        setRosterInputs((entries) => entries.filter((entry) => !(entry.employee_id === correction.employeeId && entry.date === date)))
      }
      setPreparationAssignments((current) => [...current.filter((row) => row.employee_id !== correction.employeeId || occurrences.find((item) => item.id === row.occurrence_id)?.roster_date !== date), { occurrence_id: correction.occurrenceId!, employee_id: correction.employeeId!, confirm_availability: true }])
      setCorrection(null); setStatus('Modificări nesalvate.')
    } else await saveDirectAssignment(correction.occurrenceId, correction.employeeId, true)
  }
  async function saveCorrection() {
    if (!correction) return
    if (planningState && correction.occurrenceId !== undefined && correction.employeeId !== null) {
      if (!correction.confirmAvailability) return
      const occurrenceId = correction.occurrenceId
      const employeeId = correction.employeeId
      const date = occurrenceById.get(occurrenceId)?.roster_date
      if (date) setRosterInputs((entries) => entries.filter((entry) => !(entry.employee_id === employeeId && entry.date === date)))
      setPreparationAssignments((current) => [...current.filter((row) => row.employee_id !== employeeId || occurrences.find((item) => item.id === row.occurrence_id)?.roster_date !== date), { occurrence_id: occurrenceId, employee_id: employeeId, confirm_availability: true }])
      setDialog(null); setCorrection(null); setStatus('Modificări nesalvate.')
      return
    }
    if (correction.occurrenceId !== undefined && correction.employeeId !== null) {
      await saveDirectAssignment(correction.occurrenceId, correction.employeeId, correction.confirmAvailability)
      return
    }
    await saveAssignment(correction.placeId, correction.employeeId, correction.confirmAvailability)
  }
  async function eraseAssignment(employeeId: number, date: string) {
    const assigned = byCell(employeeId, date)
    if (planningState) {
      setPreparationAssignments((current) => current.filter((row) => row.employee_id !== employeeId || occurrences.find((item) => item.id === row.occurrence_id)?.roster_date !== date))
      return
    }
    if (assigned.length === 0) return
    if (assigned.length > 1) {
      setMutationError('Celula conține mai multe atribuiri. Selectează instrumentul turei pentru a o modifica pe cea dorită.')
      return
    }
    await saveDirectAssignment(assigned[0].occurrence.id, null, false, employeeId)
  }
  function editGridCell(employeeId: number, date: string) {
    const classifiedAbsence = classifiedAbsenceAt(employeeId, date)
    if (classifiedAbsence) { setMutationError(`Absența clasificată (${classifiedAbsence.classification}) este activă la ${date}. Modifică sau anulează absența înainte de a schimba marcajul ori atribuirea.`); return }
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
  const publicationFingerprint = `${lifecycle?.vacancies_fingerprint}:${lifecycle?.warnings_fingerprint}`
  const warningsAcknowledged = acknowledgedFingerprint === publicationFingerprint
  const publicationWarnings = [...(lifecycle?.findings.warnings ?? []), ...(lifecycle?.findings.hard_violations ?? []).filter((finding) => publicationWarningCodes.has(finding.code)), ...(lifecycle?.findings.context_findings ?? [])]
  const requiresAcknowledgement = Boolean(publicationWarnings.length || lifecycle?.vacancies.length)
  function openPublication() {
    setAcknowledgedFingerprint(null)
    setDialog('publish')
  }
  async function publishRoster() {
    if (!lifecycle?.vacancies_fingerprint || !lifecycle.warnings_fingerprint) return
    if (requiresAcknowledgement && !warningsAcknowledged) return
    setLifecycleBusy(true); setMutationError('')
    try {
      const url = revisionId === null ? '/api/rosters/publish' : `/api/rosters/${month}/revisions/${revisionId}/republish`
      const payload = { ...(revisionId === null ? { month } : {}), confirmed_vacancies_fingerprint: lifecycle.vacancies_fingerprint, confirmed_warnings_fingerprint: lifecycle.warnings_fingerprint }
      const result = await json<{ data: MonthlyRoster }>(url, { method: 'POST', body: JSON.stringify(payload) })
      setLifecycle(result.data); setRevisionId(null); setDialog(null); setAcknowledgedFingerprint(null); setStatus(revisionId === null ? 'Graficul a fost publicat.' : 'Revizia a fost republicată.')
    } catch (error) { setAcknowledgedFingerprint(null); setDialog(null); if (revisionId === null) await refreshRoster(month); else await openRosterRevision(); setMutationError(error instanceof Error ? error.message : 'Graficul nu a putut fi publicat.') }
    finally { setLifecycleBusy(false) }
  }
  const days = useMemo(() => Array.from({ length: daysInMonth(month) }, (_, index) => {
    const day = `${month}-${String(index + 1).padStart(2, '0')}`
    const dateMeta = calendar.find((item) => item.date === day)
    return { day, dateMeta, weekday: new Date(`${day}T12:00:00`).getDay() }
  }), [month, calendar])
  const canSaveInputs = loadedMonth === month && !loading && !loadError && !saving && cutoffOpen && lifecycle?.status !== 'published'
  const planningState = Boolean(lifecycle && (lifecycle.status === 'empty' || lifecycle.generation_result_cleared || resetMonth === month || (lifecycle.status === 'draft' && !lifecycle.provenance && !lifecycle.source_provenance)))
  const activeMark = planningState || !selectedMark || ['C', 'L', 'E'].includes(selectedMark) ? selectedMark : null
  const canClear = Boolean(lifecycle?.status === 'draft' && !planningState && !lifecycle.stale && lifecycle.provenance && 'run_number' in lifecycle.provenance && cutoffOpen && !lifecycleBusy)
  const publicationBlocked = Boolean(lifecycle?.findings.hard_violations.some((finding) => !publicationWarningCodes.has(finding.code)))
  const localNow = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Bucharest', dateStyle: 'short', timeStyle: 'medium' }).format(new Date()).replace(' ', 'T')
  const hasUpcomingShift = occurrences.some((occurrence) => `${occurrence.roster_date}T${occurrence.starts_local.slice(0, 5)}:00` > localNow)
  const classifiedAbsenceAt = (employeeId: number, date: string) => classifiedAbsences.flatMap((absence) => absence.employee_id === employeeId ? absence.days : []).find((day) => day.date === date && day.status === 'active')
  const cellMark = (employeeId: number, date: string) => rosterInputs.find((entry) => entry.employee_id === employeeId && entry.date === date)?.mark
  const rosterEmployees = useMemo(() => {
    const active = employees.filter((employee) => employee.professional_role.code !== 'medic-sef')
    const merged = [...active, ...(lifecycle?.review_employees ?? []).filter((removed) => !active.some((employee) => employee.id === removed.id))]
    return merged.sort(compareRosterEmployees)
  }, [employees, lifecycle?.review_employees])
  const occurrenceById = useMemo(() => new Map(occurrences.map((occurrence) => [occurrence.id, occurrence])), [occurrences])
  const assignmentsByCell = useMemo(() => {
    const grouped = new Map<string, { assignment: MonthlyRoster['assignments'][number]; occurrence: ShiftOccurrence }[]>()
    const staged = planningState ? preparationAssignments.map((row) => ({ occurrence_id: row.occurrence_id, place_id: `preparation:${row.occurrence_id}:${row.employee_id}`, employee_id: row.employee_id, source: 'manual' as const, source_label: null, is_overage: false })) : []
    const savedAssignments = (lifecycle?.assignments ?? []).filter((assignment) => !planningState || assignment.source !== 'manual')
    for (const assignment of [...savedAssignments, ...staged]) {
      if (assignment.employee_id === null) continue
      const occurrence = occurrenceById.get(assignment.occurrence_id)
      if (!occurrence) continue
      const key = `${assignment.employee_id}:${occurrence.roster_date}`
      grouped.set(key, [...(grouped.get(key) ?? []), { assignment, occurrence }])
    }
    return grouped
  }, [lifecycle, occurrenceById, preparationAssignments, planningState])
  const byCell = (employeeId: number, date: string) => assignmentsByCell.get(`${employeeId}:${date}`) ?? []
  const vacancySummaries = useMemo(() => {
    const groups = new Map<string, { date: string; shift_name: string; role_name: string; count: number }>()
    for (const vacancy of lifecycle?.vacancies ?? []) {
      const key = `${vacancy.date}:${vacancy.shift_code}:${vacancy.role_code}`
      const current = groups.get(key)
      groups.set(key, current ? { ...current, count: current.count + 1 } : { date: vacancy.date, shift_name: vacancy.shift_name, role_name: vacancy.role_name, count: 1 })
    }
    return [...groups.values()]
  }, [lifecycle?.vacancies])
  const dayAlerts = useMemo(() => {
    const groups = new Map<string, { vacancies: MonthlyRoster['vacancies']; findings: MonthlyRoster['findings']['warnings'] }>()
    for (const vacancy of lifecycle?.vacancies ?? []) groups.set(vacancy.date, { ...(groups.get(vacancy.date) ?? { vacancies: [], findings: [] }), vacancies: [...(groups.get(vacancy.date)?.vacancies ?? []), vacancy] })
    const findings = [
      ...(lifecycle?.findings.hard_violations ?? []),
      ...(lifecycle?.findings.warnings ?? []),
      ...(lifecycle?.findings.preferences ?? []).filter((finding) => finding.code === 'preference.mismatch'),
    ]
    for (const finding of findings) {
      if (finding.occurrence_id === null) continue
      const date = occurrenceById.get(finding.occurrence_id)?.roster_date
      if (!date) continue
      groups.set(date, { ...(groups.get(date) ?? { vacancies: [], findings: [] }), findings: [...(groups.get(date)?.findings ?? []), finding] })
    }
    return groups
  }, [lifecycle?.vacancies, lifecycle?.findings.hard_violations, lifecycle?.findings.warnings, lifecycle?.findings.preferences, occurrenceById])
  const activeDayAlerts = dayWarningDate ? dayAlerts.get(dayWarningDate) : undefined
  const warningPopoverName = dayWarningDate ? `Constatări de personal pentru ${dateLabel(dayWarningDate)}` : ''
  const shortageMessages = (vacancies: MonthlyRoster['vacancies']) => {
    const groups = new Map<string, MonthlyRoster['vacancies']>()
    for (const vacancy of vacancies) {
      const key = `${vacancy.occurrence_id}:${vacancy.role_code}`
      groups.set(key, [...(groups.get(key) ?? []), vacancy])
    }
    return [...groups.values()].map((group) => {
      const vacancy = group[0]
      const occurrence = occurrenceById.get(vacancy.occurrence_id)
      const requirement = occurrence?.staffing_requirements.find((item) => item.role_code === vacancy.role_code)
      const required = requirement?.required_count ?? group.length
      const assigned = Math.max(0, required - group.length)
      return {
        key: `${vacancy.occurrence_id}:${vacancy.role_code}`,
        text: `${vacancy.shift_name} (${vacancy.starts_local.slice(0, 5)}–${vacancy.ends_local.slice(0, 5)}) · ${vacancy.role_name}: ${assigned} din ${required} locuri acoperite; ${group.length} ${group.length === 1 ? 'neacoperit' : 'neacoperite'}.`,
      }
    })
  }
  return <section className="roster-workspace" aria-labelledby="roster-title">
      <header className="roster-heading"><div><h1 id="roster-title">Planificare</h1></div></header>
    <div className={`roster-calendar-shell${lifecycle?.status === 'published' && revisionId === null ? ' roster-calendar-shell-published' : ''}`}><div className="roster-toolbar">
      <div className="roster-monthbar" aria-label="Luna graficului"><button className="roster-nav-button" type="button" aria-label="Luna anterioară" disabled={lifecycleBusy} onClick={() => moveMonth(-1)}><ChevronLeft aria-hidden="true" size={18}/></button><h2 data-roster-month={month}>{monthTitle(month)}</h2><button className="roster-nav-button" type="button" aria-label="Luna următoare" disabled={lifecycleBusy} onClick={() => moveMonth(1)}><ChevronRight aria-hidden="true" size={18}/></button><button className="staff-button staff-button-quiet roster-today" type="button" disabled={lifecycleBusy} onClick={() => showMonth(currentMonth())}>Luna curentă</button></div>
      <div className="roster-tools"><button className="staff-button staff-button-secondary" type="button" onClick={(event) => void openDialog('shifts', event.currentTarget)}><CalendarClock aria-hidden="true" size={16}/>Necesar de personal</button><button className="staff-button staff-button-secondary" type="button" onClick={(event) => void openDialog('closures', event.currentTarget)}><CalendarOff aria-hidden="true" size={16}/>Perioade de închidere</button></div>
    </div>
      <div className="roster-month-status" aria-busy={loading || lifecycleBusy}>
      {loading ? <p role="status">Se încarcă starea graficului…</p> : lifecycle && <>
            {generating && <div className="roster-generation-status" role="status"><span className="roster-loading-bar" aria-hidden="true"/>Se generează graficul. Poți continua să consulți spațiul de lucru.</div>}
        {lifecycle.status === 'published' && <strong>Grafic publicat</strong>}
        {lifecycle.status === 'published' && revisionId === null && status && <span className="roster-input-status" role="status">{status}</span>}
        {lifecycle.stale && cutoffOpen && <p className="roster-lifecycle-alert" role="alert">Programul s-a modificat. Regenerează graficul înainte de publicare sau corectare.</p>}
        {lifecycle.stale && !cutoffOpen && <p className="roster-lifecycle-alert" role="alert">Programul s-a modificat după termenul de modificare; această lună poate fi doar consultată.</p>}
        {!cutoffOpen && <span className="roster-cutoff-note">Termenul de modificare pentru această lună a trecut. Graficul poate fi doar consultat.</span>}
        {!planningState && lifecycle.status === 'draft' && !lifecycle.stale && publicationBlocked && <p className="roster-lifecycle-alert" role="alert">Publicarea este blocată. Rezolvă problemele care încalcă regulile obligatorii de planificare.</p>}
        {mutationError && <p className="roster-lifecycle-alert" role="alert">{mutationError}</p>}
        <div className="roster-lifecycle-actions">
          {planningState && <button className="staff-button staff-button-primary" type="button" disabled={!canGenerate} onClick={() => void generateRoster()}>{generating ? 'Se generează…' : 'Generează grafic'}</button>}
          {!planningState && lifecycle.status === 'draft' && <><button className="staff-button staff-button-primary" type="button" disabled={!canGenerate} onClick={() => void generateRoster()}>{generating ? 'Se generează…' : 'Regenerează'}</button><button className="staff-button staff-button-secondary" type="button" disabled={!canClear} onClick={() => { setStatus(''); setDialog('clear') }}>Șterge turele generate</button>{!lifecycle.stale && <button className="staff-button staff-button-secondary" type="button" disabled={!cutoffOpen || lifecycleBusy || publicationBlocked} onClick={openPublication}>Publică graficul</button>}</>}
          {!planningState && lifecycle.status === 'published' && revisionId === null && <button className="staff-button staff-button-primary" type="button" disabled={!cutoffOpen || !hasUpcomingShift || lifecycleBusy} onClick={() => void openRosterRevision()}>Editează graficul</button>}
          {!planningState && lifecycle.status === 'published' && revisionId !== null && <><button className="staff-button staff-button-primary" type="button" disabled={lifecycleBusy || publicationBlocked || !hasUpcomingShift} onClick={openPublication}>Republică graficul</button><button className="staff-button staff-button-secondary" type="button" disabled={lifecycleBusy} onClick={() => void discardRosterRevision()}>Renunță la modificări</button></>}
        </div>
      </>}
    </div>
    {(lifecycle?.status !== 'published' || revisionId !== null) && <aside className="roster-input-toolbar" aria-label="Instrumente">
      <h2 className="roster-input-heading">Instrumente</h2>
      <div className="roster-instrument-list"><div className="roster-mark-groups">
        {inputToolGroups.filter(({ id }) => id === 'availability' || planningState).map(({ id, title, marks }) => <section key={id} className="roster-mark-group" aria-labelledby={`roster-mark-group-${id}`}>
          <h3 id={`roster-mark-group-${id}`}>{title}</h3>
          <div className="roster-mark-list" role="group" aria-label={title}>
            {marks.map((mark) => {
              const { label } = inputTools.find((tool) => tool.mark === mark)!
              return <button key={mark} className="roster-mark-tool" type="button" aria-label={`${mark} · ${label}`} aria-pressed={activeMark === mark} onClick={() => { setSelectedMark(mark); setSelectedShiftCode(null);  }}><RosterMarkBadge mark={mark}/><span className="roster-mark-label">{label}</span></button>
            })}
          </div>
        </section>)}
      </div>
      {(planningState || canCorrect) && <div className="roster-shift-tools">
        {['Zile lucrătoare', 'Weekend și sărbători legale'].map((category) => <section key={category} className="roster-mark-group" aria-label={category}>
          <h3>{category}</h3>
          <div className="roster-shift-tool-list" role="group" aria-label={category}>
            {shiftInstruments.filter((instrument) => instrument.category === category).map((instrument) => <button key={instrument.code} className="roster-shift-tool" data-shift-code={instrument.code} type="button" aria-pressed={selectedShiftCode === instrument.code} onClick={() => { setSelectedShiftCode(instrument.code); setSelectedMark(null); setMutationError('') }}>
              <RosterShiftBadge shiftCode={instrument.code}/><span><strong>{instrument.name}</strong><small>{instrument.time}</small></span>
            </button>)}
          </div>
        </section>)}
        <p>Marcajele duble reprezintă 12 ore: 8 + 4.</p>
      </div>}</div>
      <div className="roster-input-actions">
        <button className="roster-input-secondary" type="button" aria-pressed={activeMark === null && !selectedShiftCode} onClick={() => { setSelectedMark(null); setSelectedShiftCode(null);  }}><Eraser aria-hidden="true" size={16}/>Șterge</button>
        <button className="roster-input-secondary" type="button" disabled={planningState ? (!lastEdit && preparationAssignments.length === 0) || !canSaveInputs : !canCorrect || lifecycleBusy} onClick={() => void undoRosterInput()}><Undo2 aria-hidden="true" size={16}/>Anulează</button>
      </div>
      {planningState && <div className="roster-save-area"><button className="staff-button staff-button-primary roster-save-button" type="button" disabled={!canSaveInputs || (!inputsDirty && preparationAssignments.length === 0)} onClick={() => void saveRosterInputs()}><Save aria-hidden="true" size={16}/>{saving ? 'Se salvează…' : 'Salvează marcajele'}</button></div>}
      {correction && correctionMark && <div className="roster-availability-inline" role="group" aria-label="Disponibilitate pentru atribuire"><p>Angajatul are marcajul {correctionMark} în această zi.</p><button className="staff-button staff-button-primary" type="button" disabled={lifecycleBusy} onClick={() => { setCorrection((value) => value ? { ...value, confirmAvailability: true } : value); void applyAvailabilityCorrection() }}>Înlocuiește marcajul și atribuie</button><button className="staff-button staff-button-quiet" type="button" onClick={() => setCorrection(null)}>Renunță</button></div>}
      {status && <span className="roster-input-status" role="status">{status}</span>}
    </aside>}
    {loading ? <div className="roster-state" role="status">Se încarcă graficul…</div> : loadError ? <div className="roster-state roster-error" role="alert"><p>{loadError}</p><button className="staff-button staff-button-primary" type="button" onClick={() => void refreshRoster()}>Încearcă din nou</button></div> : rosterEmployees.length === 0 ? <div className="roster-state">Nu există angajați în director.</div> : <div className="roster-calendar" onPointerMove={moveToolCursor} onPointerLeave={hideToolCursor}><div className="roster-grid-wrap" tabIndex={0} role="region" aria-label={`Graficul lunar, ${monthTitle(month)}`}><table className="roster-grid" style={{ width: `${(planningState ? 180 : 336) + days.length * 46}px` }}><colgroup><col className="roster-employee-col"/>{!planningState && <><col className="roster-hours-col"/><col className="roster-premium-col"/></>}<col className="roster-day-col" span={days.length}/></colgroup><thead><tr><th scope="col">Personal</th>{!planningState && <><th className="roster-hours-heading" scope="col">Ore</th><th className="roster-premium-heading" scope="col">Ture</th></>}{days.map(({ day, dateMeta }) => <th key={day} scope="col" data-roster-date={day} data-calendar-class={dateMeta?.classification} className={dateMeta?.classification === 'hospital_closure' ? 'roster-closure' : dateMeta?.is_public_holiday ? 'roster-holiday' : dateMeta?.classification === 'weekend_holiday' || dateMeta?.classification === 'weekend' ? 'roster-weekend' : ''}><strong>{day.slice(-2)}</strong><span className="roster-weekday">{new Date(`${day}T12:00:00`).toLocaleDateString('ro-RO', { weekday: 'short', timeZone: 'Europe/Bucharest' }).replace(/\.$/, '')}</span><span className="roster-day-markers">{dateMeta?.is_public_holiday && <span className="roster-holiday-marker" tabIndex={0} title={`Sărbătoare legală: ${dateMeta.public_holiday_name ?? 'sărbătoare legală'}`} aria-label={`Sărbătoare legală: ${dateMeta.public_holiday_name ?? 'sărbătoare legală'}`}>★</span>}{dateMeta?.classification === 'hospital_closure' && <span className="roster-closure-marker" tabIndex={0} title={closureLabel(dateMeta)} aria-label={closureLabel(dateMeta)}><CalendarX aria-hidden="true" size={14}/></span>}{dayAlerts.has(day) && <button className="roster-vacancy-marker" type="button" aria-label={dayAlertLabel(day, dayAlerts.get(day)!)} aria-describedby={dayWarningDate === day ? `roster-findings-${day}` : undefined} aria-expanded={dayWarningDate === day} data-warning-date={day} title="Probleme de personal pentru această zi" onPointerEnter={(event) => { if (event.pointerType !== 'touch') showDayWarnings(day, event.currentTarget) }} onPointerLeave={hideDayWarningsSoon} onFocus={(event) => showDayWarnings(day, event.currentTarget)} onBlur={hideDayWarningsSoon} onPointerDown={(event) => { if (event.pointerType === 'touch') { if (warningPopoverTimer.current) clearTimeout(warningPopoverTimer.current); positionWarningPopover(event.currentTarget); setDayWarningDate((current) => current === day ? null : day) } }} onClick={(event) => { if (event.detail === 0) setDayWarningDate(day) }} onKeyDown={(event) => { if (event.key === 'Escape') setDayWarningDate(null) }}>!</button>}</span></th>)}</tr></thead><tbody>{rosterEmployees.map((employee, employeeIndex) => <Fragment key={employee.id}>{employeeIndex > 0 && rosterRoleGroup(rosterEmployees[employeeIndex - 1].professional_role.code) !== rosterRoleGroup(employee.professional_role.code) && <tr aria-hidden="true" className="roster-role-separator"><td colSpan={days.length + (planningState ? 1 : 3)}/></tr>}<tr data-roster-employee={employee.id} data-professional-role={employee.professional_role.code}><th scope="row" title={`${employee.name}, ${employee.professional_role.name}`}><strong>{employee.name}</strong><span>{employee.professional_role.name}</span></th>{!planningState && <><td className="roster-hours-cell" data-roster-hours={employee.id}>{(lifecycle?.monthly_scheduled_hours[employee.id] ?? 0).toLocaleString('ro-RO', { maximumFractionDigits: 2 })}</td><td className="roster-premium-cell" data-roster-premium={employee.id}>{lifecycle?.premium_attainment?.[employee.id]?.attained ? 'DA' : 'NU'}</td></>}{days.map(({ day, dateMeta }) => {
      const assigned = byCell(employee.id, day)
      const mark = assigned.length === 0 ? cellMark(employee.id, day) : undefined
      const classifiedAbsence = classifiedAbsenceAt(employee.id, day)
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
      const shiftHasStarted = (occurrence: ShiftOccurrence) => `${occurrence.roster_date}T${occurrence.starts_local.slice(0, 5)}:00` <= localNow
      const chosenOccurrence = selectedShiftCode ? occurrences.find((occurrence) => occurrence.roster_date === day && occurrence.shift_code === selectedShiftCode) : undefined
      const protectedCell = revisionId !== null && (assigned.some(({ occurrence }) => shiftHasStarted(occurrence)) || Boolean(chosenOccurrence && shiftHasStarted(chosenOccurrence)))
      const disabled = planningState ? !canSaveInputs : !canCorrect || protectedCell
      return <td key={day} data-roster-date={day} data-calendar-class={dateMeta?.classification} className={`roster-input-cell-container ${dateMeta?.classification === 'hospital_closure' ? 'roster-closure' : dateMeta?.is_public_holiday ? 'roster-holiday' : dateMeta?.classification === 'weekend_holiday' || dateMeta?.classification === 'weekend' ? 'roster-weekend' : ''}`}>
        <button className={`roster-input-cell${selectedShiftCode ? ' roster-assignment-target' : ''}${!planningState && activeMark === null ? ' roster-erase-target' : ''}`} type="button" disabled={disabled} aria-label={`${employee.name}, ${dateLabel(day)}: ${classifiedAbsence ? `Absență clasificată ${classifiedAbsence.classification}; ` : ''}${toolLabel}; ${cellLabel}`} onClick={() => editGridCell(employee.id, day)}>
          {assigned.map(({ occurrence }) => {
            const shiftLabel = shiftLabels[occurrence.shift_code] ?? occurrence.shift_code
            const content = occurrence.shift_code.startsWith('weekend_')
              ? <span className="roster-shift-segments" aria-hidden="true"><i>8</i><i>4</i></span>
              : <b aria-hidden="true">8</b>
            const manual = assigned.find((item) => item.occurrence.id === occurrence.id)?.assignment.source === 'manual'
            const requiresReview = assigned.find((item) => item.occurrence.id === occurrence.id)?.assignment.requires_review === true
            return <span className={`roster-shift roster-${occurrence.shift_code}${manual ? ' roster-shift-manual' : ''}${requiresReview ? ' roster-shift-review' : ''}`} key={occurrence.id} title={`${shiftLabel}, ${occurrence.starts_local}–${occurrence.ends_local}${manual ? ' · atribuire manuală' : ''}${requiresReview ? ' · angajat eliminat, necesită revizuire' : ''}`} aria-label={requiresReview ? `${shiftLabel}, necesită revizuire` : undefined}>{content}{manual && <Pencil aria-label="Atribuire manuală" size={10} />}{requiresReview && <span className="roster-review-marker" aria-hidden="true">!</span>}</span>
          })}
          {classifiedAbsence && <span className={`roster-classified-absence absence-${classifiedAbsence.classification.replace('.', '')}`} title={`Absență clasificată: ${classifiedAbsence.classification}`}>{classifiedAbsence.classification}</span>}{!classifiedAbsence && assigned.length === 0 && mark ? <RosterMarkBadge mark={mark}/> : null}
        </button>
      </td>
    })}</tr></Fragment>)}</tbody></table></div>{activeDayAlerts && dayWarningDate && createPortal(<aside ref={warningPopoverRef} id={`roster-findings-${dayWarningDate}`} className="roster-warning-popover" role="tooltip" aria-label={warningPopoverName} style={dayWarningPosition} onPointerEnter={() => { if (warningPopoverTimer.current) clearTimeout(warningPopoverTimer.current) }} onPointerLeave={hideDayWarningsSoon}><strong>{dateLabel(dayWarningDate)} · Probleme de personal</strong><ul>{shortageMessages(activeDayAlerts.vacancies).map((item) => <li key={item.key}>{item.text}</li>)}{uniqueWarnings(activeDayAlerts.findings).map((finding) => { const occurrence = occurrenceById.get(finding.occurrence_id ?? -1); const employee = employees.find((item) => item.id === finding.employee_id); const shift = occurrence ? `${shiftLabels[occurrence.shift_code] ?? occurrence.shift_code} (${occurrence.starts_local.slice(0, 5)}–${occurrence.ends_local.slice(0, 5)}) · ` : ''; return <li key={`${finding.code}:${finding.occurrence_id}:${finding.employee_id}:${JSON.stringify(finding.details)}`}>{employee ? `${employee.name} · ` : ''}{shift}{findingDescription(finding.code, finding.details, occurrence)}</li> })}</ul></aside>, document.body)}</div>}
    {employees.length > 0 && !loading && !loadError && <span ref={toolCursorRef} aria-hidden="true" className="roster-tool-cursor" style={{ visibility: 'hidden' }}><MousePointer2 className="roster-tool-cursor-pointer" size={16}/>{selectedShiftCode ? <RosterShiftBadge shiftCode={selectedShiftCode}/> : activeMark ? <RosterMarkBadge mark={activeMark}/> : <span className="roster-tool-cursor-eraser"><Eraser aria-hidden="true" size={16}/></span>}</span>}
    </div>
    {dialog && <div className="staff-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget && !saving && !lifecycleBusy) setDialog(null) }}><div ref={dialogRef} className="staff-dialog roster-dialog" role="dialog" aria-modal="true" aria-label={dialog === 'shifts' ? 'Necesar de personal' : dialog === 'closures' ? 'Perioade de închidere' : dialog === 'clear' ? 'Resetează generarea?' : dialog === 'correct' ? 'Corectare manuală' : dialog === 'conflict' ? 'Rezolvare conflict lunar' : revisionId === null ? 'Confirmă publicarea' : 'Confirmă republicarea'}><header className="staff-dialog-header"><div><h2>{dialog === 'shifts' ? 'Necesar de personal' : dialog === 'closures' ? 'Perioade de închidere' : dialog === 'clear' ? 'Resetezi generarea?' : dialog === 'correct' ? 'Corectează atribuirea' : dialog === 'conflict' ? 'Rezolvare conflict lunar' : revisionId === null ? 'Confirmi publicarea graficului?' : 'Confirmi republicarea graficului?'}</h2><p className="staff-muted">{dialog === 'clear' ? `Atribuirile generate pentru ${monthTitle(month)} vor fi eliminate.` : dialog === 'conflict' ? `Modificările pentru ${monthTitle(month)} și luna următoare vor fi validate și salvate împreună.` : dialog === 'publish' ? `Verifică graficul și confirmă ${revisionId === null ? 'publicarea' : 'republicarea'} pentru luna selectată.` : dialog === 'shifts' ? 'Tipurile și orele turelor sunt fixe.' : dialog === 'closures' ? 'Datele de început și sfârșit sunt incluse.' : ''}</p></div><button className="staff-close" type="button" aria-label="Închide" onClick={() => setDialog(null)}>×</button></header>
      {dialogError && <p className="roster-dialog-alert" role="alert">{dialogError}</p>}{status && <p className="roster-dialog-status" role="status">{status}</p>}
      {dialog === 'shifts' ? <form onSubmit={saveDefinitions}><div className="roster-dialog-body">{definitions.map((definition) => <fieldset className="roster-definition" key={definition.code}><legend>{definition.name || shiftLabels[definition.code] || definition.code} · {definition.starts_local.slice(0, 5)}–{definition.ends_local.slice(0, 5)}</legend>{roles.map((role) => { const requirement = definition.requirements.find((item) => item.role_code === role.code); if (!requirement) return null; const label = requirement.role_name; return <div className="roster-requirement" key={role.code}><label>{label}<input aria-label={`${definition.code}: ${label}`} type="number" min="0" max={['asistenta-sefa', 'registrator'].includes(role.code) ? 1 : undefined} value={requirement.required_count} onChange={(event) => setDefinitions((current) => current.map((item) => item.code !== definition.code ? item : { ...item, requirements: item.requirements.map((entry) => entry.role_code === role.code ? { ...entry, required_count: Number(event.target.value) } : entry) }))}/></label></div> })}</fieldset>)}</div><footer className="staff-dialog-footer"><button className="staff-button staff-button-primary" type="submit" disabled={saving || definitions.length !== 5}>{saving ? 'Se salvează…' : 'Salvează configurația'}</button></footer></form> : dialog === 'closures' ? <div className="roster-dialog-scroll"><form className="roster-dialog-body" onSubmit={saveClosure}><label>Data de început<span className="roster-date-field"><input aria-label="Data de început" type="text" inputMode="numeric" placeholder="dd/mm/yyyy" required value={closureText.start_date} onChange={(event) => { setClosureText({ ...closureText, start_date: formatClosureInput(event.target.value) }); setClosureForm({ ...closureForm, start_date: closureDateIso(formatClosureInput(event.target.value)) }) }}/><button className="roster-date-picker-button" type="button" aria-label="Alege data de început din calendar" onClick={() => startPickerRef.current?.showPicker()}><CalendarDays aria-hidden="true" size={18}/></button><input ref={startPickerRef} className="roster-native-date-picker" type="date" aria-label="Calendar pentru data de început" value={closureForm.start_date} onChange={(event) => { setClosureForm({ ...closureForm, start_date: event.target.value }); setClosureText({ ...closureText, start_date: event.target.value ? closureDateLabel(event.target.value) : '' }) }}/></span></label><label>Data de sfârșit<span className="roster-date-field"><input aria-label="Data de sfârșit" type="text" inputMode="numeric" placeholder="dd/mm/yyyy" required value={closureText.end_date} onChange={(event) => { setClosureText({ ...closureText, end_date: formatClosureInput(event.target.value) }); setClosureForm({ ...closureForm, end_date: closureDateIso(formatClosureInput(event.target.value)) }) }}/><button className="roster-date-picker-button" type="button" aria-label="Alege data de sfârșit din calendar" onClick={() => endPickerRef.current?.showPicker()}><CalendarDays aria-hidden="true" size={18}/></button><input ref={endPickerRef} className="roster-native-date-picker" type="date" aria-label="Calendar pentru data de sfârșit" min={closureForm.start_date} value={closureForm.end_date} onChange={(event) => { setClosureForm({ ...closureForm, end_date: event.target.value }); setClosureText({ ...closureText, end_date: event.target.value ? closureDateLabel(event.target.value) : '' }) }}/></span></label><button className="staff-button staff-button-primary" type="submit" disabled={saving}>{editingClosure ? 'Salvează modificările' : 'Adaugă perioada'}</button></form><ul className="roster-closure-list">{closures.map((period) => <li key={period.id}><span>{closureDateLabel(period.start_date)} – {closureDateLabel(period.end_date)}</span><button className="staff-button staff-button-quiet" type="button" onClick={() => { setEditingClosure(period.id); setClosureForm({ start_date: period.start_date, end_date: period.end_date }); setClosureText({ start_date: closureDateLabel(period.start_date), end_date: closureDateLabel(period.end_date) }) }}>Editează</button>{confirmingDelete === period.id ? <><span role="alert">Elimini această perioadă?</span><button className="staff-button staff-button-quiet" type="button" onClick={() => setConfirmingDelete(null)}>Păstrează</button><button className="staff-button staff-button-quiet" type="button" disabled={saving} onClick={() => void removeClosure(period.id)}>Confirmă eliminarea</button></> : <button className="staff-button staff-button-quiet" type="button" disabled={saving} onClick={() => setConfirmingDelete(period.id)}>Elimină</button>}</li>)}</ul></div> : dialog === 'clear' ? <div className="roster-confirm-body"><p>Marcajele de planificare, atribuirile protejate și necesarul de personal vor fi păstrate.</p><div className="staff-dialog-footer"><button className="staff-button staff-button-quiet" type="button" onClick={() => setDialog(null)}>Păstrează graficul</button><button className="staff-button staff-button-primary" type="button" disabled={lifecycleBusy} onClick={() => void clearGenerated()}>{lifecycleBusy ? 'Se resetează…' : 'Confirmă resetarea'}</button></div></div> : dialog === 'correct' ? <form className="roster-dialog-body" onSubmit={saveCorrection}><label>Angajat<select aria-label="Angajat" value={correction?.employeeId ?? ''} onChange={(event) => setCorrection((value) => value ? { ...value, employeeId: event.target.value ? Number(event.target.value) : null, confirmAvailability: false } : value)}><option value="">Loc neacoperit</option>{employees.map((employee) => <option key={employee.id} value={employee.id}>{employee.name} · {employee.professional_role.name}</option>)}</select></label>{correctionMark ? <label className="roster-availability-confirm"><input type="checkbox" checked={correction?.confirmAvailability ?? false} onChange={(event) => setCorrection((value) => value ? { ...value, confirmAvailability: event.target.checked } : value)}/>Confirm că angajatul este disponibil și înlocuiesc marcajul {correctionMark}.</label> : null}<div className="staff-dialog-footer"><button className="staff-button staff-button-quiet" type="button" onClick={() => setDialog(null)}>Anulează</button><button className="staff-button staff-button-primary" type="submit" disabled={lifecycleBusy || Boolean(correctionMark && !correction?.confirmAvailability)}>{lifecycleBusy ? 'Se validează…' : 'Salvează corectarea'}</button></div></form> : dialog === 'conflict' && conflictPreview ? <div className="roster-confirm-body"><p>Rezolvarea va actualiza luna selectată și graficul publicat pentru {monthTitle(conflictPreview.following_month)} într-o singură operație.</p><p>{conflictPreview.following_assignment_changes.length} atribuiri propuse pentru luna următoare.</p><ul>{conflictPreview.following_assignment_changes.map((change) => <li key={change.place_id}>{change.place_id}: {change.employee_id ? employees.find((employee) => employee.id === change.employee_id)?.name ?? `Angajat #${change.employee_id}` : 'Loc neacoperit'}</li>)}</ul><div className="staff-dialog-footer"><button className="staff-button staff-button-quiet" type="button" onClick={() => { setDialog('correct'); setConflictPreview(null) }}>Înapoi la corectare</button><button className="staff-button staff-button-primary" type="button" disabled={lifecycleBusy} onClick={() => void resolveConflict()}>{lifecycleBusy ? 'Se salvează…' : 'Confirmă rezolvarea'}</button></div></div> : <div className="roster-confirm-body"><p>{lifecycle?.vacancies.length ? `Graficul conține locuri neacoperite. Confirmarea ${revisionId === null ? 'publică' : 'republică'} graficul cu aceste lipsuri afișate.` : 'Graficul confirmat va fi disponibil personalului secției.'}</p>{lifecycle?.vacancies.length ? <ul className="roster-vacancy-list">{vacancySummaries.map((vacancy) => <li key={`${vacancy.date}:${vacancy.shift_name}:${vacancy.role_name}`}><strong>{dateLabel(vacancy.date)} · {vacancy.shift_name}</strong><span>{vacancy.role_name} · {vacancy.count} {vacancy.count === 1 ? 'loc' : 'locuri'}</span></li>)}</ul> : null}{publicationWarnings.length ? <section className="roster-publication-warnings" aria-labelledby="roster-warning-title"><h3 id="roster-warning-title">Avertismente pentru publicare</h3><ul>{uniqueWarnings(publicationWarnings).map((warning, index) => { const occurrence = occurrences.find((item) => item.id === warning.occurrence_id); const employee = employees.find((item) => item.id === warning.employee_id); return <li key={`${warning.code}:${warning.occurrence_id}:${warning.employee_id}:${index}`}><strong>{employee?.name ?? (warning.code.startsWith('coverage.') || warning.code.startsWith('context.') ? 'Necesar de personal' : 'Angajat')}</strong><span>{occurrence ? `${dateLabel(occurrence.roster_date)} · ${shiftLabels[occurrence.shift_code] ?? occurrence.shift_code}` : 'Data turei indisponibilă'} · {findingDescription(warning.code, warning.details, occurrence)}</span></li> })}</ul></section> : null}{requiresAcknowledgement && <label className="roster-availability-confirm"><input type="checkbox" checked={warningsAcknowledged} onChange={(event) => setAcknowledgedFingerprint(event.target.checked ? publicationFingerprint : null)}/>Confirm că am verificat avertismentele și discrepanțele de personal și {revisionId === null ? 'public' : 'republic'} graficul în această formă.</label> }<div className="staff-dialog-footer"><button className="staff-button staff-button-quiet" type="button" onClick={() => setDialog(null)}>Revino la grafic</button><button className="staff-button staff-button-primary" type="button" disabled={lifecycleBusy || (requiresAcknowledgement && !warningsAcknowledged)} onClick={() => void publishRoster()}>{lifecycleBusy ? (revisionId === null ? 'Se publică…' : 'Se republică…') : `Confirmă ${revisionId === null ? 'publicarea' : 'republicarea'}${lifecycle?.vacancies.length ? ' cu lipsuri' : ''}`}</button></div></div>}
    </div></div>}
  </section>
}

export default RosterPlanning
