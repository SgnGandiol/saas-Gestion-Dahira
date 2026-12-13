'use client'

import { useMemo, useState } from 'react'
import { useMutation, useQuery } from '@apollo/client/react'
import {
  CalendarDays, ChevronLeft, ChevronRight, Clock, MapPin, Pencil, Plus, Trash2, X,
} from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useAuthStore } from '@/store/auth.store'
import { useActiveDahiraId } from '@/hooks/useActiveDahira'
import {
  GET_AGENDA, CREATE_AGENDA_ENTRY, UPDATE_AGENDA_ENTRY, DELETE_AGENDA_ENTRY,
  CONFIRM_RELIGIOUS_DATE, RESET_RELIGIOUS_DATE,
  AGENDA_KINDS, kindGroup, ymd, parseYmd,
  type AgendaItem, type AgendaKind,
} from '@/graphql/queries/agenda'

const STAFF = ['super_admin', 'admin', 'secretaire', 'tresorier', 'organisateur']
const WEEKDAYS = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim']

const longDay = (s: string) =>
  parseYmd(s).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })

const addDays = (s: string, n: number) => { const d = parseYmd(s); d.setDate(d.getDate() + n); return ymd(d) }

interface EntryForm { id?: string; title: string; starts_on: string; start_time: string; location: string; description: string }

