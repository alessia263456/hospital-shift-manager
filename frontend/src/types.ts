export type ApplicationRole = 'employee' | 'head_nurse' | 'head_doctor' | 'admin'

export type Qualification = { id: number; code: string; name: string }
export type ProfessionalRole = { id: number; code: string; name: string }
export type EmployeeContract = { id: number; weekly_hours: string; effective_from: string; effective_to: string | null }
export type EmployeeProfile = {
  id: number
  name: string
  email: string
  professional_role: ProfessionalRole
  qualifications: Qualification[]
  contracts: EmployeeContract[]
}

export type RosterEmployee = Pick<EmployeeProfile, 'id' | 'name' | 'professional_role'>
export type RosterInputMark = 'C' | 'L' | 'E' | 'PD' | 'PA' | 'PN'
export type RosterInput = { employee_id: number; date: string; mark: RosterInputMark }
export type RosterInputResponse = { data: RosterInput[] }
export type RosterInputReplacement = { entries: RosterInput[] }
export type CalendarDate = {
  date: string
  classification: 'weekday' | 'weekend' | 'public_holiday' | 'closure' | 'hospital_closure' | 'weekend_holiday'
  underlying_day_class?: 'weekday' | 'weekend' | 'public_holiday' | 'weekend_holiday'
  is_public_holiday: boolean
  public_holiday_name: string | null
  closure: { is_closed: false } | { is_closed: true; id: number; start_date: string; end_date: string }
  automatic_generation_allowed: boolean
}
export type ShiftPlace = { id: number; number: number; status: string; assignee: { id: number; name: string } | null }
export type ShiftOccurrence = {
  id: number
  roster_date: string
  end_date: string
  shift_code: string
  status: string
  starts_local: string
  ends_local: string
  staffing_requirements: { role_code: string; role_name: string; eligible_role_codes: string[]; required_count: number; qualification_codes: string[]; places: ShiftPlace[] }[]
  calendar: Omit<CalendarDate, 'date'>
}
export type ShiftRequirement = { id: number; role_code: string; role_name: string; eligible_role_codes: string[]; required_count: number; qualifications: Qualification[] }
export type ShiftDefinition = { id: number; code: string; name: string; version?: { effective_from: string }; effective_from?: string; starts_local: string; ends_local: string; ends_next_day: boolean; shift_period: string; day_class: string; requirements: ShiftRequirement[] }
export type ClosurePeriod = { id: number; start_date: string; end_date: string }
export type ClosureWarning = { date: string; occurrence_id: number; shift_code: string; status: string }
