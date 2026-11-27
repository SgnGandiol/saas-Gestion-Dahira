'use client'

import { useMemo, useState } from 'react'
import { useMutation, useQuery } from '@apollo/client/react'
import { MessageCircle, Send, Users, Home, RotateCcw, ListChecks, CheckCircle2, XCircle, Clock } from 'lucide-react'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { useActiveDahiraId } from '@/hooks/useActiveDahira'
import { GET_NOTIFICATIONS, GET_NOTIFICATION_STATS } from '@/graphql/queries/notifications'
import { SEND_NOTIFICATION } from '@/graphql/mutations/notifications'
import { GET_ROTATIONS } from '@/graphql/queries/rotations'
import { GET_HOUSES } from '@/graphql/queries/families'
import { GET_MEMBERS } from '@/graphql/queries/members'
import { formatDate } from '@/lib/utils'
import type { Notification, NotificationAudienceType, NotificationChannel } from '@/types'

const TEMPLATE_OPTIONS: { value: string; label: string }[] = [
  { value: 'tour_created', label: 'Nouveau tour programmé' },
  { value: 'tour_reminder_24h', label: 'Rappel — 24h avant' },
  { value: 'tour_reminder_2h', label: 'Rappel — 2h avant' },
  { value: 'custom', label: 'Message personnalisé' },
]

const STATUS_BADGE: Record<string, { label: string; className: string; icon: typeof CheckCircle2 }> = {
  sent:      { label: 'Envoyé',    className: 'bg-blue-100 text-blue-700',      icon: CheckCircle2 },
  delivered: { label: 'Délivré',   className: 'bg-emerald-100 text-emerald-700', icon: CheckCircle2 },
  pending:   { label: 'En attente', className: 'bg-amber-100 text-amber-700',    icon: Clock },
  failed:    { label: 'Échec',     className: 'bg-red-100 text-red-700',        icon: XCircle },
}

