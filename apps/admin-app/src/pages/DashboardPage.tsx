import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { alpha } from '@shared/colors'
import { Button, ChevronRight, Icon, SectionTitle, StatusChip } from '@shared/ui'
import type { IconName } from '@shared/ui'
import { apiGet, listData, signOut } from '../lib/api'
import { getAdminSession } from '../lib/auth'
import { BellIcon, useNotifications } from '../lib/notifications'

type Me = { nombre: string }
type Business = { id: number; nombre: string; logo_url: string | null }
type Summary = {
  qr: { hoy: { generados: number; utilizados: number } }
  // Solo llega para el administrador general.
  clientes_activos?: { semana: number }
}
// `badge` es una etiqueta al lado del nombre (por ejemplo, cuantas apelaciones esperan respuesta).
type MenuItem = { to: string; icon: IconName; label: string; badge?: string }

// Pantallas del negocio que ya estan construidas (las que faltan no se muestran).
const BUSINESS_MENU: MenuItem[] = [
  { to: '/clients', icon: 'clients', label: 'Clientes del negocio' },
  { to: '/points', icon: 'points', label: 'Movimientos de puntos' },
  { to: '/qr', icon: 'qr', label: 'Códigos QR' },
  { to: '/products', icon: 'product', label: 'Productos' },
  { to: '/statistics', icon: 'stats', label: 'Estadísticas' },
  { to: '/account', icon: 'key', label: 'Mi cuenta' },
]

// Perfil publico (portada, foto de perfil y enlaces): el negocio edita el suyo y el administrador general el de cualquiera.
const MY_BUSINESS: MenuItem = { to: '/business', icon: 'business', label: 'Mi negocio' }
const BUSINESS_PROFILES: MenuItem = { to: '/business', icon: 'palette', label: 'Perfiles de negocio' }

const PLATFORM_MENU: MenuItem[] = [
  { to: '/businesses', icon: 'business', label: 'Negocios' },
  { to: '/users', icon: 'user', label: 'Usuarios' },
  { to: '/administrators', icon: 'shield', label: 'Administradores' },
  { to: '/adjustments', icon: 'adjust', label: 'Ajustes de puntos' },
]

// Apelaciones de cuentas desactivadas y negocios suspendidos: las revisa el administrador general.
const APPEALS: MenuItem = { to: '/appeals', icon: 'clipboard', label: 'Apelaciones' }

function MenuList({ items }: { items: MenuItem[] }) {
  return (
    <div className="grid gap-2 md:grid-cols-2">
      {items.map((item) => (
        <Link className="pb-card flex items-center gap-3 rounded-xl px-4 py-3.5 text-left transition-all active:scale-[0.98]" key={item.to} to={item.to}>
          <Icon className="w-7 text-xl" name={item.icon} />
          <span className="flex-1 text-sm font-semibold text-ink">{item.label}</span>
          {item.badge && <StatusChip label={item.badge} status="PENDIENTE" />}
          <ChevronRight size={14} />
        </Link>
      ))}
    </div>
  )
}

