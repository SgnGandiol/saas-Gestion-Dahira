import type { Metadata, Viewport } from 'next'
import { Inter } from 'next/font/google'
import './globals.css'
import { ApolloProvider } from '@/components/layout/ApolloProvider'
import { PwaRegister } from '@/components/layout/PwaRegister'
import { InstallFab } from '@/components/layout/InstallFab'

const inter = Inter({ subsets: ['latin'] })

export const metadata: Metadata = {
  title: 'SGD — Système de Gestion des Dahira',
  description: 'Plateforme SaaS de gestion des Dahira au Sénégal',
  manifest: '/manifest.json',
  appleWebApp: {
    capable: true,
    statusBarStyle: 'black-translucent',
    title: 'SGD Dahira',
  },
  icons: {
    icon: [
      { url: '/icons/favicon-32.png', sizes: '32x32', type: 'image/png' },
      { url: '/icons/icon-192.png',   sizes: '192x192', type: 'image/png' },
    ],
    apple: { url: '/icons/apple-touch-icon.png', sizes: '180x180', type: 'image/png' },
  },
}

export const viewport: Viewport = {
  width: 'device-width',
  initialScale: 1,
  minimumScale: 1,
  themeColor: '#059669',
  // Thème clair uniquement : contrôles natifs (date, select, barre de défilement) en clair
  colorScheme: 'light',
}

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="fr" className="h-full" suppressHydrationWarning>
      <body className={`${inter.className} h-full bg-gray-50 antialiased`}>
        <ApolloProvider>{children}</ApolloProvider>
        <PwaRegister />
        <InstallFab />
      </body>
    </html>
  )
}
