'use client'

import { useRef, useState } from 'react'
import { useRouter } from 'next/navigation'
import { useMutation, useQuery } from '@apollo/client/react'
import { CombinedGraphQLErrors } from '@apollo/client/errors'
import { ArrowLeft, Camera, Check, ImageUp, UserRound } from 'lucide-react'
import { ImageCropper } from '@/components/members/ImageCropper'
import { MemberAvatar } from '@/components/membre/MemberAvatar'
import {
  MY_PROFILE, PROFILE_FIELD_LABELS, UPDATE_MY_PROFILE, uploadMyPhoto,
  type MemberSelf, type MyProfileInput,
} from '@/graphql/memberSpace'
import { getActiveProfile } from '@/lib/memberProfile'

type Profile = Pick<MemberSelf, 'id' | 'first_name' | 'last_name' | 'full_name' | 'phone' | 'email' | 'profession' | 'gender' | 'photo_url' | 'profile_completion' | 'profile_missing'>
type Form = { first_name: string; last_name: string; phone: string; email: string; profession: string; gender: 'male' | 'female' }

const toForm = (p: Profile): Form => ({
  first_name: p.first_name, last_name: p.last_name, phone: p.phone ?? '', email: p.email ?? '', profession: p.profession ?? '', gender: p.gender,
})

/** Erreurs de validation par champ (Lighthouse : extensions.validation). */
function fieldErrors(e: unknown): Record<string, string> {
  if (!CombinedGraphQLErrors.is(e)) return {}
  const v = e.errors[0]?.extensions?.validation as Record<string, string[]> | undefined
  return Object.fromEntries(Object.entries(v ?? {}).map(([k, msgs]) => [k.replace(/^input\./, ''), msgs[0]]))
}

/** Espace membre : compléter son profil (photo, coordonnées) pour la carte de membre. */
export default function MyProfilePage() {
  const router = useRouter()
  const { data, loading } = useQuery<{ memberMe: Profile }>(MY_PROFILE, { fetchPolicy: 'cache-and-network' })
  const me = data?.memberMe

  return (
    <div className="space-y-4">
      <header className="flex items-center gap-3 pt-2">
        <button onClick={() => router.push('/espace')} className="rounded-xl p-2 text-gray-500 hover:bg-gray-100" aria-label="Retour">
          <ArrowLeft className="h-5 w-5" />
        </button>
        <h1 className="flex items-center gap-2 text-xl font-bold text-gray-900">
          <UserRound className="h-5 w-5 text-emerald-600" /> Mon profil
        </h1>
      </header>

      {loading && !me ? (
        <div className="flex justify-center py-10"><span className="h-6 w-6 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" /></div>
      ) : me ? (
        // key : formulaire réinitialisé quand le profil change côté serveur
        <ProfileEditor key={me.id} me={me} />
      ) : null}
    </div>
  )
}

