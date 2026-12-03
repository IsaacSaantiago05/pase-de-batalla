import { useEffect, useState } from 'react'
import { FieldLabel, Notice, SectionTitle, Skeleton, SkeletonList, formatDate } from '@shared/ui'
import { AdminPage, TableCard } from '../components/AdminLayout'
import { apiGet, listData } from '../lib/api'
import { getAdminSession } from '../lib/auth'

type Movement = {
  id: number
  usuario_id: number
  usuario_nombre?: string | null
  negocio_id: number | null
  negocio_nombre?: string | null
  otorgado_por: number | null
  tipo: string
  cantidad: number
  motivo: string | null
  fecha: string
}

type MovementList = {
  data: Movement[]
}

type Business = {
  id: number
  nombre: string
  situacion?: string
}

// Es una consulta: los negocios suspendidos o dados de baja siguen en la lista, marcados.
const situationLabel: Record<string, string> = { SUSPENDIDO: ' (suspendido)', BAJA: ' (dado de baja)' }

// Cuantos movimientos trae la consulta (los mas recientes).
const PAGE_SIZE = 20

const TYPE_LABEL: Record<string, string> = {
  GANANCIA: 'Puntos ganados',
  CANJE: 'Canje de recompensa',
  AJUSTE: 'Ajuste de puntos',
  BONO_NIVEL: 'Bono de nivel',
}

// La devolucion de un canje cancelado se guarda como un ajuste a favor que no hizo ningun administrador.
const isRefund = (row: Movement) => row.tipo === 'AJUSTE' && row.otorgado_por == null && row.cantidad > 0

const typeLabel = (row: Movement) => (isRefund(row) ? 'Devolución de puntos' : (TYPE_LABEL[row.tipo] ?? row.tipo))

// Motivo del movimiento, si lo tiene. En una devolucion se quita el inicio "Devolución:", que ya dice el tipo.
function detail(row: Movement) {
  if (!row.motivo) return null
  if (!isRefund(row)) return row.motivo

  const reason = row.motivo.replace(/^Devolución:\s*/i, '')

  return reason.charAt(0).toUpperCase() + reason.slice(1)
}

const clientName = (row: Movement) => row.usuario_nombre ?? `Cliente #${row.usuario_id}`

const amount = (row: Movement) => (row.cantidad > 0 ? `+${row.cantidad}` : String(row.cantidad))

const amountColor = (row: Movement) => (row.cantidad < 0 ? 'var(--pb-red-ink)' : 'var(--pb-green-ink)')

