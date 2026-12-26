import { useCallback, useEffect, useState } from 'react'
import personnelArt from '../../docs/design/mocks/assets/DS-005-personnel.png'
import type { EmployeeProfile } from './types'

type Props = { name: string; onNavigate: (page: 'Personal' | 'Conturi') => void }

const api = async (): Promise<EmployeeProfile[]> => {
  const response = await fetch('/api/employees', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
  if (!response.ok) throw new Error('Personalul nu a putut fi încărcat. Încearcă din nou.')
  const result = await response.json() as { data: EmployeeProfile[] }
  if (!Array.isArray(result.data)) throw new Error('Personalul nu a putut fi încărcat. Încearcă din nou.')
  return result.data
}

const greetingDate = () => {
  const date = new Date().toLocaleDateString('ro-RO', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
  return date[0].toLocaleUpperCase('ro-RO') + date.slice(1)
}

export default function AdminDashboard({ name, onNavigate }: Props) {
  const [employees, setEmployees] = useState<EmployeeProfile[] | null>(null)
  const [error, setError] = useState('')
  const load = useCallback(async () => {
    try { setEmployees(await api()) } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Personalul nu a putut fi încărcat. Încearcă din nou.')
    }
  }, [])
  const retry = () => {
    setError('')
    setEmployees(null)
    void load()
  }
  useEffect(() => { void Promise.resolve().then(load) }, [load])

  const missingContracts = employees?.filter((employee) => !employee.contracts.some((contract) => contract.effective_to === null)).length ?? 0
  const count = employees?.length
  const countLabel = count === 1 ? 'angajat' : 'angajați'

  return <section className="dashboard-page admin-dashboard" aria-labelledby="admin-dashboard-title">
    <header className="dashboard-welcome"><h1 id="admin-dashboard-title">Bună, {name.split(' ')[0]}!</h1><time>{greetingDate()}</time></header>
    <div className="dashboard-grid">
      <section className="dashboard-hero admin-hero" aria-labelledby="admin-personnel-title">
        <div className="dashboard-hero-copy">
          <p className="dashboard-eyebrow">Personal · Secția de chirurgie</p>
          <h2 id="admin-personnel-title">{count === undefined ? (error ? 'Personal indisponibil' : 'Se încarcă personalul…') : `${count} ${countLabel}`}</h2>
          <p className="dashboard-hero-subtitle">Profesiile și atribuțiile suplimentare ale personalului.</p>
          {error && <p className="dashboard-error" role="alert">{error} <button type="button" onClick={retry}>Reîncearcă</button></p>}
          {count !== undefined && <span className="dashboard-hero-status">Directorul personalului</span>}
          <button className="dashboard-primary-link" type="button" onClick={() => onNavigate('Personal')}>Gestionează personalul <span aria-hidden="true">→</span></button>
        </div>
        <div className="dashboard-hero-art"><img src={personnelArt} alt="Trei personaje din hârtie fațetată, reprezentând personalul" /></div>
      </section>
      <div className="dashboard-stack" aria-label="Acțiuni pentru personal">
        <a className="dashboard-summary account-summary" href="#conturi" onClick={(event) => { event.preventDefault(); onNavigate('Conturi') }}>
          <span className="dashboard-action-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3 20v-1a6 6 0 0 1 12 0v1m4-13v8m-4-4h8"/></svg></span>
          <span><strong>Cont nou</strong><small>Creează un cont de angajat</small></span>
        </a>
        {missingContracts > 0 && <aside className="dashboard-summary contract-summary" aria-label={`Atenție: ${missingContracts} ${missingContracts === 1 ? 'angajat fără contract curent' : 'angajați fără contract curent'}`}>
          <span className="dashboard-alert-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 8v5m0 4h.01"/><path d="M10.3 3.9 2.8 17a2 2 0 0 0 1.8 3h14.8a2 2 0 0 0 1.8-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg></span>
          <span><strong>{missingContracts} {missingContracts === 1 ? 'angajat' : 'angajați'} fără contract curent</strong><button type="button" onClick={() => onNavigate('Personal')}>Verifică personalul <span aria-hidden="true">→</span></button></span>
        </aside>}
      </div>
    </div>
  </section>
}
