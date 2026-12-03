import { useEffect, useRef, useState } from 'react'
import { Dialog } from '@shared/Dialog'
import { Button, ChipButton, EmptyState, FilterTabs, InputField, Notice, SkeletonList, StatusChip, formatDate, formatPoints } from '@shared/ui'
import { AdminPage } from '../components/AdminLayout'
import { apiGet, apiPatch, listData } from '../lib/api'

type Redemption = {
  id: number
  usuario_id: number
  usuario_nombre: string | null
  recompensa_nombre: string | null
  puntos_utilizados: number
  estado: 'PENDIENTE' | 'CONFIRMADO' | 'COMPLETADO' | 'CANCELADO'
  // Por que se cancelo, si se indico.
  motivo_cancelacion: string | null
  fecha: string
}

type View = 'por_atender' | 'historial'

// "Por atender": pendientes y confirmados, del mas viejo al mas nuevo, para que ninguno se quede olvidado.
// "Historial": entregados y cancelados, del mas nuevo al mas viejo.
const VIEWS: { key: View; label: string; emptyTitle: string; emptyText?: string }[] = [
  { key: 'por_atender', label: 'Por atender', emptyTitle: 'Nada por atender', emptyText: 'Los canjes nuevos de tus clientes aparecerán aquí.' },
  { key: 'historial', label: 'Historial', emptyTitle: 'Sin canjes entregados ni cancelados' },
]

const PER_PAGE = 20

// "Ver mas" pide lo que sigue despues del ultimo canje que ya esta en pantalla (no un numero de pagina), asi no se
// salta ninguno cuando los de "Por atender" se van al historial al entregarlos o cancelarlos.
function redemptionsUrl(view: View, last?: Redemption) {
  const params = new URLSearchParams({ vista: view, per_page: String(PER_PAGE) })
  if (last) params.set(view === 'por_atender' ? 'despues_de' : 'antes_de', String(last.id))

  return `/redemptions/business?${params.toString()}`
}

const clientName = (row: Redemption) => row.usuario_nombre ?? `Cliente #${row.usuario_id}`

const points = (value: number) => (value === 1 ? '1 punto' : `${formatPoints(value)} puntos`)

