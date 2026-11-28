// Dialogo modal para confirmar acciones. Comun a user-app y admin-app.
//
// Usa el elemento <dialog> del navegador abierto con showModal(): el resto de la pagina queda inerte,
// el foco no sale del dialogo, Esc lo cierra y al cerrar el foco vuelve a donde estaba.
// Se muestra por encima de todo aunque un contenedor tenga transformaciones (los estilos estan en theme.css).
import { useEffect, useId, useRef } from 'react'
import type { MouseEvent, ReactNode, SyntheticEvent } from 'react'

type DialogProps = {
  open: boolean
  title: string
  // Cerrar sin hacer nada: Esc, tocar fuera del cuadro o el boton de cancelar.
  onClose: () => void
  children: ReactNode
  // Botones de accion, al pie.
  footer?: ReactNode
  // Mientras se guarda no se puede cerrar con Esc ni tocando fuera.
  busy?: boolean
  // `danger` marca el cuadro en rojo para acciones que no se pueden deshacer.
  tone?: 'default' | 'danger'
  // Al cambiar (por ejemplo, al pasar al paso 2) el foco se vuelve a colocar dentro del dialogo.
  focusKey?: string | number
}

export function Dialog({ open, title, onClose, children, footer, busy = false, tone = 'default', focusKey }: DialogProps) {
  const dialogRef = useRef<HTMLDialogElement>(null)
  const panelRef = useRef<HTMLDivElement>(null)
  // Solo se cierra al tocar fuera si el toque empezo y termino fuera (no al arrastrar para seleccionar texto).
  const pressedOutside = useRef(false)
  const titleId = useId()

  useEffect(() => {
    const dialog = dialogRef.current
    if (!dialog) return

    if (open && !dialog.open) dialog.showModal()
    if (!open && dialog.open) dialog.close()
  }, [open])

  // El foco entra al campo marcado con data-autofocus; si no hay, al cuadro mismo, para que un lector de
  // pantalla anuncie el titulo y en el telefono no se abra el teclado sin necesidad.
  useEffect(() => {
    if (!open) return
    const target = panelRef.current?.querySelector<HTMLElement>('[data-autofocus]') ?? panelRef.current
    target?.focus()
  }, [open, focusKey])

  // Esc: se decide aqui para que el estado de quien lo usa siempre coincida con lo que se ve.
  function onCancel(event: SyntheticEvent<HTMLDialogElement>) {
    event.preventDefault()
    if (!busy) onClose()
  }

  // El navegador puede cerrar el dialogo por su cuenta (por ejemplo, con un segundo Esc seguido).
  function onNativeClose() {
    if (!open) return
    if (busy) dialogRef.current?.showModal()
    else onClose()
  }

  const isBackdrop = (event: MouseEvent<HTMLDialogElement>) => event.target === event.currentTarget

  return (
    <dialog
      aria-labelledby={titleId}
      aria-modal="true"
      className="pb-dialog"
      onCancel={onCancel}
      onClick={(event) => {
        if (isBackdrop(event) && pressedOutside.current && !busy) onClose()
        pressedOutside.current = false
      }}
      onClose={onNativeClose}
      onMouseDown={(event) => {
        pressedOutside.current = isBackdrop(event)
      }}
      ref={dialogRef}
      role="dialog"
    >
      {/* Solo se dibuja abierto: asi cada vez empieza limpio y no deja campos ocultos en la pagina. */}
      {open && (
        <div className={`pb-dialog-panel ${tone === 'danger' ? 'pb-dialog-danger' : ''}`} ref={panelRef} tabIndex={-1}>
          <h2 className="font-display text-lg font-bold leading-snug tracking-wide text-white" id={titleId}>
            {title}
          </h2>
          <div className="flex flex-col gap-3 text-sm leading-relaxed text-white/70">{children}</div>
          {footer && <div className="flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:justify-end">{footer}</div>}
        </div>
      )}
    </dialog>
  )
}
