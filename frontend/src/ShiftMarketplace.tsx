import { useCallback, useEffect, useMemo, useState, type FormEvent } from 'react'
import Echo from 'laravel-echo'
import Pusher from 'pusher-js'

declare global {
  interface Window { Pusher: typeof Pusher }
}

window.Pusher = Pusher

type Role = 'employee' | 'head_nurse' | 'head_doctor' | 'admin'
type User = { id: number; employeeId: number | null; name: string; email: string; role: Role }
type Shift = { id: number; roster_date: string; shift_code: string; shift_name: string; starts_local: string; ends_local: string; colleagues: { employee_id: number; place_id: string; name: string | null }[] }
type Offer = { id: string; kind: string; state: string; owner: { id: number; name: string }; occurrence_id: number; place_id: string; date: string; shift_code: string; shift_name: string; starts_local: string; ends_local: string; deadline_at: string; eligible_for_offered_place: boolean | null }
type EligibleSlot = { occurrence_id: number; place_id: string }
type Leg = { occurrence_id: number; place_id: string; from_employee_id: number; to_employee_id: number; date: string; shift_code?: string; shift_name: string; starts_local: string; ends_local: string }
type Request = { id: string; offer_id: string | null; kind: string; state: string; owner_employee_id: number; proposer_employee_id: number | null; participants: { employee_id: number; name: string | null; role: string; consent: string }[]; legs: Leg[]; deadline_at: string; manual_review_required: boolean; invalidation_reason: string | null; explanation?: string | null; validation?: { status: string; checked_at: string; checks: string[] } | null }

const stateLabels: Record<string, string> = { awaiting_recipient: 'Așteaptă răspunsul colegului', awaiting_participants: 'Așteaptă acordul participanților', awaiting_owner: 'Așteaptă răspunsul proprietarului', pending_approval: 'În așteptarea aprobării', approved: 'Aprobată', rejected: 'Respinsă', cancelled: 'Anulată', withdrawn: 'Retrasă', expired: 'Expirată', invalid: 'Invalidată' }
const kindLabels: Record<string, string> = { open_swap: 'Schimb deschis', illness_transfer: 'Transfer pentru boală', named_swap: 'Schimb nominal', chain_swap: 'Schimb în lanț' }
const monthNow = () => new Date().toISOString().slice(0, 7)
const localShift = (shift: Shift) => `${new Date(`${shift.roster_date}T12:00:00`).toLocaleDateString('ro-RO', { day: 'numeric', month: 'short' })} · ${shift.shift_name}, ${shift.starts_local.slice(0, 5)}–${shift.ends_local.slice(0, 5)}`
const requestShift = (leg: Leg) => `${new Date(`${leg.date}T12:00:00`).toLocaleDateString('ro-RO', { day: 'numeric', month: 'short' })} · ${leg.shift_name}, ${leg.starts_local.slice(0, 5)}–${leg.ends_local.slice(0, 5)}`

async function api<T>(path: string, method = 'GET', body?: unknown): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}) }
  if (method !== 'GET') {
    await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
    const token = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=')
    if (token) headers['X-XSRF-TOKEN'] = decodeURIComponent(token)
  }
  const response = await fetch(path.startsWith('/api/') ? path : `/api/marketplace${path}`, { method, credentials: 'same-origin', headers, ...(body ? { body: JSON.stringify(body) } : {}) })
  const result = await response.json().catch(() => ({})) as { data?: T; message?: string; errors?: Record<string, string[]> }
  if (!response.ok) throw new Error(result.message || Object.values(result.errors ?? {}).flat()[0] || 'Solicitarea nu a putut fi finalizată. Reîncarcă datele și încearcă din nou.')
  return result.data as T
}

