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
