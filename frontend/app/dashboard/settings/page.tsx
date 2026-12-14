'use client'

import { useEffect, useState } from 'react'
import { useMutation, useQuery } from '@apollo/client/react'
import { Building2, Shield, BellRing } from 'lucide-react'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { useAuthStore } from '@/store/auth.store'
import { useActiveDahira, useActiveDahiraId } from '@/hooks/useActiveDahira'
import { GET_ME } from '@/graphql/queries/dashboard'
import { UPDATE_DAHIRA } from '@/graphql/mutations/dahiras'
import { ChangePasswordModal } from '@/components/settings/ChangePasswordModal'
import { TeamManager } from '@/components/settings/TeamManager'

const ROLE_LABELS: Record<string, { label: string; color: string }> = {
  super_admin:   { label: 'Super Admin',    color: 'bg-purple-100 text-purple-700' },
  admin:         { label: 'Administrateur', color: 'bg-blue-100 text-blue-700' },
  tresorier:     { label: 'Trésorier',      color: 'bg-amber-100 text-amber-700' },
  secretaire:    { label: 'Secrétaire',     color: 'bg-teal-100 text-teal-700' },
  organisateur:  { label: 'Organisateur',   color: 'bg-indigo-100 text-indigo-700' },
  membre:        { label: 'Membre',         color: 'bg-gray-100 text-gray-600' },
}

