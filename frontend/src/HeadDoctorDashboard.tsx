import timesheetArt from '../../docs/design/mocks/assets/DS-006-timesheet.png'

type Props = { name: string; onNavigate: (page: 'Graficul secției' | 'Personal') => void }

const greetingDate = () => {
  const date = new Date().toLocaleDateString('ro-RO', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
  return date[0].toLocaleUpperCase('ro-RO') + date.slice(1)
}

export default function HeadDoctorDashboard({ name, onNavigate }: Props) {
  return <section className="dashboard-page head-doctor-dashboard" aria-labelledby="doctor-dashboard-title">
    <header className="dashboard-welcome"><h1 id="doctor-dashboard-title">Bună, {name.split(' ')[0]}!</h1><time>{greetingDate()}</time></header>
    <div className="dashboard-grid">
      <section className="dashboard-hero doctor-hero" aria-labelledby="doctor-timesheet-title">
        <div className="dashboard-hero-copy">
          <p className="dashboard-eyebrow">Pontaj lunar</p>
          <h2 id="doctor-timesheet-title">Pontajul lunar</h2>
          <p className="dashboard-hero-subtitle">Integrarea pentru raportul lunar nu este disponibilă încă.</p>
          <span className="dashboard-hero-status">Raportul lunar va apărea aici după integrare.</span>
        </div>
        <div className="dashboard-hero-art"><img src={timesheetArt} alt="Pontaje din hârtie geometrică cu o bifă verde" /></div>
      </section>
      <nav className="dashboard-doctor-links" aria-label="Destinații pentru medicul șef">
        <button className="dashboard-destination roster-destination" type="button" onClick={() => onNavigate('Graficul secției')}><svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M7 2v4m10-4v4M3 9h18m-12 4h3m-3 4h5"/></svg><span>Graficul secției</span></button>
        <button className="dashboard-destination staff-destination" type="button" onClick={() => onNavigate('Personal')}><svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3 20v-1a6 6 0 0 1 12 0v1m2-13a3 3 0 0 1 0 6m1 2a5 5 0 0 1 3 5v1"/></svg><span>Personalul secției</span></button>
      </nav>
    </div>
  </section>
}