export function DashboardPage() {
  const navigate = useNavigate()
  const role = getAdminSession()?.role
  const isGeneral = role === 'ADMINISTRADOR_GENERAL'
  const [me, setMe] = useState<Me | null>(null)
  const [business, setBusiness] = useState<Business | null>(null)
  // Hasta que responde /businesses el nombre queda vacio, para no mostrar "-" ni el nombre de la cuenta un instante.
  const [businessLoaded, setBusinessLoaded] = useState(false)
  const [summary, setSummary] = useState<Summary | null>(null)
  const [closing, setClosing] = useState(false)
  // Apelaciones que esperan respuesta (solo el administrador general).
  const [pendingAppeals, setPendingAppeals] = useState(0)
  // Canjes que faltan por entregar (pendientes y confirmados), para "Gestionar canjes".
  const [pendingRedemptions, setPendingRedemptions] = useState(0)
  // Notificaciones sin leer del negocio (canjes de sus recompensas).
  const { unread } = useNotifications()

  useEffect(() => {
    apiGet<Me>('/auth/me').then((response) => setMe(response.data)).catch(() => setMe(null))
    apiGet<Summary>('/statistics').then((response) => setSummary(response.data)).catch(() => setSummary(null))
    apiGet<{ por_atender: number }>('/redemptions/business/summary')
      .then((response) => setPendingRedemptions(response.data.por_atender))
      .catch(() => setPendingRedemptions(0))
    if (isGeneral) {
      apiGet<{ pendientes: number }>('/admin/appeals/summary')
        .then((response) => setPendingAppeals(response.data.pendientes))
        .catch(() => setPendingAppeals(0))
    } else {
      apiGet<Business[]>('/businesses')
        .then((response) => setBusiness(listData(response.data)[0] ?? null))
        .catch(() => setBusiness(null))
        .finally(() => setBusinessLoaded(true))
    }
  }, [isGeneral])

  const appealsItem: MenuItem = pendingAppeals > 0 ? { ...APPEALS, badge: pendingAppeals === 1 ? '1 pendiente' : `${pendingAppeals} pendientes` } : APPEALS

  // Cierra la sesion tambien en el servidor; sin conexion se borra de todos modos de este navegador.
  async function logout() {
    setClosing(true)
    await signOut()
    navigate('/login', { replace: true })
  }

  // Tarjetas de arriba: QR del dia para todos y clientes activos solo para el administrador general.
  const stats: { label: string; value: number; hint: string; icon: IconName; color: string }[] = summary
    ? [
        {
          label: 'QR generados hoy',
          value: summary.qr.hoy.generados,
          hint: `${summary.qr.hoy.utilizados.toLocaleString('es-MX')} canjeados · ver semana y mes`,
          icon: 'qr',
          color: 'var(--pb-blue-ink)',
        },
        ...(isGeneral && summary.clientes_activos
          ? [{ label: 'Clientes activos', value: summary.clientes_activos.semana, hint: 'últimos 7 días', icon: 'clients' as IconName, color: 'var(--pb-purple-ink)' }]
          : []),
      ]
    : []

  return (
    <div className="flex flex-1 flex-col" style={{ background: isGeneral ? 'linear-gradient(180deg, var(--pb-bg-general) 0%, var(--pb-bg) 100%)' : 'linear-gradient(180deg, var(--pb-bg-business) 0%, var(--pb-bg) 100%)' }}>
      <div className="px-5 pb-4 pt-5" style={{ borderBottom: '1px solid var(--pb-veil-6)' }}>
        {isGeneral ? (
          <div className="flex items-center justify-between gap-3">
            <div className="min-w-0">
              <p className="mb-0.5 font-display text-xs uppercase tracking-widest text-ink-40">Panel General · {me?.nombre ?? ''}</p>
              <p className="pb-text-purple font-display text-xl font-bold tracking-widest">ADMINISTRADOR GENERAL</p>
            </div>
            <button className="font-display text-xs font-semibold tracking-wide text-ink-40 hover:text-ink-70 disabled:opacity-60" disabled={closing} onClick={() => void logout()} type="button">
              {closing ? 'Saliendo...' : 'Salir'}
            </button>
          </div>
        ) : (
          <>
            <div className="mb-1 flex items-center gap-3">
              {/* Foto de perfil del negocio (la de "Mi negocio"); sin foto queda el icono. */}
              {business?.logo_url ? (
                <img
                  alt=""
                  className="h-10 w-10 shrink-0 rounded-full object-cover"
                  src={business.logo_url}
                  style={{ background: 'var(--pb-card-2)', border: '1px solid rgba(245,158,11,0.3)' }}
                />
              ) : (
                <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-xl" style={{ background: 'rgba(245,158,11,0.15)', border: '1px solid rgba(245,158,11,0.3)' }}>
                  <Icon name="business" />
                </div>
              )}
              <div className="min-w-0">
                <p className="font-display text-xs uppercase tracking-widest text-ink-40">Negocio</p>
                <p className="truncate font-display text-lg font-bold tracking-wide text-ink">{business?.nombre ?? (businessLoaded ? (me?.nombre ?? '-') : ' ')}</p>
              </div>
              <Link
                aria-label={unread > 0 ? `Notificaciones: ${unread} sin leer` : 'Notificaciones'}
                className="relative ml-auto flex h-10 w-10 shrink-0 items-center justify-center rounded-xl transition-all active:scale-90"
                style={{ background: 'var(--pb-veil-6)', border: '1px solid var(--pb-veil-10)', color: unread > 0 ? 'var(--pb-icon-gold-hi)' : 'var(--pb-ink-60)' }}
                title="Notificaciones"
                to="/notifications"
              >
                <BellIcon />
                {unread > 0 && (
                  <span className="absolute -right-1.5 -top-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 font-mono-game text-xs font-bold text-white">
                    {unread > 99 ? '99+' : unread}
                  </span>
                )}
              </Link>
              <button className="font-display text-xs font-semibold tracking-wide text-ink-40 hover:text-ink-70 disabled:opacity-60" disabled={closing} onClick={() => void logout()} type="button">
                {closing ? 'Saliendo...' : 'Salir'}
              </button>
            </div>
            <p className="font-display text-xl font-bold tracking-widest text-yellow">ADMINISTRACIÓN</p>
          </>
        )}
      </div>

      <div className="flex flex-col gap-5 px-5 py-4 pb-8">
        {stats.length > 0 && (
          <div className={`grid gap-3 ${stats.length > 1 ? 'grid-cols-2' : 'grid-cols-1'}`}>
            {stats.map((stat) => (
              <Link
                className="flex flex-col gap-2 rounded-2xl p-4 transition-all active:scale-[0.98]"
                key={stat.label}
                style={{ background: 'linear-gradient(135deg, var(--pb-card-1), var(--pb-card-2))', border: `1px solid ${alpha(stat.color, 12.55)}`, boxShadow: 'var(--pb-card-lift)' }}
                to="/statistics"
              >
                <div className="flex items-center gap-2">
                  <Icon className="text-xl" color={stat.color} name={stat.icon} />
                  <span className="flex-1 font-display text-xs font-bold tracking-wide" style={{ color: stat.color }}>
                    {stat.label}
                  </span>
                  <ChevronRight size={14} />
                </div>
                <span className="font-mono-game text-3xl font-bold text-ink">{stat.value.toLocaleString('es-MX')}</span>
                <span className="text-xs text-ink-40">{stat.hint}</span>
              </Link>
            ))}
          </div>
        )}

        <div className="flex flex-col gap-3">
          <SectionTitle className="text-ink-40">Acciones Rápidas</SectionTitle>
          {!isGeneral && (
            <Button className="w-full tracking-widest" onClick={() => navigate('/qr')}>
              <Icon className="mr-1.5" color="currentColor" name="qr" />
              GENERAR CÓDIGO QR
            </Button>
          )}
          <Link
            className="w-full rounded-xl py-3 text-center font-display text-sm font-bold tracking-widest transition-all active:scale-95"
            style={{ background: 'linear-gradient(135deg, rgba(124,58,237,0.2), rgba(124,58,237,0.08))', border: '1px solid rgba(124,58,237,0.3)', color: 'var(--pb-purple-ink)' }}
            to="/rewards"
          >
            <Icon className="mr-1.5" color="currentColor" name="reward" />
            {isGeneral ? 'RECOMPENSAS' : 'MIS RECOMPENSAS'}
          </Link>
          <Link
            className="pb-soft flex w-full flex-wrap items-center justify-center gap-x-2 gap-y-1 rounded-xl py-3 text-center font-display text-sm font-bold tracking-widest text-ink-60 transition-all active:scale-95"
            to="/redemptions"
          >
            <span>
              <Icon className="mr-1.5" color="currentColor" name="clipboard" />
              GESTIONAR CANJES
            </span>
            {/* Igual que Apelaciones: cuantos esperan que se confirmen o se entreguen. */}
            {pendingRedemptions > 0 && <StatusChip label={`${pendingRedemptions} por atender`} status="PENDIENTE" />}
          </Link>
        </div>

        <div className="flex flex-col gap-3">
          <SectionTitle className="text-ink-40">Gestión</SectionTitle>
          <MenuList items={isGeneral ? [...PLATFORM_MENU, appealsItem, BUSINESS_PROFILES, ...BUSINESS_MENU] : [MY_BUSINESS, ...BUSINESS_MENU]} />
        </div>
      </div>
    </div>
  )
}
