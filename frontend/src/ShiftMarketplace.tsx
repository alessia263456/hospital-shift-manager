import { startTransition, useCallback, useEffect, useEffectEvent, useMemo, useRef, useState, type FormEvent, type ReactNode } from 'react'
import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { CalendarDays, Moon, Sun, Sunset } from 'lucide-react'

declare global {
  interface Window { Pusher: typeof Pusher }
}

window.Pusher = Pusher

type Role = 'employee' | 'head_nurse' | 'head_doctor' | 'admin'
type User = { id: number; employeeId: number | null; name: string; email: string; role: Role }
type Shift = { id: number; roster_date: string; shift_code: string; shift_name: string; starts_local: string; ends_local: string; colleagues: { employee_id: number; place_id: string; name: string | null }[] }
type Offer = { id: string; kind: string; state: string; owner: { id: number; name: string }; occurrence_id: number; place_id: string; date: string; shift_code: string; shift_name: string; starts_local: string; ends_local: string; deadline_at: string; eligible_for_offered_place: null }
type EligibleSlot = { occurrence_id: number; place_id: string }
type Leg = { occurrence_id: number; place_id: string; from_employee_id: number; to_employee_id: number; date: string; shift_code?: string; shift_name: string; starts_local: string; ends_local: string }
type Request = { id: string; offer_id: string | null; kind: string; state: string; owner_employee_id: number; proposer_employee_id: number | null; participants: { employee_id: number; name: string | null; role: string; consent: string }[]; legs: Leg[]; deadline_at: string; manual_review_required: boolean; invalidation_reason: string | null; explanation?: string | null; validation?: { status: string; checked_at: string; checks: string[] } | null }
type HistoryItem = { kind: 'offer'; offer: Offer; date: string } | { kind: 'request'; request: Request; date: string }