export default function NotificationsPage() {
  const dahiraId = useActiveDahiraId()

  const [audienceType, setAudienceType] = useState<NotificationAudienceType>('all')
  const [rotationId, setRotationId] = useState('')
  const [houseId, setHouseId] = useState('')
  const [memberIds, setMemberIds] = useState<string[]>([])
  const [channel, setChannel] = useState<NotificationChannel>('whatsapp')
  const [template, setTemplate] = useState('tour_created')
  const [customMessage, setCustomMessage] = useState('')

  const [historyFilter, setHistoryFilter] = useState<{ channel?: string; status?: string }>({})

  const { data: rotationsData } = useQuery(GET_ROTATIONS, {
    variables: { dahira_id: dahiraId, first: 50, page: 1 },
    skip: !dahiraId,
  })
  const { data: housesData } = useQuery(GET_HOUSES, {
    variables: { dahira_id: dahiraId, first: 100, page: 1 },
    skip: !dahiraId,
  })
  const { data: membersData } = useQuery(GET_MEMBERS, {
    variables: { dahira_id: dahiraId, first: 500, page: 1 },
    skip: !dahiraId,
  })

  const { data: historyData, loading: historyLoading, refetch: refetchHistory } = useQuery(GET_NOTIFICATIONS, {
    variables: { dahira_id: dahiraId, channel: historyFilter.channel || undefined, status: historyFilter.status || undefined },
    skip: !dahiraId,
    fetchPolicy: 'cache-and-network',
  })
  const { data: statsData, refetch: refetchStats } = useQuery(GET_NOTIFICATION_STATS, {
    variables: { dahira_id: dahiraId },
    skip: !dahiraId,
  })

  const [sendNotification, { loading: sending }] = useMutation(SEND_NOTIFICATION)

  const rotations = rotationsData?.rotations?.data ?? []
  const houses = housesData?.houses?.data ?? []
  const members = membersData?.members?.data ?? []
  const history: Notification[] = historyData?.notifications?.data ?? []
  const stats = statsData?.notificationStats

  const audienceCount = useMemo(() => {
    if (audienceType === 'all') return members.filter((m: any) => m.is_active).length
    if (audienceType === 'house') return members.filter((m: any) => m.house?.id === houseId).length
    if (audienceType === 'custom') return memberIds.length
    if (audienceType === 'rotation') {
      const r = rotations.find((r: any) => r.id === rotationId)
      if (!r) return 0
      return 1 + (r.assignments?.length ?? 0)
    }
    return 0
  }, [audienceType, houseId, memberIds, rotationId, members, rotations])

  async function handleSend() {
    if (!dahiraId) return
    if (template === 'custom' && !customMessage.trim()) {
      alert('Merci de saisir un message pour le template personnalisé.')
      return
    }
    if (audienceType === 'rotation' && !rotationId) {
      alert('Sélectionnez un tour.')
      return
    }
    if (audienceType === 'house' && !houseId) {
      alert('Sélectionnez une maison.')
      return
    }
    if (audienceType === 'custom' && memberIds.length === 0) {
      alert('Sélectionnez au moins un membre.')
      return
    }
    if (!confirm(`Envoyer ce message à ${audienceCount} membre(s) via ${channel === 'whatsapp' ? 'WhatsApp' : 'SMS'} ?`)) {
      return
    }

    try {
      const { data } = await sendNotification({
        variables: {
          dahira_id: dahiraId,
          audience: {
            type: audienceType,
            rotation_id: audienceType === 'rotation' ? rotationId : undefined,
            house_id: audienceType === 'house' ? houseId : undefined,
            member_ids: audienceType === 'custom' ? memberIds : undefined,
          },
          channel,
          template,
          custom_message: template === 'custom' ? customMessage : undefined,
        },
      })
      const payload = data?.sendNotification
      alert(`${payload.sent_count}/${payload.recipients_count} messages envoyés (${payload.failed_count} échec(s)).`)
      setCustomMessage('')
      setMemberIds([])
      refetchHistory()
      refetchStats()
    } catch (e: any) {
      alert(e?.message ?? "Erreur lors de l'envoi.")
    }
  }

  if (!dahiraId) {
    return <p className="text-sm text-gray-500">Sélectionnez une dahira pour accéder aux notifications.</p>
  }

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-gray-900">Notifications</h1>
        <p className="text-sm text-gray-500 mt-1">Communiquez avec vos membres par WhatsApp ou SMS</p>
      </div>

      {/* KPIs communication */}
      {stats && (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <Card>
            <CardContent className="pt-6 flex items-center justify-between">
              <div>
                <p className="text-sm text-gray-500">Total envoyés</p>
                <p className="text-2xl font-bold text-gray-900">{stats.total_sent}</p>
              </div>
              <Send className="h-6 w-6 text-emerald-600" />
            </CardContent>
          </Card>
          <Card>
            <CardContent className="pt-6 flex items-center justify-between">
              <div>
                <p className="text-sm text-gray-500">Échecs</p>
                <p className="text-2xl font-bold text-red-600">{stats.total_failed}</p>
              </div>
              <XCircle className="h-6 w-6 text-red-500" />
            </CardContent>
          </Card>
          {stats.channels.map((c: any) => (
            <Card key={c.channel}>
              <CardContent className="pt-6 flex items-center justify-between">
                <div>
                  <p className="text-sm text-gray-500">{c.channel === 'whatsapp' ? 'WhatsApp' : 'SMS'}</p>
                  <p className="text-sm text-gray-900">
                    {c.sent + c.delivered} envoyés · {c.pending} en attente · {c.failed} échecs
                  </p>
                </div>
                <MessageCircle className="h-6 w-6 text-emerald-600" />
              </CardContent>
            </Card>
          ))}
        </div>
      )}

      {/* Composer */}
      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <Send className="h-5 w-5 text-emerald-600" />
            Envoyer un message
          </CardTitle>
        </CardHeader>
        <CardContent className="space-y-5">
          {/* Audience */}
          <div>
            <p className="text-xs font-medium text-gray-500 mb-2">Destinataires</p>
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
              {[
                { value: 'all', label: 'Tous les membres', icon: Users },
                { value: 'rotation', label: "Membres d'un tour", icon: RotateCcw },
                { value: 'house', label: "Membres d'une maison", icon: Home },
                { value: 'custom', label: 'Sélection manuelle', icon: ListChecks },
              ].map(({ value, label, icon: Icon }) => (
                <button
                  key={value}
                  onClick={() => setAudienceType(value as NotificationAudienceType)}
                  className={`flex flex-col items-center gap-1.5 rounded-xl border p-3 text-xs font-medium transition-colors ${
                    audienceType === value
                      ? 'border-emerald-600 bg-emerald-50 text-emerald-700'
                      : 'border-gray-200 text-gray-600 hover:bg-gray-50'
                  }`}
                >
                  <Icon className="h-4 w-4" />
                  {label}
                </button>
              ))}
            </div>
          </div>

          {audienceType === 'rotation' && (
            <select
              className="h-10 w-full rounded-lg border border-gray-200 px-3 text-sm"
              value={rotationId}
              onChange={(e) => setRotationId(e.target.value)}
            >
              <option value="">Sélectionner un tour…</option>
              {rotations.map((r: any) => (
                <option key={r.id} value={r.id}>
                  {formatDate(r.scheduled_date)} · {r.house?.label || r.house?.address} · {r.member?.full_name ?? 'Non assigné'}
                </option>
              ))}
            </select>
          )}

          {audienceType === 'house' && (
            <select
              className="h-10 w-full rounded-lg border border-gray-200 px-3 text-sm"
              value={houseId}
              onChange={(e) => setHouseId(e.target.value)}
            >
              <option value="">Sélectionner une maison…</option>
              {houses.map((h: any) => (
                <option key={h.id} value={h.id}>{h.label || h.address}</option>
              ))}
            </select>
          )}

          {audienceType === 'custom' && (
            <div className="max-h-48 overflow-y-auto rounded-lg border border-gray-200 p-2 space-y-1">
              {members.map((m: any) => (
                <label key={m.id} className="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-gray-50">
                  <input
                    type="checkbox"
                    checked={memberIds.includes(m.id)}
                    onChange={(e) =>
                      setMemberIds((prev) =>
                        e.target.checked ? [...prev, m.id] : prev.filter((id) => id !== m.id)
                      )
                    }
                  />
                  {m.full_name}
                  {!m.phone && <span className="text-xs text-gray-400">(sans téléphone)</span>}
                </label>
              ))}
            </div>
          )}

          <p className="text-xs text-gray-500">{audienceCount} destinataire(s) potentiel(s)</p>

          {/* Channel + Template */}
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <p className="text-xs font-medium text-gray-500 mb-2">Canal</p>
              <div className="flex gap-2">
                {(['whatsapp', 'sms'] as const).map((c) => (
                  <button
                    key={c}
                    onClick={() => setChannel(c)}
                    className={`flex-1 rounded-lg border px-3 py-2 text-sm font-medium transition-colors ${
                      channel === c
                        ? 'border-emerald-600 bg-emerald-50 text-emerald-700'
                        : 'border-gray-200 text-gray-600 hover:bg-gray-50'
                    }`}
                  >
                    {c === 'whatsapp' ? 'WhatsApp' : 'SMS'}
                  </button>
                ))}
              </div>
              {channel === 'whatsapp' && (
                <p className="mt-1 text-xs text-gray-400">Bascule automatiquement en SMS si WhatsApp échoue.</p>
              )}
            </div>

            <div>
              <p className="text-xs font-medium text-gray-500 mb-2">Modèle de message</p>
              <select
                className="h-10 w-full rounded-lg border border-gray-200 px-3 text-sm"
                value={template}
                onChange={(e) => setTemplate(e.target.value)}
              >
                {TEMPLATE_OPTIONS.map((t) => (
                  <option key={t.value} value={t.value}>{t.label}</option>
                ))}
              </select>
            </div>
          </div>

          {template === 'custom' && (
            <textarea
              className="w-full rounded-lg border border-gray-200 p-3 text-sm"
              rows={4}
              placeholder="Votre message…"
              value={customMessage}
              onChange={(e) => setCustomMessage(e.target.value)}
            />
          )}

          {template !== 'custom' && audienceType !== 'rotation' && (
            <p className="text-xs text-amber-600 bg-amber-50 rounded-lg px-3 py-2">
              Les modèles de rappel de tour utilisent la date/heure/maison du tour — choisissez l'audience « Membres d'un tour » pour un rendu complet.
            </p>
          )}

          <div className="flex justify-end">
            <Button onClick={handleSend} loading={sending}>
              <Send className="h-4 w-4" />
              Envoyer
            </Button>
          </div>
        </CardContent>
      </Card>

      {/* Historique */}
      <Card>
        <CardHeader>
          <CardTitle className="flex items-center justify-between">
            <span className="flex items-center gap-2">
              <ListChecks className="h-5 w-5 text-emerald-600" />
              Historique des envois
            </span>
            <div className="flex gap-2">
              <select
                className="h-8 rounded-lg border border-gray-200 px-2 text-xs"
                value={historyFilter.channel ?? ''}
                onChange={(e) => setHistoryFilter((f) => ({ ...f, channel: e.target.value || undefined }))}
              >
                <option value="">Tous canaux</option>
                <option value="whatsapp">WhatsApp</option>
                <option value="sms">SMS</option>
              </select>
              <select
                className="h-8 rounded-lg border border-gray-200 px-2 text-xs"
                value={historyFilter.status ?? ''}
                onChange={(e) => setHistoryFilter((f) => ({ ...f, status: e.target.value || undefined }))}
              >
                <option value="">Tous statuts</option>
                <option value="sent">Envoyé</option>
                <option value="delivered">Délivré</option>
                <option value="pending">En attente</option>
                <option value="failed">Échec</option>
              </select>
            </div>
          </CardTitle>
        </CardHeader>
        <CardContent>
          {historyLoading && history.length === 0 ? (
            <div className="space-y-2">
              {[1, 2, 3].map((i) => <div key={i} className="h-10 animate-pulse rounded-lg bg-gray-100" />)}
            </div>
          ) : history.length === 0 ? (
            <p className="text-sm text-gray-500">Aucun envoi pour le moment.</p>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="text-left text-xs text-gray-500 border-b border-gray-100">
                    <th className="py-2 pr-3">Destinataire</th>
                    <th className="py-2 pr-3">Canal</th>
                    <th className="py-2 pr-3">Modèle</th>
                    <th className="py-2 pr-3">Statut</th>
                    <th className="py-2 pr-3">Envoyé le</th>
                  </tr>
                </thead>
                <tbody>
                  {history.map((n) => {
                    const badge = STATUS_BADGE[n.status]
                    const Icon = badge?.icon ?? Clock
                    return (
                      <tr key={n.id} className="border-b border-gray-50 last:border-0">
                        <td className="py-2 pr-3 text-gray-900">{n.member?.full_name ?? '—'}</td>
                        <td className="py-2 pr-3 text-gray-600">{n.channel === 'whatsapp' ? 'WhatsApp' : 'SMS'}</td>
                        <td className="py-2 pr-3 text-gray-600">{TEMPLATE_OPTIONS.find((t) => t.value === n.template)?.label ?? n.template}</td>
                        <td className="py-2 pr-3">
                          <span className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium ${badge?.className ?? 'bg-gray-100 text-gray-600'}`}>
                            <Icon className="h-3 w-3" />
                            {badge?.label ?? n.status}
                          </span>
                          {n.status === 'failed' && n.error && (
                            <p className="mt-0.5 text-xs text-red-500">{n.error}</p>
                          )}
                        </td>
                        <td className="py-2 pr-3 text-gray-500">{n.sent_at ? formatDate(n.sent_at) : '—'}</td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  )
}
