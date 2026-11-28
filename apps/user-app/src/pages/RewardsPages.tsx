import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { alpha, tone } from '@shared/colors'
import { ChevronRight, EmptyState, Icon, Notice, ScreenHeader, StatusChip, formatDate, formatPoints, statusTone } from '@shared/ui'
import type { IconName } from '@shared/ui'
import { Page, useGoBack } from '../components/AppLayout'
import { apiGet, listData } from '../lib/api'

type Reward = {
  id: number
  negocio_id: number
  negocio_nombre?: string | null
  nombre: string
  descripcion: string | null
  foto_url: string | null
  puntos_requeridos: number
  cantidad_disponible: number
  estado: boolean
}

type RewardListPayload = {
  data: Reward[]
}

type Redemption = {
  id: number
  recompensa_nombre: string | null
  puntos_utilizados: number
  estado: string
  // Por que se cancelo, si el negocio lo indico (o si el negocio se suspendio o se dio de baja).
  motivo_cancelacion?: string | null
  fecha: string
}

type RedemptionListPayload = {
  data: Redemption[]
}

export function RewardsPage() {
  const goBack = useGoBack()
  const [rewards, setRewards] = useState<Reward[]>([])
  const [balance, setBalance] = useState<number | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    apiGet<RewardListPayload>('/rewards')
      .then((response) => setRewards(listData(response.data)))
      .catch((err) => setError(err instanceof Error ? err.message : 'No fue posible cargar recompensas'))
    apiGet<{ saldo_global: number }>('/points/balance').then((response) => setBalance(response.data.saldo_global)).catch(() => setBalance(null))
  }, [])

  return (
    <Page>
      <ScreenHeader onBack={goBack} title="RECOMPENSAS" />

      <div className="mb-3 flex flex-wrap items-center gap-2 px-5">
        <div
          className="flex items-center gap-1.5 rounded-full px-3 py-1.5 font-mono-game text-sm font-bold"
          style={{ background: alpha('var(--pb-gold)', 12), border: `1px solid ${alpha('var(--pb-gold)', 25)}`, color: 'var(--pb-gold-hi)' }}
        >
          <Icon name="pointsSolid" />
          {balance === null ? '-' : formatPoints(balance)} disponibles
        </div>
        <Link className="ml-auto text-xs font-semibold text-gold-ink" to="/redemptions">
          Mis canjes
        </Link>
      </div>

      <div className="px-5 pb-6">
        {error && <Notice tone="error">{error}</Notice>}
        <div className="grid gap-3 md:grid-cols-2">
          {rewards.map((reward) => {
            const affordable = balance !== null && balance >= reward.puntos_requeridos
            const exhausted = reward.cantidad_disponible <= 0
            const content = (
              <>
                <div className="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-2xl text-3xl" style={{ background: 'var(--pb-veil-4)' }}>
                  {/* Foto del articulo; sin foto queda el icono de regalo. */}
                  {reward.foto_url ? (
                    <img alt="" className="h-full w-full object-cover" loading="lazy" src={reward.foto_url} style={{ filter: exhausted ? 'grayscale(1)' : undefined }} />
                  ) : (
                    <Icon color={exhausted ? 'var(--pb-gray)' : undefined} name="reward" />
                  )}
                </div>
                <div className="min-w-0 flex-1">
                  <p className="truncate font-display text-base font-bold text-ink">{reward.nombre}</p>
                  <p className="text-xs text-ink-40">{reward.negocio_nombre ?? `Negocio #${reward.negocio_id}`}</p>
                  <div className="mt-1.5 flex items-center gap-2">
                    <span
                      className="rounded-full px-2 py-0.5 font-mono-game text-xs font-bold"
                      style={{ color: affordable ? 'var(--pb-gold-hi)' : 'var(--pb-gray-hi)', background: affordable ? alpha('var(--pb-gold)', 15) : 'rgba(156,163,175,0.1)' }}
                    >
                      <Icon className="mr-1" color="currentColor" name="pointsSolid" />
                      {formatPoints(reward.puntos_requeridos)}
                    </span>
                    <span className="text-xs text-ink-30">{exhausted ? 'Agotado' : `${reward.cantidad_disponible} disponibles`}</span>
                  </div>
                </div>
                {exhausted ? (
                  <span className="shrink-0 rounded-lg px-2 py-1 font-display text-xs font-bold" style={{ background: alpha('var(--pb-red)', 15), color: 'var(--pb-red-ink)' }}>
                    AGOTADO
                  </span>
                ) : (
                  <ChevronRight />
                )}
              </>
            )
            // La tarjeta es pb-card; aqui solo cambia el borde segun se pueda canjear o este agotada.
            const style = {
              borderColor: exhausted ? alpha('var(--pb-red)', 20) : affordable ? alpha('var(--pb-gold)', 18) : undefined,
              opacity: exhausted ? 0.6 : 1,
            }

            return exhausted ? (
              <div className="pb-card flex items-center gap-4 rounded-2xl p-4" key={reward.id} style={style}>
                {content}
              </div>
            ) : (
              <Link className="pb-card flex items-center gap-4 rounded-2xl p-4 text-left transition-all active:scale-[0.98]" key={reward.id} state={{ reward }} style={style} to={`/rewards/${reward.id}`}>
                {content}
              </Link>
            )
          })}
        </div>
        {rewards.length === 0 && !error && <EmptyState icon="reward" text="Los negocios aún no publican recompensas." title="Sin recompensas" />}
      </div>
    </Page>
  )
}

