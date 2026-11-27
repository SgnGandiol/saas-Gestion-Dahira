'use client'

import { useState, useRef, useEffect } from 'react'
import { useQuery } from '@apollo/client/react'
import { ChevronDown, Search, Building2, X } from 'lucide-react'
import { GET_DAHIRAS } from '@/graphql/queries/dahiras'
import { useSuperAdminStore } from '@/store/superAdmin.store'
import { Dahira } from '@/types'

export function DahiraSelector() {
  const { activeDahira, setActiveDahira, clearActiveDahira } = useSuperAdminStore()
  const [open, setOpen] = useState(false)
  const [search, setSearch] = useState('')
  const ref = useRef<HTMLDivElement>(null)

  const { data } = useQuery(GET_DAHIRAS)
  const dahiras: Dahira[] = data?.dahiras ?? []

  const filtered = dahiras.filter(
    (d) =>
      d.name.toLowerCase().includes(search.toLowerCase()) ||
      d.city?.toLowerCase().includes(search.toLowerCase())
  )

  useEffect(() => {
    function handleClick(e: MouseEvent) {
      if (ref.current && !ref.current.contains(e.target as Node)) {
        setOpen(false)
        setSearch('')
      }
    }
    document.addEventListener('mousedown', handleClick)
    return () => document.removeEventListener('mousedown', handleClick)
  }, [])

  function select(d: Dahira) {
    setActiveDahira({
      id: d.id, name: d.name, city: d.city, slug: d.slug,
      country: d.country, phone: d.phone, email: d.email,
      is_active: d.is_active, tour_day: d.tour_day,
    })
    setOpen(false)
    setSearch('')
  }

  return (
    <div ref={ref} className="relative px-3 pb-3">
      {/* Trigger */}
      <button
        onClick={() => setOpen((v) => !v)}
        className="flex w-full items-center gap-2 rounded-xl border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-left hover:border-emerald-300 hover:bg-emerald-50 transition-colors"
      >
        <Building2 className="h-3.5 w-3.5 text-emerald-600 shrink-0" />
        <span className="flex-1 truncate font-medium text-gray-800 min-w-0">
          {activeDahira ? activeDahira.name : 'Sélectionner une dahira'}
        </span>
        {activeDahira ? (
          <X
            className="h-3.5 w-3.5 text-gray-400 hover:text-red-500 shrink-0"
            onClick={(e) => { e.stopPropagation(); clearActiveDahira() }}
          />
        ) : (
          <ChevronDown className={`h-3.5 w-3.5 text-gray-400 shrink-0 transition-transform ${open ? 'rotate-180' : ''}`} />
        )}
      </button>

      {/* Dropdown */}
      {open && (
        <div className="absolute left-3 right-3 top-full mt-1 z-50 rounded-xl border border-gray-200 bg-white shadow-lg overflow-hidden">
          {/* Search */}
          <div className="border-b border-gray-100 px-3 py-2 flex items-center gap-2">
            <Search className="h-3.5 w-3.5 text-gray-400 shrink-0" />
            <input
              autoFocus
              type="text"
              placeholder="Rechercher..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              className="flex-1 text-sm outline-none bg-transparent placeholder:text-gray-400"
            />
          </div>

          {/* List */}
          <ul className="max-h-52 overflow-y-auto py-1">
            {filtered.length === 0 ? (
              <li className="px-4 py-3 text-xs text-gray-400 text-center">Aucune dahira trouvée</li>
            ) : (
              filtered.map((d) => (
                <li key={d.id}>
                  <button
                    onClick={() => select(d)}
                    className={`flex w-full items-center gap-2.5 px-4 py-2.5 text-sm text-left hover:bg-emerald-50 transition-colors ${
                      activeDahira?.id === d.id ? 'bg-emerald-50 text-emerald-700 font-semibold' : 'text-gray-800'
                    }`}
                  >
                    <span className={`h-2 w-2 rounded-full shrink-0 ${d.is_active ? 'bg-emerald-500' : 'bg-gray-300'}`} />
                    <span className="flex-1 truncate">{d.name}</span>
                    {d.city && <span className="text-xs text-gray-400 shrink-0">{d.city}</span>}
                  </button>
                </li>
              ))
            )}
          </ul>
        </div>
      )}
    </div>
  )
}