const stateLabels: Record<string, string> = { awaiting_recipient: 'Așteaptă răspunsul colegului', awaiting_participants: 'Așteaptă acordul participanților', awaiting_owner: 'Așteaptă răspunsul proprietarului', pending_approval: 'În așteptarea aprobării', approved: 'Aprobată', rejected: 'Respinsă', cancelled: 'Anulată', withdrawn: 'Retrasă', expired: 'Expirată', invalid: 'Invalidată' }
const requestStatus = (request: Request, employeeId: number | null) => {
  if (request.state === 'awaiting_owner') {
    if (request.owner_employee_id === employeeId) return 'Așteaptă răspunsul tău'
    const owner = request.participants.find((participant) => participant.employee_id === request.owner_employee_id)
    return `Așteaptă răspuns de la: ${owner?.name ?? `Angajat #${request.owner_employee_id}`}`
  }
  if (request.state === 'awaiting_recipient' || request.state === 'awaiting_participants') {
    const pending = request.participants.filter((participant) => participant.consent === 'pending')
    const minePending = pending.some((participant) => participant.employee_id === employeeId)
    const others = pending.filter((participant) => participant.employee_id !== employeeId).map((participant) => participant.name ?? `Angajat #${participant.employee_id}`)
    if (minePending && others.length) return `Așteaptă răspunsul tău și al: ${others.join(' și ')}`
    if (minePending) return 'Așteaptă răspunsul tău'
    if (pending.length) return `Așteaptă răspuns de la: ${pending.map((participant) => participant.name ?? `Angajat #${participant.employee_id}`).join(' și ')}`
  }
  return stateLabels[request.state] ?? request.state
}
const kindLabels: Record<string, string> = { open_swap: 'Schimb deschis', illness_transfer: 'Transfer pentru boală', named_swap: 'Schimb nominal', chain_swap: 'Schimb în lanț' }
const monthNow = () => {
  const parts = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Bucharest', year: 'numeric', month: '2-digit' }).formatToParts(new Date())
  return `${parts.find((part) => part.type === 'year')?.value}-${parts.find((part) => part.type === 'month')?.value}`
}
const localShift = (shift: Shift) => `${new Date(`${shift.roster_date}T12:00:00`).toLocaleDateString('ro-RO', { day: 'numeric', month: 'short' })} · ${shift.shift_name}, ${shift.starts_local.slice(0, 5)}–${shift.ends_local.slice(0, 5)}`
const requestShift = (leg: Leg) => `${new Date(`${leg.date}T12:00:00`).toLocaleDateString('ro-RO', { day: 'numeric', month: 'short' })} · ${leg.shift_name}, ${leg.starts_local.slice(0, 5)}–${leg.ends_local.slice(0, 5)}`
const employeeName = (id: number, shifts: Shift[], request?: Request) => request?.participants.find((participant) => participant.employee_id === id)?.name ?? shifts.flatMap((shift) => shift.colleagues).find((person) => person.employee_id === id)?.name ?? 'Colegul'
const shiftIsFuture = (date: string, start: string) => {
  const [year, month, day] = date.split('-').map(Number)
  const [hour, minute] = start.split(':').map(Number)
  const localAsUtc = Date.UTC(year, month - 1, day, hour, minute)
  const offsetText = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/Bucharest', timeZoneName: 'longOffset' }).formatToParts(new Date(localAsUtc)).find((part) => part.type === 'timeZoneName')?.value ?? 'GMT+00:00'
  const offset = offsetText.match(/GMT([+-])(\d{1,2})(?::?(\d{2}))?/)
  const offsetMinutes = offset ? (offset[1] === '+' ? 1 : -1) * (Number(offset[2]) * 60 + Number(offset[3] ?? 0)) : 0
  return localAsUtc - offsetMinutes * 60_000 > Date.now()
}
const beforeSubmissionCutoff = (shift: Shift) => {
  const [year, month, day] = shift.roster_date.split('-').map(Number)
  const [hour, minute] = shift.starts_local.split(':').map(Number)
  const localAsUtc = Date.UTC(year, month - 1, day, hour, minute)
  const offsetText = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/Bucharest', timeZoneName: 'longOffset' }).formatToParts(new Date(localAsUtc)).find((part) => part.type === 'timeZoneName')?.value ?? 'GMT+00:00'
  const offset = offsetText.match(/GMT([+-])(\d{1,2})(?::?(\d{2}))?/)
  const offsetMinutes = offset ? (offset[1] === '+' ? 1 : -1) * (Number(offset[2]) * 60 + Number(offset[3] ?? 0)) : 0
  return localAsUtc - offsetMinutes * 60_000 - 24 * 60 * 60_000 > Date.now()
}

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
  const [tab, setTab] = useState(nurse ? 'replacements' : 'offers')
  const [month, setMonth] = useState(monthNow())
  const [shifts, setShifts] = useState<Shift[]>([])
  const [offers, setOffers] = useState<Offer[]>([])
  const [myOffers, setMyOffers] = useState<Offer[]>([])
  const [requests, setRequests] = useState<Request[]>([])
  const [selectedRequestId, setSelectedRequestId] = useState<string | null>(null)
  const [employeeRequestId, setEmployeeRequestId] = useState<string | null>(null)
  const [selectedHistoryId, setSelectedHistoryId] = useState<string | null>(null)
  const [historyFrom, setHistoryFrom] = useState('')
  const [historyTo, setHistoryTo] = useState('')
  const [offerErrors, setOfferErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(true)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [showCreate, setShowCreate] = useState(false)
  const [formError, setFormError] = useState('')
  const [createKind, setCreateKind] = useState('open_swap')
  const [selectedShift, setSelectedShift] = useState('')
  const [secondShift, setSecondShift] = useState('')
  const [selectedColleague, setSelectedColleague] = useState('')
  const [reciprocal, setReciprocal] = useState<Record<string, string>>({})
  const [eligibleByOffer, setEligibleByOffer] = useState<Record<string, string[]>>({})
  const [ownedByOffer, setOwnedByOffer] = useState<Record<string, { shift: Shift; placeId: string }[]>>({})
  const [chainsByOffer, setChainsByOffer] = useState<Record<string, { legs: Leg[]; explanation: string }[]>>({})
  const [searchingOffer, setSearchingOffer] = useState<string | null>(null)
  const refreshVersion = useRef(0)

  const refresh = useCallback(async () => {
    const version = ++refreshVersion.current
    setSearchingOffer(null)
    try {
      const shiftData = nurse ? [] as Shift[] : await api<Shift[]>(`/api/shifts?month=${month}`)
      const listing = nurse ? api<Request[]>('/requests?view=review') : api<Request[]>('/requests')
      const [requestData, offerData, ownOfferData] = await Promise.all([listing, nurse ? Promise.resolve([] as Offer[]) : api<Offer[]>('/offers'), nurse ? Promise.resolve([] as Offer[]) : api<Offer[]>('/offers/mine')])
      if (version !== refreshVersion.current) return
      setShifts(shiftData); setRequests(requestData); setOffers([...offerData].sort((a, b) => a.date.localeCompare(b.date) || a.starts_local.localeCompare(b.starts_local) || a.id.localeCompare(b.id))); setMyOffers(ownOfferData); setEligibleByOffer({}); setOwnedByOffer({}); setChainsByOffer({}); setReciprocal({}); setError('')
      setSelectedRequestId((current) => current && requestData.some((request) => request.id === current) ? current : requestData[0]?.id ?? null)
    } catch (reason) { if (version === refreshVersion.current) setError(reason instanceof Error ? reason.message : 'Datele nu au putut fi încărcate.') }
    finally { if (version === refreshVersion.current) setBusy(false) }
  }, [month, nurse])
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

  const owned = useMemo(() => shifts.flatMap((shift) => shift.colleagues.filter((person) => person.employee_id === user.employeeId).map((person) => ({ shift, placeId: person.place_id }))).filter(({ shift }) => shiftIsFuture(shift.roster_date, shift.starts_local)), [shifts, user.employeeId])
  const allSlots = useMemo(() => shifts.flatMap((shift) => shift.colleagues.map((person) => ({ shift, placeId: person.place_id, employeeId: person.employee_id, name: person.name }))).filter(({ shift }) => shiftIsFuture(shift.roster_date, shift.starts_local)), [shifts])
  const activeOffers = useMemo(() => offers.filter((offer) => shiftIsFuture(offer.date, offer.starts_local)), [offers])
  const myHistory = useMemo<HistoryItem[]>(() => {
    const relatedOfferIds = new Set(requests.flatMap((request) => request.offer_id ? [request.offer_id] : []))
    return [
      ...requests.map((request): HistoryItem => ({ kind: 'request', request, date: request.legs.map((leg) => leg.date).sort()[0] ?? request.deadline_at.slice(0, 10) })),
      ...myOffers.filter((offer) => !relatedOfferIds.has(offer.id)).map((offer): HistoryItem => ({ kind: 'offer', offer, date: offer.date })),
    ].sort((a, b) => a.date.localeCompare(b.date) || (a.kind === 'request' ? a.request.id : a.offer.id).localeCompare(b.kind === 'request' ? b.request.id : b.offer.id))
  }, [myOffers, requests])
  const title = 'Schimburi de ture'
  const needsEmployeeResponse = (request: Request) => {
    const mine = request.participants.find((participant) => participant.employee_id === user.employeeId)
    return request.state === 'awaiting_owner' && request.owner_employee_id === user.employeeId
      || ['awaiting_recipient', 'awaiting_participants'].includes(request.state) && mine?.consent === 'pending'
      || request.state === 'pending_approval' && request.owner_employee_id !== user.employeeId
  }
  const responseRequests = requests.filter(needsEmployeeResponse)
  const orderedHistory = [...myHistory].sort((a, b) => {
    const aNeedsResponse = a.kind === 'request' && needsEmployeeResponse(a.request)
    const bNeedsResponse = b.kind === 'request' && needsEmployeeResponse(b.request)
    return Number(bNeedsResponse) - Number(aNeedsResponse) || a.date.localeCompare(b.date)
  })
  async function act(path: string, method: string, message: string, onError?: (message: string) => void) {
    setSaving(true); setError(''); setNotice('')
    try { await api(path, method, {}); setNotice(message); await refresh() }
    catch (reason) { const message = reason instanceof Error ? reason.message : 'Operația nu a putut fi finalizată.'; if (onError) onError(message); else setError(message); await refresh() }
    finally { setSaving(false) }
  }
  async function createOffer(event: FormEvent) {
    event.preventDefault(); const [occurrence, place] = selectedShift.split('|')
    if (!occurrence || !place) return
    setSaving(true); setFormError(''); setError('')
    try {
      if (createKind === 'open_swap') {
        await api('/offers', 'POST', { kind: createKind, occurrence_id: Number(occurrence), place_id: place })
        setNotice('Oferta a fost publicată.')
      } else {
        const second = allSlots.find((slot) => `${slot.shift.id}|${slot.placeId}` === secondShift)
        if (!second) throw new Error('Alege o tură a colegului.')
        const firstOwner = user.employeeId
        if (firstOwner === null) throw new Error('Contul nu este asociat unui angajat.')
        const legs = [{ occurrence_id: Number(occurrence), place_id: place, from_employee_id: firstOwner, to_employee_id: second.employeeId }, { occurrence_id: second.shift.id, place_id: second.placeId, from_employee_id: second.employeeId, to_employee_id: firstOwner }]
        await api('/requests', 'POST', { kind: createKind, recipient_employee_id: createKind === 'named_swap' ? second.employeeId : undefined, legs })
        setNotice(createKind === 'named_swap' ? 'Propunerea nominală a fost trimisă colegului.' : 'Propunerea nominală a fost trimisă colegului.')
      }
      setShowCreate(false); await refresh()
    }
    catch (reason) { setFormError(reason instanceof Error ? reason.message : 'Oferta nu a putut fi publicată.') }
    finally { setSaving(false) }
  }
  async function propose(offer: Offer) {
    const key = `${offer.id}`; const [occurrence, place] = (reciprocal[key] ?? '').split('|')
    const payload = offer.kind === 'open_swap' ? { occurrence_id: Number(occurrence), place_id: place } : {}
    if (offer.kind === 'open_swap' && (!occurrence || !place)) { setOfferErrors((current) => ({ ...current, [key]: 'Alege tura pe care o oferi în schimb.' })); return }
    setSaving(true); setError('')
    setOfferErrors((current) => ({ ...current, [key]: '' }))
    try { await api(`/offers/${offer.id}/proposals`, 'POST', payload); setNotice('Propunerea a fost trimisă proprietarului.'); await refresh() }
    catch (reason) { setOfferErrors((current) => ({ ...current, [key]: reason instanceof Error ? reason.message : 'Propunerea nu a putut fi trimisă.' })) }
    finally { setSaving(false) }
  }

  async function findExchange(offer: Offer) {
    const version = refreshVersion.current
    setSearchingOffer(offer.id); setOfferErrors((current) => ({ ...current, [offer.id]: '' })); setNotice('')
    setEligibleByOffer((current) => ({ ...current, [offer.id]: [] }))
    setChainsByOffer((current) => ({ ...current, [offer.id]: [] }))
    setReciprocal((current) => ({ ...current, [offer.id]: '' }))
    try {
      const monthShifts = await api<Shift[]>(`/api/shifts?month=${offer.date.slice(0, 7)}`)
      if (version !== refreshVersion.current) return
      const monthOwned = monthShifts.flatMap((shift) => shift.colleagues.filter((person) => person.employee_id === user.employeeId).map((person) => ({ shift, placeId: person.place_id }))).filter(({ shift }) => beforeSubmissionCutoff(shift))
      const candidates = monthOwned.map(({ shift, placeId }) => ({ occurrence_id: shift.id, place_id: placeId }))
      const direct = offer.kind === 'open_swap'
        ? await api<EligibleSlot[]>(`/offers/${offer.id}/eligible-shifts`, 'POST', { candidates })
        : []
      if (version !== refreshVersion.current) return
      setOwnedByOffer((current) => ({ ...current, [offer.id]: monthOwned }))
      setEligibleByOffer((current) => ({ ...current, [offer.id]: direct.map((slot) => `${slot.occurrence_id}|${slot.place_id}`) }))
      if (direct.length) return
      const result = await api<{ legs: Leg[]; explanation: string }[]>('/chains/discover', 'POST', { offer_id: offer.id, candidates })
      if (version !== refreshVersion.current) return
      setChainsByOffer((current) => ({ ...current, [offer.id]: result }))
      if (!result.length) setNotice('Nu ai ture eligibile pentru acest schimb.')
    } catch (reason) { if (version === refreshVersion.current) setOfferErrors((current) => ({ ...current, [offer.id]: reason instanceof Error ? reason.message : 'Căutarea schimburilor în trei nu a reușit.' })) }
    finally { if (version === refreshVersion.current) setSearchingOffer(null) }
  }

  async function proposeChain(offer: Offer, legs: Leg[]) {
    setSaving(true); setOfferErrors((current) => ({ ...current, [offer.id]: '' }))
    try {
      await api('/requests', 'POST', { kind: 'chain_swap', offer_id: offer.id, legs: legs.map((leg) => ({ occurrence_id: leg.occurrence_id, place_id: leg.place_id, from_employee_id: leg.from_employee_id, to_employee_id: leg.to_employee_id })) })
      setNotice('Propunerea de schimb în lanț a fost trimisă celor trei participanți.')
      setChainsByOffer((current) => ({ ...current, [offer.id]: [] }))
      await refresh()
    } catch (reason) { setOfferErrors((current) => ({ ...current, [offer.id]: reason instanceof Error ? reason.message : 'Propunerea de schimb în lanț nu a putut fi trimisă.' })) }
    finally { setSaving(false) }
  }

  return <section className="marketplace-page" aria-labelledby="marketplace-title">
    <header className="marketplace-heading"><div><h1 id="marketplace-title">{title}</h1></div>{!nurse && <button className="staff-button staff-button-primary" type="button" onClick={() => { setFormError(''); setShowCreate(true) }}>＋ Solicitare nouă</button>}</header>
    {!nurse && <div className="marketplace-tabs" role="tablist" aria-label="Schimburi"><button role="tab" aria-selected={tab === 'offers'} onClick={() => setTab('offers')}>Oferte <span>{offers.length}</span></button><button role="tab" aria-selected={tab === 'requests'} onClick={() => setTab('requests')}>Solicitările mele <span>{requests.length}</span></button></div>}
    {nurse && <div className="marketplace-tabs" role="tablist" aria-label="Schimburi și înlocuiri"><button role="tab" aria-selected={tab === 'replacements'} onClick={() => setTab('replacements')}>Înlocuiri</button><button role="tab" aria-selected={tab === 'review'} onClick={() => setTab('review')}>Aprobări <span>{requests.filter((request) => request.state === 'pending_approval').length}</span></button><button role="tab" aria-selected={tab === 'history'} onClick={() => setTab('history')}>Istoric</button></div>}
    {nurse && tab === 'replacements' && <AbsenceReplacementPanel/>}
    {!nurse && tab === 'offers' && <EmployeeReplacementOffers/>}
    {error && <div className="marketplace-alert marketplace-error" role="alert"><strong>Nu s-a putut finaliza.</strong> {error} <button type="button" onClick={() => void refresh()}>Reîncarcă</button></div>}
    {notice && <div className="marketplace-alert" role="status">{notice}</div>}
    {busy ? <div className="staff-state" aria-live="polite"><span className="spinner"/> Se încarcă schimburile…</div> : null}
    {!busy && tab === 'offers' && !nurse && responseRequests.length > 0 && <section className="marketplace-needs-response"><header><h2>Necesită răspuns</h2><span>{responseRequests.length} solicitări în așteptare</span></header>{responseRequests.map((request) => <RequestSummary key={request.id} request={request} employeeId={user.employeeId} onOpen={() => setEmployeeRequestId(request.id)} needsResponse actions={<RequestActions request={request} employeeId={user.employeeId} saving={saving} act={act}/>}/>)}</section>}
    {!busy && tab === 'offers' && !nurse && (activeOffers.length ? <div className="marketplace-grid">{activeOffers.map((offer) => { const choices = eligibleByOffer[offer.id] ?? []; const monthOwned = ownedByOffer[offer.id] ?? []; const searched = Object.hasOwn(ownedByOffer, offer.id); return <article className="marketplace-card" key={offer.id}><div className="marketplace-card-top"><span className="marketplace-kind">{kindLabels[offer.kind]}</span><span className="marketplace-owner">{offer.owner.name}</span></div><ShiftTile date={offer.date} code={offer.shift_code} name={offer.shift_name} start={offer.starts_local} end={offer.ends_local}/>{offerErrors[offer.id] && <p className="marketplace-error marketplace-offer-error" role="alert">{offerErrors[offer.id]}</p>}{offer.kind === 'open_swap' ? <button className="staff-button staff-button-primary" disabled={saving || searchingOffer === offer.id} onClick={() => void findExchange(offer)}>{searchingOffer === offer.id ? 'Se caută ture eligibile…' : 'Caută o tură de schimb'}</button> : <button className="staff-button staff-button-primary" disabled={saving} onClick={() => void propose(offer)}>Propune preluarea</button>}{offer.kind === 'open_swap' && choices.length > 0 && <><label className="marketplace-field">Tura oferită în schimb<select value={reciprocal[offer.id] ?? ''} onChange={(event) => { setOfferErrors((current) => ({ ...current, [offer.id]: '' })); setReciprocal({ ...reciprocal, [offer.id]: event.target.value }) }}><option value="">Alege o tură eligibilă</option>{monthOwned.filter(({ shift, placeId }) => choices.includes(`${shift.id}|${placeId}`)).map(({ shift, placeId }) => <option value={`${shift.id}|${placeId}`} key={`${shift.id}|${placeId}`}>{localShift(shift)}</option>)}</select></label><button className="staff-button staff-button-secondary" disabled={saving || !reciprocal[offer.id]} onClick={() => void propose(offer)}>Propune preluarea</button></>}{searched && offer.kind === 'open_swap' && choices.length === 0 && (chainsByOffer[offer.id] ?? []).map((chain, index) => <section className="marketplace-chain-option" key={index}><h3>Alternativa {index + 1} · 3 participanți</h3><p>{chain.explanation}</p>{chain.legs.map((leg) => <div className="marketplace-chain-leg" key={`${leg.occurrence_id}:${leg.place_id}`}><strong>{employeeName(leg.from_employee_id, shifts)} oferă</strong> {requestShift(leg)} <span aria-hidden="true">→</span> <strong>{employeeName(leg.to_employee_id, shifts)} primește</strong></div>)}<button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void proposeChain(offer, chain.legs)}>Propune acest schimb în lanț</button></section>)}</article> })}</div> : <MarketplaceEmpty title="Nu sunt oferte disponibile" detail="Ofertele colegilor vor apărea aici când sunt publicate." />)}
    {!busy && !nurse && tab === 'requests' && <div className="marketplace-list">{orderedHistory.map((item) => item.kind === 'request' ? <RequestSummary key={`request-${item.request.id}`} request={item.request} employeeId={user.employeeId} onOpen={() => setEmployeeRequestId(item.request.id)} needsResponse={needsEmployeeResponse(item.request)} actions={needsEmployeeResponse(item.request) ? <RequestActions request={item.request} employeeId={user.employeeId} saving={saving} act={act}/> : undefined}/> : <article className="marketplace-offer-row" key={`offer-${item.offer.id}`}><span className="marketplace-kind">{kindLabels[item.offer.kind]}</span><ShiftTile date={item.offer.date} code={item.offer.shift_code} name={item.offer.shift_name} start={item.offer.starts_local} end={item.offer.ends_local}/><span className="marketplace-summary-people">{item.offer.owner.name}</span><span className={`marketplace-status status-${item.offer.state}`}>{item.offer.state === 'open' ? 'Publicată' : item.offer.state === 'cancelled' ? 'Anulată' : item.offer.state === 'expired' ? 'Expirată' : 'Închisă'}</span>{item.offer.state === 'open' ? <button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void act(`/offers/${item.offer.id}/cancel`, 'POST', 'Oferta a fost anulată.')}>Anulează oferta</button> : <span aria-hidden="true"/>}</article>)}</div>}
    {!busy && nurse && tab === 'review' && <div className="marketplace-review-layout"><div className="marketplace-review-list">{requests.filter((request) => request.state === 'pending_approval').map((request) => <button className="marketplace-review-item" aria-pressed={selectedRequestId === request.id} key={request.id} onClick={() => setSelectedRequestId(request.id)}><span className="marketplace-kind">{kindLabels[request.kind]}</span><strong>{request.kind === 'chain_swap' ? 'Schimb în lanț · 3 participanți' : `Schimb cu ${request.participants.find((participant) => participant.employee_id !== request.owner_employee_id)?.name ?? 'coleg'}`}</strong><small>{request.participants.length} participanți · Așteaptă aprobarea</small></button>)}</div>{requests.find((request) => request.id === selectedRequestId && request.state === 'pending_approval') ? <RequestCard request={requests.find((request) => request.id === selectedRequestId)!} nurse employeeId={null} nurseView saving={saving} act={act}/> : <div className="staff-state"><strong>Nu sunt solicitări de aprobat</strong><span>Solicitările complete apar aici.</span></div>}</div>}
    {!busy && nurse && tab === 'history' && <div className="marketplace-history"><div className="marketplace-history-filters"><MarketplaceDateFilter label="De la" value={historyFrom} onChange={setHistoryFrom}/><MarketplaceDateFilter label="Până la" value={historyTo} onChange={setHistoryTo}/></div><div className="marketplace-review-layout"><div className="marketplace-review-list">{requests.filter((request) => { const date = request.legs.map((leg) => leg.date).sort()[0] ?? request.deadline_at.slice(0, 10); return request.state !== 'pending_approval' && (!historyFrom || date >= historyFrom) && (!historyTo || date <= historyTo) }).map((request) => <button className="marketplace-review-item" aria-pressed={selectedHistoryId === request.id} key={request.id} onClick={() => setSelectedHistoryId(request.id)}><span className="marketplace-kind">{kindLabels[request.kind]}</span><strong>{request.kind === 'chain_swap' ? 'Schimb în lanț · 3 participanți' : request.participants.map((participant) => participant.name ?? 'Colegul').join(' ↔ ')}</strong><small>{request.legs[0] ? requestShift(request.legs[0]) : request.deadline_at.slice(0, 10)} · {stateLabels[request.state] ?? request.state}</small></button>)}</div>{requests.find((request) => request.id === selectedHistoryId && request.state !== 'pending_approval') ? <RequestCard request={requests.find((request) => request.id === selectedHistoryId)!} nurse nurseView employeeId={user.employeeId} saving={saving} act={act}/> : <div className="staff-state"><strong>Alege o solicitare din istoric</strong><span>Detaliile complete vor apărea aici.</span></div>}</div></div>}
    {!nurse && employeeRequestId && requests.find((request) => request.id === employeeRequestId) && <div className="staff-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setEmployeeRequestId(null) }}><section className="staff-dialog staff-dialog-wide marketplace-request-dialog" role="dialog" aria-modal="true" aria-labelledby="request-detail-title"><header><h2 id="request-detail-title">Detaliile solicitării</h2><button className="staff-button staff-button-quiet" type="button" onClick={() => setEmployeeRequestId(null)} aria-label="Închide">×</button></header><RequestCard request={requests.find((request) => request.id === employeeRequestId)!} nurse={false} employeeId={user.employeeId} saving={saving} act={act}/></section></div>}
    {!busy && ((!nurse && tab === 'requests' && requests.length === 0 && myOffers.length === 0) || (nurse && tab === 'history' && !requests.some((request) => request.state !== 'pending_approval'))) && <MarketplaceEmpty title={nurse ? 'Nu există solicitări în istoric' : 'Nu ai solicitări'} detail="Solicitările și ofertele vor apărea aici după ce sunt trimise."/>}
    {showCreate && <div className="staff-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setShowCreate(false) }}><section className="staff-dialog marketplace-dialog" role="dialog" aria-modal="true" aria-labelledby="create-title"><header><div><h2 id="create-title">Solicitare nouă</h2></div><button className="staff-button staff-button-quiet" type="button" onClick={() => setShowCreate(false)} aria-label="Închide">×</button></header><form onSubmit={(event) => void createOffer(event)}><label className="marketplace-field">Tipul solicitării<select value={createKind} onChange={(event) => { setFormError(''); setCreateKind(event.target.value) }}><option value="open_swap">Schimb deschis</option><option value="named_swap">Schimb cu un coleg</option></select></label><p className="staff-help">{createKind === 'named_swap' ? 'Colegul ales trebuie să accepte înainte ca solicitarea să ajungă la Asistenta șefă.' : 'Un coleg eligibil poate propune o tură reciprocă.'}</p><label className="marketplace-field">Luna graficului<input type="month" value={month} onChange={(event) => { setFormError(''); setBusy(true); setSelectedShift(''); setSecondShift(''); setSelectedColleague(''); setMonth(event.target.value) }}/></label><label className="marketplace-field">Tura ta<select required value={selectedShift} onChange={(event) => { setFormError(''); setSelectedShift(event.target.value) }}><option value="">Alege o tură publicată</option>{owned.map(({ shift, placeId }) => <option value={`${shift.id}|${placeId}`} key={`${shift.id}|${placeId}`}>{localShift(shift)}</option>)}</select></label>{createKind === 'named_swap' && <label className="marketplace-field">Colegul<select required value={selectedColleague} onChange={(event) => { setFormError(''); setSelectedColleague(event.target.value); setSecondShift('') }}><option value="">Alege un coleg</option>{[...new Map(allSlots.filter((slot) => slot.employeeId !== user.employeeId && slot.shift.roster_date.slice(0, 7) === month).map((slot) => [slot.employeeId, slot])).values()].map((slot) => <option value={String(slot.employeeId)} key={slot.employeeId}>{slot.name ?? 'Colegul'}</option>)}</select></label>}{createKind === 'named_swap' && selectedColleague && <label className="marketplace-field">Tura colegului<select required value={secondShift} onChange={(event) => { setFormError(''); setSecondShift(event.target.value) }}><option value="">Alege o tură eligibilă</option>{allSlots.filter((slot) => String(slot.employeeId) === selectedColleague && slot.shift.roster_date.slice(0, 7) === month).map((slot) => <option value={`${slot.shift.id}|${slot.placeId}`} key={`${slot.shift.id}|${slot.placeId}`}>{localShift(slot.shift)} · {slot.shift.shift_name}, {slot.shift.starts_local.slice(0, 5)}–{slot.shift.ends_local.slice(0, 5)}</option>)}</select></label>}{!owned.length && <p className="staff-help">Nu ai ture publicate disponibile în această lună.</p>}{formError && <div className="marketplace-alert marketplace-error" role="alert"><strong>Nu s-a putut finaliza.</strong> {formError} <button type="button" onClick={() => void refresh()}>Reîncarcă</button></div>}<footer><button className="staff-button staff-button-secondary" type="button" onClick={() => setShowCreate(false)}>Anulează</button><button className="staff-button staff-button-primary" type="submit" disabled={saving || !owned.length || createKind === 'named_swap' && (!selectedColleague || !secondShift)}>{createKind === 'open_swap' ? 'Publică oferta' : 'Trimite solicitarea'}</button></footer></form></section></div>}
  </section>
}

type ClassifiedAbsenceDay = { id: number; date: string; classification: 'CO' | 'CM' | 'E' | 'Ab.'; version: number; status: string }
type ClassifiedAbsenceAssignment = { assignment_id: number; monthly_roster_id: number; roster_version: number; occurrence_id: number; place_id: string; roster_date: string; original_employee_id: number; effective_employee_id: number | null; assignment_history_id: number | null; version: number }
type ClassifiedAbsence = { id: number; version: number; employee_id: number; classification: string | null; start_date: string; end_date: string; status: string; days: ClassifiedAbsenceDay[]; assignments: ClassifiedAbsenceAssignment[] }
type AbsencePreview = { employee: { id: number; name: string }; start_date: string; end_date: string; preview_version: string; affected_assignments: { assignment_id: number; roster_date: string; place_id: string; starts_at: string; ends_at: string }[] }
type ReplacementCandidate = { employee_id: number; name: string; monthly_scheduled_hours: number }
type ReplacementOffer = { id: number; candidate_employee_id: number; candidate_name: string | null; position: number; state: string; offered_at: string | null; deadline_at: string | null; version: number }
type ReplacementChain = { id: number; absence_id: number; absence_assignment_id: number; assignment_id: number; roster_date: string; shift_starts_at: string; status: string; version: number; current_position: number; current_offer: ReplacementOffer | null; offers: ReplacementOffer[] }
type AbsenceEmployee = { id: number; name: string; professional_role?: { name: string } }
const absenceClasses = ['CO', 'CM', 'E', 'Ab.'] as const
const monthNowLocal = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Bucharest', year: 'numeric', month: '2-digit' }).format(new Date()).slice(0, 7)
const absenceClassLabel: Record<string, string> = { CO: 'Concediu de odihnă', CM: 'Concediu medical', E: 'Eveniment', 'Ab.': 'Absență raportată' }

function AbsenceReplacementPanel() {
  const [month, setMonth] = useState(monthNowLocal())
  const [absences, setAbsences] = useState<ClassifiedAbsence[]>([])
  const [employees, setEmployees] = useState<AbsenceEmployee[]>([])
  const [employeeId, setEmployeeId] = useState('')
  const [startDate, setStartDate] = useState('')
  const [endDate, setEndDate] = useState('')
  const [classification, setClassification] = useState<(typeof absenceClasses)[number]>('CM')
  const [preview, setPreview] = useState<AbsencePreview | null>(null)
  const [candidates, setCandidates] = useState<Record<number, ReplacementCandidate[]>>({})
  const [candidateOrder, setCandidateOrder] = useState<Record<number, number[]>>({})
  const [absenceAssignmentIds, setAbsenceAssignmentIds] = useState<Record<number, number>>({})
  const [selectedAssignments, setSelectedAssignments] = useState<Record<number, boolean>>({})
  const [chains, setChains] = useState<Record<number, ReplacementChain[]>>({})
  const [dayDrafts, setDayDrafts] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const [loadedMonth, setLoadedMonth] = useState('')
  const [error, setError] = useState('')
  const [status, setStatus] = useState('')
  const [clock, setClock] = useState(() => Date.now())

  useEffect(() => { const timer = window.setInterval(() => setClock(Date.now()), 1000); return () => window.clearInterval(timer) }, [])
  const reload = useCallback(async () => {
    const [groups, directory] = await Promise.all([
      api<ClassifiedAbsence[]>(`/api/absences?month=${month}`),
      api<AbsenceEmployee[]>('/api/employees'),
    ])
    setAbsences(groups)
    setEmployees(directory)
    const chainEntries = await Promise.all(groups.map(async (absence) => [absence.id, await api<ReplacementChain[]>(`/api/replacement-searches?absence_id=${absence.id}`)] as const))
    setChains(Object.fromEntries(chainEntries))
  }, [month])
  const loading = loadedMonth !== month
  const loadMonth = useEffectEvent(async (isCurrent: () => boolean) => {
    try { await reload(); if (isCurrent()) startTransition(() => setError('')) }
    catch (reason) { if (isCurrent()) startTransition(() => setError(reason instanceof Error ? reason.message : 'Absențele nu au putut fi încărcate.')) }
    finally { if (isCurrent()) startTransition(() => setLoadedMonth(month)) }
  })
  useEffect(() => {
    let active = true
    void loadMonth(() => active)
    return () => { active = false }
  }, [month, reload])

  async function perform(action: () => Promise<void | string>, success: string) {
    setBusy(true); setError(''); setStatus('')
    try { const detail = await action(); await reload(); setStatus(detail || success) }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Operația nu a putut fi finalizată.') }
    finally { setBusy(false) }
  }
  async function previewAbsence() {
    if (!employeeId || !startDate || !endDate) return
    await perform(async () => {
      setPreview(await api<AbsencePreview>(`/api/absences/preview?employee_id=${employeeId}&start_date=${startDate}&end_date=${endDate}`))
    }, 'Previzualizarea turelor este actualizată.')
  }
  async function saveAbsence() {
    if (!preview) return
    await perform(async () => {
      await api('/api/absences', 'POST', { employee_id: Number(employeeId), classification, start_date: startDate, end_date: endDate, preview_version: preview.preview_version })
      setPreview(null)
    }, 'Absența a fost înregistrată. Căutarea nu a fost pornită.')
  }
  async function loadCandidates(absence: ClassifiedAbsence) {
    await perform(async () => {
      const result = await api<{ absence_version: number; assignments: { absence_assignment_id: number; assignment_id: number; candidates: ReplacementCandidate[] }[] }>(`/api/absences/${absence.id}/replacement-candidates`)
      const nextCandidates: Record<number, ReplacementCandidate[]> = {}
      const nextOrder: Record<number, number[]> = {}
      const nextAbsenceAssignmentIds: Record<number, number> = {}
      result.assignments.forEach((row) => { nextCandidates[row.assignment_id] = row.candidates; nextOrder[row.assignment_id] = row.candidates.map((candidate) => candidate.employee_id); nextAbsenceAssignmentIds[row.assignment_id] = row.absence_assignment_id })
      setCandidates((current) => ({ ...current, ...nextCandidates }))
      setCandidateOrder((current) => ({ ...current, ...nextOrder }))
      setAbsenceAssignmentIds((current) => ({ ...current, ...nextAbsenceAssignmentIds }))
      setSelectedAssignments((current) => ({ ...current, ...Object.fromEntries(result.assignments.map((row) => [row.absence_assignment_id, false])) }))
    }, 'Ordinea inițială respectă orele programate și ID-ul angajatului.')
  }
  async function launchSearches(absence: ClassifiedAbsence) {
    const searches = absence.assignments.filter((assignment) => selectedAssignments[assignment.assignment_id]).map((assignment) => ({ absence_assignment_id: absenceAssignmentIds[assignment.assignment_id], candidate_employee_ids: candidateOrder[assignment.assignment_id] ?? [] }))
    if (!searches.length) { setError('Selectează cel puțin o tură pentru căutare.'); return }
    await perform(async () => {
      const result = await api<{ chains: ReplacementChain[] }>(`/api/absences/${absence.id}/replacement-searches`, 'POST', { expected_version: absence.version, searches })
      setChains((current) => ({ ...current, [absence.id]: [...(current[absence.id] ?? []), ...result.chains] }))
    }, 'Căutările independente au fost lansate.')
  }
  async function refreshChains(absence: ClassifiedAbsence) {
    const result = await api<ReplacementChain[]>(`/api/replacement-searches?absence_id=${absence.id}`)
    setChains((current) => ({ ...current, [absence.id]: result }))
  }
  function shiftCandidate(assignmentId: number, position: number, direction: -1 | 1) {
    setCandidateOrder((current) => {
      const order = [...(current[assignmentId] ?? [])]
      const target = position + direction
      if (target < 0 || target >= order.length) return current
      ;[order[position], order[target]] = [order[target], order[position]]
      return { ...current, [assignmentId]: order }
    })
  }
  async function saveDayChanges(absence: ClassifiedAbsence) {
    const changes = absence.days.filter((day) => day.status === 'active' && dayDrafts[`${absence.id}:${day.date}`] && dayDrafts[`${absence.id}:${day.date}`] !== day.classification).map((day) => ({ date: day.date, classification: dayDrafts[`${absence.id}:${day.date}`] }))
    if (!changes.length) return
    await perform(async () => {
      const result = await api<ClassifiedAbsence & { protected_dates?: string[] }>(`/api/absences/${absence.id}`, 'PATCH', { expected_version: absence.version, changes })
      const protectedDates = result.protected_dates ?? []
      setDayDrafts((current) => Object.fromEntries(Object.entries(current).filter(([key]) => !key.startsWith(`${absence.id}:`) || protectedDates.some((date) => key.endsWith(`:${date}`)))))
      return protectedDates.length ? `Clasificarea a fost actualizată. Datele ${protectedDates.join(', ')} sunt protejate de o căutare lansată.` : undefined
    }, 'Clasificarea absenței a fost actualizată.')
  }
  async function cancelDates(absence: ClassifiedAbsence, dates: string[]) {
    await perform(async () => {
      const result = await api<ClassifiedAbsence & { protected_dates?: string[] }>(`/api/absences/${absence.id}/cancel`, 'POST', { expected_version: absence.version, dates })
      return result.protected_dates?.length ? `Datele ${result.protected_dates.join(', ')} sunt protejate de o căutare lansată. Celelalte date au fost anulate.` : undefined
    }, 'Absența a fost anulată pentru datele modificabile. Turele nu sunt atribuite din nou automat.')
  }
  async function decideOffer(offer: ReplacementOffer, decision: 'approve' | 'reject', absenceId: number) {
    await perform(async () => {
      await api(`/api/replacement-offers/${offer.id}/decision`, 'POST', { decision })
      await refreshChains(absences.find((absence) => absence.id === absenceId)!)
    }, decision === 'approve' ? 'Înlocuitorul a fost aprobat.' : 'Oferta a fost respinsă; următorul candidat a fost contactat.')
  }

  return <section className="absence-workspace" aria-labelledby="absence-heading">
    <header className="absence-workspace-heading"><div><h2 id="absence-heading">Înlocuiri de personal</h2><p>Înregistrează absența, apoi pornește separat căutarea pentru turele selectate.</p></div><label>Luna <input type="month" value={month} onChange={(event) => setMonth(event.target.value)}/></label></header>
    {error && <p className="marketplace-alert marketplace-error" role="alert">{error}</p>}{status && <p className="marketplace-alert" role="status">{status}</p>}
    <form className="absence-record-form" onSubmit={(event) => { event.preventDefault(); void previewAbsence() }}>
      <h3>Înregistrează absența</h3>
      <label>Angajat<select value={employeeId} onChange={(event) => setEmployeeId(event.target.value)} required><option value="">Alege un angajat</option>{employees.map((employee) => <option key={employee.id} value={employee.id}>{employee.name}{employee.professional_role ? ` · ${employee.professional_role.name}` : ''}</option>)}</select></label>
      <label>De la<input type="date" value={startDate} onChange={(event) => setStartDate(event.target.value)} required/></label>
      <label>Până la<input type="date" value={endDate} onChange={(event) => setEndDate(event.target.value)} min={startDate} required/></label>
      <label>Clasificare<select value={classification} onChange={(event) => setClassification(event.target.value as (typeof absenceClasses)[number])}>{absenceClasses.map((value) => <option key={value} value={value}>{value} · {absenceClassLabel[value]}</option>)}</select></label>
      <button className="staff-button staff-button-primary" type="submit" disabled={busy || loading || !employees.length}>Previzualizează turele</button>
    </form>
    {preview && <div className="staff-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget && !busy) setPreview(null) }}><section className="staff-dialog staff-dialog-wide absence-preview-dialog" role="dialog" aria-modal="true" aria-labelledby="absence-preview-title"><header><h2 id="absence-preview-title">Previzualizare absență</h2><button className="staff-button staff-button-quiet" type="button" aria-label="Închide" onClick={() => setPreview(null)}>×</button></header><p>{preview.employee.name} · {preview.start_date} – {preview.end_date} · {classification}</p>{preview.affected_assignments.length ? <ul>{preview.affected_assignments.map((assignment) => <li key={assignment.assignment_id}>{assignment.roster_date} · loc {assignment.place_id} · {assignment.starts_at.slice(11, 16)}–{assignment.ends_at.slice(11, 16)}</li>)}</ul> : <p>Nu sunt ture publicate afectate în perioada selectată.</p>}<footer><button className="staff-button staff-button-secondary" type="button" onClick={() => setPreview(null)}>Înapoi la editare</button><button className="staff-button staff-button-primary" type="button" disabled={busy} onClick={() => void saveAbsence()}>Înregistrează absența</button></footer></section></div>}
    {loading ? <p className="staff-state" role="status">Se încarcă absențele…</p> : absences.length === 0 ? <div className="absence-empty"><strong>Nu sunt absențe active pentru această lună</strong><span>Absențele înregistrate vor apărea aici, grupate după angajat și perioadă.</span></div> : <div className="absence-case-list">{absences.map((absence) => {
      const employee = employees.find((item) => item.id === absence.employee_id)
      const chainsForAbsence = chains[absence.id] ?? []
      return <article className="absence-case-card" data-absence-card key={absence.id}>
        <header><div><h3>{employee?.name ?? `Angajat #${absence.employee_id}`}</h3><p>{absence.start_date} – {absence.end_date} · versiunea {absence.version}</p></div><span className="marketplace-kind">{absence.status === 'cancelled' ? 'Anulată' : 'Absență activă'}</span></header>
        <div className="absence-day-list">{absence.days.map((day) => { const assignment = absence.assignments.find((item) => item.roster_date === day.date); const draftKey = `${absence.id}:${day.date}`; const draft = dayDrafts[draftKey] ?? day.classification; const protectedDate = chainsForAbsence.some((chain) => chain.roster_date === day.date); return <div className="absence-day-row" key={day.id}><div><strong>{day.date}</strong><span>{absenceClassLabel[day.classification]}</span>{assignment && <span>{assignment.effective_employee_id === null ? 'Necesită înlocuire' : `Înlocuitor aprobat · angajat #${assignment.effective_employee_id}`}</span>}</div><label>Clasificare<select aria-label={`Clasificare ${day.date}`} disabled={day.status !== 'active' || protectedDate} value={draft} onChange={(event) => setDayDrafts((current) => ({ ...current, [draftKey]: event.target.value }))}>{absenceClasses.map((value) => <option value={value} key={value}>{value}</option>)}</select></label><button className="staff-button staff-button-quiet" type="button" disabled={day.status !== 'active' || protectedDate || busy} onClick={() => void cancelDates(absence, [day.date])}>Anulează data</button></div> })}</div>
        <div className="absence-case-actions"><button className="staff-button staff-button-secondary" type="button" disabled={busy || !absence.days.some((day) => dayDrafts[`${absence.id}:${day.date}`] && dayDrafts[`${absence.id}:${day.date}`] !== day.classification)} onClick={() => void saveDayChanges(absence)}>Salvează modificările</button><button className="staff-button staff-button-secondary" type="button" disabled={busy || absence.days.every((day) => day.status !== 'active')} onClick={() => void cancelDates(absence, absence.days.filter((day) => day.status === 'active').map((day) => day.date))}>Anulează zilele modificabile</button><button className="staff-button staff-button-secondary" type="button" disabled={busy} onClick={() => void loadCandidates(absence)}>Revizuiește candidații</button><button className="staff-button staff-button-quiet" type="button" disabled={busy} onClick={() => void refreshChains(absence)}>Reîncarcă starea căutărilor</button></div>
        {absence.assignments.map((assignment) => {
          const list = candidates[assignment.assignment_id] ?? []
          const candidatesLoaded = Object.prototype.hasOwnProperty.call(candidates, assignment.assignment_id)
          const order = candidateOrder[assignment.assignment_id] ?? list.map((candidate) => candidate.employee_id)
          const byId = new Map(list.map((candidate) => [candidate.employee_id, candidate]))
          const assignmentChains = chainsForAbsence.filter((item) => item.assignment_id === assignment.assignment_id)
          const chain = assignmentChains.at(-1)
          return <section className="absence-assignment-card" key={assignment.assignment_id}><header><div><h4>{assignment.roster_date} · loc {assignment.place_id}</h4><p>{assignment.effective_employee_id === null ? 'Loc neacoperit' : `Înlocuitor aprobat · angajat #${assignment.effective_employee_id}`}</p></div><label><input type="checkbox" checked={Boolean(selectedAssignments[assignment.assignment_id])} disabled={!list.length || Boolean(chain && ['offered', 'awaiting_head_nurse', 'filled'].includes(chain.status))} onChange={(event) => setSelectedAssignments((current) => ({ ...current, [assignment.assignment_id]: event.target.checked }))}/> Selectează pentru căutare</label></header>
            {list.length > 0 && <ol className="absence-candidate-list">{order.map((id, position) => { const candidate = byId.get(id); if (!candidate) return null; return <li key={id}><span>{candidate.name} · {candidate.monthly_scheduled_hours.toLocaleString('ro-RO')} ore programate</span><div><button type="button" aria-label={`Mută ${candidate.name} mai sus`} disabled={position === 0} onClick={() => shiftCandidate(assignment.assignment_id, position, -1)}>↑</button><button type="button" aria-label={`Mută ${candidate.name} mai jos`} disabled={position === order.length - 1} onClick={() => shiftCandidate(assignment.assignment_id, position, 1)}>↓</button></div></li> })}</ol>}
            {assignmentChains.length > 1 && <div className="absence-chain-history" aria-label="Căutări anterioare">{assignmentChains.slice(0, -1).map((prior, index) => <span key={prior.id}>Căutarea {index + 1}: {prior.status}</span>)}</div>}{chain ? <div className="absence-chain-state"><strong>Starea căutării: {chain.status}</strong>{chain.current_offer && <><p>Oferta curentă · {chain.current_offer.candidate_name ?? `Angajat #${chain.current_offer.candidate_employee_id}`} · poziția {chain.current_offer.position}{chain.current_offer.deadline_at ? ` · expiră în ${Math.max(0, Math.ceil((new Date(chain.current_offer.deadline_at).getTime() - clock) / 1000 / 60))} min` : ''}</p>{chain.current_offer.state === 'accepted' && <div className="absence-case-actions"><button className="staff-button staff-button-primary" type="button" disabled={busy} onClick={() => void decideOffer(chain.current_offer!, 'approve', absence.id)}>Aprobă înlocuitorul</button><button className="staff-button staff-button-secondary" type="button" disabled={busy} onClick={() => void decideOffer(chain.current_offer!, 'reject', absence.id)}>Respinge oferta</button></div>}</>}</div> : <p className="absence-helper">{list.length ? 'Caută și lansează numai după verificarea ordinii candidaților.' : candidatesLoaded ? 'Nu există candidați eligibili pentru această tură.' : 'Încarcă lista eligibilă înainte de lansarea unei căutări.'}</p>}
          </section>
        })}
        <button className="staff-button staff-button-primary" type="button" disabled={busy || !Object.values(selectedAssignments).some(Boolean)} onClick={() => void launchSearches(absence)}>Lansează căutările selectate</button>
      </article>
    })}</div>}
  </section>
}

function EmployeeReplacementOffers() {
  const [offers, setOffers] = useState<ReplacementOffer[]>([])
  const [busyId, setBusyId] = useState<number | null>(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const reload = useCallback(async () => setOffers(await api<ReplacementOffer[]>('/api/replacement-offers/mine')), [])
  const loadOffers = useEffectEvent(async () => {
    try { await reload(); startTransition(() => setError('')) }
    catch (reason) { startTransition(() => setError(reason instanceof Error ? reason.message : 'Ofertele de înlocuire nu au putut fi încărcate.')) }
  })
  useEffect(() => { void loadOffers() }, [])
  async function respond(offer: ReplacementOffer, decision: 'accept' | 'decline') {
    setBusyId(offer.id); setError(''); setNotice('')
    try { await api(`/api/replacement-offers/${offer.id}/respond`, 'POST', { decision }); await reload(); setNotice(decision === 'accept' ? 'Ai acceptat oferta. Tura așteaptă aprobarea asistentei șefe.' : 'Ai refuzat oferta. Căutarea continuă cu următorul candidat.') }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Răspunsul nu a putut fi salvat.') }
    finally { setBusyId(null) }
  }
  return <section className="employee-replacement-inbox" aria-labelledby="replacement-inbox-title"><h2 id="replacement-inbox-title">Oferte de înlocuire</h2>{error && <p role="alert" className="marketplace-error">{error}</p>}{notice && <p role="status">{notice}</p>}{offers.length === 0 ? <p className="absence-helper">Nu ai oferte de înlocuire în așteptare.</p> : offers.map((offer) => <article className="employee-replacement-offer" key={offer.id}><div><strong>Ofertă de înlocuire · poziția {offer.position}</strong><span>{offer.state === 'offered' ? 'Așteaptă răspunsul tău' : 'Ai acceptat; așteaptă aprobarea'}</span>{offer.deadline_at && <time dateTime={offer.deadline_at}>Răspunde până la {new Date(offer.deadline_at).toLocaleTimeString('ro-RO', { hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Bucharest' })}</time>}</div>{offer.state === 'offered' && <div><button className="staff-button staff-button-primary" disabled={busyId === offer.id} onClick={() => void respond(offer, 'accept')}>Acceptă</button><button className="staff-button staff-button-secondary" disabled={busyId === offer.id} onClick={() => void respond(offer, 'decline')}>Refuză</button></div>}</article>)}</section>
}

function RequestSummary({ request, employeeId, onOpen, needsResponse = false, actions }: { request: Request; employeeId: number | null; onOpen: () => void; needsResponse?: boolean; actions?: ReactNode }) {
  const first = request.legs[0]
  const second = request.legs[1]
  const participants = request.participants.filter((participant) => participant.employee_id !== employeeId)
  const title = participants.length ? `Schimb cu ${participants.map((participant) => participant.name ?? `Angajat #${participant.employee_id}`).join(' și ')}` : 'Schimb de ture'
  return <article className={`marketplace-request-card${needsResponse ? ' needs-response' : ''}`}>
    <header className="marketplace-request-summary-header"><h3>{title}</h3><span className={`marketplace-status status-${request.state}`}>{requestStatus(request, employeeId)}</span></header>
    <button type="button" className="marketplace-request-summary" onClick={onOpen} aria-label={`Detalii: ${title}`}>
      <span className="marketplace-summary-shifts">{first && <ShiftTile date={first.date} code={first.shift_code ?? ''} name={first.shift_name} start={first.starts_local} end={first.ends_local}/>}<span aria-hidden="true">↔</span>{second && <ShiftTile date={second.date} code={second.shift_code ?? ''} name={second.shift_name} start={second.starts_local} end={second.ends_local}/>}</span>
      <span className="marketplace-summary-people">{request.participants.map((participant) => participant.name ?? `Angajat #${participant.employee_id}`).join(' · ')}</span>
    </button>{actions}<button type="button" className="marketplace-summary-detail" onClick={onOpen} aria-label={`Detalii: ${title}`}>Detalii ›</button>
  </article>
}
function RequestActions({ request, employeeId, saving, act }: { request: Request; employeeId: number | null; saving: boolean; act: (path: string, method: string, message: string, onError?: (message: string) => void) => Promise<void> }) {
  const [actionError, setActionError] = useState('')
  const perform = (path: string, method: string, message: string) => { setActionError(''); return act(path, method, message, setActionError) }
  const mine = request.participants.find((participant) => participant.employee_id === employeeId)
  const owner = request.owner_employee_id === employeeId
  const canCancelChain = request.kind === 'chain_swap' && request.state === 'awaiting_participants' && mine !== undefined
  return <div className="marketplace-inline-actions">{actionError && <div className="marketplace-alert marketplace-error" role="alert">{actionError}</div>}
    {request.state === 'awaiting_owner' && owner && <><button className="staff-button staff-button-primary" disabled={saving} onClick={() => void perform(`/proposals/${request.id}/accept`, 'POST', 'Propunerea a fost acceptată.')}>Acceptă propunerea</button><button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void perform(`/proposals/${request.id}/reject`, 'POST', 'Propunerea a fost respinsă.')}>Respinge</button></>}
    {request.state === 'awaiting_recipient' && mine?.consent === 'pending' && <><button className="staff-button staff-button-primary" disabled={saving} onClick={() => void perform(`/requests/${request.id}/consent`, 'POST', 'Acordul tău a fost înregistrat.')}>Acceptă</button><button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void perform(`/requests/${request.id}/reject`, 'POST', 'Propunerea a fost respinsă.')}>Respinge</button></>}
    {request.state === 'awaiting_participants' && mine?.consent === 'pending' && <><button className="staff-button staff-button-primary" disabled={saving} onClick={() => void perform(`/requests/${request.id}/consent`, 'POST', 'Acordul tău a fost înregistrat.')}>Acceptă schimbul</button><button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void perform(`/requests/${request.id}/reject`, 'POST', 'Solicitarea a fost respinsă.')}>Respinge</button></>}
    {request.offer_id && owner && ['awaiting_owner', 'pending_approval'].includes(request.state) && <button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void perform(`/offers/${request.offer_id}/cancel`, 'POST', 'Oferta și propunerea au fost anulate.')}>Anulează oferta</button>}
    {request.state === 'pending_approval' && !owner && <button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void perform(`/requests/${request.id}/cancel`, 'POST', 'Solicitarea a fost anulată.')}>Anulează solicitarea</button>}
    {canCancelChain && <button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void perform(`/requests/${request.id}/cancel`, 'POST', 'Solicitarea a fost anulată.')}>Anulează solicitarea</button>}
    {request.state === 'awaiting_owner' && request.proposer_employee_id === employeeId && <button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void perform(`/proposals/${request.id}/withdraw`, 'POST', 'Propunerea a fost retrasă.')}>Retrage propunerea</button>}
  </div>
}

function formatRomanianDate(value: string) {
  if (!value) return ''
  const [year, month, day] = value.split('-')
  return `${day}.${month}.${year}`
}

function parseRomanianDate(value: string) {
  const match = /^(\d{1,2})\.(\d{1,2})\.(\d{4})$/.exec(value.trim())
  if (!match) return null
  const day = Number(match[1])
  const month = Number(match[2])
  const year = Number(match[3])
  const date = new Date(Date.UTC(year, month - 1, day))
  if (date.getUTCFullYear() !== year || date.getUTCMonth() !== month - 1 || date.getUTCDate() !== day) return null
  return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`
}

function MarketplaceDateFilter({ label, value, onChange }: { label: string; value: string; onChange: (value: string) => void }) {
  const [text, setText] = useState(() => formatRomanianDate(value))
  const picker = useRef<HTMLInputElement>(null)
  const inputId = label === 'De la' ? 'history-from' : 'history-to'
  return <div className="marketplace-field"><label htmlFor={inputId}>{label}</label><span className="marketplace-date-filter-control"><input id={inputId} type="text" inputMode="numeric" placeholder="zz.ll.aaaa" value={text} onChange={(event) => { const next = event.target.value; setText(next); if (next === '') onChange(''); else { const parsed = parseRomanianDate(next); if (parsed) { setText(formatRomanianDate(parsed)); onChange(parsed) } } }} onBlur={() => { if (text && !parseRomanianDate(text)) setText(formatRomanianDate(value)) }}/><button type="button" className="marketplace-date-picker-button" aria-label={`Alege data: ${label}`} onClick={() => { try { picker.current?.showPicker() } catch { picker.current?.click() } }}><CalendarDays aria-hidden="true" size={18}/></button><input ref={picker} className="marketplace-native-date-picker" type="date" value={value} onChange={(event) => { const next = event.target.value; setText(formatRomanianDate(next)); onChange(next) }} aria-label={`Calendar: ${label}`} tabIndex={-1}/></span></div>
}

function RequestCard({ request, nurse, nurseView = false, employeeId, saving, act }: { request: Request; nurse: boolean; nurseView?: boolean; employeeId: number | null; saving: boolean; act: (path: string, method: string, message: string, onError?: (message: string) => void) => Promise<void> }) {
  const [actionError, setActionError] = useState('')
  const perform = (path: string, method: string, message: string) => { setActionError(''); return act(path, method, message, setActionError) }
  const isPending = request.state === 'pending_approval'
  const mine = request.participants.find((participant) => participant.employee_id === employeeId)
  const owner = request.owner_employee_id === employeeId
  const personName = (id: number) => employeeName(id, [], request)
  const canCancelChain = request.kind === 'chain_swap' && request.state === 'awaiting_participants' && mine !== undefined
  return <article className="marketplace-request"><div className="marketplace-card-top"><span className="marketplace-kind">{kindLabels[request.kind] ?? request.kind}</span><span className={`marketplace-status status-${request.state}`}>{requestStatus(request, employeeId)}</span></div><div className="marketplace-request-body"><div><h2>{request.kind === 'chain_swap' ? 'Schimb în lanț · 3 participanți' : kindLabels[request.kind] ?? 'Schimb de ture'}</h2><p>Participanți: {request.participants.map((participant) => participant.name ?? `Angajat #${participant.employee_id}`).join(', ')}</p>{request.manual_review_required && <div className="marketplace-review-context"><strong>Necesită verificare manuală</strong><span>{request.invalidation_reason || 'Schimbarea aprobată necesită o verificare a graficului.'}</span><span>Alocările aprobate și istoricul s-au păstrat. Revizuiți graficul înainte de orice modificare.</span></div>}</div><div className="marketplace-consents">{request.participants.map((participant) => <span key={participant.employee_id} className={participant.consent === 'accepted' ? 'consent-ok' : ''}>{participant.consent === 'accepted' ? '✓' : '○'} {participant.name ?? `Angajat #${participant.employee_id}`}</span>)}</div></div><div className="marketplace-comparison"><h3>Alocări înainte și după</h3>{request.participants.map((participant) => { const before = request.legs.find((leg) => leg.from_employee_id === participant.employee_id); const after = request.legs.find((leg) => leg.to_employee_id === participant.employee_id); return <div className="marketplace-comparison-row" key={participant.employee_id}><strong>{personName(participant.employee_id)}</strong>{before && <ShiftTile date={before.date} code={before.shift_code ?? ''} name={before.shift_name} start={before.starts_local} end={before.ends_local}/>}<b aria-hidden="true">→</b>{after && <ShiftTile date={after.date} code={after.shift_code ?? ''} name={after.shift_name} start={after.starts_local} end={after.ends_local}/>}</div> })}</div>{nurse && request.kind === 'chain_swap' && request.validation && (isPending || request.manual_review_required) && <div className={`marketplace-validation${request.manual_review_required ? ' validation-conflict' : ''}`}><strong>{request.manual_review_required ? 'Necesită verificare manuală' : 'Validare la trimitere: reușită'}</strong>{!request.manual_review_required && <span>Revalidarea completă se va executa din nou înainte de aprobarea finală.</span>}{request.validation.checks.length > 0 && <ul>{request.validation.checks.map((check) => <li key={check}>{check}</li>)}</ul>}{request.manual_review_required && <span>{request.invalidation_reason}</span>}</div>}{actionError && <div className="marketplace-alert marketplace-error" role="alert">{actionError}</div>}<div className="marketplace-actions">{nurse && isPending && <button className="staff-button staff-button-primary" disabled={saving} onClick={() => void perform(`/requests/${request.id}/approve`, 'POST', 'Schimbul a fost aprobat și graficul actualizat.')}>Aprobă schimbul</button>}{nurse && isPending && <button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void perform(`/requests/${request.id}/reject`, 'POST', 'Solicitarea a fost respinsă.')}>Respinge</button>}{!nurseView && request.state === 'awaiting_owner' && owner && <><button className="staff-button staff-button-primary" disabled={saving} onClick={() => void perform(`/proposals/${request.id}/accept`, 'POST', 'Propunerea a fost acceptată.')}>Acceptă propunerea</button><button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void perform(`/proposals/${request.id}/reject`, 'POST', 'Propunerea a fost respinsă.')}>Respinge</button></>}{!nurseView && request.state === 'awaiting_recipient' && mine?.consent === 'pending' && <><button className="staff-button staff-button-primary" disabled={saving} onClick={() => void perform(`/requests/${request.id}/consent`, 'POST', 'Acordul tău a fost înregistrat.')}>Acceptă</button><button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void perform(`/requests/${request.id}/reject`, 'POST', 'Propunerea a fost respinsă.')}>Respinge</button></>}{!nurseView && request.state === 'awaiting_participants' && mine?.consent === 'pending' && <><button className="staff-button staff-button-primary" disabled={saving} onClick={() => void perform(`/requests/${request.id}/consent`, 'POST', 'Acordul tău a fost înregistrat.')}>Acceptă schimbul</button><button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void perform(`/requests/${request.id}/reject`, 'POST', 'Solicitarea a fost respinsă.')}>Respinge</button></>}{!nurseView && request.offer_id && owner && ['awaiting_owner', 'pending_approval'].includes(request.state) && <button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void perform(`/offers/${request.offer_id}/cancel`, 'POST', 'Oferta și propunerea au fost anulate.')}>Anulează oferta</button>}{!nurseView && request.state === 'pending_approval' && !owner && <button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void perform(`/requests/${request.id}/cancel`, 'POST', 'Solicitarea a fost anulată.')}>Anulează solicitarea</button>}{!nurseView && canCancelChain && <button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void perform(`/requests/${request.id}/cancel`, 'POST', 'Solicitarea a fost anulată.')}>Anulează solicitarea</button>}{!nurseView && request.state === 'awaiting_owner' && request.proposer_employee_id === employeeId && <button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void perform(`/proposals/${request.id}/withdraw`, 'POST', 'Propunerea a fost retrasă.')}>Retrage propunerea</button>}</div></article>
}

function ShiftTile({ date, code, name, start, end }: { date: string; code: string; name: string; start: string; end: string }) {
  const parsed = new Date(`${date}T12:00:00`)
  const night = code.includes('night') || Number(start.slice(0, 2)) >= 19
  const afternoon = !night && Number(start.slice(0, 2)) >= 15
  const PeriodIcon = night ? Moon : afternoon ? Sunset : Sun
  return <div className={`marketplace-shift-tile ${night ? 'shift-night' : afternoon ? 'shift-afternoon' : 'shift-morning'}`}><div className="marketplace-date-tile"><strong>{parsed.toLocaleDateString('ro-RO', { day: 'numeric' })}</strong><span>{parsed.toLocaleDateString('ro-RO', { month: 'short' }).replace('.', '').toUpperCase()}</span><PeriodIcon aria-hidden="true" size={16}/></div><div><strong>{name}</strong><span>{start.slice(0, 5)}–{end.slice(0, 5)}</span></div></div>
}

function MarketplaceEmpty({ title, detail }: { title: string; detail: string }) {
  return <div className="marketplace-empty"><svg viewBox="0 0 96 72" aria-hidden="true"><rect x="22" y="14" width="52" height="46" rx="8" fill="var(--color-selection)" stroke="var(--color-accent-primary)"/><path d="M22 27h52M34 9v11M62 9v11" stroke="var(--color-accent-primary)" strokeWidth="4" strokeLinecap="round"/><circle cx="48" cy="43" r="10" fill="var(--color-brand-decoration)"/><path d="m44 43 3 3 6-7" fill="none" stroke="var(--color-text-primary)" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round"/></svg><strong>{title}</strong><span>{detail}</span></div>
}
