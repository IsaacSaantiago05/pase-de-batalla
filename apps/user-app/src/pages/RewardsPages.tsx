import { useEffect, useRef, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { alpha, tone } from '@shared/colors'
import { ChevronRight, EmptyState, Icon, Notice, SkeletonList, StatusChip, formatDate, formatPoints, statusTone } from '@shared/ui'
import { BotonOscuro } from '../components/BotonesJuego'
import { ScreenHeader } from '../components/Encabezado'
import type { IconName } from '@shared/ui'
import { Page, useGoBack } from '../components/AppLayout'
import { apiGet, listData } from '../lib/api'

export type Reward = {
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

type Redemption = {
  id: number
  recompensa_nombre: string | null
  // Negocio donde se recoge.
  negocio_nombre?: string | null
  puntos_utilizados: number
  estado: string
  // Por que se cancelo, si el negocio lo indico (o si el negocio se suspendio o se dio de baja).
  motivo_cancelacion?: string | null
  fecha: string
}

const PER_PAGE = 20

// Lista que llega por paginas con "Ver mas". `rows` es null mientras llega la primera, para mostrar el esqueleto
// en lugar de la lista vacia. Cada carga tiene un numero: si llega la respuesta de una vieja (por ejemplo, de otro
// filtro) se ignora.
function usePagedList<T extends { id: number }>(url: (page: number) => string, errorText: string) {
  const [rows, setRows] = useState<T[] | null>(null)
  const [page, setPage] = useState(1)
  const [hasMore, setHasMore] = useState(false)
  const [loadingMore, setLoadingMore] = useState(false)
  const [error, setError] = useState('')
  const requestRef = useRef(0)
  const firstUrl = url(1)

  useEffect(() => {
    const requestId = ++requestRef.current
    setRows(null)
    setHasMore(false)

    apiGet<T[]>(firstUrl)
      .then((response) => {
        if (requestId !== requestRef.current) return
        const list = listData(response.data)
        setError('')
        setRows(list)
        setPage(1)
        setHasMore(list.length === PER_PAGE)
      })
      .catch((err) => {
        if (requestId !== requestRef.current) return
        setRows([])
        setError(err instanceof Error ? err.message : errorText)
      })
  }, [firstUrl])

  async function loadMore() {
    const requestId = ++requestRef.current
    setLoadingMore(true)

    try {
      const response = await apiGet<T[]>(url(page + 1))
      if (requestId !== requestRef.current) return
      const list = listData(response.data)
      // Sin repetir lo que ya esta en pantalla (la lista pudo cambiar entre una pagina y otra).
      setRows((current) => {
        const seen = new Set((current ?? []).map((row) => row.id))
        return [...(current ?? []), ...list.filter((row) => !seen.has(row.id))]
      })
      setPage(page + 1)
      setHasMore(list.length === PER_PAGE)
    } catch (err) {
      if (requestId === requestRef.current) setError(err instanceof Error ? err.message : errorText)
    } finally {
      setLoadingMore(false)
    }
  }

  return { rows, hasMore, loadingMore, error, loadMore }
}

function MoreButton({ loading, onClick }: { loading: boolean; onClick: () => void }) {
  return (
    <BotonOscuro className="mt-4 w-full" compacto disabled={loading} onClick={onClick}>
      {loading ? 'CARGANDO...' : 'VER MÁS'}
    </BotonOscuro>
  )
}

// Tarjeta de una recompensa: abre su detalle, o queda apagada si esta agotada. La usan la lista de recompensas y el
// perfil del negocio (ahi sin el nombre del negocio, que ya esta en la portada).
export function RewardCard({ reward, balance, showBusiness = true }: { reward: Reward; balance: number | null; showBusiness?: boolean }) {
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
        {showBusiness && <p className="text-xs text-ink-40">{reward.negocio_nombre ?? `Negocio #${reward.negocio_id}`}</p>}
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
    <div className="pb-card flex items-center gap-4 rounded-2xl p-4" style={style}>
      {content}
    </div>
  ) : (
    <Link className="pb-card flex items-center gap-4 rounded-2xl p-4 text-left transition-all active:scale-[0.98]" state={{ reward }} style={style} to={`/rewards/${reward.id}`}>
      {content}
    </Link>
  )
}

export function RewardsPage() {
  const goBack = useGoBack()
  const [searchParams] = useSearchParams()
  const [balance, setBalance] = useState<number | null>(null)
  // Negocio elegido en el filtro ('' = todos) y la lista de negocios participantes para elegirlo. Desde el perfil
  // de un negocio se llega con ?negocio=<id> y la lista ya sale filtrada.
  const [businessId, setBusinessId] = useState(() => (/^\d+$/.test(searchParams.get('negocio') ?? '') ? (searchParams.get('negocio') as string) : ''))
  const [businesses, setBusinesses] = useState<{ id: number; nombre: string }[]>([])
  const { rows, hasMore, loadingMore, error, loadMore } = usePagedList<Reward>((page) => {
    const params = new URLSearchParams({ per_page: String(PER_PAGE), page: String(page) })
    if (businessId) params.set('negocio_id', businessId)
    return `/rewards?${params.toString()}`
  }, 'No fue posible cargar recompensas')
  const rewards = rows ?? []

  useEffect(() => {
    apiGet<{ saldo_global: number }>('/points/balance').then((response) => setBalance(response.data.saldo_global)).catch(() => setBalance(null))
    apiGet<{ id: number; nombre: string }[]>('/directory/businesses')
      .then((response) => setBusinesses(listData(response.data)))
      .catch(() => setBusinesses([]))
  }, [])

  const businessName = businesses.find((business) => String(business.id) === businessId)?.nombre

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

      {businesses.length > 1 && (
        <div className="mb-3 px-5">
          <label className="sr-only" htmlFor="rewards-business">
            Negocio
          </label>
          <select className="pb-input" id="rewards-business" onChange={(e) => setBusinessId(e.target.value)} value={businessId}>
            <option value="">Todos los negocios</option>
            {businesses.map((business) => (
              <option key={business.id} value={business.id}>
                {business.nombre}
              </option>
            ))}
          </select>
        </div>
      )}

      <div className="px-5 pb-6">
        {error && <Notice tone="error">{error}</Notice>}
        {rows === null && !error && <SkeletonList grid label="Cargando recompensas..." lines={2} />}
        <div className="grid gap-3 md:grid-cols-2">
          {rewards.map((reward) => (
            <RewardCard balance={balance} key={reward.id} reward={reward} />
          ))}
        </div>
        {rows !== null && rows.length === 0 && !error && (
          <EmptyState
            icon="reward"
            text={businessName ? `${businessName} aún no tiene recompensas disponibles.` : 'Los negocios aún no publican recompensas.'}
            title="Sin recompensas"
          />
        )}
        {rewards.length > 0 && hasMore && <MoreButton loading={loadingMore} onClick={() => void loadMore()} />}
      </div>
    </Page>
  )
}