function ProfileEditor({ me }: { me: Profile }) {
  const [form, setForm] = useState<Form>(() => toForm(me))
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [saved, setSaved] = useState(false)
  const [rawImage, setRawImage] = useState<string | null>(null)
  const [photoBusy, setPhotoBusy] = useState(false)
  const [photoError, setPhotoError] = useState<string | null>(null)
  const cameraRef = useRef<HTMLInputElement>(null)
  const galleryRef = useRef<HTMLInputElement>(null)

  const [update, { loading: saving, client }] = useMutation<{ updateMyProfile: Profile }>(UPDATE_MY_PROFILE)

  const initial = toForm(me)
  const changes = Object.fromEntries(
    (Object.keys(form) as (keyof Form)[])
      .filter((k) => form[k].trim() !== initial[k])
      .map((k) => [k, k === 'gender' ? form[k] : form[k].trim() || null]),
  ) as MyProfileInput
  const dirty = Object.keys(changes).length > 0

  function set<K extends keyof Form>(k: K, v: Form[K]) {
    setForm((f) => ({ ...f, [k]: v }))
    setErrors((e) => ({ ...e, [k]: '' }))
    setSaved(false)
  }

  async function save(e: React.FormEvent) {
    e.preventDefault()
    if (!dirty) return
    setErrors({})
    try {
      const res = await update({ variables: { input: changes }, refetchQueries: ['MemberSpace'] })
      // Valeurs enregistrées (téléphone normalisé : +221…)
      if (res.data) setForm(toForm(res.data.updateMyProfile))
      setSaved(true)
    } catch (err) {
      const fe = fieldErrors(err)
      setErrors(Object.keys(fe).length ? fe : { _: (err as Error).message })
    }
  }

  function pick(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0]
    e.target.value = ''
    if (!file) return
    if (!file.type.startsWith('image/')) return setPhotoError('Choisissez une image.')
    setPhotoError(null)
    setRawImage(URL.createObjectURL(file))
  }

  async function onCropped(blob: Blob) {
    if (rawImage) URL.revokeObjectURL(rawImage)
    setRawImage(null)
    const profile = getActiveProfile()
    if (!profile) return
    setPhotoBusy(true)
    setPhotoError(null)
    try {
      await uploadMyPhoto(blob, profile)
      await client.refetchQueries({ include: ['MyProfile', 'MemberSpace'] })
    } catch (err) {
      setPhotoError((err as Error).message)
    } finally {
      setPhotoBusy(false)
    }
  }

  const input = (k: keyof Omit<Form, 'gender'>, label: string, extra: React.InputHTMLAttributes<HTMLInputElement> = {}) => (
    <div>
      <label htmlFor={`p-${k}`} className="mb-1 block text-sm font-medium text-gray-700">{label}</label>
      <input id={`p-${k}`} value={form[k]} onChange={(e) => set(k, e.target.value)} {...extra}
        aria-invalid={!!errors[k]}
        className={`h-12 w-full rounded-2xl border bg-white px-4 text-base text-gray-900 outline-none focus:ring-2 ${errors[k] ? 'border-red-300 focus:ring-red-100' : 'border-gray-200 focus:border-emerald-500 focus:ring-emerald-100'}`} />
      {errors[k] && <p className="mt-1 text-xs text-red-600">{errors[k]}</p>}
    </div>
  )

  return (
    <>
      {/* Complétion */}
      <section className="rounded-3xl border border-gray-100 bg-white p-4 shadow-sm">
        <div className="flex items-center justify-between">
          <p className="text-sm font-semibold text-gray-900">Profil complété</p>
          <p className={`text-sm font-bold ${me.profile_completion === 100 ? 'text-emerald-700' : 'text-amber-600'}`}>{me.profile_completion} %</p>
        </div>
        <div className="mt-2 h-2 overflow-hidden rounded-full bg-gray-100">
          <div className="h-full rounded-full bg-emerald-500 transition-all" style={{ width: `${me.profile_completion}%` }} />
        </div>
        <p className="mt-2 text-xs text-gray-500">
          {me.profile_missing.length === 0
            ? 'Votre profil est prêt pour la carte de membre.'
            : `Il manque : ${me.profile_missing.map((f) => PROFILE_FIELD_LABELS[f]).join(', ')}. Ces informations serviront à votre carte de membre.`}
        </p>
      </section>

      {/* Photo */}
      <section className="flex items-center gap-4 rounded-3xl border border-gray-100 bg-white p-4 shadow-sm">
        <div className="relative">
          <MemberAvatar firstName={me.first_name} lastName={me.last_name} photoUrl={me.photo_url} size="lg" />
          {photoBusy && <span className="absolute inset-0 flex items-center justify-center rounded-2xl bg-white/70"><span className="h-5 w-5 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" /></span>}
        </div>
        <div className="min-w-0 flex-1 space-y-2">
          <p className="text-sm font-semibold text-gray-900">Photo d&apos;identité</p>
          <p className="text-xs text-gray-500">De face, visage dégagé, fond clair : elle figurera sur votre carte.</p>
          <div className="flex flex-wrap gap-2">
            <button type="button" onClick={() => cameraRef.current?.click()} disabled={photoBusy}
              className="flex h-9 items-center gap-1.5 rounded-xl bg-emerald-600 px-3 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">
              <Camera className="h-3.5 w-3.5" /> Prendre une photo
            </button>
            <button type="button" onClick={() => galleryRef.current?.click()} disabled={photoBusy}
              className="flex h-9 items-center gap-1.5 rounded-xl border border-gray-200 px-3 text-xs font-semibold text-gray-700 hover:bg-gray-50 disabled:opacity-50">
              <ImageUp className="h-3.5 w-3.5" /> Galerie
            </button>
          </div>
          {photoError && <p className="text-xs text-red-600">{photoError}</p>}
        </div>
        <input ref={cameraRef} type="file" accept="image/*" capture="user" className="hidden" onChange={pick} />
        <input ref={galleryRef} type="file" accept="image/jpeg,image/png,image/webp" className="hidden" onChange={pick} />
      </section>

      {/* Coordonnées */}
      <form onSubmit={save} className="space-y-3 rounded-3xl border border-gray-100 bg-white p-4 shadow-sm">
        <div className="grid grid-cols-2 gap-3">
          {input('first_name', 'Prénom', { autoComplete: 'given-name' })}
          {input('last_name', 'Nom', { autoComplete: 'family-name' })}
        </div>
        <div>
          <span className="mb-1 block text-sm font-medium text-gray-700">Genre</span>
          <div className="grid grid-cols-2 gap-1 rounded-2xl bg-gray-100 p-1" role="radiogroup" aria-label="Genre">
            {([['female', 'Femme'], ['male', 'Homme']] as const).map(([v, l]) => (
              <button key={v} type="button" role="radio" aria-checked={form.gender === v} onClick={() => set('gender', v)}
                className={`rounded-xl py-2 text-sm font-semibold ${form.gender === v ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500'}`}>{l}</button>
            ))}
          </div>
        </div>
        {input('phone', 'Téléphone', { type: 'tel', inputMode: 'tel', autoComplete: 'tel', placeholder: '77 123 45 67' })}
        {input('email', 'Email', { type: 'email', inputMode: 'email', autoComplete: 'email', placeholder: 'prenom@exemple.com' })}
        {input('profession', 'Profession', { autoComplete: 'organization-title', placeholder: 'Commerçant, étudiante…' })}

        {errors._ && <p className="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{errors._}</p>}
        {changes.phone !== undefined && (
          <p className="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-800">
            Le bureau vous contacte et vous envoie vos accès sur ce numéro : vérifiez-le bien.
          </p>
        )}

        <button type="submit" disabled={!dirty || saving}
          className="flex h-12 w-full items-center justify-center gap-2 rounded-2xl bg-emerald-600 text-base font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">
          {saving ? <span className="h-5 w-5 animate-spin rounded-full border-2 border-white border-t-transparent" />
            : saved && !dirty ? <><Check className="h-5 w-5" /> Enregistré</> : 'Enregistrer'}
        </button>
        <p className="text-center text-[11px] text-gray-400">Catégorie, maison et date d&apos;adhésion sont gérées par le bureau.</p>
      </form>

      {rawImage && (
        <ImageCropper imageSrc={rawImage} onConfirm={(blob) => onCropped(blob)}
          onCancel={() => { URL.revokeObjectURL(rawImage); setRawImage(null) }} />
      )}
    </>
  )
}