// Solo consulta: los puntos se otorgan con el QR de una venta o con un QR por cantidad de puntos.
// El negocio ve sus movimientos; el administrador general ve los de toda la plataforma o los del negocio que elija.
export function BusinessPointsPage() {
  const isGeneral = getAdminSession()?.role === 'ADMINISTRADOR_GENERAL'
  const [businesses, setBusinesses] = useState<Business[]>([])
  // '' = toda la plataforma (solo el administrador general elige).
  const [businessId, setBusinessId] = useState('')
  // null mientras carga, para no decir "sin movimientos" antes de tiempo.
  const [history, setHistory] = useState<Movement[] | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    if (isGeneral) {
      apiGet<Business[]>('/businesses')
        .then((response) => setBusinesses(listData(response.data)))
        .catch(() => setBusinesses([]))
    }
  }, [isGeneral])

  useEffect(() => {
    // Si se cambia de negocio antes de que llegue la respuesta anterior, esa respuesta ya no se usa.
    let current = true
    const path = isGeneral && businessId ? `/points/business-history?negocio_id=${businessId}` : '/points/business-history'

    setHistory(null)
    apiGet<MovementList>(path)
      .then((response) => {
        if (!current) return
        setError('')
        setHistory(listData(response.data))
      })
      .catch((err) => {
        if (!current) return
        setHistory([])
        setError(err instanceof Error ? err.message : 'No fue posible cargar los movimientos')
      })

    return () => {
      current = false
    }
  }, [isGeneral, businessId])

  // Con toda la plataforma a la vista hace falta saber de que negocio es cada movimiento.
  const showBusiness = isGeneral && businessId === ''
  const columns = showBusiness ? 5 : 4
  const selected = businesses.find((business) => String(business.id) === businessId)
  const title = !isGeneral ? 'Historial de puntos del negocio' : selected ? `Movimientos de ${selected.nombre}` : 'Movimientos de toda la plataforma'

  return (
    <AdminPage background={`linear-gradient(180deg, var(${isGeneral ? '--pb-bg-general' : '--pb-bg-business'}) 0%, var(--pb-bg) 100%)`} title="MOVIMIENTOS DE PUNTOS">
      {isGeneral && (
        <div className="flex flex-col gap-1.5">
          <FieldLabel htmlFor="points-business">Negocio</FieldLabel>
          <select className="pb-input" id="points-business" onChange={(e) => setBusinessId(e.target.value)} value={businessId}>
            <option value="">Toda la plataforma</option>
            {businesses.map((business) => (
              <option key={business.id} value={business.id}>
                {`${business.nombre}${situationLabel[business.situacion ?? ''] ?? ''}`}
              </option>
            ))}
          </select>
        </div>
      )}

      {error && <Notice tone="error">{error}</Notice>}

      <SectionTitle className="text-ink-40">{title}</SectionTitle>

      {/* En el telefono, una tarjeta por movimiento: la tabla no cabe sin desplazarla de lado. */}
      <div className="flex flex-col gap-2 md:hidden">
        {history?.map((row) => (
          <div className="pb-card flex items-start justify-between gap-3 rounded-2xl px-4 py-3" key={row.id}>
            <div className="min-w-0">
              <p className="truncate text-sm font-semibold text-ink">{clientName(row)}</p>
              <p className="text-xs text-ink-60">
                {typeLabel(row)}
                {showBusiness && ` · ${row.negocio_nombre ?? 'Sin negocio'}`}
              </p>
              {detail(row) && <p className="mt-0.5 line-clamp-2 break-words text-xs text-ink-40">{detail(row)}</p>}
              <p className="mt-0.5 text-xs text-ink-40">{formatDate(row.fecha, true)}</p>
            </div>
            <span className="shrink-0 font-mono-game text-sm font-bold" style={{ color: amountColor(row) }}>
              {amount(row)} pts
            </span>
          </div>
        ))}
        {history === null && !error && <SkeletonList chip label="Cargando movimientos..." lead="none" lines={2} />}
        {history?.length === 0 && !error && <p className="pb-soft rounded-xl px-4 py-3 text-sm text-ink-40">Sin movimientos todavía.</p>}
      </div>

      {/* En pantallas anchas, la tabla. */}
      <div className="hidden md:block">
        <TableCard>
          <table className="pb-table">
            <thead>
              <tr>
                <th>Cliente</th>
                {showBusiness && <th>Negocio</th>}
                <th>Movimiento</th>
                <th>Puntos</th>
                <th>Fecha</th>
              </tr>
            </thead>
            <tbody>
              {history?.map((row) => (
                <tr key={row.id}>
                  <td>{clientName(row)}</td>
                  {/* Los bonos del pase y los ajustes generales no son de ningun negocio. */}
                  {showBusiness && <td>{row.negocio_nombre ?? <span className="text-ink-40">Sin negocio</span>}</td>}
                  <td>
                    {typeLabel(row)}
                    {detail(row) && <span className="mt-0.5 block max-w-80 text-xs text-ink-40">{detail(row)}</span>}
                  </td>
                  <td className="whitespace-nowrap font-mono-game font-bold" style={{ color: amountColor(row) }}>
                    {amount(row)}
                  </td>
                  <td className="whitespace-nowrap">{formatDate(row.fecha, true)}</td>
                </tr>
              ))}
              {/* Filas fantasma mientras cargan: una celda gris por columna. */}
              {history === null &&
                !error &&
                Array.from({ length: 5 }, (_, index) => (
                  <tr aria-busy="true" className="pb-skeleton-group" key={`cargando-${index}`}>
                    {Array.from({ length: columns }, (_, column) => (
                      <td key={column}>
                        {index === 0 && column === 0 && <span className="sr-only">Cargando movimientos...</span>}
                        <Skeleton className={`h-3.5 ${column === 0 ? 'w-28' : 'w-20'}`} />
                      </td>
                    ))}
                  </tr>
                ))}
              {history?.length === 0 && !error && (
                <tr>
                  <td className="text-ink-40" colSpan={columns}>
                    Sin movimientos todavía.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </TableCard>
      </div>
      {/* La consulta trae como maximo 20: si llegaron 20, puede haber mas antiguos que no se muestran. */}
      {history !== null && history.length >= PAGE_SIZE && <p className="text-xs text-ink-40">Se muestran los {PAGE_SIZE} movimientos más recientes.</p>}
    </AdminPage>
  )
}
