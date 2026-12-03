// "Mi negocio": la pieza de la isla que el negocio regala a sus clientes.
// El cliente la recibe la primera vez que escanea un QR del negocio; quien ya habia comprado ahi la recibe en
// cuanto el negocio la elige. Cada pieza es de un solo negocio y la eleccion es definitiva: una vez guardada ya no
// se puede cambiar, asi que aqui se avisa antes de elegir, al confirmar y despues.
import { useEffect, useId, useState } from 'react'
import { alpha } from '@shared/colors'
import { Dialog } from '@shared/Dialog'
import { Button, Notice, SectionTitle, Skeleton, SkeletonGroup } from '@shared/ui'
import { apiGet, apiPut } from '../lib/api'

type Piece = { id: number; nombre: string; descripcion: string | null; recurso: string }

type GiftPieceData = {
  // La que regala, o null si aun no elige.
  pieza: Piece | null
  // Las que puede elegir mientras no haya elegido (despues llega vacia).
  opciones: Piece[]
  // Clientes que ya ganaron puntos en el negocio: la reciben al guardar.
  clientes_pendientes: number
  clientes_con_regalo: number
}

// Las mismas imagenes del catalogo de la isla (apps/admin-app/public/island/miniaturas).
function PieceImage({ piece, size }: { piece: Piece; size: number }) {
  return <img alt="" className="select-none object-contain" draggable={false} height={size} loading="lazy" src={`/island/miniaturas/${piece.recurso}.webp`} width={size} />
}

const clients = (count: number) => (count === 1 ? '1 cliente' : `${count.toLocaleString('es-MX')} clientes`)

