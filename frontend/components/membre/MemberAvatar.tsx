const BACKEND = (process.env.NEXT_PUBLIC_GRAPHQL_URL ?? '').replace(/\/graphql$/, '')

const COLORS = [
  'bg-emerald-500', 'bg-blue-500', 'bg-violet-500', 'bg-amber-500',
  'bg-rose-500', 'bg-teal-500', 'bg-indigo-500', 'bg-orange-500',
]

interface Props {
  firstName: string
  lastName?: string
  photoUrl?: string | null
  size?: 'md' | 'lg'
}

export function MemberAvatar({ firstName, lastName, photoUrl, size = 'md' }: Props) {
  const dims = size === 'lg' ? 'h-16 w-16 text-2xl' : 'h-12 w-12 text-lg'
  const color = COLORS[(firstName.charCodeAt(0) || 0) % COLORS.length]
  const src = photoUrl ? (photoUrl.startsWith('http') ? photoUrl : BACKEND + photoUrl) : null
  const initials = `${firstName.charAt(0)}${lastName?.charAt(0) ?? ''}`.toUpperCase()

  return (
    <div className={`flex shrink-0 items-center justify-center overflow-hidden rounded-2xl font-bold text-white ${dims} ${src ? '' : color}`}>
      {src
        // eslint-disable-next-line @next/next/no-img-element
        ? <img src={src} alt={firstName} className="h-full w-full object-cover" />
        : initials}
    </div>
  )
}
