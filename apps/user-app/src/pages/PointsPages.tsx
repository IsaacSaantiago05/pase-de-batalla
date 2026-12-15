import { useEffect, useState } from 'react'
import { dual } from '@shared/colors'
import { EmptyState, FilterTabs, Icon, LevelBadge, Notice, ProgressBar, SectionTitle, Skeleton, SkeletonList, formatDate, formatPoints } from '@shared/ui'
import { ScreenHeader } from '../components/Encabezado'
import { Page, useGoBack } from '../components/AppLayout'
import { BadgeChip } from '../components/Badge'
import { apiGet, listData } from '../lib/api'
import { levelInfo, movementDetail, movementLabel } from '../lib/progress'
import type { BattlePassProgress, Movement } from '../lib/progress'

type BalancePayload = {
  usuario_id: number
  saldo_global: number
  nivel: number
}

type HistoryPayload = {
  data: Movement[]
}

function useMovements() {
  // null mientras carga, para no decir "sin movimientos" antes de tiempo.
  const [rows, setRows] = useState<Movement[] | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    apiGet<HistoryPayload>('/points/history')
      .then((response) => setRows(listData(response.data)))
      .catch((err) => {
        setRows([])
        setError(err instanceof Error ? err.message : 'No fue posible obtener historial')
      })
  }, [])

  return { rows: rows ?? [], loading: rows === null, error }
}

// Filas fantasma con la forma de MovementRow mientras llega el historial.
function MovementsSkeleton() {
  return <SkeletonList count={5} grid label="Cargando movimientos..." lead="tile" lines={2} />
}

function MovementRow({ item }: { item: Movement }) {
  const positive = item.cantidad >= 0
  const color = positive ? 'var(--pb-green-ink)' : 'var(--pb-red-ink)'
  const detail = movementDetail(item)

  return (
    <div className="pb-card flex items-center gap-3 rounded-2xl px-4 py-3.5">
      <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-lg" style={{ background: positive ? 'rgba(16,185,129,0.12)' : 'rgba(239,68,68,0.12)' }}>
        <Icon color={color} name={positive ? 'pointsSolid' : 'reward'} />
      </div>
      <div className="min-w-0 flex-1">
        <p className="truncate text-sm font-semibold text-ink">{movementLabel(item)}</p>
        {/* Hasta dos renglones: el motivo de una devolucion es mas largo que el de un bono. */}
        {detail && <p className="line-clamp-2 text-xs text-ink-60">{detail}</p>}
        <p className="text-xs text-ink-40">{formatDate(item.fecha, true)}</p>
      </div>
      <span className="shrink-0 font-mono-game text-sm font-bold" style={{ color }}>
        {positive ? '+' : ''}
        {item.cantidad} pts
      </span>
    </div>
  )
}

