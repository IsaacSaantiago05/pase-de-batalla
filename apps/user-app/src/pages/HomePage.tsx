import { useEffect, useState } from 'react'
import type { CSSProperties } from 'react'
import { Link } from 'react-router-dom'
import { alpha, dual, tone } from '@shared/colors'
import { Card, ISLAND_SKY, Icon, IslandView, LevelBadge, ProgressBar, SectionTitle, Skeleton, SkeletonGroup, formatDate, formatPoints } from '@shared/ui'
import type { IconName } from '@shared/ui'
import { Page } from '../components/AppLayout'
import { BadgeIcon, badgeName } from '../components/Badge'
import { piezasEnIsla } from '../island/datos'
import type { PiezaEnIsla, RespuestaIsla } from '../island/datos'
import { Isla3D } from '../island/Isla3D'
import { apiGet, listData } from '../lib/api'
import { BellIcon, useNotifications } from '../lib/notifications'
import { levelInfo, movementDetail, movementLabel } from '../lib/progress'
import type { BattlePassProgress, Movement } from '../lib/progress'

type Me = { nombre: string; foto_url: string | null }
type Balance = { saldo_global: number }

const ACTIONS: { to: string; icon: IconName; label: string; color: string; style: CSSProperties }[] = [
  { to: '/battle-pass', icon: 'points', label: 'PASE', color: 'text-yellow', style: { background: `linear-gradient(135deg, ${dual('#1e2a14', '#fff1cf')}, var(--pb-card-2))`, border: `1px solid ${alpha('var(--pb-gold)', 25)}` } },
  { to: '/island', icon: 'palette', label: 'ISLA', color: 'text-purple-hi', style: { background: `linear-gradient(135deg, ${dual('#1a1040', '#ece3ff')}, var(--pb-card-2))`, border: `1px solid ${alpha('var(--pb-purple)', 25)}` } },
  { to: '/scan-qr', icon: 'scan', label: 'ESCANEAR', color: 'text-green-hi', style: { background: `linear-gradient(135deg, ${dual('#0a2018', '#dcf6ea')}, var(--pb-card-2))`, border: `1px solid ${alpha('var(--pb-green)', 25)}` } },
]

const QUICK_LINKS: { to: string; icon: IconName; label: string }[] = [
  { to: '/businesses', icon: 'business', label: 'Negocios' },
  { to: '/history', icon: 'history', label: 'Historial' },
  { to: '/redemptions', icon: 'ticket', label: 'Canjes' },
  { to: '/points', icon: 'coins', label: 'Puntos' },
]

