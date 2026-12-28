export type AttendanceRecord = {
  id: number
  clocked_in_at: string | null
  clocked_out_at: string | null
  clocked_in_provenance: 'recorded' | 'estimated' | 'manually_corrected'
  clocked_out_provenance: 'recorded' | 'estimated' | 'manually_corrected'
  clock_out_estimated: boolean
  verified: boolean
  version: number
  corrections: { version: number; previous: Record<string, unknown>; replacement: Record<string, unknown>; actor_user_id: number; created_at: string }[]
}

export type AttendanceRow = {
  employee: { id: number; name: string; professional_role: string }
  assignment: { id: number; roster_date: string; shift: string; starts_at: string; ends_at: string }
  attendance: AttendanceRecord | null
  absence: { reported_at: string } | null
  status: string
  classified_absence?: { classification: 'CO' | 'CM' | 'E' | 'Ab.'; day_version: number; absence_version: number } | null
  effective_assignment?: { assignment_id: number; employee_id: number | null; assignment_history_id: number | null }
  verification_locked?: boolean
}

export type ClassifiedAbsenceMonth = { employee_id: number; days: { date: string; classification: 'CO' | 'CM' | 'E' | 'Ab.'; status: string }[] }
export type RosterInputMonth = { employee_id: number; date: string; mark: string }
export type EmployeeIdentity = { id: number; name: string; professional_role: { name: string } | string }

export type EmployeeMonth = {
  employee: AttendanceRow['employee']
  rows: AttendanceRow[]
  planned: number
  worked: number
  estimated: number
  incomplete: number
  difference: number | null
  reviewCount: number
  leaveHours: Record<'CO' | 'CM', number> | null
  absenceDays: Record<'E' | 'Ab.', number> | null
  premiumEligible: boolean | null
}

const minutes = (start: string, end: string) => Math.round((Date.parse(end) - Date.parse(start)) / 60_000)

export function attendanceNeedsReview(row: AttendanceRow, now = Date.now()) {
  const ended = Date.parse(row.assignment.ends_at) <= now
  if (!ended) return false
  if (row.status === 'reported_absence' || row.absence) return false
  return row.attendance === null || row.attendance.clocked_in_at === null || row.attendance.clocked_out_at === null || ((row.attendance.clocked_in_provenance === 'estimated' || row.attendance.clocked_out_provenance === 'estimated' || row.attendance.clock_out_estimated) && !row.attendance.verified)
}

export function summarizeAttendance(rows: AttendanceRow[], now = Date.now(), sources?: { absences: ClassifiedAbsenceMonth[]; rosterInputs: RosterInputMonth[]; employees: EmployeeIdentity[] }): EmployeeMonth[] {
  const byEmployee = new Map<number, AttendanceRow[]>()
  for (const row of rows) byEmployee.set(row.employee.id, [...(byEmployee.get(row.employee.id) ?? []), row])
  const identities = new Map<number, AttendanceRow['employee']>()
  for (const row of rows) identities.set(row.employee.id, row.employee)
  for (const employee of sources?.employees ?? []) identities.set(employee.id, { id: employee.id, name: employee.name, professional_role: typeof employee.professional_role === 'string' ? employee.professional_role : employee.professional_role.name })
  for (const group of sources?.absences ?? []) {
    if (!identities.has(group.employee_id)) continue
    byEmployee.set(group.employee_id, byEmployee.get(group.employee_id) ?? [])
  }

  return [...byEmployee.entries()].map(([employeeId, employeeRows]) => {
    const employee = identities.get(employeeId) ?? employeeRows[0].employee
    let planned = 0
    let worked = 0
    let estimated = 0
    let incomplete = 0
    let reviewCount = 0
    let morning = 0
    let afternoonMinutes = 0
    let night = 0
    for (const row of employeeRows) {
      const isEffectiveAssignment = row.effective_assignment ? row.effective_assignment.employee_id === employeeId : true
      if (!isEffectiveAssignment) continue
      const start = Date.parse(row.assignment.starts_at)
      const end = Date.parse(row.assignment.ends_at)
      if (Number.isFinite(start) && Number.isFinite(end) && end > start) planned += (end - start) / 60_000
      if (attendanceNeedsReview(row, now)) reviewCount++
      const scheduledMinutes = Number.isFinite(start) && Number.isFinite(end) ? (end - start) / 60_000 : 0
      const startHour = Number(row.assignment.starts_at.slice(11, 13))
      if (scheduledMinutes >= 690 && scheduledMinutes <= 750) {
        if (startHour >= 5 && startHour < 12) { morning++; afternoonMinutes += 240 }
        else { night++; afternoonMinutes += 240 }
      } else if (startHour >= 5 && startHour < 12) morning++
      else if (startHour >= 12 && startHour < 21) afternoonMinutes += 480
      else night++
      const record = row.attendance
      if (record?.clocked_in_at && record.clocked_out_at) {
        const duration = minutes(record.clocked_in_at, record.clocked_out_at)
        if (duration > 0) {
          worked += duration
          if (record.clocked_in_provenance === 'estimated' || record.clocked_out_provenance === 'estimated' || record.clock_out_estimated) estimated += duration
        } else incomplete++
      } else if (Date.parse(row.assignment.ends_at) <= now && !row.absence && !row.classified_absence) incomplete++
    }
    const employeeAbsences = (sources?.absences ?? []).filter((group) => group.employee_id === employeeId).flatMap((group) => group.days).filter((day) => day.status === 'active')
    const coDates = new Set(employeeAbsences.filter((day) => day.classification === 'CO').map((day) => day.date))
    for (const input of sources?.rosterInputs ?? []) if (input.employee_id === employeeId && input.mark === 'C') coDates.add(input.date)
    const leaveHours = sources ? {
      CO: coDates.size * 480,
      CM: new Set(employeeAbsences.filter((day) => day.classification === 'CM').map((day) => day.date)).size * 480,
    } : null
    const absenceDays = sources ? {
      E: new Set(employeeAbsences.filter((day) => day.classification === 'E').map((day) => day.date)).size,
      'Ab.': new Set(employeeAbsences.filter((day) => day.classification === 'Ab.').map((day) => day.date)).size,
    } : null
    const threshold = coDates.size >= 5 ? 4 : 5
    const premiumEligible = sources ? morning >= threshold && afternoonMinutes >= threshold * 480 && night >= threshold : null

    return { employee, rows: employeeRows, planned, worked, estimated, incomplete, difference: incomplete ? null : worked - planned, reviewCount, leaveHours, absenceDays, premiumEligible }
  }).sort((a, b) => a.employee.name.localeCompare(b.employee.name, 'ro'))
}

export function formatDuration(value: number | null) {
  if (value === null) return '—'
  const sign = value < 0 ? '−' : ''
  const absolute = Math.abs(Math.round(value))
  return `${sign}${Math.floor(absolute / 60)}:${String(absolute % 60).padStart(2, '0')}`
}