const statusIcon: Record<string, IconName> = { COMPLETADO: 'check', CONFIRMADO: 'check', PENDIENTE: 'pending', CANCELADO: 'close' }

export function RedemptionsPage() {
  const goBack = useGoBack()
  const [rows, setRows] = useState<Redemption[]>([])
  const [error, setError] = useState('')

  useEffect(() => {
    apiGet<RedemptionListPayload>('/redemptions/my')
      .then((response) => setRows(listData(response.data)))
      .catch((err) => setError(err instanceof Error ? err.message : 'No fue posible cargar tus canjes'))
  }, [])

  return (
    <Page>
      <ScreenHeader onBack={goBack} title="MIS CANJES" />
      <div className="px-5 pb-6">
        {error && <Notice tone="error">{error}</Notice>}
        <div className="grid gap-3 md:grid-cols-2">
          {rows.map((row) => {
            const color = tone(statusTone(row.estado))

            return (
              <div className="pb-card flex items-center gap-4 rounded-2xl p-4" key={row.id}>
                <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-base font-bold" style={{ background: alpha(color.fill, 12.55), color: color.ink }}>
                  <Icon color="currentColor" name={statusIcon[row.estado] ?? 'ticket'} />
                </div>
                <div className="min-w-0 flex-1">
                  <p className="truncate font-display text-base font-bold text-ink">{row.recompensa_nombre ?? 'Recompensa'}</p>
                  <p className="text-xs text-ink-40">{formatDate(row.fecha)}</p>
                  <span className="mt-1 inline-block font-mono-game text-xs text-red-hi">-{formatPoints(row.puntos_utilizados)} pts</span>
                  {row.estado === 'CANCELADO' && row.motivo_cancelacion && <p className="mt-1 break-words text-xs text-ink-60">Motivo: {row.motivo_cancelacion}</p>}
                </div>
                {/* El estado COMPLETADO se muestra como "Entregado", igual que el aviso que recibe el cliente. */}
                <StatusChip label={row.estado === 'COMPLETADO' ? 'Entregado' : undefined} status={row.estado} />
              </div>
            )
          })}
        </div>
        {rows.length === 0 && !error && <EmptyState icon="ticket" text="Canjea una recompensa para verla aquí." title="Sin canjes" />}
      </div>
    </Page>
  )
}
