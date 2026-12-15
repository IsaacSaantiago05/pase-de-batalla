// Apelar una suspension desde la pantalla de acceso. Comun a user-app y admin-app.
//
// Cuando el inicio de sesion se rechaza porque la cuenta esta desactivada o su negocio suspendido, la API manda
// en `data.bloqueo` si se puede apelar y en que va la apelacion. Aqui se muestra eso y el formulario para apelar.
// Quien apela no tiene sesion: la app manda la apelacion con el correo y la contraseña que acaba de escribir.
import { useState } from 'react'
import { ApiError } from './api'
import { Dialog } from './Dialog'
import { BotonPrincipal, BotonSecundario } from './botones'
import { FieldLabel, Icon, Notice, formatDate } from './ui'

export type AccessBlock = {
  // CUENTA: la cuenta esta desactivada. NEGOCIO: el negocio de un administrador esta suspendido.
  tipo: 'CUENTA' | 'NEGOCIO'
  negocio: string | null
  puede_apelar: boolean
  // Tras un rechazo, desde cuando se puede enviar otra (null si ya se puede).
  apelar_desde: string | null
  // La apelacion de esta suspension, si ya hay una. La de un negocio es la misma para todos sus administradores.
  apelacion: { estado: 'PENDIENTE' | 'RECHAZADA'; fecha: string; respuesta: string | null; resuelta_en: string | null } | null
}

// Mismos limites que la API (StoreAppealRequest).
const MIN_LENGTH = 10
const MAX_LENGTH = 1000

// `data.bloqueo` del error con el que la API rechazo el inicio de sesion, o null si el rechazo no se puede apelar.
export function accessBlockFrom(error: unknown): AccessBlock | null {
  if (!(error instanceof ApiError)) return null

  return (error.data as { bloqueo?: AccessBlock | null } | null)?.bloqueo ?? null
}

type AccessAppealProps = {
  block: AccessBlock
  // Envia la apelacion y devuelve el mensaje de confirmacion de la API. Si falla, lanza el error.
  onSend: (mensaje: string) => Promise<string>
}

export function AccessAppeal({ block, onSend }: AccessAppealProps) {
  const [open, setOpen] = useState(false)
  const [mensaje, setMensaje] = useState('')
  const [fieldError, setFieldError] = useState('')
  const [error, setError] = useState('')
  const [sending, setSending] = useState(false)
  // Confirmacion de la apelacion recien enviada.
  const [sent, setSent] = useState('')

  const appeal = block.apelacion
  const subject = block.tipo === 'NEGOCIO' ? `la suspensión de ${block.negocio ?? 'tu negocio'}` : 'la suspensión de tu cuenta'

  function openForm() {
    setMensaje('')
    setFieldError('')
    setError('')
    setOpen(true)
  }

  async function submit() {
    setError('')
    const text = mensaje.trim()

    if (text.length < MIN_LENGTH) {
      setFieldError(text === '' ? 'Explica por qué pides que se revise.' : `Explícalo con un poco más de detalle (mínimo ${MIN_LENGTH} caracteres).`)
      document.getElementById('appeal-message')?.focus()
      return
    }

    setSending(true)

    try {
      setSent(await onSend(text))
      setOpen(false)
    } catch (err) {
      // El motivo va junto al campo si es del mensaje; si no (ya hay una en revision, hay que esperar...), arriba.
      if (err instanceof ApiError && err.fields.mensaje) setFieldError(err.fields.mensaje)
      else setError(err instanceof Error ? err.message : 'No fue posible enviar la apelación')
    } finally {
      setSending(false)
    }
  }

  return (
    <div className="pb-card flex flex-col gap-3 rounded-2xl p-4 text-sm leading-relaxed text-ink-70">
      {sent && <Notice tone="success">{sent}</Notice>}

      {appeal === null && <p>Si crees que {subject} es un error, puedes pedir que se revise.</p>}

      {appeal?.estado === 'PENDIENTE' && !sent && <p>Hay una apelación en revisión, enviada el {formatDate(appeal.fecha)}. La respuesta llegará por correo.</p>}

      {appeal?.estado === 'RECHAZADA' && (
        <>
          <p>
            La apelación enviada el {formatDate(appeal.fecha)} fue <strong className="text-ink">rechazada</strong>.
          </p>
          {appeal.respuesta && (
            <p className="whitespace-pre-line break-words">
              <span className="font-semibold text-ink">Respuesta:</span> {appeal.respuesta}
            </p>
          )}
          {/* La fecha va en medio: termina en "p.m." y al final de la frase quedarian dos puntos seguidos. */}
          <p>{block.puede_apelar ? 'Si quieres que se revise de nuevo, ya puedes enviar otra.' : `A partir del ${formatDate(block.apelar_desde, true)} podrás enviar otra.`}</p>
        </>
      )}

      {block.puede_apelar && (
        <BotonSecundario className="w-full tracking-widest" onClick={openForm} size="sm">
          {appeal === null ? 'APELAR' : 'APELAR DE NUEVO'}
        </BotonSecundario>
      )}

      <Dialog
        busy={sending}
        footer={
          <>
            <BotonSecundario disabled={sending} onClick={() => setOpen(false)} size="sm">
              CANCELAR
            </BotonSecundario>
            <BotonPrincipal disabled={sending} onClick={() => void submit()} size="sm">
              {sending ? 'ENVIANDO...' : 'ENVIAR APELACIÓN'}
            </BotonPrincipal>
          </>
        }
        onClose={() => setOpen(false)}
        open={open}
        title="Apelar la suspensión"
      >
        <p>El administrador general revisará {subject} y te responderá por correo. Solo puede haber una apelación en revisión a la vez.</p>
        {/* Sin <form>: este bloque se dibuja dentro del formulario de inicio de sesion y no se pueden anidar. */}
        <div className="flex flex-col gap-1.5">
          <FieldLabel htmlFor="appeal-message">Por qué pides que se revise</FieldLabel>
          <textarea
            aria-describedby={fieldError ? 'appeal-message-error' : undefined}
            aria-invalid={fieldError ? true : undefined}
            className={`pb-input ${fieldError ? 'pb-input-error' : ''}`}
            data-autofocus
            id="appeal-message"
            maxLength={MAX_LENGTH}
            onChange={(e) => {
              setMensaje(e.target.value)
              if (e.target.value.trim().length >= MIN_LENGTH) setFieldError('')
            }}
            rows={5}
            value={mensaje}
          />
          {fieldError && (
            <p className="flex items-center gap-1.5 text-xs font-semibold text-red-hi" id="appeal-message-error">
              <Icon color="currentColor" name="warning" />
              {fieldError}
            </p>
          )}
        </div>
        {error && <Notice tone="error">{error}</Notice>}
      </Dialog>
    </div>
  )
}