// `own`: lo ve el administrador del negocio (se le habla de "tus clientes"); si no, el administrador general.
export function GiftPieceSection({ businessId, own, suspended }: { businessId: number; own: boolean; suspended: boolean }) {
  const [data, setData] = useState<GiftPieceData | null>(null)
  const [selected, setSelected] = useState<number | null>(null)
  const [confirming, setConfirming] = useState(false)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [dialogError, setDialogError] = useState('')
  const [message, setMessage] = useState('')
  const name = useId()

  useEffect(() => {
    let current = true

    apiGet<GiftPieceData>(`/businesses/${businessId}/gift-piece`)
      .then((response) => {
        if (current) setData(response.data)
      })
      .catch((err) => {
        if (current) setError(err instanceof Error ? err.message : 'No fue posible cargar la pieza de regalo')
      })

    return () => {
      current = false
    }
  }, [businessId])

  const chosen = data?.opciones.find((piece) => piece.id === selected) ?? null

  async function save() {
    if (!chosen) return
    setDialogError('')
    setSaving(true)

    try {
      const response = await apiPut<GiftPieceData>(`/businesses/${businessId}/gift-piece`, { elemento_id: chosen.id })
      setData(response.data)
      setSelected(null)
      setMessage(response.message)
      setConfirming(false)
    } catch (err) {
      setDialogError(err instanceof Error ? err.message : 'No fue posible guardar la pieza de regalo')
    } finally {
      setSaving(false)
    }
  }

  return (
    <>
      <SectionTitle className="text-ink-40">Pieza de regalo</SectionTitle>
      <div className="pb-card flex flex-col gap-4 rounded-2xl p-5">
        <p className="text-sm text-ink-50">
          {own ? 'La mascota que regalas a tus clientes.' : 'La mascota que este negocio regala a sus clientes.'} La reciben en su isla la primera vez que escanean un QR{' '}
          {own ? 'de tu negocio' : 'del negocio'}.
        </p>

        {error && <Notice tone="error">{error}</Notice>}
        {!data && !error && (
          <SkeletonGroup className="pb-soft flex items-center gap-3 rounded-xl p-3" label="Cargando piezas...">
            <Skeleton className="h-14 w-14 shrink-0 rounded-xl" />
            <div className="flex flex-1 flex-col gap-2">
              <Skeleton className="h-4 w-2/5" />
              <Skeleton className="h-3 w-3/5" />
            </div>
          </SkeletonGroup>
        )}

        {/* Ya eligio: solo se muestra. No hay forma de cambiarla. */}
        {data?.pieza && (
          <>
            <div className="pb-soft flex items-center gap-3 rounded-xl p-3">
              <PieceImage piece={data.pieza} size={56} />
              <div className="min-w-0">
                <p className="font-display text-base font-bold text-ink">
                  {own ? 'Regalas' : 'Regala'}: {data.pieza.nombre}
                </p>
                <p className="text-xs text-ink-50">
                  {data.clientes_con_regalo === 0
                    ? 'Aún no la recibe ningún cliente.'
                    : `${clients(data.clientes_con_regalo)} ya la ${data.clientes_con_regalo === 1 ? 'recibió' : 'recibieron'}.`}
                </p>
              </div>
            </div>

            {message && <Notice tone="success">{message}</Notice>}
            {suspended && <Notice tone="info">El negocio está suspendido: por ahora no regala su pieza. Quien ya la tiene la conserva.</Notice>}

            <p className="text-sm text-ink-50">La pieza de regalo es definitiva: ya no se puede cambiar.</p>
          </>
        )}

        {/* Aun no elige. */}
        {data && !data.pieza && (
          <>
            {suspended ? (
              <Notice tone="info">El negocio está suspendido: no puede elegir su pieza de regalo por ahora.</Notice>
            ) : data.opciones.length === 0 ? (
              <p className="text-sm text-ink-40">Por ahora no quedan mascotas libres.</p>
            ) : (
              <>
                <Notice tone="info">
                  {own ? 'Elige con calma' : 'Hay que elegir con calma'}: la pieza de regalo se escoge una sola vez. Después de guardarla ya no se puede cambiar.
                </Notice>

                <fieldset className="flex flex-col gap-2">
                  <legend className="mb-2 font-display text-xs font-semibold uppercase tracking-widest text-ink-50">Mascotas disponibles</legend>
                  <p className="mb-1 text-xs text-ink-50">Cada mascota es de un solo negocio: aquí solo aparecen las que siguen libres.</p>
                  {/* Botones de opcion nativos (ocultos a la vista): se manejan con las flechas del teclado. */}
                  <div className="grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-6">
                    {data.opciones.map((piece) => {
                      const active = piece.id === selected

                      return (
                        <label
                          className="flex min-w-0 cursor-pointer flex-col items-center gap-1 rounded-xl p-2 transition-colors has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-gold"
                          key={piece.id}
                          style={{
                            background: active ? alpha('var(--pb-gold)', 15) : 'var(--pb-veil-4)',
                            border: `1px solid ${active ? alpha('var(--pb-gold)', 45) : 'var(--pb-veil-6)'}`,
                          }}
                        >
                          <input checked={active} className="sr-only" name={name} onChange={() => setSelected(piece.id)} type="radio" value={piece.id} />
                          <PieceImage piece={piece} size={56} />
                          <span className={`w-full truncate text-center text-xs font-semibold ${active ? 'text-gold-hi' : 'text-ink-80'}`}>{piece.nombre}</span>
                        </label>
                      )
                    })}
                  </div>
                </fieldset>

                <Button
                  className="w-full tracking-widest"
                  disabled={!chosen}
                  onClick={() => {
                    setDialogError('')
                    setConfirming(true)
                  }}
                >
                  GUARDAR PIEZA DE REGALO
                </Button>
              </>
            )}
          </>
        )}
      </div>

      <Dialog
        busy={saving}
        footer={
          <>
            <Button disabled={saving} onClick={() => setConfirming(false)} size="sm" variant="ghost">
              VOLVER
            </Button>
            <Button disabled={saving} onClick={() => void save()} size="sm">
              {saving ? 'GUARDANDO...' : 'SÍ, ES DEFINITIVA'}
            </Button>
          </>
        }
        onClose={() => {
          if (!saving) setConfirming(false)
        }}
        open={confirming}
        title="Pieza de regalo"
      >
        {data && chosen && (
          <>
            <div className="flex items-center gap-3">
              <PieceImage piece={chosen} size={64} />
              <p>
                {own ? 'Vas a regalar' : 'El negocio va a regalar'} <strong className="text-ink">{chosen.nombre}</strong> a {own ? 'tus' : 'sus'} clientes.
              </p>
            </div>
            <p>
              <strong className="text-ink">Esta elección es definitiva.</strong> Después de guardarla ya no {own ? 'podrás cambiar tu pieza de regalo' : 'se podrá cambiar la pieza de regalo de este negocio'}.
            </p>
            {data.clientes_pendientes > 0 && (
              <p>
                <strong className="text-ink">{clients(data.clientes_pendientes)}</strong> que ya {data.clientes_pendientes === 1 ? 'compró' : 'compraron'} en el negocio{' '}
                {data.clientes_pendientes === 1 ? 'la recibe' : 'la reciben'} en este momento, con un aviso.
              </p>
            )}
          </>
        )}
        {dialogError && <Notice tone="error">{dialogError}</Notice>}
      </Dialog>
    </>
  )
}