export default function SettingsPage() {
  const { user: storeUser } = useAuthStore()
  const activeDahira = useActiveDahira()
  const dahiraId = useActiveDahiraId()

  const [pwdTarget, setPwdTarget] = useState<{ id: string; name: string } | null>(null)

  const { data: meData } = useQuery(GET_ME)

  const me     = meData?.me ?? storeUser
  const dahira = activeDahira ?? me?.dahira

  const [reminders24h, setReminders24h] = useState(true)
  const [reminders2h, setReminders2h] = useState(true)
  const [tourTime, setTourTime] = useState('16:00')
  const [updateDahira, { loading: savingReminders }] = useMutation(UPDATE_DAHIRA)

  useEffect(() => {
    if (!dahira) return
    setReminders24h(dahira.reminders_24h_enabled ?? true)
    setReminders2h(dahira.reminders_2h_enabled ?? true)
    setTourTime((dahira.default_tour_time ?? '16:00:00').slice(0, 5))
  }, [dahira?.id, dahira?.reminders_24h_enabled, dahira?.reminders_2h_enabled, dahira?.default_tour_time])

  async function saveReminderSettings() {
    if (!dahiraId) return
    try {
      await updateDahira({
        variables: {
          id: dahiraId,
          default_tour_time: tourTime,
          reminders_24h_enabled: reminders24h,
          reminders_2h_enabled: reminders2h,
        },
      })
      alert('Réglages de notification enregistrés.')
    } catch (e: any) {
      alert(e?.message ?? "Erreur lors de l'enregistrement.")
    }
  }

  return (
    <div className="space-y-6">
      {pwdTarget && (
        <ChangePasswordModal
          userId={pwdTarget.id}
          userName={pwdTarget.name}
          onClose={() => setPwdTarget(null)}
        />
      )}

      {/* En-tête */}
      <div>
        <h1 className="text-2xl font-bold text-gray-900">Paramètres</h1>
        <p className="text-sm text-gray-500 mt-1">Configuration du Dahira et de l'équipe dirigeante</p>
      </div>

      {/* Profil Dahira */}
      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <Building2 className="h-5 w-5 text-emerald-600" />
            Profil du Dahira
          </CardTitle>
        </CardHeader>
        <CardContent>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <InfoRow label="Nom"       value={dahira?.name} />
            <InfoRow label="Slug"      value={dahira?.slug} mono />
            <InfoRow label="Ville"     value={dahira?.city} />
            <InfoRow label="Pays"      value={dahira?.country} />
            <InfoRow label="Téléphone" value={dahira?.phone} />
            <InfoRow label="Email"     value={dahira?.email} />
            <InfoRow label="Statut"    value={dahira?.is_active ? 'Actif' : 'Inactif'} />
          </div>
        </CardContent>
      </Card>

      {/* Rappels automatiques */}
      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <BellRing className="h-5 w-5 text-emerald-600" />
            Rappels automatiques WhatsApp/SMS
          </CardTitle>
        </CardHeader>
        <CardContent>
          {!dahiraId ? (
            <p className="text-sm text-gray-500">Sélectionnez une dahira pour configurer les rappels.</p>
          ) : (
            <div className="space-y-4">
              <div className="flex items-center justify-between">
                <div>
                  <p className="text-sm font-medium text-gray-900">Rappel 24h avant le tour</p>
                  <p className="text-xs text-gray-500">Envoyé automatiquement au membre et à ses équipiers de tâches</p>
                </div>
                <ToggleSwitch checked={reminders24h} onChange={setReminders24h} />
              </div>
              <div className="flex items-center justify-between">
                <div>
                  <p className="text-sm font-medium text-gray-900">Rappel 2h avant le tour</p>
                  <p className="text-xs text-gray-500">Dernier rappel avant le début du tour</p>
                </div>
                <ToggleSwitch checked={reminders2h} onChange={setReminders2h} />
              </div>
              <div className="flex items-center justify-between gap-4">
                <div>
                  <p className="text-sm font-medium text-gray-900">Heure habituelle des tours</p>
                  <p className="text-xs text-gray-500">Utilisée pour calculer le moment des rappels</p>
                </div>
                <input
                  type="time"
                  value={tourTime}
                  onChange={(e) => setTourTime(e.target.value)}
                  className="h-9 rounded-lg border border-gray-200 px-3 text-sm"
                />
              </div>
              <div className="flex justify-end pt-2">
                <Button size="sm" onClick={saveReminderSettings} loading={savingReminders}>
                  Enregistrer
                </Button>
              </div>
            </div>
          )}
        </CardContent>
      </Card>

      {/* Mon profil */}
      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <Shield className="h-5 w-5 text-emerald-600" />
            Mon profil
          </CardTitle>
        </CardHeader>
        <CardContent>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <InfoRow label="Nom"   value={me?.name} />
            <InfoRow label="Email" value={me?.email} />
            <div>
              <p className="text-xs font-medium text-gray-500 mb-1.5">Rôles</p>
              <div className="flex flex-wrap gap-1.5">
                {(me?.roles ?? []).map((role: string) => {
                  const cfg = ROLE_LABELS[role] ?? { label: role, color: 'bg-gray-100 text-gray-600' }
                  return (
                    <span key={role} className={`rounded-full px-2.5 py-1 text-xs font-medium ${cfg.color}`}>
                      {cfg.label}
                    </span>
                  )
                })}
              </div>
            </div>
          </div>
        </CardContent>
      </Card>

      {/* Équipe dirigeante : comptes, rôles, permissions */}
      <TeamManager dahiraId={dahiraId} onChangePassword={setPwdTarget} />

      <div className="text-center text-xs text-gray-400 pt-4">
        SGD v1.0 · Laravel 12 · Next.js 16 · GraphQL
      </div>
    </div>
  )
}

function ToggleSwitch({ checked, onChange }: { checked: boolean; onChange: (v: boolean) => void }) {
  return (
    <button
      type="button"
      role="switch"
      aria-checked={checked}
      onClick={() => onChange(!checked)}
      className={`relative h-6 w-11 shrink-0 rounded-full transition-colors ${checked ? 'bg-emerald-600' : 'bg-gray-200'}`}
    >
      <span
        className={`absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform ${checked ? 'translate-x-5' : 'translate-x-0.5'}`}
      />
    </button>
  )
}

function InfoRow({ label, value, mono = false }: { label: string; value?: string | null; mono?: boolean }) {
  return (
    <div>
      <p className="text-xs font-medium text-gray-500">{label}</p>
      <p className={`mt-0.5 text-sm text-gray-900 ${mono ? 'font-mono' : ''}`}>
        {value ?? <span className="text-gray-400">—</span>}
      </p>
    </div>
  )
}