// Orden fijo: primero se confirma y despues se entrega. Se puede cancelar mientras no se haya entregado.
export function RedemptionsAdminPage() {
  const [view, setView] = useState<View>('por_atender')
  // null mientras llega la primera respuesta: asi no se muestra "Nada por atender" mientras carga.
  const [rows, setRows] = useState<Redemption[] | null>(null)
  const [hasMore, setHasMore] = useState(false)
  const [loadingMore, setLoadingMore] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [updatingId, setUpdatingId] = useState<number | null>(null)
  // Canje que se esta por cancelar (dialogo abierto) y el motivo opcional que vera el cliente.
  const [cancelling, setCancelling] = useState<Redemption | null>(null)
  const [reason, setReason] = useState('')
  const [dialogError, setDialogError] = useState('')
  // Cada carga tiene un numero; si llega la respuesta de una vieja (por ejemplo, de la otra pestaña) se ignora.
  const requestRef = useRef(0)
  const currentView = VIEWS.find((option) => option.key === view) ?? VIEWS[0]

  const loadFirstPage = async (target: View) => {
    const requestId = ++requestRef.current
    setRows(null)
    setHasMore(false)

    try {
      const response = await apiGet<Redemption[]>(redemptionsUrl(target))
      if (requestId !== requestRef.current) return
      const list = listData(response.data)
      setError('')
      setRows(list)
      setHasMore(list.length === PER_PAGE)
    } catch (err) {
      if (requestId !== requestRef.current) return
      setRows([])
      setError(err instanceof Error ? err.message : 'No fue posible cargar canjes')
    }
  }

  useEffect(() => {
    void loadFirstPage(view)
  }, [view])

  async function loadMore() {
    if (!rows || rows.length === 0) return
    const requestId = ++requestRef.current
    setLoadingMore(true)

    try {
      const response = await apiGet<Redemption[]>(redemptionsUrl(view, rows[rows.length - 1]))
      if (requestId !== requestRef.current) return
      const list = listData(response.data)
      setRows((current) => {
        const seen = new Set((current ?? []).map((row) => row.id))
        return [...(current ?? []), ...list.filter((row) => !seen.has(row.id))]
      })
      setHasMore(list.length === PER_PAGE)
    } catch (err) {
      if (requestId === requestRef.current) setError(err instanceof Error ? err.message : 'No fue posible cargar más canjes')
    } finally {
      setLoadingMore(false)
    }
  }

  // Tras confirmar se queda en la lista con su nuevo estado; al entregarlo o cancelarlo se va al historial. Se
  // cambia aqui mismo en lugar de recargar, para no perder lo que ya se cargo con "Ver mas".
  function applyStatus(row: Redemption, estado: Redemption['estado'], motivo: string | null = null) {
    const stillOpen = estado === 'PENDIENTE' || estado === 'CONFIRMADO'
    const remaining = (rows ?? []).flatMap((item) => {
      if (item.id !== row.id) return [item]
      if (view === 'por_atender' && !stillOpen) return []
      return [{ ...item, estado, motivo_cancelacion: motivo }]
    })

    // Si se atendieron todos los que habia en pantalla pero quedan mas, se traen.
    if (remaining.length === 0 && hasMore) void loadFirstPage(view)
    else setRows(remaining)
  }

  async function advance(row: Redemption, estado: 'CONFIRMADO' | 'COMPLETADO') {
    setError('')
    setMessage('')
    setUpdatingId(row.id)

    try {
      await apiPatch(`/redemptions/${row.id}/status`, { estado })
      setMessage(`${estado === 'CONFIRMADO' ? 'Canje confirmado' : 'Canje entregado'}. Le avisamos a ${clientName(row)}.`)
      applyStatus(row, estado)
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible actualizar el canje')
    } finally {
      setUpdatingId(null)
    }
  }

  function openCancel(row: Redemption) {
    setError('')
    setMessage('')
    setReason('')
    setDialogError('')
    setCancelling(row)
  }

  function closeCancel() {
    if (updatingId === null) setCancelling(null)
  }

  async function confirmCancel() {
    if (!cancelling) return
    const row = cancelling
    const motivo = reason.trim() === '' ? null : reason.trim()
    setDialogError('')
    setUpdatingId(row.id)

    try {
      await apiPatch(`/redemptions/${row.id}/status`, { estado: 'CANCELADO', motivo })
      setCancelling(null)
      setMessage(`Canje cancelado. Le devolvimos ${points(row.puntos_utilizados)} a ${clientName(row)} y le avisamos.`)
      applyStatus(row, 'CANCELADO', motivo)
    } catch (err) {
      setDialogError(err instanceof Error ? err.message : 'No fue posible cancelar el canje')
    } finally {
      setUpdatingId(null)
    }
  }

  function changeView(next: View) {
    if (next === view) return
    setMessage('')
    setError('')
    setView(next)
  }

  const working = updatingId !== null

  return (
    <AdminPage title="CANJES">
      <p className="text-sm leading-relaxed text-ink-50">
        Primero confirma el canje; cuando el cliente recoja su recompensa, márcalo como entregado. Cancelar repone el stock y devuelve los puntos al cliente. En
        «Por atender» los más antiguos van primero.
      </p>
      <FilterTabs onChange={changeView} options={VIEWS} value={view} />
      {message && <Notice tone="success">{message}</Notice>}
      {error && <Notice tone="error">{error}</Notice>}

      {rows === null && !error && <SkeletonList actions chip grid label="Cargando canjes..." lead="none" lines={1} />}

      <div className="grid gap-3 md:grid-cols-2">
        {(rows ?? []).map((row) => {
          const open = row.estado === 'PENDIENTE' || row.estado === 'CONFIRMADO'
          const busy = updatingId === row.id

          return (
            <div className="pb-card rounded-2xl p-4" key={row.id}>
              <div className="mb-2 flex items-center justify-between gap-2">
                <p className="truncate font-display text-base font-bold text-ink">{clientName(row)}</p>
                {/* El estado COMPLETADO se muestra como "Entregado", igual que el boton y el aviso al cliente. */}
                <StatusChip label={row.estado === 'COMPLETADO' ? 'Entregado' : undefined} status={row.estado} />
              </div>
              <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-40">
                {/* El mismo numero que ve el cliente en "Mis canjes", para encontrar su canje. */}
                <span className="font-mono-game font-bold text-ink-60">Canje #{row.id}</span>
                <span>·</span>
                <span>{row.recompensa_nombre ?? '-'}</span>
                <span>·</span>
                <span className="font-mono-game text-yellow">-{formatPoints(row.puntos_utilizados)} pts</span>
                <span>·</span>
                <span>{formatDate(row.fecha, true)}</span>
              </div>
              {row.estado === 'CANCELADO' && row.motivo_cancelacion && <p className="mt-2 break-words text-xs text-ink-60">Motivo: {row.motivo_cancelacion}</p>}
              {open && (
                <div className="mt-3 flex gap-2">
                  {/* "Entregado" solo aparece cuando el canje ya esta confirmado. */}
                  {row.estado === 'PENDIENTE' ? (
                    <ChipButton className="flex-1" disabled={working} onClick={() => void advance(row, 'CONFIRMADO')} tone="blue">
                      {busy ? 'Confirmando...' : 'Confirmar'}
                    </ChipButton>
                  ) : (
                    <ChipButton className="flex-1" disabled={working} onClick={() => void advance(row, 'COMPLETADO')} tone="green">
                      {busy ? 'Guardando...' : 'Entregado'}
                    </ChipButton>
                  )}
                  <ChipButton className="flex-1" disabled={working} onClick={() => openCancel(row)} tone="red">
                    Cancelar
                  </ChipButton>
                </div>
              )}
            </div>
          )
        })}
      </div>
      {rows !== null && rows.length === 0 && !error && <EmptyState icon="clipboard" text={currentView.emptyText} title={currentView.emptyTitle} />}

      {rows !== null && rows.length > 0 && hasMore && (
        <Button className="w-full tracking-widest" disabled={loadingMore} onClick={() => void loadMore()} size="sm" variant="ghost">
          {loadingMore ? 'CARGANDO...' : 'VER MÁS'}
        </Button>
      )}

      <Dialog
        busy={working}
        footer={
          <>
            <Button disabled={working} onClick={closeCancel} size="sm" variant="ghost">
              VOLVER
            </Button>
            <Button disabled={working} onClick={() => void confirmCancel()} size="sm" variant="danger">
              {working ? 'CANCELANDO...' : 'CANCELAR CANJE'}
            </Button>
          </>
        }
        onClose={closeCancel}
        open={cancelling !== null}
        title="Cancelar canje"
        tone="danger"
      >
        {cancelling && (
          <>
            <p>
              Vas a cancelar el canje #{cancelling.id} de <strong className="text-ink">{cancelling.recompensa_nombre ?? 'la recompensa'}</strong> de <strong className="text-ink">{clientName(cancelling)}</strong>.
            </p>
            <p>
              Se le {cancelling.puntos_utilizados === 1 ? 'devolverá' : 'devolverán'} <strong className="text-yellow">{points(cancelling.puntos_utilizados)}</strong>, la recompensa vuelve a tus existencias y el cliente recibe un aviso. No se puede deshacer.
            </p>
            <InputField
              hint={<p className="text-xs text-ink-40">Opcional. Por ejemplo: "Se nos acabó el producto".</p>}
              label="Motivo (lo verá el cliente)"
              maxLength={255}
              onChange={(e) => setReason(e.target.value)}
              value={reason}
            />
          </>
        )}
        {dialogError && <Notice tone="error">{dialogError}</Notice>}
      </Dialog>
    </AdminPage>
  )
}