export default function ShiftMarketplace({ user }: { user: User }) {
  const nurse = user.role === 'head_nurse'
  const [tab, setTab] = useState(nurse ? 'review' : 'offers')
  const [month, setMonth] = useState(monthNow())
  const [shifts, setShifts] = useState<Shift[]>([])
  const [offers, setOffers] = useState<Offer[]>([])
  const [myOffers, setMyOffers] = useState<Offer[]>([])
  const [requests, setRequests] = useState<Request[]>([])
  const [selectedRequestId, setSelectedRequestId] = useState<string | null>(null)
  const [busy, setBusy] = useState(true)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [showCreate, setShowCreate] = useState(false)
  const [createKind, setCreateKind] = useState('open_swap')
  const [selectedShift, setSelectedShift] = useState('')
  const [secondShift, setSecondShift] = useState('')
  const [thirdShift, setThirdShift] = useState('')
  const [reciprocal, setReciprocal] = useState<Record<string, string>>({})
  const [eligibleByOffer, setEligibleByOffer] = useState<Record<string, string[]>>({})
  const [chainsByOffer, setChainsByOffer] = useState<Record<string, { legs: Leg[]; explanation: string }[]>>({})
  const [chainLoading, setChainLoading] = useState<string | null>(null)

  const refresh = useCallback(async () => {
    try {
      const shiftData = nurse ? [] as Shift[] : await api<Shift[]>(`/api/shifts?month=${month}`)
      const listing = nurse ? api<Request[]>('/requests?view=review') : api<Request[]>('/requests')
      const [requestData, offerData, ownOfferData] = await Promise.all([listing, nurse ? Promise.resolve([] as Offer[]) : api<Offer[]>('/offers'), nurse ? Promise.resolve([] as Offer[]) : api<Offer[]>('/offers/mine')])
      setShifts(shiftData); setRequests(requestData); setOffers(offerData); setMyOffers(ownOfferData); setError('')
      if (!nurse && user.employeeId !== null) {
        const candidates = shiftData.flatMap((shift) => shift.colleagues.filter((person) => person.employee_id === user.employeeId).map((person) => ({ occurrence_id: shift.id, place_id: person.place_id })))
        const direct = await Promise.all(offerData.filter((offer) => offer.kind === 'open_swap' && offer.eligible_for_offered_place).map(async (offer) => {
          const eligible = await api<EligibleSlot[]>(`/offers/${offer.id}/eligible-shifts`, 'POST', { candidates })
          return [offer.id, eligible.map((slot) => `${slot.occurrence_id}|${slot.place_id}`)] as const
        }))
        setEligibleByOffer(Object.fromEntries(direct))
      } else setEligibleByOffer({})
      setSelectedRequestId((current) => current && requestData.some((request) => request.id === current) ? current : requestData[0]?.id ?? null)
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Datele nu au putut fi încărcate.') }
    finally { setBusy(false) }
  }, [month, nurse, user.employeeId])
  useEffect(() => { void Promise.resolve().then(refresh) }, [refresh])

  useEffect(() => {
    const key = import.meta.env.VITE_REVERB_APP_KEY
    if (!key) return
    const host = import.meta.env.VITE_REVERB_HOST || window.location.hostname
    const secure = import.meta.env.VITE_REVERB_SCHEME === 'https' || window.location.protocol === 'https:'
    const echo = new Echo({
      broadcaster: 'reverb',
      key,
      wsHost: host,
      wsPort: Number(import.meta.env.VITE_REVERB_PORT || (secure ? 443 : 8080)),
      wssPort: Number(import.meta.env.VITE_REVERB_PORT || 443),
      forceTLS: secure,
      enabledTransports: ['ws', 'wss'],
      authEndpoint: '/broadcasting/auth',
      withCredentials: true,
    })
    const update = () => { void refresh() }
    const channels = nurse
      ? ['marketplace.head-nurses']
      : [`marketplace.employee.${user.employeeId}`, 'marketplace.employees']
    channels.forEach((channel) => echo.private(channel).listen('.marketplace.changed', update))
    return () => { channels.forEach((channel) => echo.leave(channel)); echo.disconnect() }
  }, [nurse, refresh, user.employeeId])

  const owned = useMemo(() => shifts.flatMap((shift) => shift.colleagues.filter((person) => person.employee_id === user.employeeId).map((person) => ({ shift, placeId: person.place_id }))), [shifts, user.employeeId])
  const allSlots = useMemo(() => shifts.flatMap((shift) => shift.colleagues.map((person) => ({ shift, placeId: person.place_id, employeeId: person.employee_id }))), [shifts])
  const title = nurse ? 'Piața schimburilor' : 'Schimburi de ture'
  async function act(path: string, method: string, message: string) {
    setSaving(true); setError(''); setNotice('')
    try { await api(path, method, {}); setNotice(message); await refresh() }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Operația nu a putut fi finalizată.'); await refresh() }
    finally { setSaving(false) }
  }
  async function createOffer(event: FormEvent) {
    event.preventDefault(); const [occurrence, place] = selectedShift.split('|')
    if (!occurrence || !place) return
    setSaving(true); setError('')
    try {
      if (createKind === 'open_swap' || createKind === 'illness_transfer') {
        await api('/offers', 'POST', { kind: createKind, occurrence_id: Number(occurrence), place_id: place })
        setNotice('Oferta a fost publicată.')
      } else {
        const second = allSlots.find((slot) => `${slot.shift.id}|${slot.placeId}` === secondShift)
        const third = allSlots.find((slot) => `${slot.shift.id}|${slot.placeId}` === thirdShift)
        if (!second || createKind === 'chain_swap' && !third) throw new Error('Alege turele tuturor participanților.')
        const firstOwner = user.employeeId
        if (firstOwner === null) throw new Error('Contul nu este asociat unui angajat.')
        const legs = [{ occurrence_id: Number(occurrence), place_id: place, from_employee_id: firstOwner, to_employee_id: second.employeeId }, { occurrence_id: second.shift.id, place_id: second.placeId, from_employee_id: second.employeeId, to_employee_id: third?.employeeId ?? firstOwner }]
        if (third) legs.push({ occurrence_id: third.shift.id, place_id: third.placeId, from_employee_id: third.employeeId, to_employee_id: firstOwner })
        await api('/requests', 'POST', { kind: createKind, recipient_employee_id: createKind === 'named_swap' ? second.employeeId : undefined, legs })
        setNotice(createKind === 'named_swap' ? 'Propunerea nominală a fost trimisă colegului.' : 'Schimbul în trei a fost trimis participanților.')
      }
      setShowCreate(false); await refresh()
    }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Oferta nu a putut fi publicată.') }
    finally { setSaving(false) }
  }
  async function propose(offer: Offer) {
    const key = `${offer.id}`; const [occurrence, place] = (reciprocal[key] ?? '').split('|')
    const payload = offer.kind === 'open_swap' ? { occurrence_id: Number(occurrence), place_id: place } : {}
    if (offer.kind === 'open_swap' && (!occurrence || !place)) { setError('Alege tura pe care o oferi în schimb.'); return }
    setSaving(true); setError('')
    try { await api(`/offers/${offer.id}/proposals`, 'POST', payload); setNotice('Propunerea a fost trimisă proprietarului.'); await refresh() }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Propunerea nu a putut fi trimisă.') }
    finally { setSaving(false) }
  }

  async function findChains(offer: Offer) {
    setChainLoading(offer.id); setError('')
    try {
      const candidates = owned.map(({ shift, placeId }) => ({ occurrence_id: shift.id, place_id: placeId }))
      const result = await api<{ legs: Leg[]; explanation: string }[]>('/chains/discover', 'POST', { offer_id: offer.id, candidates })
      setChainsByOffer((current) => ({ ...current, [offer.id]: result }))
      if (!result.length) setNotice('Nu a fost găsit un schimb în trei valid pentru această ofertă.')
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Căutarea schimburilor în trei nu a reușit.') }
    finally { setChainLoading(null) }
  }

  async function proposeChain(offer: Offer, legs: Leg[]) {
    setSaving(true); setError('')
    try {
      await api('/requests', 'POST', { kind: 'chain_swap', legs: legs.map((leg) => ({ occurrence_id: leg.occurrence_id, place_id: leg.place_id, from_employee_id: leg.from_employee_id, to_employee_id: leg.to_employee_id })) })
      setNotice('Propunerea de schimb în lanț a fost trimisă celor trei participanți.')
      setChainsByOffer((current) => ({ ...current, [offer.id]: [] }))
      await refresh()
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Propunerea de schimb în lanț nu a putut fi trimisă.') }
    finally { setSaving(false) }
  }

  return <section className="marketplace-page" aria-labelledby="marketplace-title">
    <header className="marketplace-heading"><div><p className="staff-eyebrow">GRAFICUL ECHIPEI</p><h1 id="marketplace-title">{title}</h1><p className="staff-intro">Oferte, solicitări și aprobări pentru schimbul turelor.</p></div>{!nurse && <button className="staff-button staff-button-primary" type="button" onClick={() => setShowCreate(true)}>＋ Solicitare nouă</button>}</header>
    {!nurse && <div className="marketplace-tabs" role="tablist" aria-label="Schimburi"><button role="tab" aria-selected={tab === 'offers'} onClick={() => setTab('offers')}>Oferte <span>{offers.length}</span></button><button role="tab" aria-selected={tab === 'requests'} onClick={() => setTab('requests')}>Solicitările mele <span>{requests.length}</span></button></div>}
    {nurse && <div className="marketplace-tabs" role="tablist" aria-label="Aprobări"><button role="tab" aria-selected={tab === 'review'} onClick={() => setTab('review')}>Aprobări <span>{requests.filter((request) => request.state === 'pending_approval').length}</span></button><button role="tab" aria-selected={tab === 'history'} onClick={() => setTab('history')}>Istoric</button></div>}
    {tab === 'offers' && !nurse && <label className="marketplace-month">Luna <input type="month" value={month} onChange={(event) => { setBusy(true); setMonth(event.target.value) }}/></label>}
    {error && <div className="marketplace-alert marketplace-error" role="alert"><strong>Nu s-a putut finaliza.</strong> {error} <button type="button" onClick={() => void refresh()}>Reîncarcă</button></div>}
    {notice && <div className="marketplace-alert" role="status">{notice}</div>}
    {busy ? <div className="staff-state" aria-live="polite"><span className="spinner"/> Se încarcă schimburile…</div> : null}
    {!busy && tab === 'offers' && !nurse && requests.some((request) => ['awaiting_recipient', 'awaiting_owner', 'awaiting_participants'].includes(request.state)) && <section className="marketplace-needs-response"><header><h2>Necesită răspuns</h2><span>{requests.filter((request) => ['awaiting_recipient', 'awaiting_owner', 'awaiting_participants'].includes(request.state)).length} solicitări în așteptare</span></header>{requests.filter((request) => ['awaiting_recipient', 'awaiting_owner', 'awaiting_participants'].includes(request.state)).map((request) => <RequestCard key={request.id} request={request} nurse={false} employeeId={user.employeeId} saving={saving} act={act}/>)}</section>}
    {!busy && tab === 'offers' && !nurse && (offers.length ? <div className="marketplace-grid">{offers.map((offer) => { const choices = eligibleByOffer[offer.id] ?? []; return <article className="marketplace-card" key={offer.id}><div className="marketplace-card-top"><span className="marketplace-kind">{kindLabels[offer.kind]}</span><span className="marketplace-owner">{offer.owner.name}</span></div><ShiftTile date={offer.date} code={offer.shift_code} name={offer.shift_name} start={offer.starts_local} end={offer.ends_local}/><p className={offer.eligible_for_offered_place ? 'marketplace-eligibility eligible' : 'marketplace-eligibility'}>{offer.eligible_for_offered_place ? 'Ești eligibil(ă) pentru această tură.' : 'Nu îndeplinești cerințele pentru această tură.'}</p>{offer.kind === 'open_swap' && offer.eligible_for_offered_place && <>{choices.length ? <label className="marketplace-field">Tura oferită în schimb<select value={reciprocal[offer.id] ?? ''} onChange={(event) => setReciprocal({ ...reciprocal, [offer.id]: event.target.value })}><option value="">Alege o tură eligibilă</option>{owned.filter(({ shift, placeId }) => choices.includes(`${shift.id}|${placeId}`)).map(({ shift, placeId }) => <option value={`${shift.id}|${placeId}`} key={`${shift.id}|${placeId}`}>{localShift(shift)}</option>)}</select></label> : <p className="marketplace-review-flag">Nu ai ture eligibile pentru acest schimb.</p>}</>}{offer.eligible_for_offered_place && <><p className="marketplace-deadline">Propunerea trebuie trimisă cu cel puțin 24 de ore înainte.</p><button className="staff-button staff-button-primary" disabled={saving || offer.kind === 'open_swap' && (!choices.length || !reciprocal[offer.id])} onClick={() => void propose(offer)}>Propune preluarea</button>{offer.kind === 'open_swap' && !choices.length && <button className="staff-button staff-button-secondary" disabled={chainLoading === offer.id || !owned.length} onClick={() => void findChains(offer)}>{chainLoading === offer.id ? 'Se caută schimburi în lanț…' : 'Caută un schimb în lanț'}</button>}{(chainsByOffer[offer.id] ?? []).map((chain, index) => <section className="marketplace-chain-option" key={index}><h3>Alternativa {index + 1} · 3 participanți</h3><p>{chain.explanation}</p>{chain.legs.map((leg) => <div className="marketplace-chain-leg" key={`${leg.occurrence_id}:${leg.place_id}`}>{requestShift(leg)} · Angajat #{leg.from_employee_id} → Angajat #{leg.to_employee_id}</div>)}<button className="staff-button staff-button-primary" disabled={saving} onClick={() => void proposeChain(offer, chain.legs)}>Propune acest schimb în lanț</button></section>)}</>}</article> })}</div> : <MarketplaceEmpty title="Nu sunt oferte disponibile" detail="Ofertele colegilor vor apărea aici când sunt publicate." />)}
    {!busy && tab === 'offers' && !nurse && !offers.length && <div className="staff-state"><strong>Nu sunt oferte disponibile</strong><span>Ofertele colegilor vor apărea aici când sunt publicate.</span></div>}
    {!busy && !nurse && tab === 'requests' && <><section className="marketplace-list"><h2>Ofertele mele</h2>{myOffers.map((offer) => <article className="marketplace-offer-row" key={offer.id}><ShiftTile date={offer.date} code={offer.shift_code} name={offer.shift_name} start={offer.starts_local} end={offer.ends_local}/><span className="marketplace-kind">{kindLabels[offer.kind]}</span><span className={`marketplace-status status-${offer.state}`}>{offer.state === 'open' ? 'Publicată' : offer.state === 'cancelled' ? 'Anulată' : offer.state === 'expired' ? 'Expirată' : 'Închisă'}</span></article>)}</section><div className="marketplace-list"><h2>Solicitările mele</h2>{requests.map((request) => <RequestCard key={request.id} request={request} nurse={false} employeeId={user.employeeId} saving={saving} act={act}/>)}</div></>}
    {!busy && nurse && tab === 'review' && <div className="marketplace-review-layout"><div className="marketplace-review-list">{requests.filter((request) => request.state === 'pending_approval').map((request) => <button className="marketplace-review-item" aria-pressed={selectedRequestId === request.id} key={request.id} onClick={() => setSelectedRequestId(request.id)}><span className="marketplace-kind">{kindLabels[request.kind]}</span><strong>{request.kind === 'chain_swap' ? 'Schimb în lanț · 3 participanți' : `Schimb cu ${request.participants.find((participant) => participant.employee_id !== request.owner_employee_id)?.name ?? 'coleg'}`}</strong><small>{request.participants.length} participanți · Așteaptă aprobarea</small></button>)}</div>{requests.find((request) => request.id === selectedRequestId && request.state === 'pending_approval') ? <RequestCard request={requests.find((request) => request.id === selectedRequestId)!} nurse employeeId={null} nurseView saving={saving} act={act}/> : <div className="staff-state"><strong>Nu sunt solicitări de aprobat</strong><span>Solicitările complete apar aici.</span></div>}</div>}
    {!busy && nurse && tab === 'history' && <div className="marketplace-list">{requests.filter((request) => request.state !== 'pending_approval').map((request) => <RequestCard key={request.id} request={request} nurse nurseView employeeId={user.employeeId} saving={saving} act={act}/>)}</div>}
    {!busy && ((!nurse && tab === 'requests' && requests.length === 0 && myOffers.length === 0) || (nurse && tab === 'history' && !requests.some((request) => request.state !== 'pending_approval'))) && <MarketplaceEmpty title={nurse ? 'Nu există solicitări în istoric' : 'Nu ai solicitări'} detail="Solicitările și ofertele vor apărea aici după ce sunt trimise."/>}
    {showCreate && <div className="staff-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setShowCreate(false) }}><section className="staff-dialog marketplace-dialog" role="dialog" aria-modal="true" aria-labelledby="create-title"><header><div><p className="staff-eyebrow">PIAȚA SCHIMBURILOR</p><h2 id="create-title">Solicitare nouă</h2></div><button className="staff-button staff-button-quiet" type="button" onClick={() => setShowCreate(false)} aria-label="Închide">×</button></header><form onSubmit={(event) => void createOffer(event)}><label className="marketplace-field">Tipul solicitării<select value={createKind} onChange={(event) => setCreateKind(event.target.value)}><option value="open_swap">Schimb deschis</option><option value="illness_transfer">Transfer pentru boală</option><option value="named_swap">Schimb nominal</option><option value="chain_swap">Schimb în trei</option></select></label><p className="staff-help">{createKind === 'illness_transfer' ? 'Un coleg eligibil poate propune preluarea turei. Oferta nu înregistrează concediu sau absență.' : createKind === 'named_swap' ? 'Colegul ales trebuie să accepte înainte ca solicitarea să ajungă la Asistenta șefă.' : createKind === 'chain_swap' ? 'Toți cei trei participanți trebuie să își dea acordul înainte de aprobarea finală.' : 'Un coleg eligibil poate propune o tură reciprocă.'} Cererea trebuie trimisă cu cel puțin 24 de ore înainte.</p><label className="marketplace-field">Tura ta<select required value={selectedShift} onChange={(event) => setSelectedShift(event.target.value)}><option value="">Alege o tură publicată</option>{owned.map(({ shift, placeId }) => <option value={`${shift.id}|${placeId}`} key={`${shift.id}|${placeId}`}>{localShift(shift)}</option>)}</select></label>{['named_swap', 'chain_swap'].includes(createKind) && <label className="marketplace-field">Tura colegului<select required value={secondShift} onChange={(event) => setSecondShift(event.target.value)}><option value="">Alege tura colegului</option>{allSlots.filter((slot) => slot.employeeId !== user.employeeId).map((slot) => <option value={`${slot.shift.id}|${slot.placeId}`} key={`${slot.shift.id}|${slot.placeId}`}>{localShift(slot.shift)} · angajat #{slot.employeeId}</option>)}</select></label>}{createKind === 'chain_swap' && <label className="marketplace-field">A treia tură<select required value={thirdShift} onChange={(event) => setThirdShift(event.target.value)}><option value="">Alege tura celui de-al treilea coleg</option>{allSlots.filter((slot) => { const second = allSlots.find((candidate) => `${candidate.shift.id}|${candidate.placeId}` === secondShift); return slot.employeeId !== user.employeeId && slot.employeeId !== second?.employeeId }).map((slot) => <option value={`${slot.shift.id}|${slot.placeId}`} key={`${slot.shift.id}|${slot.placeId}`}>{localShift(slot.shift)} · angajat #{slot.employeeId}</option>)}</select></label>}{!owned.length && <p className="staff-help">Nu ai ture publicate disponibile în această lună.</p>}<footer><button className="staff-button staff-button-secondary" type="button" onClick={() => setShowCreate(false)}>Anulează</button><button className="staff-button staff-button-primary" type="submit" disabled={saving || !owned.length}>{['open_swap', 'illness_transfer'].includes(createKind) ? 'Publică oferta' : 'Trimite solicitarea'}</button></footer></form></section></div>}
  </section>
}

function RequestCard({ request, nurse, nurseView = false, employeeId, saving, act }: { request: Request; nurse: boolean; nurseView?: boolean; employeeId: number | null; saving: boolean; act: (path: string, method: string, message: string) => Promise<void> }) {
  const isPending = request.state === 'pending_approval'
  const mine = request.participants.find((participant) => participant.employee_id === employeeId)
  const owner = request.owner_employee_id === employeeId
  const personName = (id: number) => request.participants.find((participant) => participant.employee_id === id)?.name ?? `Angajat #${id}`
  const canCancelChain = request.kind === 'chain_swap' && request.state === 'awaiting_participants' && mine !== undefined
  return <article className="marketplace-request"><div className="marketplace-card-top"><span className="marketplace-kind">{kindLabels[request.kind] ?? request.kind}</span><span className={`marketplace-status status-${request.state}`}>{stateLabels[request.state] ?? request.state}</span></div><div className="marketplace-request-body"><div><h2>{request.kind === 'chain_swap' ? 'Schimb în lanț · 3 participanți' : request.legs.map(requestShift).join(' ↔ ')}</h2><p>Participanți: {request.participants.map((participant) => participant.name ?? `Angajat #${participant.employee_id}`).join(', ')}</p>{request.kind === 'chain_swap' && request.explanation && <p className="marketplace-chain-explanation">{request.explanation}</p>}{request.manual_review_required && <div className="marketplace-review-context"><strong>Necesită verificare manuală</strong><span>{request.invalidation_reason || 'Schimbarea aprobată necesită o verificare a graficului.'}</span><span>Alocările aprobate și istoricul s-au păstrat. Revizuiți graficul înainte de orice modificare.</span></div>}</div><div className="marketplace-consents">{request.participants.map((participant) => <span key={participant.employee_id} className={participant.consent === 'accepted' ? 'consent-ok' : ''}>{participant.consent === 'accepted' ? '✓' : '○'} {participant.name ?? `Angajat #${participant.employee_id}`}</span>)}</div></div>{nurse && <div className="marketplace-comparison"><h3>Alocări înainte și după</h3>{request.participants.map((participant) => { const before = request.legs.find((leg) => leg.from_employee_id === participant.employee_id); const after = request.legs.find((leg) => leg.to_employee_id === participant.employee_id); return <div className="marketplace-comparison-row" key={participant.employee_id}><strong>{personName(participant.employee_id)}</strong>{before && <ShiftTile date={before.date} code={before.shift_code ?? ''} name={before.shift_name} start={before.starts_local} end={before.ends_local}/>}<b aria-hidden="true">→</b>{after && <ShiftTile date={after.date} code={after.shift_code ?? ''} name={after.shift_name} start={after.starts_local} end={after.ends_local}/>}</div> })}</div>}{nurse && request.kind === 'chain_swap' && request.validation && <div className="marketplace-validation"><strong>Validare la trimitere: reușită</strong><span>Revalidarea completă se va executa din nou înainte de aprobarea finală.</span><ul>{request.validation.checks.map((check) => <li key={check}>{check}</li>)}</ul></div>}<div className="marketplace-actions">{nurse && isPending && <button className="staff-button staff-button-primary" disabled={saving} onClick={() => void act(`/requests/${request.id}/approve`, 'POST', 'Schimbul a fost aprobat și graficul actualizat.')}>Aprobă schimbul</button>}{nurse && isPending && <button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void act(`/requests/${request.id}/reject`, 'POST', 'Solicitarea a fost respinsă.')}>Respinge</button>}{!nurseView && request.state === 'awaiting_owner' && owner && <><button className="staff-button staff-button-primary" disabled={saving} onClick={() => void act(`/proposals/${request.id}/accept`, 'POST', 'Propunerea a fost acceptată.')}>Acceptă propunerea</button><button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void act(`/proposals/${request.id}/reject`, 'POST', 'Propunerea a fost respinsă.')}>Respinge</button></>}{!nurseView && request.state === 'awaiting_recipient' && mine?.consent === 'pending' && <><button className="staff-button staff-button-primary" disabled={saving} onClick={() => void act(`/requests/${request.id}/consent`, 'POST', 'Acordul tău a fost înregistrat.')}>Acceptă</button><button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void act(`/requests/${request.id}/reject`, 'POST', 'Propunerea a fost respinsă.')}>Respinge</button></>}{!nurseView && request.state === 'awaiting_participants' && mine?.consent === 'pending' && <><button className="staff-button staff-button-primary" disabled={saving} onClick={() => void act(`/requests/${request.id}/consent`, 'POST', 'Acordul tău a fost înregistrat.')}>Acceptă schimbul</button><button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void act(`/requests/${request.id}/reject`, 'POST', 'Solicitarea a fost respinsă.')}>Respinge</button></>}{!nurseView && request.offer_id && owner && ['awaiting_owner', 'pending_approval'].includes(request.state) && <button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void act(`/offers/${request.offer_id}/cancel`, 'POST', 'Oferta și propunerea au fost anulate.')}>Anulează oferta</button>}{!nurseView && request.state === 'pending_approval' && !owner && <button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void act(`/requests/${request.id}/cancel`, 'POST', 'Solicitarea a fost anulată.')}>Anulează solicitarea</button>}{!nurseView && canCancelChain && <button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void act(`/requests/${request.id}/cancel`, 'POST', 'Solicitarea a fost anulată.')}>Anulează solicitarea</button>}{!nurseView && request.state === 'awaiting_owner' && request.proposer_employee_id === employeeId && <button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void act(`/proposals/${request.id}/withdraw`, 'POST', 'Propunerea a fost retrasă.')}>Retrage propunerea</button>}</div></article>
}

function ShiftTile({ date, code, name, start, end }: { date: string; code: string; name: string; start: string; end: string }) {
  const parsed = new Date(`${date}T12:00:00`)
  const weekend = code.startsWith('weekend_')
  const night = code.includes('night') || Number(start.slice(0, 2)) >= 19
  return <div className={`marketplace-shift-tile ${night ? 'shift-night' : 'shift-day'}`}><div className="marketplace-date-tile"><strong>{parsed.toLocaleDateString('ro-RO', { day: 'numeric' })}</strong><span>{parsed.toLocaleDateString('ro-RO', { month: 'short' }).replace('.', '').toUpperCase()}</span><span aria-hidden="true">{night ? '☾' : '☀'}</span><div className="marketplace-hour-marks"><b>8</b>{weekend && <b>4</b>}</div></div><div><strong>{name}</strong><span>{start.slice(0, 5)}–{end.slice(0, 5)}</span><small>{weekend ? '12 ore' : '8 ore'}</small></div></div>
}

function MarketplaceEmpty({ title, detail }: { title: string; detail: string }) {
  return <div className="marketplace-empty"><svg viewBox="0 0 96 72" aria-hidden="true"><rect x="22" y="14" width="52" height="46" rx="8" fill="var(--color-selection)" stroke="var(--color-accent-primary)"/><path d="M22 27h52M34 9v11M62 9v11" stroke="var(--color-accent-primary)" strokeWidth="4" strokeLinecap="round"/><circle cx="48" cy="43" r="10" fill="var(--color-brand-decoration)"/><path d="m44 43 3 3 6-7" fill="none" stroke="var(--color-text-primary)" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round"/></svg><strong>{title}</strong><span>{detail}</span></div>
}
