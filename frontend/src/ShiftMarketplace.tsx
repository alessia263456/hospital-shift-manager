import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from 'react'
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
type HistoryItem = { kind: 'offer'; offer: Offer; date: string } | { kind: 'request'; request: Request; date: string } | { kind: 'replacement'; offer: ReplacementOffer; date: string }
type ReplacementOverview = { id: number; absence_id: number; absence_assignment_id: number; assignment_id: number; roster_date: string; shift_starts_at: string; status: string; version: number; current_position: number; current_offer: ReplacementOffer | null; offers: ReplacementOffer[]; absent_employee_name: string | null; shift_name: string | null; starts_local: string | null; ends_local: string | null }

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

export default function ShiftMarketplace({ user, replacementFocus = null, onReplacementFocusHandled }: { user: User; replacementFocus?: { absenceId: number; assignmentId: number } | null; onReplacementFocusHandled?: () => void }) {
  const nurse = user.role === 'head_nurse'
  const [tab, setTab] = useState(nurse ? 'replacements' : 'offers')
  const [month, setMonth] = useState(monthNow())
  const [shifts, setShifts] = useState<Shift[]>([])
  const [offers, setOffers] = useState<Offer[]>([])
  const [myOffers, setMyOffers] = useState<Offer[]>([])
  const [replacementOffers, setReplacementOffers] = useState<ReplacementOffer[]>([])
  const [replacementOverview, setReplacementOverview] = useState<ReplacementOverview[]>([])
  const [localReplacementFocus, setLocalReplacementFocus] = useState<{ absenceId: number; assignmentId: number } | null>(null)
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
      const [requestData, offerData, ownOfferData, replacementOfferData, replacementData] = await Promise.all([listing, nurse ? Promise.resolve([] as Offer[]) : api<Offer[]>('/offers'), nurse ? Promise.resolve([] as Offer[]) : api<Offer[]>('/offers/mine'), nurse ? Promise.resolve([] as ReplacementOffer[]) : api<ReplacementOffer[]>('/api/replacement-offers/mine'), nurse ? api<ReplacementOverview[]>('/api/replacement-searches/overview') : Promise.resolve([] as ReplacementOverview[])])
      if (version !== refreshVersion.current) return
      setShifts(shiftData); setRequests(requestData); setOffers([...offerData].sort((a, b) => a.date.localeCompare(b.date) || a.starts_local.localeCompare(b.starts_local) || a.id.localeCompare(b.id))); setMyOffers(ownOfferData); setReplacementOffers(replacementOfferData); setReplacementOverview(replacementData); setEligibleByOffer({}); setOwnedByOffer({}); setChainsByOffer({}); setReciprocal({}); setError('')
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
      ...replacementOffers.filter((offer) => offer.state !== 'offered').map((offer): HistoryItem => ({ kind: 'replacement', offer, date: offer.roster_date })),
    ].sort((a, b) => a.date.localeCompare(b.date) || String(a.kind === 'request' ? a.request.id : a.offer.id).localeCompare(String(b.kind === 'request' ? b.request.id : b.offer.id)))
  }, [myOffers, replacementOffers, requests])
  const title = 'Schimburi de ture'
  const needsEmployeeResponse = (request: Request) => {
    const mine = request.participants.find((participant) => participant.employee_id === user.employeeId)
    return request.state === 'awaiting_owner' && request.owner_employee_id === user.employeeId
      || ['awaiting_recipient', 'awaiting_participants'].includes(request.state) && mine?.consent === 'pending'
      || request.state === 'pending_approval' && request.owner_employee_id !== user.employeeId
  }
  const responseRequests = requests.filter(needsEmployeeResponse)
  const pendingReplacementOffers = replacementOffers.filter((offer) => offer.state === 'offered')
  const orderedHistory = [...myHistory].sort((a, b) => {
    const aNeedsResponse = (a.kind === 'request' && needsEmployeeResponse(a.request)) || (a.kind === 'replacement' && a.offer.state === 'offered')
    const bNeedsResponse = (b.kind === 'request' && needsEmployeeResponse(b.request)) || (b.kind === 'replacement' && b.offer.state === 'offered')
    return Number(bNeedsResponse) - Number(aNeedsResponse) || a.date.localeCompare(b.date)
  })
  async function respondReplacement(offer: ReplacementOffer, decision: 'accept' | 'decline') {
    setSaving(true); setError(''); setNotice('')
    try { await api(`/api/replacement-offers/${offer.id}/respond`, 'POST', { decision }); await refresh(); setNotice(decision === 'accept' ? 'Ai acceptat oferta. Tura așteaptă decizia asistentei șefe.' : 'Ai refuzat oferta. Căutarea continuă cu următorul candidat.') }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Răspunsul nu a putut fi salvat.'); await refresh() }
    finally { setSaving(false) }
  }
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
    {!nurse && <div className="marketplace-tabs" role="tablist" aria-label="Schimburi"><button role="tab" aria-selected={tab === 'offers'} onClick={() => setTab('offers')}>Oferte <span>{offers.length}</span></button><button role="tab" aria-selected={tab === 'requests'} onClick={() => setTab('requests')}>Schimburile mele <span>{requests.length + replacementOffers.filter((offer) => offer.state !== 'offered').length}</span></button></div>}
    {nurse && <div className="marketplace-tabs nurse-marketplace-tabs" role="tablist" aria-label="Schimburi"><button role="tab" aria-selected={tab === 'replacements'} onClick={() => setTab('replacements')}>Înlocuiri</button><button role="tab" aria-selected={tab === 'review'} onClick={() => setTab('review')}>Aprobări <span>{requests.filter((request) => request.state === 'pending_approval').length + replacementOverview.filter((chain) => chain.status === 'awaiting_head_nurse').length}</span></button><button role="tab" aria-selected={tab === 'history'} onClick={() => setTab('history')}>Istoric</button></div>}
    {nurse && tab === 'replacements' && <AbsenceReplacementPanel replacementFocus={replacementFocus ?? localReplacementFocus} onFocusHandled={() => { onReplacementFocusHandled?.(); setLocalReplacementFocus(null) }} overview={replacementOverview} overviewReady={!busy} onOverviewRefresh={refresh}/>}
    {error && <div className="marketplace-alert marketplace-error" role="alert"><strong>Nu s-a putut finaliza.</strong> {error} <button type="button" onClick={() => void refresh()}>Reîncarcă</button></div>}
    {notice && <div className="marketplace-alert" role="status">{notice}</div>}
    {busy ? <div className="staff-state" aria-live="polite"><span className="spinner"/> Se încarcă schimburile…</div> : null}
    {!busy && tab === 'offers' && !nurse && responseRequests.length + pendingReplacementOffers.length > 0 && <section className="marketplace-needs-response"><header><h2>Necesită răspuns</h2><span>{responseRequests.length + pendingReplacementOffers.length} {responseRequests.length + pendingReplacementOffers.length === 1 ? 'solicitare în așteptare' : 'solicitări în așteptare'}</span></header>{responseRequests.map((request) => <RequestSummary key={request.id} request={request} employeeId={user.employeeId} onOpen={() => setEmployeeRequestId(request.id)} needsResponse actions={<RequestActions request={request} employeeId={user.employeeId} saving={saving} act={act}/>}/>)}{pendingReplacementOffers.map((offer) => <ReplacementOfferCard key={`replacement-${offer.id}`} offer={offer} onRespond={respondReplacement} saving={saving}/>)}</section>}
    {!busy && tab === 'offers' && !nurse && (activeOffers.length ? <div className="marketplace-grid">{activeOffers.map((offer) => { const choices = eligibleByOffer[offer.id] ?? []; const monthOwned = ownedByOffer[offer.id] ?? []; const searched = Object.hasOwn(ownedByOffer, offer.id); return <article className="marketplace-card" key={offer.id}><div className="marketplace-card-top"><span className="marketplace-kind">{kindLabels[offer.kind]}</span><span className="marketplace-owner">{offer.owner.name}</span></div><ShiftTile date={offer.date} code={offer.shift_code} name={offer.shift_name} start={offer.starts_local} end={offer.ends_local}/>{offerErrors[offer.id] && <p className="marketplace-error marketplace-offer-error" role="alert">{offerErrors[offer.id]}</p>}{offer.kind === 'open_swap' ? <button className="staff-button staff-button-primary" disabled={saving || searchingOffer === offer.id} onClick={() => void findExchange(offer)}>{searchingOffer === offer.id ? 'Se caută ture eligibile…' : 'Caută o tură de schimb'}</button> : <button className="staff-button staff-button-primary" disabled={saving} onClick={() => void propose(offer)}>Propune preluarea</button>}{offer.kind === 'open_swap' && choices.length > 0 && <><label className="marketplace-field">Tura oferită în schimb<select value={reciprocal[offer.id] ?? ''} onChange={(event) => { setOfferErrors((current) => ({ ...current, [offer.id]: '' })); setReciprocal({ ...reciprocal, [offer.id]: event.target.value }) }}><option value="">Alege o tură eligibilă</option>{monthOwned.filter(({ shift, placeId }) => choices.includes(`${shift.id}|${placeId}`)).map(({ shift, placeId }) => <option value={`${shift.id}|${placeId}`} key={`${shift.id}|${placeId}`}>{localShift(shift)}</option>)}</select></label><button className="staff-button staff-button-secondary" disabled={saving || !reciprocal[offer.id]} onClick={() => void propose(offer)}>Propune preluarea</button></>}{searched && offer.kind === 'open_swap' && choices.length === 0 && (chainsByOffer[offer.id] ?? []).map((chain, index) => <section className="marketplace-chain-option" key={index}><h3>Alternativa {index + 1} · 3 participanți</h3><p>{chain.explanation}</p>{chain.legs.map((leg) => <div className="marketplace-chain-leg" key={`${leg.occurrence_id}:${leg.place_id}`}><strong>{employeeName(leg.from_employee_id, shifts)} oferă</strong> {requestShift(leg)} <span aria-hidden="true">→</span> <strong>{employeeName(leg.to_employee_id, shifts)} primește</strong></div>)}<button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void proposeChain(offer, chain.legs)}>Propune acest schimb în lanț</button></section>)}</article> })}</div> : <MarketplaceEmpty title="Nu sunt oferte disponibile" detail="Ofertele colegilor vor apărea aici când sunt publicate." />)}
    {!busy && !nurse && tab === 'requests' && <div className="marketplace-list">{orderedHistory.map((item) => item.kind === 'request' ? <RequestSummary key={`request-${item.request.id}`} request={item.request} employeeId={user.employeeId} onOpen={() => setEmployeeRequestId(item.request.id)} needsResponse={needsEmployeeResponse(item.request)} actions={needsEmployeeResponse(item.request) ? <RequestActions request={item.request} employeeId={user.employeeId} saving={saving} act={act}/> : undefined}/> : item.kind === 'replacement' ? <ReplacementOfferCard key={`replacement-${item.offer.id}`} offer={item.offer} history saving={saving} onRespond={respondReplacement}/> : <article className="marketplace-offer-row" key={`offer-${item.offer.id}`}><span className="marketplace-kind">{kindLabels[item.offer.kind]}</span><ShiftTile date={item.offer.date} code={item.offer.shift_code} name={item.offer.shift_name} start={item.offer.starts_local} end={item.offer.ends_local}/><span className="marketplace-summary-people">{item.offer.owner.name}</span><span className={`marketplace-status status-${item.offer.state}`}>{item.offer.state === 'open' ? 'Publicată' : item.offer.state === 'cancelled' ? 'Anulată' : item.offer.state === 'expired' ? 'Expirată' : 'Închisă'}</span>{item.offer.state === 'open' ? <button className="staff-button staff-button-secondary" disabled={saving} onClick={() => void act(`/offers/${item.offer.id}/cancel`, 'POST', 'Oferta a fost anulată.')}>Anulează oferta</button> : <span aria-hidden="true"/>}</article>)}</div>}
    {!busy && nurse && tab === 'review' && <div className="marketplace-review-layout"><div className="marketplace-review-list">{requests.filter((request) => request.state === 'pending_approval').map((request) => <button className="marketplace-review-item" aria-pressed={selectedRequestId === request.id} key={request.id} onClick={() => setSelectedRequestId(request.id)}><span className="marketplace-kind">{kindLabels[request.kind]}</span><strong>{request.kind === 'chain_swap' ? 'Schimb în lanț · 3 participanți' : `Schimb cu ${request.participants.find((participant) => participant.employee_id !== request.owner_employee_id)?.name ?? 'coleg'}`}</strong><small>{request.participants.length} participanți · Așteaptă aprobarea</small></button>)}{replacementOverview.filter((chain) => chain.status === 'awaiting_head_nurse').map((chain) => <button className="marketplace-review-item replacement-approval-item" key={`replacement-${chain.id}`} onClick={() => { setLocalReplacementFocus({ absenceId: chain.absence_id, assignmentId: chain.assignment_id }); setTab('replacements') }}><span className="marketplace-kind">Înlocuire de urgență</span><strong>{chain.absent_employee_name ?? 'Angajat'} · {chain.shift_name ?? 'Tură'}</strong><small>{new Date(`${chain.roster_date}T12:00:00`).toLocaleDateString('ro-RO', { day: 'numeric', month: 'long' })} · {chain.current_offer?.candidate_name ?? 'Candidat'} · Așteaptă decizia ta</small><span className="replacement-review-link">Revizuiește aprobarea →</span></button>)}</div>{requests.find((request) => request.id === selectedRequestId && request.state === 'pending_approval') ? <RequestCard request={requests.find((request) => request.id === selectedRequestId)!} nurse employeeId={null} nurseView saving={saving} act={act}/> : replacementOverview.some((chain) => chain.status === 'awaiting_head_nurse') ? <div className="staff-state"><strong>Decizii de înlocuire în așteptare</strong><span>Alege o decizie din listă pentru a o revizui.</span></div> : <div className="staff-state"><strong>Nu sunt solicitări de aprobat</strong><span>Solicitările complete apar aici.</span></div>}</div>}
    {!busy && nurse && tab === 'history' && <div className="marketplace-history"><div className="marketplace-history-filters"><MarketplaceDateFilter label="De la" value={historyFrom} onChange={setHistoryFrom}/><MarketplaceDateFilter label="Până la" value={historyTo} onChange={setHistoryTo}/></div><div className="marketplace-review-layout"><div className="marketplace-review-list">{requests.filter((request) => { const date = request.legs.map((leg) => leg.date).sort()[0] ?? request.deadline_at.slice(0, 10); return request.state !== 'pending_approval' && (!historyFrom || date >= historyFrom) && (!historyTo || date <= historyTo) }).map((request) => <button className="marketplace-review-item" aria-pressed={selectedHistoryId === request.id} key={request.id} onClick={() => setSelectedHistoryId(request.id)}><span className="marketplace-kind">{kindLabels[request.kind]}</span><strong>{request.kind === 'chain_swap' ? 'Schimb în lanț · 3 participanți' : request.participants.map((participant) => participant.name ?? 'Colegul').join(' ↔ ')}</strong><small>{request.legs[0] ? requestShift(request.legs[0]) : request.deadline_at.slice(0, 10)} · {stateLabels[request.state] ?? request.state}</small></button>)}</div>{requests.find((request) => request.id === selectedHistoryId && request.state !== 'pending_approval') ? <RequestCard request={requests.find((request) => request.id === selectedHistoryId)!} nurse nurseView employeeId={user.employeeId} saving={saving} act={act}/> : <div className="staff-state"><strong>Alege o solicitare din istoric</strong><span>Detaliile complete vor apărea aici.</span></div>}</div></div>}
    {!nurse && employeeRequestId && requests.find((request) => request.id === employeeRequestId) && <div className="staff-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setEmployeeRequestId(null) }}><section className="staff-dialog staff-dialog-wide marketplace-request-dialog" role="dialog" aria-modal="true" aria-labelledby="request-detail-title"><header><h2 id="request-detail-title">Detaliile solicitării</h2><button className="staff-button staff-button-quiet" type="button" onClick={() => setEmployeeRequestId(null)} aria-label="Închide">×</button></header><RequestCard request={requests.find((request) => request.id === employeeRequestId)!} nurse={false} employeeId={user.employeeId} saving={saving} act={act}/></section></div>}
    {!busy && ((!nurse && tab === 'requests' && myHistory.length === 0) || (nurse && tab === 'history' && !requests.some((request) => request.state !== 'pending_approval'))) && <MarketplaceEmpty title={nurse ? 'Nu există solicitări în istoric' : 'Nu ai solicitări'} detail="Solicitările și ofertele vor apărea aici după ce sunt trimise."/>}
    {showCreate && <div className="staff-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setShowCreate(false) }}><section className="staff-dialog marketplace-dialog" role="dialog" aria-modal="true" aria-labelledby="create-title"><header><div><h2 id="create-title">Solicitare nouă</h2></div><button className="staff-button staff-button-quiet" type="button" onClick={() => setShowCreate(false)} aria-label="Închide">×</button></header><form onSubmit={(event) => void createOffer(event)}><label className="marketplace-field">Tipul solicitării<select value={createKind} onChange={(event) => { setFormError(''); setCreateKind(event.target.value) }}><option value="open_swap">Schimb deschis</option><option value="named_swap">Schimb cu un coleg</option></select></label><p className="staff-help">{createKind === 'named_swap' ? 'Colegul ales trebuie să accepte înainte ca solicitarea să ajungă la Asistenta șefă.' : 'Un coleg eligibil poate propune o tură reciprocă.'}</p><label className="marketplace-field">Luna graficului<input type="month" value={month} onChange={(event) => { setFormError(''); setBusy(true); setSelectedShift(''); setSecondShift(''); setSelectedColleague(''); setMonth(event.target.value) }}/></label><label className="marketplace-field">Tura ta<select required value={selectedShift} onChange={(event) => { setFormError(''); setSelectedShift(event.target.value) }}><option value="">Alege o tură publicată</option>{owned.map(({ shift, placeId }) => <option value={`${shift.id}|${placeId}`} key={`${shift.id}|${placeId}`}>{localShift(shift)}</option>)}</select></label>{createKind === 'named_swap' && <label className="marketplace-field">Colegul<select required value={selectedColleague} onChange={(event) => { setFormError(''); setSelectedColleague(event.target.value); setSecondShift('') }}><option value="">Alege un coleg</option>{[...new Map(allSlots.filter((slot) => slot.employeeId !== user.employeeId && slot.shift.roster_date.slice(0, 7) === month).map((slot) => [slot.employeeId, slot])).values()].map((slot) => <option value={String(slot.employeeId)} key={slot.employeeId}>{slot.name ?? 'Colegul'}</option>)}</select></label>}{createKind === 'named_swap' && selectedColleague && <label className="marketplace-field">Tura colegului<select required value={secondShift} onChange={(event) => { setFormError(''); setSecondShift(event.target.value) }}><option value="">Alege o tură eligibilă</option>{allSlots.filter((slot) => String(slot.employeeId) === selectedColleague && slot.shift.roster_date.slice(0, 7) === month).map((slot) => <option value={`${slot.shift.id}|${slot.placeId}`} key={`${slot.shift.id}|${slot.placeId}`}>{localShift(slot.shift)} · {slot.shift.shift_name}, {slot.shift.starts_local.slice(0, 5)}–{slot.shift.ends_local.slice(0, 5)}</option>)}</select></label>}{!owned.length && <p className="staff-help">Nu ai ture publicate disponibile în această lună.</p>}{formError && <div className="marketplace-alert marketplace-error" role="alert"><strong>Nu s-a putut finaliza.</strong> {formError} <button type="button" onClick={() => void refresh()}>Reîncarcă</button></div>}<footer><button className="staff-button staff-button-secondary" type="button" onClick={() => setShowCreate(false)}>Anulează</button><button className="staff-button staff-button-primary" type="submit" disabled={saving || !owned.length || createKind === 'named_swap' && (!selectedColleague || !secondShift)}>{createKind === 'open_swap' ? 'Publică oferta' : 'Trimite solicitarea'}</button></footer></form></section></div>}
  </section>
}

type ClassifiedAbsenceDay = { id: number; date: string; classification: 'CO' | 'CM' | 'E' | 'Ab.'; version: number; status: string }
type ClassifiedAbsenceAssignment = { absence_assignment_id: number; assignment_id: number; monthly_roster_id: number; roster_version: number; occurrence_id: number; place_id: string; roster_date: string; original_employee_id: number; effective_employee_id: number | null; assignment_history_id: number | null; replacement_not_needed: boolean; replacement_decided_by_user_id: number | null; replacement_decided_at: string | null; version: number }
type ClassifiedAbsence = { id: number; version: number; employee_id: number; classification: string | null; start_date: string; end_date: string; status: string; days: ClassifiedAbsenceDay[]; assignments: ClassifiedAbsenceAssignment[] }
type AbsencePreview = { employee: { id: number; name: string }; start_date: string; end_date: string; preview_version: string; affected_assignments: { assignment_id: number; monthly_roster_id: number; roster_version: number; occurrence_id: number; place_id: string; roster_date: string; starts_at: string; ends_at: string }[] }
type ReplacementCandidate = { employee_id: number; name: string; monthly_scheduled_hours: number }
type ReplacementOffer = { id: number; chain_id: number; candidate_employee_id: number; candidate_name: string | null; position: number; state: string; offered_at: string | null; deadline_at: string | null; version: number; roster_date: string; absent_employee_name: string | null; shift_name: string | null; starts_local: string | null; ends_local: string | null }
type ReplacementChain = ReplacementOverview
type AbsenceEmployee = { id: number; name: string; professional_role?: { name: string } }
type AbsenceShift = { id: number; roster_date: string; shift_code: string; starts_local: string; ends_local: string; staffing_requirements: { id: number; role_name: string; required_count: number; places: { id: number; number: number }[] }[] }
type AbsenceRosterAssignment = { assignment_id: number; monthly_roster_id: number; occurrence_id: number; place_id: string; effective_employee_id: number | null; is_overage: boolean }
type AbsenceRoster = { assignments: AbsenceRosterAssignment[] }
const absenceClasses = ['CO', 'CM', 'E', 'Ab.'] as const
const absenceClassLabel: Record<string, string> = { CO: 'Concediu de odihnă', CM: 'Concediu medical', E: 'Eveniment', 'Ab.': 'Absență raportată' }
const absenceShiftLabels: Record<string, string> = { weekday_morning: 'Tură de dimineață', weekday_afternoon: 'Tură de după-amiază', weekday_night: 'Tură de noapte', weekend_morning: 'Tură de zi în weekend', weekend_night: 'Tură de noapte în weekend' }
const chainStatusLabels: Record<string, string> = { offered: 'Așteaptă răspunsul candidatului', awaiting_head_nurse: 'Așteaptă decizia ta', filled: 'Rezolvată', exhausted: 'Candidați epuizați' }
const formatAbsenceDate = (date: string, options: Intl.DateTimeFormatOptions = { day: 'numeric', month: 'long', year: 'numeric' }) => new Intl.DateTimeFormat('ro-RO', { ...options, timeZone: 'Europe/Bucharest' }).format(new Date(`${date}T12:00:00+02:00`))
const absenceRange = (start: string, end: string) => start === end ? formatAbsenceDate(start) : `${formatAbsenceDate(start)} – ${formatAbsenceDate(end)}`
const replacementOfferLabels: Record<string, string> = { offered: 'Așteaptă răspunsul candidatului', accepted: 'Așteaptă decizia ta', declined: 'Oferta a fost refuzată', expired: 'Oferta a expirat', invalid: 'Candidatul nu mai este eligibil', approved: 'Rezolvată', rejected: 'Oferta a fost respinsă' }

function AbsenceReplacementPanel({ replacementFocus, onFocusHandled, overview, overviewReady, onOverviewRefresh }: { replacementFocus: { absenceId: number; assignmentId: number } | null; onFocusHandled?: () => void; overview: ReplacementOverview[]; overviewReady: boolean; onOverviewRefresh: () => Promise<void> }) {
  const [month, setMonth] = useState('')
  const [absences, setAbsences] = useState<ClassifiedAbsence[]>([])
  const [employees, setEmployees] = useState<AbsenceEmployee[]>([])
  const [shifts, setShifts] = useState<AbsenceShift[]>([])
  const [rosterAssignments, setRosterAssignments] = useState<AbsenceRosterAssignment[]>([])
  const [chains, setChains] = useState<Record<number, ReplacementChain[]>>({})
  const [expanded, setExpanded] = useState<number[]>([])
  const [menu, setMenu] = useState<number | null>(null)
  const [modal, setModal] = useState<'register' | 'manage' | 'candidates' | 'search' | 'approval' | null>(null)
  const [activeReviewChain, setActiveReviewChain] = useState<ReplacementOverview | null>(null)
  const [activeAbsenceId, setActiveAbsenceId] = useState<number | null>(null)
  const [activeAssignmentId, setActiveAssignmentId] = useState<number | null>(null)
  const [employeeId, setEmployeeId] = useState('')
  const [startDate, setStartDate] = useState('')
  const [endDate, setEndDate] = useState('')
  const [classification, setClassification] = useState<(typeof absenceClasses)[number]>('CM')
  const [preview, setPreview] = useState<AbsencePreview | null>(null)
  const [drafts, setDrafts] = useState<Record<number, string>>({})
  const [candidates, setCandidates] = useState<Record<number, ReplacementCandidate[]>>({})
  const [candidateOrder, setCandidateOrder] = useState<Record<number, number[]>>({})
  const [absenceLinkByAssignment, setAbsenceLinkByAssignment] = useState<Record<number, number>>({})
  const [selected, setSelected] = useState<number[]>([])
  const [cancelTargets, setCancelTargets] = useState<string[]>([])
  const [busy, setBusy] = useState(false)
  const [loading, setLoading] = useState(true)
  const [modalLoading, setModalLoading] = useState(false)
  const [error, setError] = useState('')
  const [modalError, setModalError] = useState('')
  const [notice, setNotice] = useState('')
  const [confirmCancel, setConfirmCancel] = useState(false)
  const dialogRef = useRef<HTMLElement>(null)

  const reload = useCallback(async () => {
    try {
      const [groups, directory] = await Promise.all([api<ClassifiedAbsence[]>('/api/absences'), api<AbsenceEmployee[]>('/api/employees')])
      const ordered = groups.map((absence) => ({ ...absence, assignments: [...absence.assignments].sort((a, b) => a.roster_date.localeCompare(b.roster_date) || a.occurrence_id - b.occurrence_id || a.assignment_id - b.assignment_id) }))
      const rosterMonths = [...new Set(ordered.flatMap((absence) => absence.assignments.map((assignment) => assignment.roster_date.slice(0, 7))))]
      const monthData = await Promise.all(rosterMonths.map(async (rosterMonth) => {
        const [monthShifts, roster] = await Promise.all([api<AbsenceShift[]>(`/api/shifts?month=${rosterMonth}`), api<AbsenceRoster>(`/api/rosters?month=${rosterMonth}`)])
        return { shifts: monthShifts, assignments: roster.assignments }
      }))
      const entries = await Promise.all(ordered.map(async (absence) => [absence.id, await api<ReplacementChain[]>(`/api/replacement-searches?absence_id=${absence.id}`)] as const))
      setAbsences(ordered); setEmployees(directory); setShifts(monthData.flatMap((item) => item.shifts)); setRosterAssignments(monthData.flatMap((item) => item.assignments)); setChains(Object.fromEntries(entries)); setError('')
    } catch (reason) {
      const message = reason instanceof Error ? reason.message : 'Absențele nu au putut fi încărcate.'
      setError(message)
      throw reason
    } finally { setLoading(false) }
  }, [])
  useEffect(() => {
    let mounted = true
    const task = window.setTimeout(() => { if (mounted) void reload().catch(() => undefined) }, 0)
    return () => { mounted = false; window.clearTimeout(task) }
  }, [reload])
  useEffect(() => {
    if (!replacementFocus || loading || !overviewReady) return
    const chain = overview.find((item) => item.absence_id === replacementFocus.absenceId && item.assignment_id === replacementFocus.assignmentId) ?? null
    if (chain) window.setTimeout(() => { setActiveReviewChain(chain); setModal('approval'); onFocusHandled?.() }, 0)
    else onFocusHandled?.()
  }, [replacementFocus, loading, overview, overviewReady, onFocusHandled])
  useEffect(() => {
    if (!modal) return
    const onKey = (event: KeyboardEvent) => { if (event.key === 'Escape' && !busy) closeModal() }
    window.addEventListener('keydown', onKey); return () => window.removeEventListener('keydown', onKey)
  }, [modal, busy])
  useEffect(() => { if (modal) dialogRef.current?.querySelector<HTMLElement>('.absence-dialog-close')?.focus() }, [modal])
  const activeAbsence = absences.find((absence) => absence.id === activeAbsenceId) ?? null
  const activeAssignment = activeAbsence?.assignments.find((assignment) => assignment.assignment_id === activeAssignmentId) ?? null
  const manager = activeAbsence
  function closeModal() { setModal(null); setModalError(''); setConfirmCancel(false) }
  function shiftFor(assignment: ClassifiedAbsenceAssignment) { return shifts.find((shift) => shift.id === assignment.occurrence_id) }
  function coverage(assignment: ClassifiedAbsenceAssignment, subtractAbsent = false) {
    const shift = shiftFor(assignment); const req = shift?.staffing_requirements.find((item) => item.places.some((place) => String(place.id) === assignment.place_id))
    if (!shift || !req) return null
    const placeIds = new Set(req.places.map((place) => String(place.id)))
    const count = rosterAssignments.filter((row) => row.occurrence_id === shift.id && placeIds.has(String(row.place_id)) && row.effective_employee_id !== null).length - (subtractAbsent && assignment.effective_employee_id !== null ? 1 : 0)
    return { count: Math.max(0, count), required: req.required_count, enough: Math.max(0, count) >= req.required_count, role: req.role_name }
  }
  function shiftText(assignment: ClassifiedAbsenceAssignment) {
    const shift = shiftFor(assignment); return `${formatAbsenceDate(assignment.roster_date, { weekday: 'long', day: 'numeric', month: 'long' })} · ${shift ? `${absenceShiftLabels[shift.shift_code] ?? shift.shift_code}, ${shift.starts_local.slice(0, 5)}–${shift.ends_local.slice(0, 5)}` : 'Tură publicată'}`
  }
  async function previewAbsence() {
    setModalLoading(true); setModalError('')
    try {
      const result = await api<AbsencePreview>(`/api/absences/preview?employee_id=${employeeId}&start_date=${startDate}&end_date=${endDate}`)
      const rosterMonths = [...new Set(result.affected_assignments.map((assignment) => assignment.roster_date.slice(0, 7)))]
      const monthData = await Promise.all(rosterMonths.map(async (rosterMonth) => {
        const [monthShifts, roster] = await Promise.all([api<AbsenceShift[]>(`/api/shifts?month=${rosterMonth}`), api<AbsenceRoster>(`/api/rosters?month=${rosterMonth}`)])
        return { shifts: monthShifts, assignments: roster.assignments }
      }))
      setShifts((current) => [...new Map([...current, ...monthData.flatMap((item) => item.shifts)].map((shift) => [shift.id, shift])).values()])
      setRosterAssignments((current) => [...new Map([...current, ...monthData.flatMap((item) => item.assignments)].map((assignment) => [assignment.assignment_id, assignment])).values()])
      setPreview(result)
    }
    catch (reason) { setModalError(reason instanceof Error ? reason.message : 'Previzualizarea nu a putut fi încărcată.') }
    finally { setModalLoading(false) }
  }
  async function saveAbsence() {
    if (!preview) return; setBusy(true); setModalError('')
    try {
      const created = await api<ClassifiedAbsence>('/api/absences', 'POST', { employee_id: Number(employeeId), classification, start_date: startDate, end_date: endDate, preview_version: preview.preview_version })
      setExpanded((current) => [...new Set([...current, created.id])]); setModal(null); setPreview(null); setNotice('Absența a fost înregistrată. Alege individual turele pentru care soliciți înlocuitor.')
      await reload()
    } catch (reason) { setModalError(reason instanceof Error ? reason.message : 'Absența nu a putut fi înregistrată.') }
    finally { setBusy(false) }
  }
  async function openCandidates(absence: ClassifiedAbsence, assignment: ClassifiedAbsenceAssignment) {
    setActiveAbsenceId(absence.id); setActiveAssignmentId(assignment.assignment_id); setModal('candidates'); setModalLoading(true); setModalError('')
    try {
      const result = await api<{ absence_version: number; assignments: { absence_assignment_id: number; assignment_id: number; candidates: ReplacementCandidate[] }[] }>(`/api/absences/${absence.id}/replacement-candidates`)
      const cs: Record<number, ReplacementCandidate[]> = {}; const order: Record<number, number[]> = {}; const links: Record<number, number> = {}
      result.assignments.forEach((row) => { cs[row.assignment_id] = row.candidates; order[row.assignment_id] = row.candidates.map((candidate) => candidate.employee_id); links[row.assignment_id] = row.absence_assignment_id })
      setCandidates((current) => ({ ...current, ...cs })); setCandidateOrder((current) => ({ ...current, ...order })); setAbsenceLinkByAssignment((current) => ({ ...current, ...links }))
    } catch (reason) { setModalError(reason instanceof Error ? reason.message : 'Candidații nu au putut fi încărcați.') }
    finally { setModalLoading(false) }
  }
  function moveCandidate(id: number, position: number, direction: -1 | 1) {
    setCandidateOrder((current) => { const order = [...(current[id] ?? [])]; const to = position + direction; if (to < 0 || to >= order.length) return current; [order[position], order[to]] = [order[to], order[position]]; return { ...current, [id]: order } })
  }
  async function launch(absence: ClassifiedAbsence, assignments: ClassifiedAbsenceAssignment[], bulk = false) {
    const searches = assignments.map((a) => ({ absence_assignment_id: absenceLinkByAssignment[a.assignment_id], candidate_employee_ids: candidateOrder[a.assignment_id] ?? [] }))
    if (searches.some((item) => !item.absence_assignment_id || !item.candidate_employee_ids.length)) { setModalError('Alege candidați eligibili pentru fiecare tură selectată.'); return }
    setBusy(true); setModalError('')
    try { await api(`/api/absences/${absence.id}/replacement-searches`, 'POST', { expected_version: absence.version, searches }); await reload(); setSelected((current) => current.filter((id) => !assignments.some((a) => a.assignment_id === id))); closeModal(); setNotice(bulk || assignments.length > 1 ? 'Căutările selectate au fost lansate.' : 'Căutarea de înlocuitor a fost lansată.') }
    catch (reason) { setModalError(reason instanceof Error ? reason.message : 'Căutarea nu a putut fi lansată.') }
    finally { setBusy(false) }
  }
  async function setReplacementDecision(absence: ClassifiedAbsence, assignment: ClassifiedAbsenceAssignment, decision: 'not_needed' | 'search') {
    setBusy(true); setModalError('')
    try {
      const updated = await api<ClassifiedAbsence>(`/api/absences/${absence.id}/assignments/${assignment.absence_assignment_id}/replacement-decision`, 'POST', { expected_version: absence.version, decision })
      setAbsences((current) => current.map((item) => item.id === updated.id ? updated : item))
      if (decision === 'not_needed') setSelected((current) => current.filter((id) => id !== assignment.assignment_id))
      setNotice(decision === 'not_needed' ? 'Decizia „Nu necesită înlocuire” a fost salvată.' : 'Decizia a fost schimbată. Poți căuta un înlocuitor.')
      await onOverviewRefresh()
    } catch (reason) { setModalError(reason instanceof Error ? reason.message : 'Decizia nu a putut fi salvată.') }
    finally { setBusy(false) }
  }
  async function openSearch(absence: ClassifiedAbsence, assignment: ClassifiedAbsenceAssignment) {
    setActiveAbsenceId(absence.id); setActiveAssignmentId(assignment.assignment_id); setModal('search'); setModalLoading(true); setModalError('')
    try { const result = await api<ReplacementChain[]>(`/api/replacement-searches?absence_id=${absence.id}`); setChains((current) => ({ ...current, [absence.id]: result })) }
    catch (reason) { setModalError(reason instanceof Error ? reason.message : 'Căutarea nu a putut fi încărcată.') }
    finally { setModalLoading(false) }
  }
  async function decide(offer: ReplacementOffer, decision: 'approve' | 'reject') {
    setBusy(true); setModalError('')
    try { await api(`/api/replacement-offers/${offer.id}/decision`, 'POST', { decision }); if (activeAbsence) { const result = await api<ReplacementChain[]>(`/api/replacement-searches?absence_id=${activeAbsence.id}`); setChains((current) => ({ ...current, [activeAbsence.id]: result })) } await reload(); const overviewNow = await api<ReplacementOverview[]>('/api/replacement-searches/overview'); setActiveReviewChain((current) => current ? overviewNow.find((chain) => chain.id === current.id) ?? { ...current, status: 'filled' } : current); await onOverviewRefresh(); setNotice(decision === 'approve' ? 'Înlocuitorul a fost aprobat.' : 'Oferta a fost respinsă; următorul candidat a fost contactat.') }
    catch (reason) { setModalError(reason instanceof Error ? reason.message : 'Decizia nu a putut fi salvată.') }
    finally { setBusy(false) }
  }
  async function saveDrafts() {
    if (!manager) return; const changes = manager.days.filter((day) => drafts[day.id] && drafts[day.id] !== day.classification).map((day) => ({ date: day.date, classification: drafts[day.id] }))
    if (!changes.length) { closeModal(); return }; setBusy(true); setModalError('')
    try { await api(`/api/absences/${manager.id}`, 'PATCH', { expected_version: manager.version, changes }); await reload(); closeModal(); setNotice('Clasificările au fost actualizate.') }
    catch (reason) { setModalError(reason instanceof Error ? reason.message : 'Clasificările nu au putut fi salvate.') }
    finally { setBusy(false) }
  }
  async function cancelDates() {
    if (!manager) return; setBusy(true); setModalError('')
    const dates = cancelTargets.length ? cancelTargets : manager.days.filter((day) => day.status === 'active').map((day) => day.date)
    try { await api(`/api/absences/${manager.id}/cancel`, 'POST', { expected_version: manager.version, dates }); await reload(); closeModal(); setCancelTargets([]); setNotice('Absența a fost anulată pentru datele modificabile. Turele nu sunt atribuite din nou automat.') }
    catch (reason) { setModalError(reason instanceof Error ? reason.message : 'Absența nu a putut fi anulată.') }
    finally { setBusy(false) }
  }
  const monthValues = [...new Set(absences.flatMap((absence) => absence.days.map((day) => day.date.slice(0, 7))))].sort().reverse()
  const months = monthValues.map((value) => ({ value, label: new Intl.DateTimeFormat('ro-RO', { month: 'long', year: 'numeric' }).format(new Date(`${value}-01T12:00:00`)) }))
  const active = absences.filter((absence) => absence.status === 'active' && (!month || absence.days.some((day) => day.date.startsWith(month)))).sort((a, b) => a.start_date.localeCompare(b.start_date) || a.employee_id - b.employee_id)

  return <section className="absence-workspace absence-workspace-redesigned" aria-labelledby="absence-heading">
    <header className="absence-workspace-heading"><h2 id="absence-heading">Absențe și înlocuiri</h2><label>Filtru de afișare<select aria-label="Filtru de afișare" value={month} onChange={(event) => setMonth(event.target.value)}><option value="">Toate lunile</option>{months.map((item) => <option value={item.value} key={item.value}>{item.label}</option>)}</select></label><button className="staff-button staff-button-primary" type="button" onClick={() => { setModal('register'); setPreview(null); setModalError('') }}>Înregistrează absență</button></header>
    {error && <p className="marketplace-alert marketplace-error" role="alert">{error}</p>}{notice && <p className="marketplace-alert" role="status">{notice}</p>}
    {loading ? <p className="staff-state" role="status">Se încarcă absențele…</p> : active.length === 0 ? <div className="absence-empty"><strong>{month ? 'Nu sunt absențe active pentru această lună' : 'Nu sunt absențe active'}</strong><span>Absențele înregistrate și turele afectate vor apărea aici.</span></div> : <div className="absence-case-list">{active.map((absence) => {
      const employee = employees.find((item) => item.id === absence.employee_id); const open = expanded.includes(absence.id); const allRows = absence.assignments; const visibleDays = absence.days.filter((day) => !month || day.date.startsWith(month)); const visibleDates = new Set(visibleDays.map((day) => day.date)); const rows = allRows.filter((assignment) => visibleDates.has(assignment.roster_date)); const chainList = chains[absence.id] ?? []; const days = [...visibleDates].sort(); const classes = [...new Set(visibleDays.map((day) => day.classification))].map((c) => absenceClassLabel[c] ?? c).join(' · '); const live = rows.filter((a) => chainList.some((c) => c.assignment_id === a.assignment_id && ['offered', 'awaiting_head_nurse'].includes(c.status))).length; const liveAll = allRows.filter((a) => chainList.some((c) => c.assignment_id === a.assignment_id && ['offered', 'awaiting_head_nurse'].includes(c.status))).length; const pendingDecision = chainList.find((c) => c.status === 'awaiting_head_nurse'); const allResolved = allRows.length > 0 && allRows.every((a) => a.effective_employee_id !== null || a.replacement_not_needed); const allNoReplacement = allRows.length > 0 && allRows.every((a) => a.replacement_not_needed); const overallStatus = allResolved && !allNoReplacement ? 'Rezolvată' : allNoReplacement ? 'Nu necesită înlocuire' : pendingDecision ? 'Așteaptă decizia ta' : liveAll ? 'Căutare în curs' : 'Necesită înlocuire'
      return <article className="absence-case-card absence-case-compact" data-absence-card data-absence-id={absence.id} key={absence.id}><header className="absence-card-header"><button className="absence-card-toggle" type="button" aria-label={`${open ? 'Restrânge' : 'Extinde'} absența ${employee?.name ?? ''}`} aria-expanded={open} onClick={() => setExpanded((current) => current.includes(absence.id) ? current.filter((id) => id !== absence.id) : [...current, absence.id])}><span className="absence-card-chevron" aria-hidden="true">{open ? '⌄' : '›'}</span><span className="absence-card-summary"><strong>{employee?.name ?? 'Angajat indisponibil'}</strong><span>{absenceRange(absence.start_date, absence.end_date)} · {classes}</span><small>{rows.length} {rows.length === 1 ? 'tură afectată' : 'ture afectate'} · {live} {live === 1 ? 'căutare activă' : 'căutări active'} <span className={`absence-status-badge ${overallStatus === 'Rezolvată' ? 'is-resolved' : ''}`}>{overallStatus}</span></small></span></button><button className="staff-button staff-button-quiet absence-menu-trigger" aria-label={`Opțiuni pentru absența ${employee?.name ?? ''}`} aria-expanded={menu === absence.id} onClick={() => setMenu(menu === absence.id ? null : absence.id)}>⋯</button>{pendingDecision && <button className="staff-button staff-button-primary absence-review-approval" type="button" onClick={() => { setActiveReviewChain(pendingDecision); setModal('approval') }}>Revizuiește aprobarea</button>}{menu === absence.id && <div className="absence-overflow-menu"><button type="button" onClick={() => { setActiveAbsenceId(absence.id); setDrafts({}); setMenu(null); setModal('manage') }}>Gestionează clasificările</button><button type="button" onClick={() => { setActiveAbsenceId(absence.id); setMenu(null); setModal('manage'); setConfirmCancel(true) }}>Anulează absența</button></div>}</header>
      {open && <div className="absence-expanded-days">{days.map((date) => { const affected = rows.filter((a) => a.roster_date === date); const dayClasses = [...new Set(absence.days.filter((d) => d.date === date).map((d) => absenceClassLabel[d.classification] ?? d.classification))].join(' · '); return <section className="absence-expanded-day" key={date}><h3>{formatAbsenceDate(date, { weekday: 'long', day: 'numeric', month: 'long' })}</h3>{!affected.length ? <p className="absence-no-shift">Fără tură programată · {dayClasses}</p> : affected.map((assignment) => { const info = coverage(assignment); const chain = chainList.filter((item) => item.assignment_id === assignment.assignment_id).at(-1); const hasSearch = Boolean(chain && ['offered', 'awaiting_head_nurse', 'filled'].includes(chain.status)); const noSearch = assignment.replacement_not_needed; return <div className="absence-expanded-shift" data-roster-assignment-id={assignment.assignment_id} key={assignment.assignment_id}><div className="absence-shift-main"><strong>{shiftFor(assignment) ? absenceShiftLabels[shiftFor(assignment)!.shift_code] ?? shiftFor(assignment)!.shift_code : 'Tură publicată'}</strong><span>{shiftText(assignment).split(' · ')[0]} · {shiftFor(assignment)?.starts_local.slice(0, 5)}–{shiftFor(assignment)?.ends_local.slice(0, 5)}{info ? ` · ${info.role}` : ''}</span></div><span className={`absence-coverage ${info?.enough ? 'absence-coverage-sufficient' : info ? 'absence-coverage-shortage' : ''}`}>{info ? `${info.enough ? 'Acoperire suficientă' : 'Personal insuficient'} · ${info.count}/${info.required}` : 'Acoperire indisponibilă'}</span><div className="absence-shift-actions">{assignment.effective_employee_id !== null ? <span className="absence-assignment-status is-resolved">Rezolvată · {employees.find((e) => e.id === assignment.effective_employee_id)?.name ?? 'Angajat'}</span> : hasSearch ? <><span className={`absence-chain-summary${chain!.status === 'filled' ? ' is-resolved' : ''}`}>{chainStatusLabels[chain!.status] ?? 'Căutare în curs'}</span>{chain!.status === 'awaiting_head_nurse' ? <button className="staff-button staff-button-primary" type="button" onClick={() => { setActiveReviewChain(chain!); setModal('approval') }}>Revizuiește aprobarea</button> : <button className="staff-button staff-button-secondary" type="button" onClick={() => void openSearch(absence, assignment)}>Vezi căutarea</button>}</> : <>{noSearch ? <><span className="absence-assignment-status">Nu necesită înlocuire</span><button className="staff-button staff-button-primary" type="button" onClick={() => void setReplacementDecision(absence, assignment, 'search')}>Caută înlocuitor</button></> : <><button className="staff-button staff-button-primary" type="button" onClick={() => void openCandidates(absence, assignment)}>Caută înlocuitor</button>{info?.enough && <button className="staff-button staff-button-secondary" type="button" onClick={() => void setReplacementDecision(absence, assignment, 'not_needed')}>Nu necesită înlocuire</button>}</>}<label className="absence-bulk-choice"><input type="checkbox" disabled={noSearch} checked={!noSearch && selected.includes(assignment.assignment_id)} onChange={(event) => setSelected((current) => event.target.checked ? [...new Set([...current, assignment.assignment_id])] : current.filter((id) => id !== assignment.assignment_id))}/> Căutare multiplă</label></>}</div></div>})}</section>})}{selected.some((id) => rows.some((a) => a.assignment_id === id && !a.replacement_not_needed)) && <footer className="absence-bulk-actions"><span>{selected.filter((id) => rows.some((a) => a.assignment_id === id && !a.replacement_not_needed)).length} ture selectate</span><button className="staff-button staff-button-primary" type="button" onClick={() => { const chosen = rows.filter((a) => selected.includes(a.assignment_id) && !a.replacement_not_needed); if (chosen.some((a) => !candidates[a.assignment_id])) { setModalError('Deschide revizuirea candidaților pentru fiecare tură selectată.'); return } void launch(absence, chosen, true) }}>Lansează căutările selectate</button></footer>}</div>}
      </article>
    })}</div>}
    {modal && <div className="staff-backdrop absence-dialog-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget && !busy) closeModal() }}><section ref={dialogRef} className="staff-dialog staff-dialog-wide absence-workflow-dialog" role="dialog" aria-modal="true" aria-labelledby="absence-modal-title" onKeyDown={(event) => { if (event.key !== 'Tab') return; const focusable = [...event.currentTarget.querySelectorAll<HTMLElement>('button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), a[href], [tabindex]:not([tabindex="-1"])')].filter((element) => element.offsetParent !== null); const first = focusable[0]; const last = focusable.at(-1); if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus() } else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus() } }}><header className="staff-dialog-header"><div><h2 id="absence-modal-title">{modal === 'register' ? preview ? 'Previzualizare absență' : 'Înregistrează absență' : modal === 'manage' ? 'Gestionează absența' : modal === 'candidates' ? 'Candidați eligibili' : modal === 'approval' ? 'Revizuiește aprobarea' : 'Detalii căutare'}</h2>{activeAbsence && modal !== 'register' && <p>{employees.find((e) => e.id === activeAbsence.employee_id)?.name} · {absenceRange(activeAbsence.start_date, activeAbsence.end_date)}</p>}{modal === 'approval' && activeReviewChain && <p>{activeReviewChain.absent_employee_name ?? 'Angajat'} · {formatAbsenceDate(activeReviewChain.roster_date)}</p>}</div><button className="staff-button staff-button-quiet absence-dialog-close" type="button" aria-label="Închide" onClick={closeModal} disabled={busy}>×</button></header>
    {modal === 'register' && <><div className="staff-dialog-body">{!preview ? <div className="absence-registration-form"><label>Angajat<select value={employeeId} onChange={(e) => setEmployeeId(e.target.value)}><option value="">Alege un angajat</option>{employees.map((e) => <option key={e.id} value={e.id}>{e.name}</option>)}</select></label><label>Data de început<input type="date" value={startDate} onChange={(e) => setStartDate(e.target.value)}/></label><label>Data de sfârșit<input type="date" min={startDate} value={endDate} onChange={(e) => setEndDate(e.target.value)}/></label><label>Clasificare<select value={classification} onChange={(e) => setClassification(e.target.value as (typeof absenceClasses)[number])}>{absenceClasses.map((c) => <option key={c} value={c}>{c} · {absenceClassLabel[c]}</option>)}</select></label></div> : preview.affected_assignments.length ? <ol className="absence-preview-list">{[...preview.affected_assignments].sort((a, b) => a.roster_date.localeCompare(b.roster_date) || a.starts_at.localeCompare(b.starts_at)).map((item) => { const assignment: ClassifiedAbsenceAssignment = { absence_assignment_id: -1, assignment_id: item.assignment_id, monthly_roster_id: item.monthly_roster_id, roster_version: item.roster_version, occurrence_id: item.occurrence_id, place_id: item.place_id, roster_date: item.roster_date, original_employee_id: Number(employeeId), effective_employee_id: Number(employeeId), assignment_history_id: null, replacement_not_needed: false, replacement_decided_by_user_id: null, replacement_decided_at: null, version: 1 }; const info = coverage(assignment, true); const shift = shiftFor(assignment); return <li key={item.assignment_id}><strong>{shift ? absenceShiftLabels[shift.shift_code] ?? shift.shift_code : 'Tură publicată'}</strong><span>{formatAbsenceDate(item.roster_date, { weekday: 'long', day: 'numeric', month: 'long' })} · {item.starts_at.slice(11, 16)}–{item.ends_at.slice(11, 16)}</span><small>{info ? `${info.enough ? 'Acoperire suficientă' : 'Personal insuficient'} · ${info.count}/${info.required}` : 'Acoperire indisponibilă'}</small></li>})}</ol> : <p>Nu sunt ture publicate afectate în perioada selectată.</p>}{modalError && <p className="marketplace-error" role="alert">{modalError}</p>}</div><footer className="staff-dialog-footer">{preview ? <><button className="staff-button staff-button-secondary" onClick={() => setPreview(null)}>Înapoi la date</button><button className="staff-button staff-button-primary" disabled={busy} onClick={() => void saveAbsence()}>Confirmă absența</button></> : <><button className="staff-button staff-button-secondary" onClick={closeModal}>Anulează</button><button className="staff-button staff-button-primary" disabled={!employeeId || !startDate || !endDate || modalLoading} onClick={() => void previewAbsence()}>{modalLoading ? 'Se încarcă turele…' : 'Previzualizează turele'}</button></>}</footer></>}
    {modal === 'manage' && manager && <><div className="staff-dialog-body"><p>Clasificarea se gestionează pe fiecare dată; datele protejate de căutări respectă blocarea existentă.</p><div className="absence-management-list">{manager.days.map((day) => { const locked = day.status !== 'active' || (chains[manager.id] ?? []).some((chain) => chain.roster_date === day.date); return <div className="absence-management-day" key={day.id}><label><span>{formatAbsenceDate(day.date, { weekday: 'long', day: 'numeric', month: 'long' })}</span><select disabled={locked} value={drafts[day.id] ?? day.classification} onChange={(e) => setDrafts((current) => ({ ...current, [day.id]: e.target.value }))}>{absenceClasses.map((c) => <option key={c} value={c}>{c} · {absenceClassLabel[c]}</option>)}</select></label><button className="staff-button staff-button-quiet" type="button" disabled={locked} onClick={() => { setCancelTargets([day.date]); setConfirmCancel(true) }}>Anulează data</button></div>})}</div>{confirmCancel && <div className="absence-confirmation" role="alert"><strong>{cancelTargets.length ? `Anulezi absența din ${formatAbsenceDate(cancelTargets[0])}?` : 'Anulezi absența?'}</strong><span>Istoricul și efectele asupra Pontajului se păstrează; turele nu sunt atribuite din nou automat.</span></div>}{modalError && <p className="marketplace-error" role="alert">{modalError}</p>}</div><footer className="staff-dialog-footer">{confirmCancel ? <><button className="staff-button staff-button-secondary" onClick={() => { setConfirmCancel(false); setCancelTargets([]) }}>Păstrează absența</button><button className="staff-button staff-button-primary" disabled={busy} onClick={() => void cancelDates()}>Confirmă anularea</button></> : <><button className="staff-button staff-button-secondary" onClick={() => { setCancelTargets([]); setConfirmCancel(true) }}>Anulează absența</button><button className="staff-button staff-button-primary" disabled={busy} onClick={() => void saveDrafts()}>Salvează clasificările</button></>}</footer></>}
    {modal === 'candidates' && activeAbsence && activeAssignment && <><div className="staff-dialog-body"><div className="absence-candidate-context"><strong>{shiftText(activeAssignment)}</strong>{coverage(activeAssignment) && <span>{coverage(activeAssignment)!.enough ? 'Acoperire suficientă' : 'Personal insuficient'} · {coverage(activeAssignment)!.count}/{coverage(activeAssignment)!.required}</span>}</div>{modalLoading ? <p role="status">Se încarcă lista de candidați…</p> : (candidates[activeAssignment.assignment_id] ?? []).length ? <><p className="staff-help">Reordonează candidații înainte de lansare. Primul candidat va primi oferta primul.</p><ol className="absence-candidate-list">{(candidateOrder[activeAssignment.assignment_id] ?? []).map((id, position) => { const c = candidates[activeAssignment.assignment_id]?.find((item) => item.employee_id === id); if (!c) return null; return <li key={id}><span><strong>{c.name}</strong><small>{c.monthly_scheduled_hours.toLocaleString('ro-RO')} ore programate · eligibil pentru tură</small></span><div><button className="staff-button staff-button-quiet" aria-label={`Mută ${c.name} mai sus`} disabled={!position} onClick={() => moveCandidate(activeAssignment.assignment_id, position, -1)}>↑</button><button className="staff-button staff-button-quiet" aria-label={`Mută ${c.name} mai jos`} disabled={position === (candidateOrder[activeAssignment.assignment_id]?.length ?? 0) - 1} onClick={() => moveCandidate(activeAssignment.assignment_id, position, 1)}>↓</button></div></li>})}</ol><label className="absence-bulk-choice"><input type="checkbox" checked={selected.includes(activeAssignment.assignment_id)} onChange={(e) => setSelected((current) => e.target.checked ? [...new Set([...current, activeAssignment.assignment_id])] : current.filter((id) => id !== activeAssignment.assignment_id))}/> Include în căutările multiple</label></> : <p>{modalError || 'Nu există candidați eligibili pentru această tură.'}</p>}{modalError && <p className="marketplace-error" role="alert">{modalError}</p>}</div><footer className="staff-dialog-footer"><button className="staff-button staff-button-secondary" onClick={closeModal}>Închide</button><button className="staff-button staff-button-primary" disabled={busy || modalLoading || !(candidates[activeAssignment.assignment_id]?.length)} onClick={() => void launch(activeAbsence, [activeAssignment])}>Lansează căutarea</button></footer></>}
    {modal === 'approval' && activeReviewChain && <><div className="staff-dialog-body replacement-approval-detail"><span className={`absence-status-badge ${activeReviewChain.status === 'filled' ? 'is-resolved' : ''}`}>{activeReviewChain.status === 'filled' ? 'Rezolvată' : activeReviewChain.status === 'awaiting_head_nurse' ? 'Așteaptă decizia ta' : chainStatusLabels[activeReviewChain.status] ?? 'Căutare în curs'}</span><dl><div><dt>Angajat absent</dt><dd>{activeReviewChain.absent_employee_name ?? 'Angajat'}</dd></div><div><dt>Tura afectată</dt><dd>{activeReviewChain.shift_name ?? 'Tură'} · {formatAbsenceDate(activeReviewChain.roster_date)} · {activeReviewChain.starts_local?.slice(0, 5) ?? '—'}–{activeReviewChain.ends_local?.slice(0, 5) ?? '—'}</dd></div><div><dt>Candidat</dt><dd>{activeReviewChain.current_offer?.candidate_name ?? 'Candidat indisponibil'}</dd></div></dl>{activeReviewChain.status === 'filled' && <p className="replacement-approved-result">Înlocuitorul {activeReviewChain.current_offer?.candidate_name ?? 'selectat'} a fost adăugat în grafic.</p>}{activeReviewChain.status === 'awaiting_head_nurse' && activeReviewChain.current_offer && <div className="replacement-approval-actions"><button className="staff-button staff-button-primary" disabled={busy} onClick={() => void decide(activeReviewChain.current_offer!, 'approve')}>Aprobă înlocuitorul</button><button className="staff-button staff-button-secondary" disabled={busy} onClick={() => void decide(activeReviewChain.current_offer!, 'reject')}>Respinge oferta</button></div>}{modalError && <p className="marketplace-error" role="alert">{modalError}</p>}</div><footer className="staff-dialog-footer"><button className="staff-button staff-button-secondary" onClick={closeModal}>Închide</button></footer></>}
    {modal === 'search' && activeAbsence && activeAssignment && <><div className="staff-dialog-body"><div className="absence-candidate-context"><strong>{shiftText(activeAssignment)}</strong>{coverage(activeAssignment) && <span>{coverage(activeAssignment)!.enough ? 'Acoperire suficientă' : 'Personal insuficient'} · {coverage(activeAssignment)!.count}/{coverage(activeAssignment)!.required}</span>}</div>{modalLoading ? <p role="status">Se încarcă lanțul…</p> : (chains[activeAbsence.id] ?? []).filter((c) => c.assignment_id === activeAssignment.assignment_id).map((chain) => <section className="absence-search-chain" key={chain.id}><h3>{chainStatusLabels[chain.status] ?? chain.status}</h3><ol>{chain.offers.map((offer) => <li key={offer.id}><strong>{offer.position}. {offer.candidate_name ?? employees.find((e) => e.id === offer.candidate_employee_id)?.name ?? 'Candidat'}</strong><span>{replacementOfferLabels[offer.state] ?? 'Stare actualizată'}{offer.state === 'offered' && offer.deadline_at ? ` · răspunde până la ${new Date(offer.deadline_at).toLocaleTimeString('ro-RO', { hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Bucharest' })}` : ''}</span>{offer.state === 'accepted' && chain.status === 'awaiting_head_nurse' && <div><button className="staff-button staff-button-primary" disabled={busy} onClick={() => void decide(offer, 'approve')}>Aprobă înlocuitorul</button><button className="staff-button staff-button-secondary" disabled={busy} onClick={() => void decide(offer, 'reject')}>Respinge oferta</button></div>}</li>)}</ol></section>)}{modalError && <p className="marketplace-error" role="alert">{modalError}</p>}</div><footer className="staff-dialog-footer"><button className="staff-button staff-button-secondary" onClick={closeModal}>Închide</button></footer></>}
    </section></div>}
  </section>
}
function ReplacementOfferCard({ offer, saving, history = false, onRespond }: { offer: ReplacementOffer; saving: boolean; history?: boolean; onRespond: (offer: ReplacementOffer, decision: 'accept' | 'decline') => void }) {
  const status: Record<string, string> = { offered: 'Așteaptă răspunsul tău', accepted: 'Așteaptă decizia asistentei șefe', declined: 'Ai refuzat oferta', expired: 'Oferta a expirat', invalid: 'Oferta nu mai este valabilă', approved: 'Înlocuitor aprobat', rejected: 'Oferta a fost respinsă' }
  const shiftDate = new Date(`${offer.roster_date}T12:00:00`)
  const deadlineApplies = offer.state === 'offered' && offer.deadline_at
  return <article className={`marketplace-request-card employee-replacement-offer${offer.state === 'offered' && !history ? ' needs-response' : ''}`}>
    <header><h3>Înlocuire de tură</h3><span className={`marketplace-status status-${offer.state}`}>{status[offer.state] ?? 'Stare actualizată'}</span></header>
    <ShiftTile date={offer.roster_date} code="" name={offer.shift_name ?? 'Tură'} start={offer.starts_local ?? '00:00'} end={offer.ends_local ?? '00:00'}/>
    <div className="replacement-offer-meta">{offer.absent_employee_name && <span>Înlocuiești tura {offer.absent_employee_name}</span>}{deadlineApplies && <time dateTime={offer.deadline_at!}>Răspunde până la {new Date(offer.deadline_at!).toLocaleTimeString('ro-RO', { hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Bucharest' })} · {shiftDate.toLocaleDateString('ro-RO', { day: 'numeric', month: 'long' })}</time>}</div>
    {offer.state === 'offered' && <div className="replacement-offer-actions"><button className="staff-button staff-button-primary" disabled={saving} onClick={() => onRespond(offer, 'accept')}>Acceptă</button><button className="staff-button staff-button-secondary" disabled={saving} onClick={() => onRespond(offer, 'decline')}>Refuză</button></div>}
  </article>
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