export default function AgendaPage() {
  const { user } = useAuthStore()
  const dahiraId = useActiveDahiraId()
  const canEdit = (user?.roles ?? []).some((r: string) => STAFF.includes(r))
  const today = ymd(new Date())

  const [month, setMonth] = useState(() => { const d = new Date(); return new Date(d.getFullYear(), d.getMonth(), 1) })
  const [hidden, setHidden] = useState<Set<AgendaKind>>(new Set())
  const [selected, setSelected] = useState<AgendaItem | null>(null)
  const [form, setForm] = useState<EntryForm | null>(null)
  const [correcting, setCorrecting] = useState<string | null>(null)
  const [day, setDay] = useState<string | null>(null)

  // Grille : du lundi précédant le 1er au dimanche suivant le dernier jour du mois
  const grid = useMemo(() => {
    const first = new Date(month)
    const start = new Date(first); start.setDate(1 - ((first.getDay() + 6) % 7))
    const last = new Date(month.getFullYear(), month.getMonth() + 1, 0)
    const end = new Date(last); end.setDate(last.getDate() + (7 - ((last.getDay() + 6) % 7) - 1))
    const days: string[] = []
    for (const d = new Date(start); d <= end; d.setDate(d.getDate() + 1)) days.push(ymd(d))
    return { from: days[0], to: days[days.length - 1], days }
  }, [month])

  const { data, loading, error, refetch } = useQuery<{ agenda: AgendaItem[] }>(GET_AGENDA, {
    variables: { dahira_id: dahiraId, from: grid.from, to: grid.to },
    skip: !dahiraId,
    fetchPolicy: 'cache-and-network',
  })

  const items = useMemo(() => (data?.agenda ?? []).filter(i => !hidden.has(kindGroup(i.kind))), [data, hidden])
  const byDay = useMemo(() => {
    const m = new Map<string, AgendaItem[]>()
    items.forEach(i => m.set(i.date, [...(m.get(i.date) ?? []), i]))
    return m
  }, [items])

  const monthKey = ymd(month).slice(0, 7)
  const monthDays = [...byDay.keys()].filter(d => d.startsWith(monthKey)).sort()

  const onDone = () => { refetch(); setSelected(null); setForm(null); setCorrecting(null) }
  const onError = (e: Error) => alert(e.message)
  const [createEntry, { loading: creating }] = useMutation(CREATE_AGENDA_ENTRY, { onCompleted: onDone, onError })
  const [updateEntry, { loading: updating }] = useMutation(UPDATE_AGENDA_ENTRY, { onCompleted: onDone, onError })
  const [deleteEntry] = useMutation(DELETE_AGENDA_ENTRY, { onCompleted: onDone, onError })
  const [confirmFeast, { loading: confirming }] = useMutation(CONFIRM_RELIGIOUS_DATE, { onCompleted: onDone, onError })
  const [resetFeast] = useMutation(RESET_RELIGIOUS_DATE, { onCompleted: onDone, onError })

  function toggle(kind: AgendaKind) {
    setHidden(prev => { const n = new Set(prev); if (n.has(kind)) n.delete(kind); else n.add(kind); return n })
  }

  function saveEntry() {
    if (!form) return
    if (form.title.trim().length < 2) return alert('Le titre est obligatoire.')
    if (!form.starts_on) return alert('La date est obligatoire.')
    const input = {
      title: form.title.trim(), starts_on: form.starts_on,
      start_time: form.start_time || null, location: form.location.trim() || null, description: form.description.trim() || null,
    }
    if (form.id) updateEntry({ variables: { id: form.id, input } })
    else createEntry({ variables: { input: { dahira_id: dahiraId, ...input } } })
  }

  function feastVars(i: AgendaItem) {
    return { dahira_id: dahiraId, feast: i.feast, hijri_year: i.hijri_year }
  }

  const chip = (i: AgendaItem, compact = false) => (
    <button key={i.id} onClick={() => { setDay(null); setSelected(i) }}
      className={`flex w-full items-center gap-1.5 rounded-md text-left transition-colors hover:brightness-95 ${compact ? 'px-1.5 py-0.5 text-[11px]' : 'px-3 py-2.5 text-sm'}`}
      style={{ backgroundColor: i.color + (compact ? '1f' : '14'), color: compact ? i.color : undefined }}>
      {!compact && <span className="h-8 w-1 shrink-0 rounded-full" style={{ backgroundColor: i.color }} />}
      <span className="min-w-0 flex-1">
        <span className={`block truncate ${compact ? 'font-medium' : 'font-semibold text-gray-900'}`}>
          {compact && i.time ? `${i.time} ` : ''}{i.title}
        </span>
        {!compact && (
          <span className="flex flex-wrap items-center gap-x-2 text-xs text-gray-500">
            {i.time && <span className="flex items-center gap-1"><Clock className="h-3 w-3" />{i.time}</span>}
            {i.location && <span className="flex min-w-0 items-center gap-1"><MapPin className="h-3 w-3 shrink-0" /><span className="truncate">{i.location}</span></span>}
          </span>
        )}
      </span>
      {i.kind === 'feast' && i.estimated && (
        <span className={`shrink-0 rounded-full bg-amber-100 font-medium text-amber-700 ${compact ? 'px-1 text-[9px]' : 'px-2 py-0.5 text-[11px]'}`}>
          {compact ? '≈' : 'estimée'}
        </span>
      )}
    </button>
  )

  return (
    <div className="space-y-4">
      {/* En-tête */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-2">
          <CalendarDays className="h-6 w-6 text-violet-600" />
          <h1 className="text-xl font-bold text-gray-900">Agenda</h1>
        </div>
        {canEdit && (
          <Button onClick={() => setForm({ title: '', starts_on: today, start_time: '', location: '', description: '' })}
            className="bg-violet-600 hover:bg-violet-700">
            <Plus className="h-4 w-4" /> Nouveau rendez-vous
          </Button>
        )}
      </div>

      {/* Navigation mois + filtres */}
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white p-3">
        <div className="flex items-center gap-1">
          <button onClick={() => setMonth(m => new Date(m.getFullYear(), m.getMonth() - 1, 1))}
            className="rounded-lg p-2 text-gray-500 hover:bg-gray-100" aria-label="Mois précédent"><ChevronLeft className="h-5 w-5" /></button>
          <p className="min-w-[9.5rem] text-center text-base font-semibold capitalize text-gray-900">
            {month.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' })}
          </p>
          <button onClick={() => setMonth(m => new Date(m.getFullYear(), m.getMonth() + 1, 1))}
            className="rounded-lg p-2 text-gray-500 hover:bg-gray-100" aria-label="Mois suivant"><ChevronRight className="h-5 w-5" /></button>
          <button onClick={() => { const d = new Date(); setMonth(new Date(d.getFullYear(), d.getMonth(), 1)) }}
            className="ml-1 rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs font-medium text-gray-600 hover:bg-gray-50">Aujourd&apos;hui</button>
        </div>
        <div className="flex gap-1.5 overflow-x-auto">
          {AGENDA_KINDS.map(k => (
            <button key={k.kind} onClick={() => toggle(k.kind)}
              className={`flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium transition-opacity ${hidden.has(k.kind) ? 'border-gray-200 text-gray-400 opacity-60' : 'border-gray-300 text-gray-700'}`}>
              <span className="h-2 w-2 rounded-full" style={{ backgroundColor: hidden.has(k.kind) ? '#d1d5db' : k.color }} />
              {k.label}
            </button>
          ))}
        </div>
      </div>

      {error && <p className="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{error.message}</p>}

      {/* Ordinateur : grille du mois */}
      <div className="hidden overflow-hidden rounded-xl border border-gray-200 bg-white md:block">
        <div className="grid grid-cols-7 border-b border-gray-200 bg-gray-50">
          {WEEKDAYS.map(d => <div key={d} className="px-2 py-2 text-center text-xs font-semibold text-gray-500">{d}</div>)}
        </div>
        <div className="grid grid-cols-7">
          {grid.days.map(d => {
            const list = byDay.get(d) ?? []
            const inMonth = d.startsWith(monthKey)
            return (
              <div key={d} className={`min-h-[7.5rem] border-b border-r border-gray-100 p-1.5 ${inMonth ? '' : 'bg-gray-50/60'}`}>
                <p className={`mb-1 flex h-6 w-6 items-center justify-center rounded-full text-xs font-semibold ${d === today ? 'bg-violet-600 text-white' : inMonth ? 'text-gray-700' : 'text-gray-300'}`}>
                  {parseYmd(d).getDate()}
                </p>
                <div className="space-y-0.5">
                  {list.slice(0, 3).map(i => chip(i, true))}
                  {list.length > 3 && (
                    <button onClick={() => setDay(d)} className="px-1.5 text-[11px] font-medium text-gray-500 hover:text-gray-700">
                      + {list.length - 3} autre{list.length - 3 > 1 ? 's' : ''}
                    </button>
                  )}
                </div>
              </div>
            )
          })}
        </div>
      </div>

      {/* Téléphone : liste par jour */}
      <div className="space-y-3 md:hidden">
        {loading && !data && <div className="flex justify-center py-10"><div className="h-7 w-7 animate-spin rounded-full border-4 border-violet-500 border-t-transparent" /></div>}
        {data && monthDays.length === 0 && <p className="py-10 text-center text-sm text-gray-400">Rien de prévu ce mois-ci.</p>}
        {monthDays.map(d => (
          <div key={d} className="rounded-xl border border-gray-200 bg-white p-3">
            <p className={`mb-2 text-sm font-semibold capitalize ${d === today ? 'text-violet-700' : d < today ? 'text-gray-400' : 'text-gray-800'}`}>
              {longDay(d)}{d === today ? ' · aujourd’hui' : ''}
            </p>
            <div className="space-y-1.5">{byDay.get(d)!.map(i => chip(i))}</div>
          </div>
        ))}
      </div>

      {/* Tous les éléments d'un jour (grille) */}
      {day && (
        <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/40 sm:items-center sm:p-4"
          onClick={e => { if (e.target === e.currentTarget) setDay(null) }}>
          <div className="max-h-[90dvh] w-full overflow-y-auto rounded-t-2xl bg-white p-5 shadow-xl sm:max-w-md sm:rounded-2xl">
            <div className="mb-3 flex items-center justify-between">
              <h2 className="text-base font-bold capitalize text-gray-900">{longDay(day)}</h2>
              <button onClick={() => setDay(null)} className="text-gray-400" aria-label="Fermer"><X className="h-5 w-5" /></button>
            </div>
            <div className="space-y-1.5">{(byDay.get(day) ?? []).map(i => chip(i))}</div>
          </div>
        </div>
      )}

      {/* Détail d'un élément */}
      {selected && (
        <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/40 sm:items-center sm:p-4"
          onClick={e => { if (e.target === e.currentTarget) { setSelected(null); setCorrecting(null) } }}>
          <div className="max-h-[90dvh] w-full overflow-y-auto rounded-t-2xl bg-white p-5 shadow-xl sm:max-w-md sm:rounded-2xl">
            <div className="mb-3 flex items-start justify-between gap-3">
              <div className="flex min-w-0 items-start gap-2.5">
                <span className="mt-1 h-3 w-3 shrink-0 rounded-full" style={{ backgroundColor: selected.color }} />
                <div className="min-w-0">
                  <h2 className="text-lg font-bold text-gray-900">{selected.title}</h2>
                  <p className="text-sm capitalize text-gray-500">{longDay(selected.date)}{selected.time ? ` · ${selected.time}` : ''}</p>
                </div>
              </div>
              <button onClick={() => { setSelected(null); setCorrecting(null) }} className="text-gray-400" aria-label="Fermer"><X className="h-5 w-5" /></button>
            </div>

            {selected.location && <p className="mb-2 flex items-center gap-1.5 text-sm text-gray-700"><MapPin className="h-4 w-4 text-gray-400" />{selected.location}</p>}
            {selected.description && <p className="mb-3 whitespace-pre-line text-sm text-gray-600">{selected.description}</p>}

            {selected.kind === 'feast' && (
              <div className={`mb-3 rounded-lg px-3 py-2 text-sm ${selected.estimated ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-800'}`}>
                {selected.estimated
                  ? 'Date estimée par calcul (à un jour près). Confirmez-la dès l’annonce officielle.'
                  : `Date confirmée par le bureau (estimation : ${parseYmd(selected.estimated_date!).toLocaleDateString('fr-FR')}).`}
              </div>
            )}

            {canEdit && selected.kind === 'feast' && (
              correcting ? (
                <div className="space-y-2">
                  <label className="block text-sm font-medium text-gray-700">Date annoncée</label>
                  <select value={correcting} onChange={e => setCorrecting(e.target.value)}
                    className="h-10 w-full rounded-lg border border-gray-300 px-3 text-base sm:text-sm">
                    {[-2, -1, 0, 1, 2].map(n => {
                      const d = addDays(selected.estimated_date!, n)
                      return <option key={d} value={d}>{longDay(d)}{n === 0 ? ' (estimation)' : ''}</option>
                    })}
                  </select>
                  <div className="flex gap-2">
                    <Button variant="ghost" className="flex-1" onClick={() => setCorrecting(null)}>Annuler</Button>
                    <Button className="flex-1 bg-emerald-600 hover:bg-emerald-700" disabled={confirming}
                      onClick={() => confirmFeast({ variables: { ...feastVars(selected), date: correcting } })}>Enregistrer</Button>
                  </div>
                </div>
              ) : (
                <div className="flex flex-wrap gap-2">
                  {selected.estimated && (
                    <Button className="flex-1 bg-emerald-600 hover:bg-emerald-700" disabled={confirming}
                      onClick={() => confirmFeast({ variables: { ...feastVars(selected), date: selected.date } })}>
                      Confirmer cette date
                    </Button>
                  )}
                  <Button variant="ghost" className="flex-1 border border-gray-200" onClick={() => setCorrecting(selected.date)}>
                    Corriger la date
                  </Button>
                  {!selected.estimated && (
                    <Button variant="ghost" className="w-full text-gray-500" onClick={() => resetFeast({ variables: feastVars(selected) })}>
                      Revenir à l&apos;estimation
                    </Button>
                  )}
                </div>
              )
            )}

            {canEdit && selected.kind === 'entry' && (
              <div className="flex gap-2">
                <Button variant="ghost" className="flex-1 border border-gray-200"
                  onClick={() => { setForm({ id: selected.ref_id!, title: selected.title, starts_on: selected.date, start_time: selected.time ?? '', location: selected.location ?? '', description: selected.description ?? '' }); setSelected(null) }}>
                  <Pencil className="h-4 w-4" /> Modifier
                </Button>
                <Button variant="ghost" className="flex-1 border border-red-200 text-red-600 hover:bg-red-50"
                  onClick={() => { if (confirm('Supprimer ce rendez-vous ?')) deleteEntry({ variables: { id: selected.ref_id } }) }}>
                  <Trash2 className="h-4 w-4" /> Supprimer
                </Button>
              </div>
            )}
          </div>
        </div>
      )}

      {/* Formulaire rendez-vous */}
      {form && (
        <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/40 sm:items-center sm:p-4"
          onClick={e => { if (e.target === e.currentTarget) setForm(null) }}>
          <div className="max-h-[92dvh] w-full overflow-y-auto rounded-t-2xl bg-white p-5 shadow-xl sm:max-w-md sm:rounded-2xl">
            <div className="mb-4 flex items-center justify-between">
              <h2 className="text-lg font-bold text-gray-900">{form.id ? 'Modifier le rendez-vous' : 'Nouveau rendez-vous'}</h2>
              <button onClick={() => setForm(null)} className="text-gray-400" aria-label="Fermer"><X className="h-5 w-5" /></button>
            </div>
            <div className="space-y-3">
              <div>
                <label className="mb-1 block text-sm font-medium text-gray-700">Titre *</label>
                <Input value={form.title} onChange={e => setForm({ ...form, title: e.target.value })} placeholder="Réunion du bureau, kourel…" />
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="mb-1 block text-sm font-medium text-gray-700">Date *</label>
                  <Input type="date" value={form.starts_on} onChange={e => setForm({ ...form, starts_on: e.target.value })} />
                </div>
                <div>
                  <label className="mb-1 block text-sm font-medium text-gray-700">Heure</label>
                  <Input type="time" value={form.start_time} onChange={e => setForm({ ...form, start_time: e.target.value })} />
                </div>
              </div>
              <div>
                <label className="mb-1 block text-sm font-medium text-gray-700">Lieu</label>
                <Input value={form.location} onChange={e => setForm({ ...form, location: e.target.value })} placeholder="Siège, mosquée…" />
              </div>
              <div>
                <label className="mb-1 block text-sm font-medium text-gray-700">Description</label>
                <textarea value={form.description} onChange={e => setForm({ ...form, description: e.target.value })} rows={3}
                  className="w-full rounded-lg border border-gray-300 px-3 py-2 text-base focus:border-violet-500 focus:outline-none sm:text-sm" />
              </div>
              <p className="text-xs text-gray-500">Visible par tous les membres dans leur espace.</p>
            </div>
            <div className="mt-5 flex gap-3">
              <Button variant="ghost" className="flex-1" onClick={() => setForm(null)}>Annuler</Button>
              <Button className="flex-1 bg-violet-600 hover:bg-violet-700" disabled={creating || updating} onClick={saveEntry}>
                {creating || updating ? 'Enregistrement…' : 'Enregistrer'}
              </Button>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}
