'use client'

/* eslint-disable @typescript-eslint/no-explicit-any -- formulaire repris tel quel de la page Finance */

import { useMemo, useState } from 'react'
import { X } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'

export const EVENT_TYPE_LABELS: Record<string, string> = {
  thiant: 'Thiant', ziar: 'Ziar', gamou: 'Gamou', social: 'Social', autre: 'Autre',
}
export const EVENT_COLORS = ['#8b5cf6', '#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#ec4899']

/** Création / modification d'un événement à cotisation (montants par catégorie, transport). */
export function EventFormModal({ dahiraId, members, event, defaultDeadline, onSubmit, saving, onClose }: {
  dahiraId: string
  members: any[]
  /** Date limite proposée à la création (ex. jour choisi dans l'agenda) */
  defaultDeadline?: string
  /** Événement à modifier ; absent = création */
  event?: any
  onSubmit: (input: any) => void
  saving: boolean
  onClose: () => void
}) {
  const isEdit = !!event
  const amountsOf = (list: any[] | undefined) =>
    Object.fromEntries((list ?? []).map((ca: any) => [ca.category?.id, String(ca.amount)]))

  const [name, setName]           = useState(event?.name ?? '')
  const [type, setType]           = useState(event?.type ?? 'thiant')
  const [deadline, setDeadline]   = useState(event?.deadline ?? defaultDeadline ?? '')
  const [color, setColor]         = useState(event?.color ?? EVENT_COLORS[0])
  const [description, setDesc]    = useState(event?.description ?? '')
  const [targetAmount, setTarget] = useState(event?.target_amount != null ? String(event.target_amount) : '')
  const [catAmounts, setCatAmounts]         = useState<Record<string, string>>(() => amountsOf(event?.category_amounts))
  const [transportAmounts, setTransportAmts] = useState<Record<string, string>>(() => amountsOf(event?.transport_amounts))
  const [showTransport, setShowTransport]   = useState((event?.transport_amounts?.length ?? 0) > 0)

  // Catégories déduites des membres (+ celles déjà présentes sur l'événement)
  const categories = useMemo(() => {
    const seen = new Map<string, any>()
    members.forEach(m => {
      if (m.category && !seen.has(m.category.id)) seen.set(m.category.id, m.category)
    })
    ;[...(event?.category_amounts ?? []), ...(event?.transport_amounts ?? [])].forEach((ca: any) => {
      if (ca.category && !seen.has(ca.category.id)) seen.set(ca.category.id, ca.category)
    })
    return [...seen.values()]
  }, [members, event])

  const toList = (values: Record<string, string>) => categories
    .filter(c => values[c.id] && parseFloat(values[c.id]) > 0)
    .map(c => ({ member_category_id: c.id, amount: parseFloat(values[c.id]) }))

  function submit() {
    if (!name.trim()) return alert('Le nom est obligatoire')

    const common = {
      name: name.trim(),
      type,
      color,
      // En modification, un champ vidé est envoyé à null pour l'effacer
      deadline: deadline || (isEdit ? null : undefined),
      description: description.trim() || (isEdit ? null : undefined),
      target_amount: targetAmount ? parseFloat(targetAmount) : (isEdit ? null : undefined),
      category_amounts: toList(catAmounts),
      transport_amounts: showTransport ? toList(transportAmounts) : [],
    }
    onSubmit(isEdit ? common : { dahira_id: dahiraId, ...common })
  }

  const amountGrid = (values: Record<string, string>, set: (fn: (p: Record<string, string>) => Record<string, string>) => void) => (
    <div className="space-y-2">
      {categories.map(cat => (
        <div key={cat.id} className="flex items-center gap-3">
          <div className="flex items-center gap-2 w-32 shrink-0">
            <div className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: cat.color }} />
            <span className="text-sm text-gray-700 truncate">{cat.label}</span>
          </div>
          <Input
            type="number" min="0" step="100"
            value={values[cat.id] ?? ''}
            onChange={e => { const v = e.target.value; set(p => ({ ...p, [cat.id]: v })) }}
            placeholder="0"
            className="flex-1"
          />
        </div>
      ))}
    </div>
  )

  return (
    <div className="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/50 p-4">
      <div className="w-full sm:max-w-lg sm:rounded-2xl rounded-t-2xl bg-white p-6 shadow-xl max-h-[90vh] overflow-y-auto">
        <div className="flex items-center justify-between mb-5">
          <h2 className="text-lg font-bold text-gray-900">{isEdit ? 'Modifier l\'événement' : 'Nouvel événement'}</h2>
          <button onClick={onClose}><X className="h-5 w-5 text-gray-400" /></button>
        </div>

        <div className="space-y-4">
          {/* Nom */}
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Nom *</label>
            <Input value={name} onChange={e => setName(e.target.value)} placeholder="Thiant du mois de Mouharram..." />
          </div>

          {/* Type + Couleur */}
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Type</label>
              <select value={type} onChange={e => setType(e.target.value)}
                className="h-10 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-900 focus:border-violet-500 focus:outline-none">
                {Object.entries(EVENT_TYPE_LABELS).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
              </select>
            </div>
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Couleur</label>
              <div className="flex gap-1.5 flex-wrap mt-1">
                {EVENT_COLORS.map(c => (
                  <button key={c} type="button" onClick={() => setColor(c)}
                    className={`h-7 w-7 rounded-full border-2 transition-transform ${color === c ? 'border-gray-800 scale-110' : 'border-transparent'}`}
                    style={{ backgroundColor: c }} />
                ))}
              </div>
            </div>
          </div>

          {/* Date limite */}
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Date limite (optionnel)</label>
            <Input type="date" value={deadline} onChange={e => setDeadline(e.target.value)} />
          </div>

          {/* Description */}
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Description (optionnel)</label>
            <Input value={description} onChange={e => setDesc(e.target.value)} placeholder="Précisions sur l'événement..." />
          </div>

          {/* Montants par catégorie */}
          {categories.length > 0 && (
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-2">Cotisation par catégorie (FCFA)</label>
              {amountGrid(catAmounts, setCatAmounts)}
              <p className="text-xs text-gray-400 mt-1.5">Laissez 0 pour les catégories non concernées</p>
            </div>
          )}

          {/* Transport par catégorie */}
          {categories.length > 0 && (
            <div className="rounded-xl border border-gray-200 p-3">
              <label className="flex items-center gap-2 text-sm font-medium text-gray-700">
                <input type="checkbox" checked={showTransport} onChange={e => setShowTransport(e.target.checked)}
                  className="h-4 w-4 rounded border-gray-300 accent-emerald-600" />
                Cotisation transport
              </label>
              {showTransport && (
                <div className="mt-3">
                  {amountGrid(transportAmounts, setTransportAmts)}
                  <p className="text-xs text-gray-400 mt-1.5">
                    Due par les voyageurs uniquement — par défaut tous les membres voyagent.
                  </p>
                </div>
              )}
            </div>
          )}

          {/* Objectif global (optionnel si catégories renseignées) */}
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">
              Objectif global (optionnel)
            </label>
            <Input type="number" min="0" step="1000" value={targetAmount}
              onChange={e => setTarget(e.target.value)} placeholder="Laissez vide pour calculer depuis les catégories" />
          </div>
        </div>

        <div className="mt-6 flex gap-3">
          <Button variant="ghost" className="flex-1" onClick={onClose}>Annuler</Button>
          <Button className="flex-1 text-white" style={{ backgroundColor: color }}
            disabled={saving} onClick={submit}>
            {saving ? 'Enregistrement...' : isEdit ? 'Enregistrer les modifications' : 'Créer l\'événement'}
          </Button>
        </div>
      </div>
    </div>
  )
}
