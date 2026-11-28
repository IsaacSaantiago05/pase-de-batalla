import { useEffect, useState } from 'react'
import { Dialog } from '@shared/Dialog'
import { Button, ChipButton, EmptyState, InputField, Notice, StatusChip, formatDate, formatPoints } from '@shared/ui'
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

type RedemptionListPayload = {
  data: Redemption[]
}

const clientName = (row: Redemption) => row.usuario_nombre ?? `Cliente #${row.usuario_id}`

const points = (value: number) => (value === 1 ? '1 punto' : `${formatPoints(value)} puntos`)

// Orden fijo: primero se confirma y despues se entrega. Se puede cancelar mientras no se haya entregado.
export function RedemptionsAdminPage() {
  const [rows, setRows] = useState<Redemption[]>([])
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [updatingId, setUpdatingId] = useState<number | null>(null)
  // Canje que se esta por cancelar (dialogo abierto) y el motivo opcional que vera el cliente.
  const [cancelling, setCancelling] = useState<Redemption | null>(null)
  const [reason, setReason] = useState('')
  const [dialogError, setDialogError] = useState('')

  const loadRows = async () => {
    try {
      const response = await apiGet<RedemptionListPayload>('/redemptions/business')
      setRows(listData(response.data))
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible cargar canjes')
    }
  }

  useEffect(() => {
    void loadRows()
  }, [])

  async function advance(row: Redemption, estado: 'CONFIRMADO' | 'COMPLETADO') {
    setError('')
    setMessage('')
    setUpdatingId(row.id)

    try {
      await apiPatch(`/redemptions/${row.id}/status`, { estado })
      setMessage(`${estado === 'CONFIRMADO' ? 'Canje confirmado' : 'Canje entregado'}. Le avisamos a ${clientName(row)}.`)
      await loadRows()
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
    setDialogError('')
    setUpdatingId(row.id)

    try {
      await apiPatch(`/redemptions/${row.id}/status`, { estado: 'CANCELADO', motivo: reason.trim() === '' ? null : reason.trim() })
      setCancelling(null)
      setMessage(`Canje cancelado. Le devolvimos ${points(row.puntos_utilizados)} a ${clientName(row)} y le avisamos.`)
      await loadRows()
    } catch (err) {
      setDialogError(err instanceof Error ? err.message : 'No fue posible cancelar el canje')
    } finally {
      setUpdatingId(null)
    }
  }

  const working = updatingId !== null

  return (
    <AdminPage title="CANJES">
      <p className="text-sm leading-relaxed text-white/50">Primero confirma el canje; cuando el cliente recoja su recompensa, márcalo como entregado. Cancelar repone el stock y devuelve los puntos al cliente.</p>
      {message && <Notice tone="success">{message}</Notice>}
      {error && <Notice tone="error">{error}</Notice>}

      <div className="grid gap-3 md:grid-cols-2">
        {rows.map((row) => {
          const open = row.estado === 'PENDIENTE' || row.estado === 'CONFIRMADO'
          const busy = updatingId === row.id

          return (
            <div className="pb-card rounded-2xl p-4" key={row.id}>
              <div className="mb-2 flex items-center justify-between gap-2">
                <p className="truncate font-display text-base font-bold text-white">{clientName(row)}</p>
                {/* El estado COMPLETADO se muestra como "Entregado", igual que el boton y el aviso al cliente. */}
                <StatusChip label={row.estado === 'COMPLETADO' ? 'Entregado' : undefined} status={row.estado} />
              </div>
              <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-white/40">
                <span>{row.recompensa_nombre ?? '-'}</span>
                <span>·</span>
                <span className="font-mono-game text-yellow-400">-{formatPoints(row.puntos_utilizados)} pts</span>
                <span>·</span>
                <span>{formatDate(row.fecha, true)}</span>
              </div>
              {row.estado === 'CANCELADO' && row.motivo_cancelacion && <p className="mt-2 break-words text-xs text-white/60">Motivo: {row.motivo_cancelacion}</p>}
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
      {rows.length === 0 && !error && <EmptyState icon="clipboard" title="Sin canjes todavía" />}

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
              Vas a cancelar el canje de <strong className="text-white">{cancelling.recompensa_nombre ?? 'la recompensa'}</strong> de <strong className="text-white">{clientName(cancelling)}</strong>.
            </p>
            <p>
              Se le {cancelling.puntos_utilizados === 1 ? 'devolverá' : 'devolverán'} <strong className="text-yellow-400">{points(cancelling.puntos_utilizados)}</strong>, la recompensa vuelve a tus existencias y el cliente recibe un aviso. No se puede deshacer.
            </p>
            <InputField
              hint={<p className="text-xs text-white/40">Opcional. Por ejemplo: "Se nos acabó el producto".</p>}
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
