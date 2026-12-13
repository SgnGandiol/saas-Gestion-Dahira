'use client'

import { useMemo, useState } from 'react'
import { useMutation, useQuery } from '@apollo/client/react'
import {
  CalendarDays, CalendarRange, ChevronLeft, ChevronRight, Clock, LayoutGrid, List, MapPin, Pencil, Plus, Trash2, Wallet, X,
} from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useAuthStore } from '@/store/auth.store'
import { useActiveDahiraId } from '@/hooks/useActiveDahira'
import { GET_MEMBERS } from '@/graphql/queries/members'
import { CREATE_EVENT } from '@/graphql/mutations/events'
import { EventFormModal } from '@/components/finance/EventFormModal'
import {
  GET_AGENDA, CREATE_AGENDA_ENTRY, UPDATE_AGENDA_ENTRY, DELETE_AGENDA_ENTRY,
  CONFIRM_RELIGIOUS_DATE, RESET_RELIGIOUS_DATE, MOVE_AGENDA_ITEM,
  AGENDA_KINDS, ENTRY_TYPES, ENTRY_COLORS, kindGroup, itemDays, ymd, parseYmd,
  type AgendaItem, type AgendaKind, type EntryType,
} from '@/graphql/queries/agenda'

const STAFF = ['super_admin', 'admin', 'secretaire', 'tresorier', 'organisateur']
const WEEKDAYS = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim']

type View = 'calendar' | 'list' | 'cards'
type Scope = 'month' | 'year'

const longDay = (s: string) =>
  parseYmd(s).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
const shortDay = (s: string) => parseYmd(s).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' })
const monthLabel = (d: Date) => d.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' })
const daysBetween = (a: string, b: string) => Math.round((parseYmd(b).getTime() - parseYmd(a).getTime()) / 86400000)
const addDays = (s: string, n: number) => { const d = parseYmd(s); d.setDate(d.getDate() + n); return ymd(d) }
const dateRange = (i: AgendaItem) => (i.end_date && i.end_date > i.date ? `${shortDay(i.date)} → ${shortDay(i.end_date)}` : null)

/** Jours affichés pour un mois : du lundi précédant le 1er au dimanche suivant le dernier jour. */
function monthGrid(month: Date): string[] {
  const start = new Date(month.getFullYear(), month.getMonth(), 1 - ((month.getDay() + 6) % 7))
  const last = new Date(month.getFullYear(), month.getMonth() + 1, 0)
  const end = new Date(last.getFullYear(), last.getMonth(), last.getDate() + (6 - ((last.getDay() + 6) % 7)))
  const days: string[] = []
  for (const d = start; d <= end; d.setDate(d.getDate() + 1)) days.push(ymd(d))
  return days
}

interface EntryForm {
  id?: string; title: string; entry_type: EntryType; color: string
  starts_on: string; ends_on: string; start_time: string; location: string; description: string
}

const emptyEntry = (date: string): EntryForm => ({
  title: '', entry_type: 'reunion', color: ENTRY_COLORS[0], starts_on: date, ends_on: '', start_time: '', location: '', description: '',
})

