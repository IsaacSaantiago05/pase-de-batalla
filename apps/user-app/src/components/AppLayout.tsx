import { Suspense } from 'react'
import type { ReactNode } from 'react'
import { NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { shade } from '@shared/colors'
import { LEGAL } from '@shared/legal'
import { Icon, LoadingState } from '@shared/ui'
import type { IconName } from '@shared/ui'
import { getSession } from '../lib/auth'
import { NotificationsProvider } from '../lib/notifications'
import { FinDeCarga } from '../lib/pantallaDeCarga'

// Navegacion inferior del diseño: solo aparece en las pantallas principales.
const NAV_ITEMS: { to: string; icon: IconName; label: string }[] = [
  { to: '/home', icon: 'island', label: 'Mi Isla' },
  { to: '/battle-pass', icon: 'points', label: 'Pase' },
  { to: '/rewards', icon: 'reward', label: 'Recompensas' },
  { to: '/scan-qr', icon: 'scan', label: 'Escanear' },
  { to: '/profile', icon: 'user', label: 'Perfil' },
]

function BottomNav() {
  return (
    <nav
      className="sticky bottom-0 z-20 flex items-stretch"
      style={{
        background: 'linear-gradient(180deg, var(--pb-nav-1) 0%, var(--pb-nav-2) 100%)',
        borderTop: '1px solid var(--pb-veil-7)',
        backdropFilter: 'blur(20px)',
        paddingBottom: 'env(safe-area-inset-bottom)',
      }}
    >
      {NAV_ITEMS.map((item) => (
        <NavLink className="relative flex-1 flex flex-col items-center justify-center py-2.5 gap-1 transition-all active:scale-90" key={item.to} to={item.to}>
          {({ isActive }) => (
            <>
              <Icon className="text-2xl" color={isActive ? 'var(--pb-gold-ink)' : 'var(--pb-ink-40)'} name={item.icon} />
              <span className="text-xs font-display font-semibold tracking-wide" style={{ color: isActive ? 'var(--pb-gold-ink)' : 'var(--pb-ink-40)' }}>
                {item.label}
              </span>
              {isActive && <span className="absolute bottom-0 h-0.5 w-8 rounded-full" style={{ background: 'var(--pb-gold)' }} />}
            </>
          )}
        </NavLink>
      ))}
    </nav>
  )
}

// Columna central: ancho de celular en movil y un poco mas amplia en tablet/escritorio.
export function AppLayout() {
  const { pathname } = useLocation()
  // Mientras la cuenta no acepte los terminos vigentes se ve la pantalla de aceptacion, sin navegacion.
  const showNav = NAV_ITEMS.some((item) => item.to === pathname) && getSession()?.terminos === LEGAL.version

  return (
    <div className="mx-auto flex min-h-dvh w-full max-w-md flex-col md:max-w-2xl lg:max-w-3xl" style={{ background: 'var(--pb-bg)', boxShadow: `0 0 0 1px var(--pb-veil-4), 0 32px 80px ${shade(0.8)}` }}>
      {/* Vigila los avisos del cliente (sus canjes) y muestra el aviso emergente en cualquier pantalla. */}
      <NotificationsProvider>
        <div className="flex flex-1 flex-col anim-fade-up" key={pathname}>
          {/* Las pantallas con sesion se descargan aparte (App.tsx): mientras llega su modulo se ve el aviso.
              FinDeCarga quita la pantalla de carga de index.html cuando la primera pantalla ya esta completa. */}
          <Suspense fallback={<LoadingState text="Cargando módulo..." />}>
            <FinDeCarga />
            <Outlet />
          </Suspense>
        </div>
        {showNav && <BottomNav />}
      </NotificationsProvider>
    </div>
  )
}

// Fondo de cada pantalla (cada una tiene su degradado en el diseño). Usa variables del tema, no colores fijos.
// `theme="dark"` deja la pantalla siempre oscura, para una escena que no deba cambiar con el tema.
export function Page({
  children,
  background = 'linear-gradient(180deg, var(--pb-bg) 0%, var(--pb-bg-deep) 100%)',
  className = '',
  theme,
}: {
  children: ReactNode
  background?: string
  className?: string
  theme?: 'dark'
}) {
  return (
    <div className={`flex flex-1 flex-col ${className}`} data-theme={theme} style={{ background }}>
      {children}
    </div>
  )
}

// Volver a la pantalla anterior; si se entro directo por URL, regresa al inicio.
export function useGoBack(fallback = '/home') {
  const navigate = useNavigate()

  return () => {
    const idx = (window.history.state as { idx?: number } | null)?.idx ?? 0
    if (idx > 0) navigate(-1)
    else navigate(fallback)
  }
}