export function HomePage() {
  const [me, setMe] = useState<Me | null>(null)
  const [balance, setBalance] = useState<number | null>(null)
  const [progress, setProgress] = useState<BattlePassProgress | null>(null)
  // null mientras carga, para no decir "aún no tienes movimientos" antes de tiempo.
  const [recent, setRecent] = useState<Movement[] | null>(null)
  const [island, setIsland] = useState<{ radio: number; piezas: PiezaEnIsla[] } | 'sin-datos' | null>(null)
  // Avisos sin leer (cambios en sus canjes).
  const { unread } = useNotifications()

  useEffect(() => {
    apiGet<Me>('/auth/me').then((response) => setMe(response.data)).catch(() => setMe(null))
    apiGet<Balance>('/points/balance').then((response) => setBalance(response.data.saldo_global)).catch(() => setBalance(null))
    apiGet<BattlePassProgress>('/battle-pass/progress').then((response) => setProgress(response.data)).catch(() => setProgress(null))
    apiGet<{ data: Movement[] }>('/points/history')
      .then((response) => setRecent(listData(response.data).slice(0, 3)))
      .catch(() => setRecent([]))
    // La isla 3D del cliente con sus piezas; si no se puede cargar se queda la imagen de la isla.
    apiGet<RespuestaIsla>('/island/layout')
      .then((response) => setIsland({ radio: response.data.isla.radio, piezas: piezasEnIsla(response.data.items, response.data.isla.radio) }))
      .catch(() => setIsland('sin-datos'))
  }, [])

  const info = levelInfo(progress)

  return (
    <Page background="var(--pb-bg)">
      <div
        className="sticky top-0 z-10 flex items-center justify-between gap-3 px-5 pb-3 pt-5"
        style={{ background: 'linear-gradient(180deg, var(--pb-bg) 80%, transparent 100%)', backdropFilter: 'blur(8px)' }}
      >
        <div className="flex min-w-0 items-center gap-3">
          <div
            className="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-full text-2xl"
            style={{ background: 'linear-gradient(135deg, var(--pb-navy-1), var(--pb-navy-2))', border: '2px solid rgba(245,158,11,0.4)' }}
          >
            {/* Foto de perfil del usuario; sin foto queda el icono. */}
            {me?.foto_url ? <img alt="" className="h-full w-full object-cover" src={me.foto_url} /> : <Icon name="avatar" />}
          </div>
          <div className="min-w-0">
            <p className="truncate font-display text-base font-bold uppercase tracking-widest text-ink">{me?.nombre ?? 'Jugador'}</p>
            <div className="flex items-center gap-1.5">
              <LevelBadge level={info.level} size="sm" />
              {info.badge && <BadgeIcon badge={info.badge} size={20} />}
            </div>
          </div>
        </div>

        <div className="flex shrink-0 items-center gap-2">
          <div className="flex items-center gap-1.5 rounded-full px-3 py-1.5" style={{ background: 'linear-gradient(135deg, var(--pb-card-1), var(--pb-card-2))', border: '1px solid rgba(245,158,11,0.3)' }}>
            <Icon className="text-base" name="pointsSolid" />
            <span className="font-mono-game text-sm font-bold text-yellow">{balance === null ? '-' : formatPoints(balance)}</span>
          </div>
          <Link
            aria-label={unread > 0 ? `Notificaciones, ${unread} sin leer` : 'Notificaciones'}
            className="relative flex h-10 w-10 items-center justify-center rounded-full transition-all active:scale-90"
            style={{ background: 'var(--pb-veil-6)', border: '1px solid var(--pb-veil-10)', color: unread > 0 ? 'var(--pb-icon-gold-hi)' : 'var(--pb-ink-60)' }}
            title="Notificaciones"
            to="/notifications"
          >
            <BellIcon />
            {unread > 0 && (
              <span className="absolute -right-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 font-mono-game text-xs font-bold text-white">
                {unread > 9 ? '9+' : unread}
              </span>
            )}
          </Link>
        </div>
      </div>

      <div className="px-5 pb-3">
        <div className="mb-2 flex items-center justify-between">
          <span className="font-display text-xs font-semibold tracking-wider text-ink-50">NIVEL {info.level}</span>
          <span className="font-mono-game text-xs text-ink-60">
            {formatPoints(info.earned)} / {formatPoints(info.goal)} PTS
          </span>
        </div>
        <ProgressBar current={info.barCurrent} height={10} max={info.barMax} />
        <p className="mt-1.5 text-right text-xs text-ink-40">
          {info.noTiers
            ? 'Aún no hay niveles configurados'
            : info.maxed
              ? 'Alcanzaste el nivel máximo'
              : `${formatPoints(info.remaining)} puntos para nivel ${info.nextLevel}`}
        </p>
      </div>

      <div className="mb-4 px-5">
        <div className="relative overflow-hidden rounded-3xl" style={{ border: '1px solid var(--pb-veil-6)' }}>
          {island === null ? (
            <div aria-hidden="true" style={{ height: 260, background: ISLAND_SKY }} />
          ) : island === 'sin-datos' ? (
            <IslandView level={info.level} size="lg" />
          ) : (
            <Isla3D
              alto={260}
              etiqueta={`Tu isla en 3D con ${island.piezas.length} ${island.piezas.length === 1 ? 'pieza' : 'piezas'}.`}
              piezas={island.piezas}
              radio={island.radio}
              respaldo={<IslandView level={info.level} size="lg" />}
            />
          )}
          <Link
            className="absolute left-3 top-3 rounded-full px-3 py-1 font-display text-xs font-bold tracking-wider"
            style={{ background: 'rgba(0,0,0,0.6)', color: '#fcd34d', border: '1px solid rgba(245,158,11,0.3)' }}
            to="/island"
          >
            <Icon className="mr-1" color="currentColor" name="island" />
            MI ISLA
          </Link>
          {/* Si hay bonos del pase sin reclamar se avisa aqui; si no, se muestra la siguiente insignia. */}
          {info.pendingLevels > 0 ? (
            <Link
              className="absolute bottom-3 right-3 max-w-[70%] truncate rounded-xl px-3 py-1.5 text-xs font-bold"
              style={{ background: 'rgba(245,158,11,0.92)', color: '#1c1300', backdropFilter: 'blur(8px)' }}
              to="/battle-pass"
            >
              <Icon className="mr-1" color="currentColor" name="reward" />
              Reclama +{formatPoints(info.pendingPoints)} pts
            </Link>
          ) : (
            info.nextBadge && (
              <div
                className="absolute bottom-3 right-3 max-w-[70%] truncate rounded-xl px-3 py-1.5 text-xs font-semibold"
                style={{ background: 'rgba(124,58,237,0.8)', color: '#fff', backdropFilter: 'blur(8px)' }}
              >
                <Icon className="mr-1" color="currentColor" name="lockSolid" />
                NV.{info.nextBadge.nivel}: {badgeName(info.nextBadge.insignia)}
              </div>
            )
          )}
        </div>
      </div>

      <div className="mb-4 grid grid-cols-3 gap-3 px-5">
        {ACTIONS.map((action) => (
          <Link className={`flex flex-col items-center gap-2 rounded-2xl py-4 transition-all active:scale-95 ${action.color}`} key={action.to} style={action.style} to={action.to}>
            <Icon className="text-3xl" color="currentColor" name={action.icon} />
            <span className="font-display text-xs font-bold tracking-wide">{action.label}</span>
          </Link>
        ))}
      </div>

      <div className="mb-4 grid grid-cols-2 gap-3 px-5">
        <Card className="flex flex-col gap-2">
          <div className="flex items-center gap-2">
            <Icon className="text-lg" name="target" />
            <span className="font-display text-xs font-bold uppercase tracking-wider text-ink-70">Próximo Nivel</span>
          </div>
          <div className="font-mono-game text-2xl font-bold text-yellow">{formatPoints(info.remaining)}</div>
          <div className="text-xs text-ink-40">puntos restantes</div>
          <ProgressBar current={info.barCurrent} height={5} max={info.barMax} />
        </Card>

        <Card className="flex flex-col gap-2" glow="var(--pb-purple)">
          <div className="flex items-center gap-2">
            <Icon className="text-lg" name="reward" />
            <span className="font-display text-xs font-bold uppercase tracking-wider text-purple-hi">Próxima Insignia</span>
          </div>
          {info.nextBadge ? (
            <BadgeIcon badge={info.nextBadge.insignia} locked size={28} />
          ) : (
            <Icon className="text-xl" color={info.maxed ? undefined : 'var(--pb-ink-50)'} name={info.maxed ? 'trophy' : 'lock'} />
          )}
          <div className="text-xs font-semibold text-ink">{info.nextBadge ? badgeName(info.nextBadge.insignia) : info.maxed ? 'Todo desbloqueado' : 'Próximamente'}</div>
          {info.nextBadge && <div className="text-xs text-ink-40">Nivel {info.nextBadge.nivel}</div>}
        </Card>
      </div>

      <div className="mb-6 px-5">
        <Card>
          <SectionTitle className="mb-3 text-ink-60">Accesos Rápidos</SectionTitle>
          <div className="grid grid-cols-4 gap-2">
            {QUICK_LINKS.map((item) => (
              <Link className="pb-soft flex flex-col items-center gap-1.5 rounded-xl py-2.5 transition-all active:scale-90" key={item.to} to={item.to}>
                <Icon className="text-xl" name={item.icon} />
                <span className="font-display text-xs font-semibold text-ink-50">{item.label}</span>
              </Link>
            ))}
          </div>
        </Card>
      </div>

      <div className="mb-8 px-5">
        <div className="mb-3 flex items-center justify-between">
          <SectionTitle className="text-ink-60">Actividad Reciente</SectionTitle>
          <Link className="text-xs font-semibold text-gold-ink" to="/history">
            Ver todo
          </Link>
        </div>
        {recent === null && (
          <SkeletonGroup className="flex flex-col gap-2" label="Cargando actividad...">
            {[0, 1, 2].map((index) => (
              <div className="pb-soft flex items-center gap-3 rounded-xl px-4 py-3" key={index}>
                <Skeleton className="h-8 w-8 shrink-0 rounded-full" />
                <div className="flex flex-1 flex-col gap-1.5">
                  <Skeleton className="h-3.5 w-2/5" />
                  <Skeleton className="h-3 w-1/3" />
                </div>
                <Skeleton className="h-3.5 w-12 shrink-0" />
              </div>
            ))}
          </SkeletonGroup>
        )}
        <div className="flex flex-col gap-2">
          {recent?.map((item) => {
            const positive = item.cantidad >= 0
            const color = tone(positive ? 'green' : 'red')

            return (
              <div className="pb-soft flex items-center justify-between gap-3 rounded-xl px-4 py-3" key={item.id}>
                <div className="flex min-w-0 items-center gap-3">
                  <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-base" style={{ background: alpha(color.fill, 12.55) }}>
                    <Icon color={color.ink} name={positive ? 'pointsSolid' : 'reward'} />
                  </div>
                  <div className="min-w-0">
                    <p className="truncate text-sm font-semibold text-ink">{movementLabel(item)}</p>
                    <p className="truncate text-xs text-ink-40">{[movementDetail(item), formatDate(item.fecha)].filter(Boolean).join(' · ')}</p>
                  </div>
                </div>
                <span className="shrink-0 font-mono-game text-sm font-bold" style={{ color: color.ink }}>
                  {positive ? '+' : ''}
                  {item.cantidad} pts
                </span>
              </div>
            )
          })}
          {recent?.length === 0 && <p className="pb-soft rounded-xl px-4 py-3 text-sm text-ink-40">Aún no tienes movimientos. Escanea un QR para ganar tus primeros puntos.</p>}
        </div>
      </div>
    </Page>
  )
}
