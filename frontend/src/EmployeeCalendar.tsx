import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import type { CalendarDate } from './types'

type User = { employeeId: number | null; role: string }
type Colleague = { employee_id: number; place_id: string; name: string | null; professional_role?: string }
type Shift = { id: number; roster_date: string; shift_code: string; shift_name: string; starts_local: string; ends_local: string; colleagues?: Colleague[] }
type Response = { data: Shift[]; meta?: { calendar?: CalendarDate[] } }
type PersonalMark = { date: string; mark: 'C' | 'L' }
type AbsenceGroup = { employee_id: number; days: { id: number; date: string; classification: 'CO' | 'CM' | 'E' | 'Ab.'; status: string }[] }
type Roster = { data: { status: string; assignments: { occurrence_id: number; employee_id: number; employee_name?: string; professional_role?: string }[]; personal_marks?: PersonalMark[] } }
const labels = ['L', 'Ma', 'Mi', 'J', 'V', 'S', 'D']
const shiftLabels: Record<string, string> = { weekday_morning: 'Tură de zi', weekday_afternoon: 'Tură de după-amiază', weekday_night: 'Tură de noapte', weekend_morning: 'Tură de zi', weekend_night: 'Tură de noapte' }
const monthValue = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`
const monthLabel = (month: string) => {
  const label = new Date(`${month}-15T12:00:00`).toLocaleDateString('ro-RO', { month: 'long', year: 'numeric' })
  return label[0].toLocaleUpperCase('ro-RO') + label.slice(1)
}
const shiftTone = (code: string) => code.includes('afternoon') ? 'green' : code.includes('night') ? 'red' : 'blue'
const shiftHours = (shift: Shift) => {
  const starts = new Date(`2000-01-01T${shift.starts_local}`).getTime()
  let ends = new Date(`2000-01-01T${shift.ends_local}`).getTime()
  if (ends <= starts) ends += 86400000
  return Math.round((ends - starts) / 3600000)
}
const api = async (month: string): Promise<Response> => {
  const response = await fetch(`/api/shifts?month=${month}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
  const result = await response.json().catch(() => ({})) as Response & { message?: string }
  if (!response.ok) throw new Error(result.message || 'Calendarul nu a putut fi încărcat. Încearcă din nou.')
  return result
}