export default function AgendaPage() {
  const { user } = useAuthStore()
  const dahiraId = useActiveDahiraId()
  const canEdit = (user?.roles ?? []).some((r: string) => STAFF.includes(r))
  const today = ymd(new Date())

  const [view, setView] = useState<View>('calendar')
  const [scope, setScope] = useState<Scope>('month')
  const [cursor, setCursor] = useState(() => { const d = new Date(); return new Date(d.getFullYear(), d.getMonth(), 1) })
  const [hidden, setHidden] = useState<Set<AgendaKind>>(new Set())
  const [selected, setSelected] = useState<AgendaItem | null>(null)
  const [newDate, setNewDate] = useState<string | null>(null)
  const [form, setForm] = useState<EntryForm | null>(null)
  const [eventDate, setEventDate] = useState<string | null>(null)
  const [addMenu, setAddMenu] = useState(false)
  const [day, setDay] = useState<string | null>(null)
  const [drag, setDrag] = useState<{ item: AgendaItem; from: string } | null>(null)

  const year = cursor.getFullYear()
  const monthKey = ymd(cursor).slice(0, 7)
  const grid = useMemo(() => monthGrid(cursor), [cursor])
  const range = scope === 'year'
    ? { from: `${year}-01-01`, to: `${year}-12-31` }
    : { from: grid[0], to: grid[grid.length - 1] }
  const periodPrefix = scope === 'year' ? `${year}-` : monthKey

  const { data, loading, error, refetch } = useQuery<{ agenda: AgendaItem[] }>(GET_AGENDA, {
    variables: { dahira_id: dahiraId, ...range },
    skip: !dahiraId,
    fetchPolicy: 'cache-and-network',
  })

  const items = useMemo(() => (data?.agenda ?? []).filter(i => !hidden.has(kindGroup(i.kind))), [data, hidden])

  // Occurrences par jour (un rendez-vous sur plusieurs jours apparaît chaque jour)
  const byDay = useMemo(() => {
    const m = new Map<string, AgendaItem[]>()
    items.forEach(i => itemDays(i).forEach(d => m.set(d, [...(m.get(d) ?? []), i])))
    return m
  }, [items])

  // Liste / cartes : chaque élément une fois, s'il touche la période
  const periodItems = useMemo(() => items.filter(i => itemDays(i).some(d => d.startsWith(periodPrefix))), [items, periodPrefix])

  // Membres (catégories) : seulement pour le formulaire d'événement
  const { data: membersData } = useQuery<{ members: { data: unknown[] } }>(GET_MEMBERS, {
    variables: { dahira_id: dahiraId, first: 500, page: 1 },
    skip: !dahiraId || eventDate === null,
  })

  const onDone = () => { refetch(); setSelected(null); setNewDate(null); setForm(null); setEventDate(null) }
  const onError = (e: Error) => alert(e.message)
  const [createEntry, { loading: creating }] = useMutation(CREATE_AGENDA_ENTRY, { onCompleted: onDone, onError })
  const [updateEntry, { loading: updating }] = useMutation(UPDATE_AGENDA_ENTRY, { onCompleted: onDone, onError })
  const [deleteEntry] = useMutation(DELETE_AGENDA_ENTRY, { onCompleted: onDone, onError })
  const [confirmFeast, { loading: confirming }] = useMutation(CONFIRM_RELIGIOUS_DATE, { onCompleted: onDone, onError })
  const [resetFeast] = useMutation(RESET_RELIGIOUS_DATE, { onCompleted: onDone, onError })
  const [moveItem, { loading: moving }] = useMutation(MOVE_AGENDA_ITEM, { onCompleted: onDone, onError })
  const [createEvent, { loading: creatingEvent }] = useMutation(CREATE_EVENT, { onCompleted: onDone, onError })

  function shift(n: number) {
    setCursor(c => (scope === 'year' ? new Date(c.getFullYear() + n, c.getMonth(), 1) : new Date(c.getFullYear(), c.getMonth() + n, 1)))
  }

  function toggle(kind: AgendaKind) {
    setHidden(prev => { const n = new Set(prev); if (n.has(kind)) n.delete(kind); else n.add(kind); return n })
  }

  /** Change la date d'un élément, avec un avertissement quand cela a des conséquences. */
  function move(i: AgendaItem, date: string) {
    if (!date || date === i.date) return
    const warn: Partial<Record<AgendaKind, string>> = {
      tour: 'Les cotisations déjà payées pour ce tour suivront sa nouvelle date.',
      ziar: 'Le total à cotiser et les retards des membres seront recalculés.',
      ziar_start: 'Le total à cotiser et les retards des membres seront recalculés.',
      feast: 'Cette date sera enregistrée comme date confirmée.',
    }
    const msg = `Déplacer « ${i.title} » au ${longDay(date)} ?${warn[i.kind] ? `\n\n${warn[i.kind]}` : ''}`
    if (confirm(msg)) moveItem({ variables: { dahira_id: dahiraId, id: i.id, date } })
  }

  function saveEntry() {
    if (!form) return
    if (form.title.trim().length < 2) return alert('Le titre est obligatoire.')
    if (!form.starts_on) return alert('La date est obligatoire.')
    if (form.ends_on && form.ends_on < form.starts_on) return alert('La date de fin doit être après la date de début.')
    const input = {
      title: form.title.trim(), entry_type: form.entry_type, color: form.color,
      starts_on: form.starts_on, ends_on: form.ends_on || null,
      start_time: form.start_time || null, location: form.location.trim() || null, description: form.description.trim() || null,
    }
    if (form.id) updateEntry({ variables: { id: form.id, input } })
    else createEntry({ variables: { input: { dahira_id: dahiraId, ...input } } })
  }

  const feastVars = (i: AgendaItem) => ({ dahira_id: dahiraId, feast: i.feast, hijri_year: i.hijri_year })
  const draggable = (i: AgendaItem) => canEdit && i.movable

  const open = (i: AgendaItem) => { setDay(null); setSelected(i); setNewDate(null) }

  // ── Rendus ──────────────────────────────────────────────────

  const chip = (i: AgendaItem, d: string) => (
    <button key={i.id + d} onClick={() => open(i)}
      draggable={draggable(i)}
      onDragStart={e => { e.dataTransfer.effectAllowed = 'move'; setDrag({ item: i, from: d }) }}
      onDragEnd={() => setDrag(null)}
      className={`flex w-full items-center gap-1 rounded-md px-1.5 py-0.5 text-left text-[11px] font-medium transition-colors hover:brightness-95 ${draggable(i) ? 'cursor-grab active:cursor-grabbing' : ''}`}
      style={{ backgroundColor: i.color + '1f', color: i.color }}>
      <span className="min-w-0 flex-1 truncate">
        {i.time && d === i.date ? `${i.time} ` : ''}{d !== i.date ? '↳ ' : ''}{i.title}
      </span>
      {i.kind === 'feast' && i.estimated && <span className="shrink-0 rounded-full bg-amber-100 px-1 text-[9px] text-amber-700">≈</span>}
    </button>
  )

  const row = (i: AgendaItem) => (
    <button key={i.id} onClick={() => open(i)}
      className="flex w-full items-center gap-2.5 rounded-lg px-3 py-2.5 text-left text-sm transition-colors hover:brightness-95"
      style={{ backgroundColor: i.color + '14' }}>
      <span className="h-8 w-1 shrink-0 rounded-full" style={{ backgroundColor: i.color }} />
      <span className="min-w-0 flex-1">
        <span className="block truncate font-semibold text-gray-900">{i.title}</span>
        <span className="flex flex-wrap items-center gap-x-2 text-xs text-gray-500">
          {dateRange(i) && <span className="flex items-center gap-1"><CalendarRange className="h-3 w-3" />{dateRange(i)}</span>}
          {i.time && <span className="flex items-center gap-1"><Clock className="h-3 w-3" />{i.time}</span>}
          {i.location && <span className="flex min-w-0 items-center gap-1"><MapPin className="h-3 w-3 shrink-0" /><span className="truncate">{i.location}</span></span>}
        </span>
      </span>
      {i.kind === 'feast' && i.estimated && <span className="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-700">estimée</span>}
    </button>
  )

  const card = (i: AgendaItem) => {
    const d = parseYmd(i.date)
    const kindLabel = i.kind === 'entry'
      ? ENTRY_TYPES.find(t => t.value === i.entry_type)?.label ?? 'Rendez-vous'
      : AGENDA_KINDS.find(k => k.kind === kindGroup(i.kind))?.label
    return (
      <button key={i.id} onClick={() => open(i)}
        className={`flex flex-col overflow-hidden rounded-xl border bg-white text-left shadow-sm transition-shadow hover:shadow-md ${i.date < today && (i.end_date ?? i.date) < today ? 'opacity-60' : ''}`}
        style={{ borderColor: i.color + '55' }}>
        <div className="flex items-center gap-3 px-4 py-3" style={{ backgroundColor: i.color + '14' }}>
          <div className="flex h-12 w-12 shrink-0 flex-col items-center justify-center rounded-lg bg-white text-center shadow-sm">
            <span className="text-[10px] font-semibold uppercase" style={{ color: i.color }}>{d.toLocaleDateString('fr-FR', { month: 'short' })}</span>
            <span className="text-lg font-bold leading-none text-gray-900">{d.getDate()}</span>
          </div>
          <div className="min-w-0">
            <p className="text-[11px] font-semibold uppercase tracking-wide" style={{ color: i.color }}>{kindLabel}</p>
            <p className="line-clamp-2 text-sm font-bold text-gray-900">{i.title}</p>
          </div>
        </div>
        <div className="flex-1 space-y-1 px-4 py-3 text-xs text-gray-600">
          <p className="capitalize">{d.toLocaleDateString('fr-FR', { weekday: 'long' })}{dateRange(i) ? ` · ${dateRange(i)}` : ''}{i.time ? ` · ${i.time}` : ''}</p>
          {i.location && <p className="flex items-center gap-1"><MapPin className="h-3 w-3 shrink-0" /><span className="truncate">{i.location}</span></p>}
          {i.subtitle && <p className="text-gray-400">{i.subtitle}</p>}
          {i.description && <p className="line-clamp-2 text-gray-500">{i.description}</p>}
        </div>
      </button>
    )
  }

  /** Petit mois : points de couleur ; un clic ouvre les éléments du jour. */
  const miniMonth = (m: Date, big = false) => {
    const key = ymd(m).slice(0, 7)
    return (
      <div key={key} className="rounded-xl border border-gray-200 bg-white p-3">
        <button onClick={() => { setCursor(m); setScope('month') }}
          className="mb-2 text-sm font-semibold capitalize text-gray-900 hover:text-violet-700">
          {m.toLocaleDateString('fr-FR', { month: 'long', ...(big ? { year: 'numeric' } : {}) })}
        </button>
        <div className="grid grid-cols-7 gap-0.5 text-center">
          {WEEKDAYS.map(w => <span key={w} className="text-[10px] font-medium text-gray-400">{w[0]}</span>)}
          {monthGrid(m).map(d => {
            const list = d.startsWith(key) ? byDay.get(d) ?? [] : []
            return (
              <button key={d} onClick={() => list.length && setDay(d)} disabled={!list.length}
                className={`flex flex-col items-center rounded-md ${big ? 'py-1.5' : 'py-0.5'} ${d.startsWith(key) ? '' : 'invisible'} ${list.length ? 'hover:bg-gray-100' : ''}`}>
                <span className={`flex items-center justify-center rounded-full ${big ? 'h-7 w-7 text-sm' : 'h-5 w-5 text-[11px]'} ${d === today ? 'bg-violet-600 font-bold text-white' : list.length ? 'font-semibold text-gray-900' : 'text-gray-400'}`}>
                  {parseYmd(d).getDate()}
                </span>
                <span className="flex h-1.5 gap-0.5">
                  {list.slice(0, 3).map(i => <span key={i.id} className="h-1.5 w-1.5 rounded-full" style={{ backgroundColor: i.color }} />)}
                </span>
              </button>
            )
          })}
        </div>
      </div>
    )
  }

  // Liste / cartes regroupées : par jour (mois) ou par mois (année)
  const groups = useMemo(() => {
    const m = new Map<string, AgendaItem[]>()
    periodItems.forEach(i => {
      // Un rendez-vous commencé avant la période est rangé à son premier jour dans la période
      const start = itemDays(i).find(d => d.startsWith(periodPrefix)) ?? i.date
      const key = scope === 'year' ? start.slice(0, 7) : start
      m.set(key, [...(m.get(key) ?? []), i])
    })
    return [...m.entries()].sort(([a], [b]) => a.localeCompare(b))
  }, [periodItems, scope, periodPrefix])

  const groupTitle = (key: string) => (scope === 'year' ? monthLabel(parseYmd(key + '-01')) : longDay(key) + (key === today ? ' · aujourd’hui' : ''))

  const empty = data && periodItems.length === 0 && (
    <p className="rounded-xl border border-dashed border-gray-200 py-10 text-center text-sm text-gray-400">
      Rien de prévu {scope === 'year' ? 'cette année' : 'ce mois-ci'}.
    </p>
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
          <div className="relative">
            <Button onClick={() => setAddMenu(v => !v)} className="bg-violet-600 hover:bg-violet-700" aria-expanded={addMenu}>
              <Plus className="h-4 w-4" /> Ajouter
            </Button>
            {addMenu && (
              <>
                <div className="fixed inset-0 z-30" onClick={() => setAddMenu(false)} />
                <div className="absolute right-0 z-40 mt-2 w-64 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-lg">
                  <button onClick={() => { setAddMenu(false); setForm(emptyEntry(today)) }}
                    className="flex w-full items-start gap-3 px-4 py-3 text-left hover:bg-gray-50">
                    <CalendarDays className="mt-0.5 h-4 w-4 text-violet-600" />
                    <span><span className="block text-sm font-semibold text-gray-900">Rendez-vous</span>
                      <span className="text-xs text-gray-500">Réunion, kourel, conférence… sur un ou plusieurs jours</span></span>
                  </button>
                  <button onClick={() => { setAddMenu(false); setEventDate(today) }}
                    className="flex w-full items-start gap-3 border-t border-gray-100 px-4 py-3 text-left hover:bg-gray-50">
                    <Wallet className="mt-0.5 h-4 w-4 text-pink-600" />
                    <span><span className="block text-sm font-semibold text-gray-900">Événement à cotisation</span>
                      <span className="text-xs text-gray-500">Montants par catégorie, transport — visible dans Finance</span></span>
                  </button>
                </div>
              </>
            )}
          </div>
        )}
      </div>

      {/* Barre : période, vues, filtres */}
      <div className="space-y-3 rounded-xl border border-gray-200 bg-white p-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex items-center gap-1">
            <button onClick={() => shift(-1)} className="rounded-lg p-2 text-gray-500 hover:bg-gray-100"
              aria-label={scope === 'year' ? 'Année précédente' : 'Mois précédent'}><ChevronLeft className="h-5 w-5" /></button>
            <p className="min-w-[9.5rem] text-center text-base font-semibold capitalize text-gray-900">
              {scope === 'year' ? year : monthLabel(cursor)}
            </p>
            <button onClick={() => shift(1)} className="rounded-lg p-2 text-gray-500 hover:bg-gray-100"
              aria-label={scope === 'year' ? 'Année suivante' : 'Mois suivant'}><ChevronRight className="h-5 w-5" /></button>
            <button onClick={() => { const d = new Date(); setCursor(new Date(d.getFullYear(), d.getMonth(), 1)) }}
              className="ml-1 rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs font-medium text-gray-600 hover:bg-gray-50">Aujourd&apos;hui</button>
          </div>
          <div className="flex items-center gap-2">
            <div className="flex rounded-lg bg-gray-100 p-0.5" role="group" aria-label="Période">
              {([['month', 'Mois'], ['year', 'Année']] as [Scope, string][]).map(([v, l]) => (
                <button key={v} onClick={() => setScope(v)} aria-pressed={scope === v}
                  className={`rounded-md px-3 py-1.5 text-xs font-medium ${scope === v ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500'}`}>{l}</button>
              ))}
            </div>
            <div className="flex rounded-lg bg-gray-100 p-0.5" role="group" aria-label="Affichage">
              {([['calendar', CalendarDays, 'Calendrier'], ['list', List, 'Liste'], ['cards', LayoutGrid, 'Cartes']] as [View, typeof List, string][]).map(([v, Icon, l]) => (
                <button key={v} onClick={() => setView(v)} aria-pressed={view === v} title={l} aria-label={l}
                  className={`flex items-center gap-1 rounded-md px-2.5 py-1.5 text-xs font-medium ${view === v ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500'}`}>
                  <Icon className="h-3.5 w-3.5" /><span className="hidden sm:inline">{l}</span>
                </button>
              ))}
            </div>
          </div>
        </div>
        <div className="flex gap-1.5 overflow-x-auto">
          {AGENDA_KINDS.map(k => (
            <button key={k.kind} onClick={() => toggle(k.kind)} aria-pressed={!hidden.has(k.kind)}
              className={`flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium transition-opacity ${hidden.has(k.kind) ? 'border-gray-200 text-gray-400 opacity-60' : 'border-gray-300 text-gray-700'}`}>
              <span className="h-2 w-2 rounded-full" style={{ backgroundColor: hidden.has(k.kind) ? '#d1d5db' : k.color }} />
              {k.label}
            </button>
          ))}
        </div>
      </div>

      {error && <p className="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{error.message}</p>}
      {loading && !data && <div className="flex justify-center py-10"><div className="h-7 w-7 animate-spin rounded-full border-4 border-violet-500 border-t-transparent" /></div>}

      {/* ── Calendrier ── */}
      {view === 'calendar' && scope === 'month' && (
        <>
          {/* Ordinateur : grille avec glisser-déposer */}
          <div className="hidden overflow-hidden rounded-xl border border-gray-200 bg-white md:block">
            <div className="grid grid-cols-7 border-b border-gray-200 bg-gray-50">
              {WEEKDAYS.map(d => <div key={d} className="px-2 py-2 text-center text-xs font-semibold text-gray-500">{d}</div>)}
            </div>
            <div className="grid grid-cols-7">
              {grid.map(d => {
                const list = byDay.get(d) ?? []
                const inMonth = d.startsWith(monthKey)
                return (
                  <div key={d}
                    onDragOver={e => { if (drag) e.preventDefault() }}
                    onDrop={e => { e.preventDefault(); if (drag) { move(drag.item, addDays(drag.item.date, daysBetween(drag.from, d))); setDrag(null) } }}
                    className={`group min-h-[7.5rem] border-b border-r border-gray-100 p-1.5 ${inMonth ? '' : 'bg-gray-50/60'} ${drag ? 'hover:bg-violet-50' : ''}`}>
                    <div className="mb-1 flex items-center justify-between">
                      <p className={`flex h-6 w-6 items-center justify-center rounded-full text-xs font-semibold ${d === today ? 'bg-violet-600 text-white' : inMonth ? 'text-gray-700' : 'text-gray-300'}`}>
                        {parseYmd(d).getDate()}
                      </p>
                      {canEdit && (
                        <button onClick={() => setForm(emptyEntry(d))} aria-label={`Ajouter un rendez-vous le ${longDay(d)}`}
                          className="rounded p-0.5 text-gray-300 opacity-0 hover:bg-gray-100 hover:text-violet-600 group-hover:opacity-100">
                          <Plus className="h-3.5 w-3.5" />
                        </button>
                      )}
                    </div>
                    <div className="space-y-0.5">
                      {list.slice(0, 3).map(i => chip(i, d))}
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
          {canEdit && <p className="hidden text-xs text-gray-400 md:block">Glissez un élément sur un autre jour pour changer sa date.</p>}
          {/* Téléphone : mois compact, un clic ouvre la journée */}
          <div className="md:hidden">{miniMonth(cursor, true)}</div>
        </>
      )}
      {view === 'calendar' && scope === 'year' && (
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
          {Array.from({ length: 12 }, (_, k) => miniMonth(new Date(year, k, 1)))}
        </div>
      )}

      {/* ── Liste ── */}
      {view === 'list' && (
        <div className="space-y-3">
          {empty}
          {groups.map(([key, list]) => (
            <div key={key} className="rounded-xl border border-gray-200 bg-white p-3">
              <p className={`mb-2 text-sm font-semibold capitalize ${key === today ? 'text-violet-700' : key < today.slice(0, key.length) ? 'text-gray-400' : 'text-gray-800'}`}>
                {groupTitle(key)}
              </p>
              <div className="space-y-1.5">
                {list.map(i => scope === 'year'
                  ? <div key={i.id} className="flex items-center gap-2"><span className="w-14 shrink-0 text-xs font-medium text-gray-500">{shortDay(i.date)}</span><div className="min-w-0 flex-1">{row(i)}</div></div>
                  : row(i))}
              </div>
            </div>
          ))}
        </div>
      )}

      {/* ── Cartes ── */}
      {view === 'cards' && (
        <div className="space-y-4">
          {empty}
          {(scope === 'year' ? groups : [['', periodItems] as [string, AgendaItem[]]]).map(([key, list]) => list.length > 0 && (
            <div key={key || 'all'}>
              {key && <p className="mb-2 text-sm font-semibold capitalize text-gray-800">{groupTitle(key)}</p>}
              <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">{list.map(card)}</div>
            </div>
          ))}
        </div>
      )}

      {/* Éléments d'un jour */}
      {day && (
        <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/40 sm:items-center sm:p-4"
          onClick={e => { if (e.target === e.currentTarget) setDay(null) }}>
          <div className="max-h-[90dvh] w-full overflow-y-auto rounded-t-2xl bg-white p-5 shadow-xl sm:max-w-md sm:rounded-2xl">
            <div className="mb-3 flex items-center justify-between">
              <h2 className="text-base font-bold capitalize text-gray-900">{longDay(day)}</h2>
              <button onClick={() => setDay(null)} className="text-gray-400" aria-label="Fermer"><X className="h-5 w-5" /></button>
            </div>
            <div className="space-y-1.5">{(byDay.get(day) ?? []).map(row)}</div>
            {canEdit && (
              <Button variant="ghost" className="mt-3 w-full border border-dashed border-gray-300 text-gray-600"
                onClick={() => { setForm(emptyEntry(day)); setDay(null) }}>
                <Plus className="h-4 w-4" /> Rendez-vous ce jour
              </Button>
            )}
          </div>
        </div>
      )}

      {/* Détail d'un élément */}
      {selected && (
        <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/40 sm:items-center sm:p-4"
          onClick={e => { if (e.target === e.currentTarget) setSelected(null) }}>
          <div className="max-h-[90dvh] w-full overflow-y-auto rounded-t-2xl bg-white p-5 shadow-xl sm:max-w-md sm:rounded-2xl">
            <div className="mb-3 flex items-start justify-between gap-3">
              <div className="flex min-w-0 items-start gap-2.5">
                <span className="mt-1 h-3 w-3 shrink-0 rounded-full" style={{ backgroundColor: selected.color }} />
                <div className="min-w-0">
                  <h2 className="text-lg font-bold text-gray-900">{selected.title}</h2>
                  <p className="text-sm capitalize text-gray-500">
                    {selected.end_date && selected.end_date > selected.date
                      ? `Du ${longDay(selected.date)} au ${longDay(selected.end_date)}`
                      : longDay(selected.date)}
                    {selected.time ? ` · ${selected.time}` : ''}
                  </p>
                  {selected.subtitle && <p className="text-xs text-gray-400">{selected.subtitle}</p>}
                </div>
              </div>
              <button onClick={() => setSelected(null)} className="text-gray-400" aria-label="Fermer"><X className="h-5 w-5" /></button>
            </div>

            {selected.location && <p className="mb-2 flex items-center gap-1.5 text-sm text-gray-700"><MapPin className="h-4 w-4 text-gray-400" />{selected.location}</p>}
            {selected.description && <p className="mb-3 whitespace-pre-line text-sm text-gray-600">{selected.description}</p>}

            {selected.kind === 'feast' && (
              <div className={`mb-3 rounded-lg px-3 py-2 text-sm ${selected.estimated ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-800'}`}>
                {selected.estimated
                  ? 'Date estimée par calcul. Confirmez-la ou changez-la dès l’annonce officielle.'
                  : `Date confirmée par le bureau (estimation : ${parseYmd(selected.estimated_date!).toLocaleDateString('fr-FR')}).`}
              </div>
            )}

            {selected.kind === 'event' && (
              <p className="mb-3 text-xs text-gray-500">Date limite de l&apos;événement. Cotisations et transport : Finance → Événements.</p>
            )}

            {canEdit && !selected.movable && (
              <p className="mb-3 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-600">Ce tour est déjà fait : sa date ne peut plus changer.</p>
            )}

            {canEdit && selected.movable && (
              <div className="mb-3 rounded-xl border border-gray-200 p-3">
                <label className="mb-1 block text-sm font-medium text-gray-700" htmlFor="agenda-new-date">Changer la date</label>
                <div className="flex gap-2">
                  <Input id="agenda-new-date" type="date" value={newDate ?? selected.date} onChange={e => setNewDate(e.target.value)} className="flex-1" />
                  <Button className="bg-violet-600 hover:bg-violet-700" disabled={moving || !newDate || newDate === selected.date}
                    onClick={() => newDate && move(selected, newDate)}>
                    Déplacer
                  </Button>
                </div>
                {selected.end_date && selected.end_date > selected.date && (
                  <p className="mt-1 text-xs text-gray-400">La durée du rendez-vous est conservée.</p>
                )}
              </div>
            )}

            {canEdit && selected.kind === 'feast' && (
              <div className="flex flex-wrap gap-2">
                {selected.estimated && (
                  <Button className="flex-1 bg-emerald-600 hover:bg-emerald-700" disabled={confirming}
                    onClick={() => confirmFeast({ variables: { ...feastVars(selected), date: selected.date } })}>
                    Confirmer cette date
                  </Button>
                )}
                {!selected.estimated && (
                  <Button variant="ghost" className="w-full text-gray-500" onClick={() => resetFeast({ variables: feastVars(selected) })}>
                    Revenir à l&apos;estimation
                  </Button>
                )}
              </div>
            )}

            {canEdit && selected.kind === 'entry' && (
              <div className="flex gap-2">
                <Button variant="ghost" className="flex-1 border border-gray-200"
                  onClick={() => {
                    setForm({
                      id: selected.ref_id!, title: selected.title, entry_type: selected.entry_type ?? 'autre', color: selected.color,
                      starts_on: selected.date, ends_on: selected.end_date ?? '', start_time: selected.time ?? '',
                      location: selected.location ?? '', description: selected.description ?? '',
                    })
                    setSelected(null)
                  }}>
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
                  <label className="mb-1 block text-sm font-medium text-gray-700">Type</label>
                  <select value={form.entry_type} onChange={e => setForm({ ...form, entry_type: e.target.value as EntryType })}
                    className="h-10 w-full rounded-lg border border-gray-300 px-3 text-base focus:border-violet-500 focus:outline-none sm:text-sm">
                    {ENTRY_TYPES.map(t => <option key={t.value} value={t.value}>{t.label}</option>)}
                  </select>
                </div>
                <div>
                  <label className="mb-1 block text-sm font-medium text-gray-700">Heure</label>
                  <Input type="time" value={form.start_time} onChange={e => setForm({ ...form, start_time: e.target.value })} />
                </div>
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="mb-1 block text-sm font-medium text-gray-700">Date *</label>
                  <Input type="date" value={form.starts_on} onChange={e => setForm({ ...form, starts_on: e.target.value })} />
                </div>
                <div>
                  <label className="mb-1 block text-sm font-medium text-gray-700">Jusqu&apos;au <span className="font-normal text-gray-400">(facultatif)</span></label>
                  <Input type="date" min={form.starts_on} value={form.ends_on} onChange={e => setForm({ ...form, ends_on: e.target.value })} />
                </div>
              </div>
              <div>
                <span className="mb-1 block text-sm font-medium text-gray-700">Couleur</span>
                <div className="flex flex-wrap gap-2">
                  {ENTRY_COLORS.map(c => (
                    <button key={c} type="button" onClick={() => setForm({ ...form, color: c })} aria-label={`Couleur ${c}`} aria-pressed={form.color === c}
                      className={`h-8 w-8 rounded-full border-2 transition-transform ${form.color === c ? 'scale-110 border-gray-800' : 'border-transparent'}`}
                      style={{ backgroundColor: c }} />
                  ))}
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
              <Button className="flex-1 text-white" style={{ backgroundColor: form.color }} disabled={creating || updating} onClick={saveEntry}>
                {creating || updating ? 'Enregistrement…' : 'Enregistrer'}
              </Button>
            </div>
          </div>
        </div>
      )}

      {/* Événement à cotisation (même formulaire que Finance) */}
      {eventDate !== null && (
        <EventFormModal
          dahiraId={dahiraId ?? ''}
          members={membersData?.members?.data ?? []}
          defaultDeadline={eventDate}
          onSubmit={input => createEvent({ variables: { input } })}
          saving={creatingEvent}
          onClose={() => setEventDate(null)}
        />
      )}
    </div>
  )
}
