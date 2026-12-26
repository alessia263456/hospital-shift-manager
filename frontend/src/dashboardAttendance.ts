export type DashboardAttendance = {
  employeeId?: number
  assignment: { id: number; roster_date: string; shift: string; starts_at: string; ends_at: string }
  attendance: { clocked_in_at?: string | null; clocked_out_at?: string | null } | null
}

export type AttendanceAction = { type: 'clock-in' | 'clock-out'; assignmentId: number } | null

/** Mirrors the independent clock-in and clock-out eligibility checks in AttendanceService. */
export function eligibleAttendanceAction(rows: DashboardAttendance[], employeeId: number | null, now: Date): AttendanceAction {
  const ownRows = rows.filter((row) => row.employeeId === undefined || row.employeeId === employeeId)
  const timestamp = now.getTime()
  const openAttendance = ownRows.find((row) => row.attendance?.clocked_in_at && !row.attendance.clocked_out_at && timestamp >= Date.parse(row.attendance.clocked_in_at))
  if (openAttendance) return { type: 'clock-out', assignmentId: openAttendance.assignment.id }
  const assignment = ownRows.find((row) => !row.attendance?.clocked_in_at && timestamp >= Date.parse(row.assignment.starts_at) && timestamp < Date.parse(row.assignment.ends_at))
  return assignment ? { type: 'clock-in', assignmentId: assignment.assignment.id } : null
}

export function bucharestParts(date: Date) {
  const parts = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Bucharest', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(date)
  return Object.fromEntries(parts.map(({ type, value }) => [type, value])) as Record<'year' | 'month' | 'day' | 'hour' | 'minute', string>
}

export function bucharestDate(date: Date) {
  const { year, month, day } = bucharestParts(date)
  return `${year}-${month}-${day}`
}

export function romanianDate(date: Date, options: Intl.DateTimeFormatOptions) {
  const formatted = date.toLocaleDateString('ro-RO', { ...options, timeZone: options.timeZone ?? 'Europe/Bucharest' })
  return formatted.replace(/(^|[\s,])([a-zăâîșț])/gu, (_, separator: string, letter: string) => separator + letter.toLocaleUpperCase('ro-RO'))
}

export function bucharestGreeting(date: Date) {
  const hour = Number(bucharestParts(date).hour)
  return hour >= 5 && hour < 12 ? 'Bună dimineața!' : hour >= 12 && hour < 18 ? 'Bună ziua!' : 'Bună seara!'
}