export function PointsPage() {
  const goBack = useGoBack()
  const [saldo, setSaldo] = useState<number | null>(null)
  const [progress, setProgress] = useState<BattlePassProgress | null>(null)
  // Verdadero mientras no llega el progreso del pase (si falla, se muestra el nivel por defecto como antes).
  const [progressLoading, setProgressLoading] = useState(true)
  const [error, setError] = useState('')
  const history = useMovements()

  useEffect(() => {
    apiGet<BalancePayload>('/points/balance')
      .then((response) => setSaldo(response.data.saldo_global))
      .catch((err) => setError(err instanceof Error ? err.message : 'No fue posible obtener saldo'))
    apiGet<BattlePassProgress>('/battle-pass/progress')
      .then((response) => setProgress(response.data))
      .catch(() => setProgress(null))
      .finally(() => setProgressLoading(false))
  }, [])

  const info = levelInfo(progress)
  // Mientras carga, bloques en lugar de "-" y de "NV. 1", que no son el saldo ni el progreso reales.
  const balanceLoading = saldo === null && !error

  return (
    <Page background={`linear-gradient(180deg, ${dual('#0a0c04', '#fbf1d6')} 0%, var(--pb-bg) 100%)`}>
      <ScreenHeader onBack={goBack} title="MIS PUNTOS" />

      <div className="mb-4 px-5">
        <div
          className="relative flex flex-col items-center gap-3 overflow-hidden rounded-3xl p-6"
          style={{ background: `linear-gradient(135deg, ${dual('#1c1600', '#fff0c7')}, ${dual('#0a1628', '#ffffff')})`, border: '1px solid rgba(245,158,11,0.3)', boxShadow: '0 8px 40px rgba(245,158,11,0.12)' }}
        >
          <div className="absolute -right-12 -top-12 h-40 w-40 rounded-full opacity-20" style={{ background: 'radial-gradient(circle, #f59e0b, transparent)' }} />
          <Icon className="text-5xl" name="pointsSolid" style={{ filter: 'drop-shadow(0 0 16px rgba(245,158,11,0.45))' }} />
          {(balanceLoading || progressLoading) && <span className="sr-only" role="status">Cargando puntos...</span>}
          {balanceLoading ? (
            <Skeleton className="my-0.5 h-14 w-40 rounded-xl" />
          ) : (
            <div className="pb-text-gold font-mono-game text-6xl font-bold">{saldo === null ? '-' : formatPoints(saldo)}</div>
          )}
          <p className="font-display text-sm font-bold uppercase tracking-widest text-ink-60">Puntos para canjear</p>

          <div className="mt-1 w-full">
            {progressLoading ? (
              <div aria-hidden="true" className="mb-2 flex items-center justify-between">
                <Skeleton className="h-6 w-16 rounded-full" />
                <Skeleton className="h-3 w-12" />
              </div>
            ) : (
              <div className="mb-2 flex items-center justify-between">
                <span className="flex items-center gap-1.5">
                  <LevelBadge level={info.level} size="sm" />
                  {info.badge && <BadgeChip badge={info.badge} />}
                </span>
                <span className="font-mono-game text-xs text-ink-40">{info.maxed ? 'NIVEL MÁXIMO' : info.noTiers ? '' : <><Icon className="mr-1" name="arrowRight" />NV. {info.nextLevel}</>}</span>
              </div>
            )}
            <ProgressBar current={info.barCurrent} height={10} max={info.barMax} />
            {progressLoading ? (
              <Skeleton className="mx-auto mt-2.5 h-3 w-48" />
            ) : (
              <p className="mt-1.5 text-center text-xs text-ink-40">
                {info.maxed || info.noTiers
                  ? `${formatPoints(info.earned)} puntos ganados en total`
                  : `${formatPoints(info.remaining)} puntos ganados para el siguiente nivel`}
              </p>
            )}
          </div>
        </div>
      </div>

      <div className="flex flex-col gap-3 px-5">
        {error && <Notice tone="error">{error}</Notice>}
        {history.error && <Notice tone="error">{history.error}</Notice>}
      </div>

      <div className="px-5">
        <SectionTitle className="mb-3 text-ink-40">Historial de Puntos</SectionTitle>
      </div>
      <div className="px-5 pb-6">
        {/* grid-cols-1: sin el, un texto largo ensancha la columna y la fila se sale de la pantalla. */}
        {history.loading && <MovementsSkeleton />}
        <div className="grid grid-cols-1 gap-2 md:grid-cols-2">
          {history.rows.map((item) => (
            <MovementRow item={item} key={item.id} />
          ))}
        </div>
        {!history.loading && history.rows.length === 0 && !history.error && <EmptyState />}
      </div>
    </Page>
  )
}

type HistoryFilter = 'all' | 'earned' | 'bonus' | 'redeemed'

export function HistoryPage() {
  const goBack = useGoBack()
  const { rows, loading, error } = useMovements()
  const [filter, setFilter] = useState<HistoryFilter>('all')

  const filtered = rows.filter((row) => {
    if (filter === 'earned') return row.tipo === 'GANANCIA'
    if (filter === 'bonus') return row.tipo === 'BONO_NIVEL'
    if (filter === 'redeemed') return row.tipo === 'CANJE'
    return true
  })

  return (
    <Page>
      <ScreenHeader onBack={goBack} title="HISTORIAL" />

      <div className="mb-4 px-5">
        <FilterTabs
          onChange={setFilter}
          options={[
            { key: 'all', label: 'Todos' },
            { key: 'earned', label: 'Puntos ganados' },
            { key: 'bonus', label: 'Bonos de nivel' },
            { key: 'redeemed', label: 'Canjes' },
          ]}
          value={filter}
        />
      </div>

      <div className="px-5 pb-6">
        {error && <Notice tone="error">{error}</Notice>}
        {loading && <MovementsSkeleton />}
        <div className="grid grid-cols-1 gap-2 md:grid-cols-2">
          {filtered.map((item) => (
            <MovementRow item={item} key={item.id} />
          ))}
        </div>
        {!loading && filtered.length === 0 && !error && <EmptyState />}
      </div>
    </Page>
  )
}