const statusIcon: Record<string, IconName> = { COMPLETADO: 'check', CONFIRMADO: 'check', PENDIENTE: 'pending', CANCELADO: 'close' }

// Que sigue para el cliente segun el estado del canje.
function nextStep(row: Redemption): string | null {
  const business = row.negocio_nombre ?? 'el negocio'
  if (row.estado === 'PENDIENTE') return `Espera a que ${business} lo confirme.`
  if (row.estado === 'CONFIRMADO') return `Pasa a recogerlo a ${business} y di el número de canje.`
  if (row.estado === 'CANCELADO') return 'Te devolvimos los puntos.'

  return null
}

export function RedemptionsPage() {
  const goBack = useGoBack()
  const list = usePagedList<Redemption>((page) => `/redemptions/my?per_page=${PER_PAGE}&page=${page}`, 'No fue posible cargar tus canjes')
  const { error, hasMore, loadingMore, loadMore } = list
  const rows = list.rows ?? []

  return (
    <Page>
      <ScreenHeader onBack={goBack} title="MIS CANJES" />
      <div className="px-5 pb-6">
        {error && <Notice tone="error">{error}</Notice>}
        {list.rows === null && !error && <SkeletonList chip grid label="Cargando canjes..." lead="circle" lines={3} />}
        <div className="grid gap-3 md:grid-cols-2">
          {rows.map((row) => {
            const color = tone(statusTone(row.estado))
            const step = nextStep(row)

            return (
              <div className="pb-card flex items-center gap-4 rounded-2xl p-4" key={row.id}>
                <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-base font-bold" style={{ background: alpha(color.fill, 12.55), color: color.ink }}>
                  <Icon color="currentColor" name={statusIcon[row.estado] ?? 'ticket'} />
                </div>
                <div className="min-w-0 flex-1">
                  <p className="truncate font-display text-base font-bold text-ink">{row.recompensa_nombre ?? 'Recompensa'}</p>
                  {/* El numero de canje es el mismo que ve el negocio en su panel: con el lo encuentra. */}
                  <p className="text-xs text-ink-40">
                    <span className="font-mono-game font-bold text-ink-60">Canje #{row.id}</span>
                    {row.negocio_nombre && ` · ${row.negocio_nombre}`}
                  </p>
                  <p className="text-xs text-ink-40">{formatDate(row.fecha)}</p>
                  <span className="mt-1 inline-block font-mono-game text-xs text-red-hi">-{formatPoints(row.puntos_utilizados)} pts</span>
                  {step && <p className="mt-1 break-words text-xs text-ink-60">{step}</p>}
                  {row.estado === 'CANCELADO' && row.motivo_cancelacion && <p className="mt-1 break-words text-xs text-ink-60">Motivo: {row.motivo_cancelacion}</p>}
                </div>
                {/* El estado COMPLETADO se muestra como "Entregado", igual que el aviso que recibe el cliente. */}
                <StatusChip label={row.estado === 'COMPLETADO' ? 'Entregado' : undefined} status={row.estado} />
              </div>
            )
          })}
        </div>
        {list.rows !== null && rows.length === 0 && !error && <EmptyState icon="ticket" text="Canjea una recompensa para verla aquí." title="Sin canjes" />}
        {rows.length > 0 && hasMore && <MoreButton loading={loadingMore} onClick={() => void loadMore()} />}
      </div>
    </Page>
  )
}
