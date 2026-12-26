export type ApplicationRole = 'employee' | 'head_nurse' | 'head_doctor' | 'admin'

export type Qualification = { id: number; code: string; name: string }
export type ProfessionalRole = { id: number; code: string; name: string }
export type EmployeeContract = { id: number; weekly_hours: string; effective_from: string; effective_to: string | null }
export type EmployeeProfile = {
  id: number
  name: string
  email: string
  application_role: ApplicationRole
  shift_premium_eligible: boolean
  professional_role: ProfessionalRole
  qualifications: Qualification[]
  contracts: EmployeeContract[]
}

export type RosterEmployee = Pick<EmployeeProfile, 'id' | 'name' | 'professional_role' | 'shift_premium_eligible'>
export type RosterInputMark = 'C' | 'L' | 'E' | 'PD' | 'PA' | 'PN'
export type RosterInput = { employee_id: number; date: string; mark: RosterInputMark }
export type RosterInputResponse = { data: RosterInput[] }
export type RosterInputReplacement = { entries: RosterInput[] }
export type RosterLifecycleStatus = 'empty' | 'draft' | 'published'
export type RosterAssignmentSource = 'generated' | 'manual' | 'preserved' | 'imported'
export type RosterAssignment = { occurrence_id: number; place_id: string; employee_id: number | null; source: RosterAssignmentSource; source_label: string | null; is_overage?: boolean; requires_review?: boolean }
export type RosterVacancy = {
  place_id: string
  finding_code: string
  explanation: string
  occurrence_id: number
  date: string
  shift_code: string
  shift_name: string
  starts_local: string
  ends_local: string
  role_code: string
  role_name: string
}
export type RosterFinding = {
  code: string
  occurrence_id: number | null
  employee_id: number | null
  place_id: string | null
  details: Record<string, string | number | boolean | null>
}
export type RosterValidationFindings = {
  hard_violations: RosterFinding[]
  warnings: RosterFinding[]
  shortages: RosterFinding[]
  preferences: RosterFinding[]
  context_findings: RosterFinding[]
  audit_events?: Record<string, unknown>[]
}
export type RosterGenerationProvenance = {
  run_number: number
  created_at: string
  created_by_user_id: number
  input_fingerprint: string
  solver_identity: string
  solver_status: 'OPTIMAL' | 'FEASIBLE'
  optimality_proven: boolean
  elapsed_ms: number
}
export type RosterSourceProvenance = {
  source: 'ROSTER.md'
  imported_at: string
  source_fingerprint: string
  mapping_fingerprint: string
  source_assignment_count: number
  source_planning_input_count: number
}
export type MonthlyRoster = {
  month: string
  status: RosterLifecycleStatus
  stale: boolean
  generation_result_cleared?: boolean
  version: number
  assignments: RosterAssignment[]
  review_employees?: RosterEmployee[]
  vacancies: RosterVacancy[]
  monthly_scheduled_hours: Record<string, number>
  premium_attainment?: Record<string, { eligible: boolean; attained: boolean; morning: number; afternoon: number; night: number; target: number }>
  vacancies_fingerprint: string | null
  warnings_fingerprint: string | null
  findings: RosterValidationFindings
  provenance: RosterGenerationProvenance | RosterSourceProvenance | null
  source_provenance: RosterSourceProvenance | null
  context_complete: boolean
}
export type MonthlyRosterResponse = { data: MonthlyRoster }
export type RosterGenerationRequest = { month: string }
export type RosterAssignmentCorrection = { employee_id: number | null }
export type RosterPublicationRequest = { month: string; confirmed_vacancies_fingerprint: string; confirmed_warnings_fingerprint: string }
export type RosterConflictPreviewRequest = { place_id: string; employee_id: number | null }
export type RosterConflictPreview = {
  preview_token: string
  expires_at: string
  current_assignment: { place_id: string; employee_id: number | null }
  following_month: string
  following_assignment_changes: RosterAssignment[]
  context_complete: boolean
}
export type RosterConflictResolutionRequest = { preview_token: string }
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
  staffing_requirements: { id: number; role_code: string; role_name: string; eligible_role_codes: string[]; designated_role_code: string | null; substitute_role_code: string | null; substitute_qualification_code: string | null; required_count: number; qualification_codes: string[]; places: ShiftPlace[] }[]
  calendar: Omit<CalendarDate, 'date'>
}
export type ShiftRequirement = { id: number; role_code: string; role_name: string; eligible_role_codes: string[]; required_count: number; qualifications: Qualification[] }
export type ShiftDefinition = { id: number; code: string; name: string; version?: { effective_from: string }; effective_from?: string; starts_local: string; ends_local: string; ends_next_day: boolean; shift_period: string; day_class: string; requirements: ShiftRequirement[] }
export type ClosurePeriod = { id: number; start_date: string; end_date: string }
export type ClosureWarning = { date: string; occurrence_id: number; shift_code: string; status: string }
