export type AttendanceRecord = {
  id: number
  clocked_in_at: string | null
  clocked_out_at: string | null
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
}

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
  premiumEligible: boolean | null
}

const minutes = (start: string, end: string) => Math.round((Date.parse(end) - Date.parse(start)) / 60_000)

export function attendanceNeedsReview(row: AttendanceRow, now = Date.now()) {
  const ended = Date.parse(row.assignment.ends_at) <= now
  if (!ended) return false
  if (row.status === 'reported_absence' || row.absence) return false
  return row.attendance === null || row.attendance.clocked_in_at === null || row.attendance.clocked_out_at === null || (row.attendance.clock_out_estimated && !row.attendance.verified)
}

export function summarizeAttendance(rows: AttendanceRow[], now = Date.now()): EmployeeMonth[] {
  const byEmployee = new Map<number, AttendanceRow[]>()
  for (const row of rows) byEmployee.set(row.employee.id, [...(byEmployee.get(row.employee.id) ?? []), row])

  return [...byEmployee.values()].map((employeeRows) => {
    const employee = employeeRows[0].employee
    let planned = 0
    let worked = 0
    let estimated = 0
    let incomplete = 0
    let reviewCount = 0
    for (const row of employeeRows) {
      const start = Date.parse(row.assignment.starts_at)
      const end = Date.parse(row.assignment.ends_at)
      if (Number.isFinite(start) && Number.isFinite(end) && end > start) planned += (end - start) / 60_000
      if (attendanceNeedsReview(row, now)) reviewCount++
      const record = row.attendance
      if (record?.clocked_in_at && record.clocked_out_at) {
        const duration = minutes(record.clocked_in_at, record.clocked_out_at)
        if (duration > 0) {
          worked += duration
          if (record.clock_out_estimated) estimated += duration
        } else incomplete++
      } else if (Date.parse(row.assignment.ends_at) <= now && !row.absence && !row.classified_absence) incomplete++
    }
    const premiumEligible = null

    return { employee, rows: employeeRows, planned, worked, estimated, incomplete, difference: incomplete ? null : worked - planned, reviewCount, leaveHours: null, premiumEligible }
  }).sort((a, b) => a.employee.name.localeCompare(b.employee.name, 'ro'))
}

export function formatDuration(value: number | null) {
  if (value === null) return '—'
  const sign = value < 0 ? '−' : ''
  const absolute = Math.abs(Math.round(value))
  return `${sign}${Math.floor(absolute / 60)}:${String(absolute % 60).padStart(2, '0')}`
}
