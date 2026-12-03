import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { Button, InputField, Notice, SectionTitle, Skeleton, SkeletonList, formatDate } from '@shared/ui'
import { AdminPage, TableCard } from '../components/AdminLayout'
import { apiGet, apiPost, listData } from '../lib/api'

type Adjustment = {
  id: number
  usuario_id: number
  usuario_nombre?: string | null
  negocio_id: number | null
  otorgado_por: number | null
  otorgado_por_nombre?: string | null
  cantidad: number
  motivo: string | null
  fecha: string
}

type AdjustResponse = {
  saldo_global: number
}

// Cuantos ajustes trae la consulta (los mas recientes).
const PAGE_SIZE = 20

// Si la cuenta ya no existe queda su numero, como en los movimientos de puntos.
const clientName = (row: Adjustment) => row.usuario_nombre ?? `Cliente #${row.usuario_id}`

const adminName = (row: Adjustment) => row.otorgado_por_nombre ?? (row.otorgado_por ? `Administrador #${row.otorgado_por}` : 'Sin registro')

const amount = (row: Adjustment) => (row.cantidad > 0 ? `+${row.cantidad}` : String(row.cantidad))

const amountColor = (row: Adjustment) => (row.cantidad < 0 ? 'var(--pb-red-ink)' : 'var(--pb-green-ink)')

export function PointAdjustmentsPage() {
  const [rows, setRows] = useState<Adjustment[]>([])
  // Falso hasta la primera respuesta, para no decir "sin ajustes" antes de tiempo.
  const [loaded, setLoaded] = useState(false)
  const [correo, setCorreo] = useState('')
  const [cantidad, setCantidad] = useState('')
  const [motivo, setMotivo] = useState('')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  const loadAdjustments = async () => {
    try {
      const response = await apiGet<Adjustment[]>('/points/adjustments')
      setRows(listData(response.data))
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible cargar ajustes')
    } finally {
      setLoaded(true)
    }
  }

  useEffect(() => {
    void loadAdjustments()
  }, [])

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setMessage('')
    setError('')

    try {
      const response = await apiPost<AdjustResponse>('/points/adjustments', {
        correo,
        cantidad: Number(cantidad),
        motivo,
      })
      setMessage(`Ajuste registrado. Saldo actual del cliente: ${response.data.saldo_global}`)
      setCorreo('')
      setCantidad('')
      setMotivo('')
      await loadAdjustments()
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible registrar el ajuste')
    }
  }

  return (
    <AdminPage background="linear-gradient(180deg, var(--pb-bg-general) 0%, var(--pb-bg) 100%)" title="AJUSTES DE PUNTOS">
      <form className="pb-card flex flex-col gap-3 rounded-2xl p-5" onSubmit={onSubmit}>
        <p className="text-sm leading-relaxed text-ink-50">
          Usa un número negativo para restar. El motivo es obligatorio y queda registrado junto con quien hizo el ajuste.
        </p>
        <div className="grid gap-3 md:grid-cols-[1fr_160px]">
          <InputField label="Correo del cliente" onChange={(e) => setCorreo(e.target.value)} type="email" value={correo} />
          <InputField inputMode="numeric" label="Puntos (+/-)" onChange={(e) => setCantidad(e.target.value)} value={cantidad} />
        </div>
        <InputField label="Motivo" onChange={(e) => setMotivo(e.target.value)} placeholder="Mínimo 5 caracteres" value={motivo} />
        <Button className="w-full tracking-widest" type="submit" variant="purple">
          REGISTRAR AJUSTE
        </Button>
      </form>

      {message && <Notice tone="success">{message}</Notice>}
      {error && <Notice tone="error">{error}</Notice>}

      <SectionTitle className="text-ink-40">Ajustes recientes</SectionTitle>

      {/* En el telefono, una tarjeta por ajuste: la tabla no cabe sin desplazarla de lado. */}
      <div className="flex flex-col gap-2 md:hidden">
        {rows.map((row) => (
          <div className="pb-card flex items-start justify-between gap-3 rounded-2xl px-4 py-3" key={row.id}>
            <div className="min-w-0">
              <p className="truncate text-sm font-semibold text-ink">{clientName(row)}</p>
              {row.motivo && <p className="mt-0.5 line-clamp-2 break-words text-xs text-ink-60">{row.motivo}</p>}
              <p className="mt-0.5 text-xs text-ink-40">
                Por {adminName(row)} · {formatDate(row.fecha, true)}
              </p>
            </div>
            <span className="shrink-0 font-mono-game text-sm font-bold" style={{ color: amountColor(row) }}>
              {amount(row)} pts
            </span>
          </div>
        ))}
        {!loaded && <SkeletonList chip label="Cargando ajustes..." lead="none" lines={2} />}
        {loaded && rows.length === 0 && !error && <p className="pb-soft rounded-xl px-4 py-3 text-sm text-ink-40">Sin ajustes todavía.</p>}
      </div>

      {/* En pantallas anchas, la tabla. */}
      <div className="hidden md:block">
        <TableCard>
          <table className="pb-table">
            <thead>
              <tr>
                <th>Cliente</th>
                <th>Motivo</th>
                <th>Puntos</th>
                <th>Hecho por</th>
                <th>Fecha</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.id}>
                  <td>{clientName(row)}</td>
                  <td>
                    <span className="block max-w-80 break-words">{row.motivo ?? <span className="text-ink-40">Sin motivo</span>}</span>
                  </td>
                  <td className="whitespace-nowrap font-mono-game font-bold" style={{ color: amountColor(row) }}>
                    {amount(row)}
                  </td>
                  <td>{adminName(row)}</td>
                  <td className="whitespace-nowrap">{formatDate(row.fecha, true)}</td>
                </tr>
              ))}
              {/* Filas fantasma mientras cargan: una celda gris por columna. */}
              {!loaded &&
                Array.from({ length: 5 }, (_, index) => (
                  <tr aria-busy="true" className="pb-skeleton-group" key={`cargando-${index}`}>
                    {Array.from({ length: 5 }, (_, column) => (
                      <td key={column}>
                        {index === 0 && column === 0 && <span className="sr-only">Cargando ajustes...</span>}
                        <Skeleton className={`h-3.5 ${column === 1 ? 'w-36' : column === 0 ? 'w-28' : 'w-16'}`} />
                      </td>
                    ))}
                  </tr>
                ))}
              {loaded && rows.length === 0 && !error && (
                <tr>
                  <td className="text-ink-40" colSpan={5}>
                    Sin ajustes todavía.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </TableCard>
      </div>
      {/* La consulta trae los 20 mas recientes: si llegaron 20, puede haber mas antiguos que no se muestran. */}
      {rows.length >= PAGE_SIZE && <p className="text-xs text-ink-40">Se muestran los {PAGE_SIZE} ajustes más recientes.</p>}
    </AdminPage>
  )
}