export default function EmployeeCalendar({ user }: { user: User }) {
  const [month, setMonth] = useState(() => monthValue(new Date()))
  const [mode, setMode] = useState<'personal' | 'department'>(() => user.role === 'head_doctor' ? 'department' : 'personal')
  const [selected, setSelected] = useState('')
  const [data, setData] = useState<Response | null>(null)
  const [roster, setRoster] = useState<Roster['data'] | null>(null)
  const [absences, setAbsences] = useState<AbsenceGroup[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const requestGeneration = useRef(0)
  const [today] = useState(() => new Date().toLocaleDateString('sv-SE'))
  const nurse = user.role === 'head_nurse'
  const selectDay = (day: string) => {
    setSelected(day)
    const selectedMonth = day.slice(0, 7)
    if (selectedMonth !== month) setMonth(selectedMonth)
  }
  const load = useCallback(async () => {
    const generation = ++requestGeneration.current
    setLoading(true)
    setError('')
    try {
      const [shiftsResponse, rosterResponse, absenceResponse] = await Promise.all([
        api(month),
        fetch(`/api/rosters?month=${month}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(async (response) => {
          if (!response.ok) throw new Error('Graficul publicat nu a putut fi încărcat. Încearcă din nou.')
          return await response.json() as Roster
        }),
        user.role === 'head_doctor' ? Promise.resolve({ data: [] as AbsenceGroup[] }) : fetch(`/api/absences?month=${month}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(async (response) => { if (!response.ok) throw new Error('Absențele clasificate nu au putut fi încărcate.'); return await response.json() as { data: AbsenceGroup[] } }),
      ])
      if (generation === requestGeneration.current) {
        setData(shiftsResponse)
        setRoster(rosterResponse.data)
        setAbsences(absenceResponse.data)
      }
    } catch (reason) {
      if (generation === requestGeneration.current) setError(reason instanceof Error ? reason.message : 'Calendarul nu a putut fi încărcat.')
    } finally {
      if (generation === requestGeneration.current) setLoading(false)
    }
  }, [month, user.role])
  useEffect(() => {
    void Promise.resolve().then(load)
    return () => { requestGeneration.current += 1 }
  }, [load])

  const days = useMemo(() => {
    const [year, m] = month.split('-').map(Number)
    const first = new Date(year, m - 1, 1)
    const count = new Date(year, m, 0).getDate()
    return Array.from({ length: Math.ceil((count + ((first.getDay() + 6) % 7)) / 7) * 7 }, (_, i) => {
      const day = i - ((first.getDay() + 6) % 7) + 1
      return day > 0 && day <= count ? `${month}-${String(day).padStart(2, '0')}` : ''
    })
  }, [month])
  const shifts = data?.data ?? []
  const assignments = roster?.assignments ?? []
  const personal = shifts.filter((shift) => assignments.some((person) => person.occurrence_id === shift.id && person.employee_id === user.employeeId))
  const shown = mode === 'personal' ? personal : shifts.filter((shift) => roster?.status === 'published' && assignments.some((person) => person.occurrence_id === shift.id))
  const selectedDay = selected.startsWith(`${month}-`) ? selected : (shown[0]?.roster_date ?? `${month}-01`)
  const dayShifts = shown.filter((shift) => shift.roster_date === selectedDay)
  const calendarByDate = new Map((data?.meta?.calendar ?? []).map((date) => [date.date, date]))
  const dayNotices = (date: string) => {
    const calendarDate = calendarByDate.get(date)
    return [
      calendarDate?.is_public_holiday ? `Sărbătoare legală: ${calendarDate.public_holiday_name ?? 'sărbătoare legală'}` : null,
      calendarDate?.closure.is_closed ? 'Zi de închidere a secției' : null,
    ].filter((notice): notice is string => notice !== null)
  }
  const selectedDayNotices = [
    ...dayNotices(selectedDay),
  ]
  const markByDate = new Map((roster?.status === 'published' ? roster.personal_marks ?? [] : []).map((mark) => [mark.date, mark.mark]))
  const selectedMark = roster?.status === 'published' ? markByDate.get(selectedDay) : undefined
  const classifiedDay = absences.filter((absence) => mode === 'personal' ? absence.employee_id === user.employeeId : false).flatMap((absence) => absence.days).find((day) => day.date === selectedDay && day.status === 'active')
  const absenceLabel: Record<string, string> = { CO: 'Concediu de odihnă', CM: 'Concediu medical', E: 'Eveniment', 'Ab.': 'Absență raportată' }
  const week = Array.from({ length: 7 }, (_, offset) => {
    const date = new Date(`${selectedDay}T12:00:00`)
    date.setDate(date.getDate() - ((date.getDay() + 6) % 7) + offset)
    return date.toISOString().slice(0, 10)
  })
  const shiftPeople = (shift: Shift) => {
    const byId = new Map<number, { employee_id: number; employee_name: string; professional_role: string }>()
    for (const assignment of assignments) {
      if (assignment.occurrence_id !== shift.id) continue
      const colleague = shift.colleagues?.find((person) => person.employee_id === assignment.employee_id)
      byId.set(assignment.employee_id, {
        employee_id: assignment.employee_id,
        employee_name: colleague?.name ?? assignment.employee_name ?? 'Angajat',
        professional_role: colleague?.professional_role ?? assignment.professional_role ?? 'Personal',
      })
    }
    return [...byId.values()]
  }

  return <section className={`employee-calendar ${mode}`} aria-labelledby="employee-calendar-title">
    <header className="employee-calendar-head"><div><h1 id="employee-calendar-title">{user.role === 'head_doctor' ? 'Calendarul secției' : 'Calendar'}</h1></div></header>
    {user.role !== 'head_doctor' && <div className="employee-calendar-tabs" role="tablist" aria-label="Tipul calendarului">
      <button role="tab" aria-selected={mode === 'personal'} onClick={() => setMode('personal')}>Calendar personal</button>
      <button role="tab" aria-selected={mode === 'department'} onClick={() => setMode('department')}>Calendarul secției</button>
    </div>}
    {mode === 'personal' && <div className="employee-calendar-toolbar">
      <button aria-label="Luna anterioară" onClick={() => { setSelected(''); setMonth((value) => { const [y, m] = value.split('-').map(Number); return monthValue(new Date(y, m - 2, 1)) }) }}>‹</button>
      <strong>{monthLabel(month)}</strong>
      <button aria-label="Luna următoare" onClick={() => { setSelected(''); setMonth((value) => { const [y, m] = value.split('-').map(Number); return monthValue(new Date(y, m, 1)) }) }}>›</button>
    </div>}
    {error ? <div role="alert" className="calendar-message">{error} <button onClick={() => void load()}>Reîncearcă</button></div> : loading ? <div className="calendar-message" aria-live="polite">Se încarcă calendarul…</div> : <div className={`employee-calendar-layout ${mode}`}>
      <div className="employee-month">
        {mode === 'personal' ? <>
          <div className="employee-weekdays">{labels.map((label) => <span key={label}>{label}</span>)}</div>
          <div className="employee-days">{days.map((day, index) => {
            const shift = shown.find((item) => item.roster_date === day)
            const mark = day ? markByDate.get(day) : undefined
            const specialDay = day ? dayNotices(day).length > 0 : false
            const weekday = day ? new Date(`${day}T12:00:00`).getDay() : 1
            const notices = day ? [...dayNotices(day), ...(absences.some((absence) => absence.employee_id === user.employeeId && absence.days.some((item) => item.date === day && item.status === 'active')) ? ['Absență clasificată'] : [])] : []
            return <button key={day || `blank-${index}`} disabled={!day} aria-pressed={day === selectedDay} aria-label={day ? `${new Date(`${day}T12:00:00`).toLocaleDateString('ro-RO', { day: 'numeric', month: 'long', year: 'numeric' })}${notices.length ? `, ${notices.join(', ')}` : ''}` : undefined} className={`${day === selectedDay ? 'selected ' : ''}${weekday === 0 || weekday === 6 ? 'weekend ' : ''}${day === today ? 'today ' : ''}${shift ? `tone-${shiftTone(shift.shift_code)} ` : ''}${mark ? `mark-${mark}` : ''}`} onClick={() => day && selectDay(day)}>{day ? <span>{Number(day.slice(-2))}{specialDay ? <sup className="calendar-special-marker" aria-hidden="true">*</sup> : null}</span> : ''}</button>
          })}</div>
        </> : <>
          <div className="department-week-controls">
            <button aria-label="Săptămâna anterioară" onClick={() => selectDay(new Date(new Date(`${week[0]}T12:00:00`).getTime() - 86400000).toISOString().slice(0, 10))}>‹</button>
            <strong>{new Date(`${week[0]}T12:00:00`).toLocaleDateString('ro-RO', { day: 'numeric', month: 'short' })} – {new Date(`${week[6]}T12:00:00`).toLocaleDateString('ro-RO', { day: 'numeric', month: 'short', year: 'numeric' })}</strong>
            <button aria-label="Săptămâna următoare" onClick={() => selectDay(new Date(new Date(`${week[6]}T12:00:00`).getTime() + 86400000).toISOString().slice(0, 10))}>›</button>
          </div>
          <div className="employee-weekdays department-weekdays">{week.map((date, index) => {
            const notices = dayNotices(date)
            return <button key={date} aria-pressed={date === selectedDay} aria-label={`${new Date(`${date}T12:00:00`).toLocaleDateString('ro-RO', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}${notices.length ? `, ${notices.join(', ')}` : ''}`} className={date === selectedDay ? 'selected' : ''} onClick={() => selectDay(date)}><span>{labels[index]}</span><strong>{Number(date.slice(-2))}{notices.length ? <sup className="calendar-special-marker" aria-hidden="true">*</sup> : null}</strong></button>
          })}</div>
        </>}
      </div>
      <section className="employee-day-details" aria-live="polite">
        <div className="calendar-day-heading">
          <div className={`calendar-day-title ${mode}`}>
            <h2>{new Date(`${selectedDay}T12:00:00`).toLocaleDateString('ro-RO', { weekday: 'long', day: 'numeric', month: 'long' })}</h2>
            {selectedDayNotices.map((notice) => <span className="calendar-day-special" key={notice}>{notice}</span>)}
          </div>
          {mode === 'department' && roster?.status === 'published' && <span className="published">Grafic publicat</span>}{mode === 'personal' && classifiedDay && <span className={`calendar-day-status absence-${classifiedDay.classification.replace('.', '')}`}>{absenceLabel[classifiedDay.classification]}</span>}
        </div>
        {mode === 'department' && roster?.status !== 'published' ? <p>Graficul secției nu a fost publicat pentru această lună.</p> : dayShifts.length ? <div className="calendar-shift-grid">{dayShifts.map((shift) => {
          const people = roster?.status === 'published' ? shiftPeople(shift) : []
          const colleagues = people.filter((person) => person.employee_id !== user.employeeId)
          const roles = [...new Set(people.map((person) => person.professional_role))].sort((a, b) => a.localeCompare(b, 'ro'))
          return <article className={`calendar-shift tone-${shiftTone(shift.shift_code)}`} key={shift.id}>
            <header><strong>{shiftLabels[shift.shift_code] ?? shift.shift_name ?? shift.shift_code}</strong><span className="duration">{shiftHours(shift)} ore</span></header>
            <span>{shift.starts_local.slice(0, 5)}–{shift.ends_local.slice(0, 5)}</span>
            {mode === 'personal' && colleagues.length > 0 && <section className="calendar-colleagues">
              <h3>Colegi în tură</h3><ul>{colleagues.map((person) => <li key={`${shift.id}-${person.employee_id}`}><span>{person.employee_name}</span></li>)}</ul>
            </section>}
            {mode === 'department' && roles.map((role) => <section className="calendar-role-group" key={role}>
              <h3>{role}</h3><ul>{people.filter((person) => person.professional_role === role).map((person) => <li className={person.employee_id === user.employeeId ? 'own' : ''} key={`${shift.id}-${person.employee_id}`}><span>{person.employee_name}</span>{person.employee_id === user.employeeId ? <b>Tu</b> : null}</li>)}</ul>
            </section>)}
          </article>
        })}</div> : mode === 'personal' && selectedMark ? <p className={`calendar-day-status mark-${selectedMark}`}>{selectedMark === 'C' ? 'Concediu' : 'Liber'}</p> : <p>{mode === 'personal' ? 'Nu ai ture programate în această zi.' : 'Nu sunt ture publicate pentru această zi.'}</p>}
      </section>
    </div>}
    {nurse && <p className="employee-calendar-note">Poți consulta calendarul personal și graficul secției.</p>}
  </section>
}
