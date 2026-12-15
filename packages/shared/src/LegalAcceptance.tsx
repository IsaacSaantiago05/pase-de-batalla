// Aceptacion de los Terminos y Condiciones y del Aviso de Privacidad. Comun a user-app y admin-app.
//
//  - CasillaTerminos: la casilla "Acepto..." del registro y de la pantalla de aceptacion.
//  - AceptarTerminos: pantalla que aparece al entrar con una cuenta que aun no acepta la version vigente
//    (cuentas creadas antes de pedir la aceptacion, cuentas del panel, o documentos que cambiaron).
//
// El servidor guarda que version acepto cada cuenta y cuando (tabla aceptaciones_legales).
import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import type { FormEvent } from 'react'
import { Dialog } from './Dialog'
import { LEGAL, PRIVACIDAD, TERMINOS, TextoLegal } from './legal'
import type { DocumentoLegal } from './legal'
import { BotonPrincipal, BotonSecundario } from './botones'
import { Icon, LoadingState, Notice } from './ui'

export const TERMINOS_SIN_ACEPTAR = 'Marca la casilla para aceptar los Términos y Condiciones y el Aviso de Privacidad.'

type CasillaProps = {
  id: string
  checked: boolean
  onChange: (checked: boolean) => void
  error?: string
  disabled?: boolean
}

// Los documentos se abren en un dialogo para no perder lo que ya se escribio en el formulario.
export function CasillaTerminos({ id, checked, onChange, error, disabled = false }: CasillaProps) {
  const [abierto, setAbierto] = useState<DocumentoLegal | null>(null)
  const errorId = `${id}-error`

  const enlace = (documento: DocumentoLegal) => (
    <button className="font-semibold underline" onClick={() => setAbierto(documento)} style={{ color: 'var(--pb-gold-ink)' }} type="button">
      {documento.titulo}
    </button>
  )

  return (
    <div className="flex flex-col gap-1.5">
      <label className="flex items-start gap-3 text-sm leading-relaxed text-ink-80" htmlFor={id}>
        <input
          aria-describedby={error ? errorId : undefined}
          aria-invalid={error ? true : undefined}
          checked={checked}
          className="mt-0.5 h-5 w-5 shrink-0"
          disabled={disabled}
          id={id}
          onChange={(event) => onChange(event.target.checked)}
          style={{ accentColor: 'var(--pb-gold)' }}
          type="checkbox"
        />
        <span>
          Acepto los {enlace(TERMINOS)} y el {enlace(PRIVACIDAD)}.
        </span>
      </label>
      {error && (
        <p className="flex items-center gap-1.5 text-xs font-semibold text-red-hi" id={errorId}>
          <Icon color="currentColor" name="warning" />
          {error}
        </p>
      )}

      <Dialog
        footer={
          <BotonSecundario onClick={() => setAbierto(null)} size="sm">
            CERRAR
          </BotonSecundario>
        }
        onClose={() => setAbierto(null)}
        open={abierto !== null}
        title={abierto?.titulo ?? ''}
      >
        {/* El texto se desplaza dentro del cuadro para que el boton de cerrar quede siempre a la vista. */}
        {abierto && (
          <div aria-label={abierto.titulo} className="max-h-[58dvh] overflow-y-auto pr-1" role="region" tabIndex={0}>
            <TextoLegal documento={abierto} encabezado="h3" />
          </div>
        )}
      </Dialog>
    </div>
  )
}

type AceptarProps = {
  // Versiones que la cuenta ya acepto, segun el servidor (GET /auth/me).
  consultar: () => Promise<string[]>
  // Guarda en el servidor la aceptacion de la version vigente (POST /auth/terms).
  aceptar: () => Promise<unknown>
  // La cuenta ya acepto la version vigente: la app lo anota en la sesion y deja pasar.
  onAceptado: () => void
  onSalir: () => void
}

export function AceptarTerminos({ consultar, aceptar, onAceptado, onSalir }: AceptarProps) {
  // 'consultando': se pregunta al servidor si la cuenta ya acepto (por ejemplo, desde otro dispositivo).
  const [estado, setEstado] = useState<'consultando' | 'pendiente'>('consultando')
  const [habiaAceptadoOtra, setHabiaAceptadoOtra] = useState(false)
  const [acepta, setAcepta] = useState(false)
  const [errorCasilla, setErrorCasilla] = useState('')
  const [error, setError] = useState('')
  const [guardando, setGuardando] = useState(false)

  // Ultimas funciones recibidas: la consulta se hace una sola vez, al entrar.
  const funciones = useRef({ consultar, onAceptado })
  useLayoutEffect(() => {
    funciones.current = { consultar, onAceptado }
  })

  useEffect(() => {
    let vigente = true
    funciones.current
      .consultar()
      .then((versiones) => {
        if (!vigente) return
        if (versiones.includes(LEGAL.version)) {
          funciones.current.onAceptado()
        } else {
          setHabiaAceptadoOtra(versiones.length > 0)
          setEstado('pendiente')
        }
      })
      // Sin respuesta del servidor se muestra la pantalla igual; al aceptar se avisara si no se pudo guardar.
      .catch(() => {
        if (vigente) setEstado('pendiente')
      })
    return () => {
      vigente = false
    }
  }, [])

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setError('')
    if (!acepta) {
      setErrorCasilla(TERMINOS_SIN_ACEPTAR)
      document.getElementById('aceptar-terminos')?.focus()
      return
    }

    setGuardando(true)
    try {
      await aceptar()
      onAceptado()
    } catch (err) {
      setError(err instanceof Error && err.message ? err.message : 'No se pudo guardar tu aceptación. Revisa tu conexión e inténtalo de nuevo.')
    } finally {
      setGuardando(false)
    }
  }

  if (estado === 'consultando') {
    return (
      <div className="flex flex-1 flex-col justify-center">
        <LoadingState />
      </div>
    )
  }

  return (
    <div className="flex flex-1 flex-col justify-center" style={{ background: 'linear-gradient(180deg, var(--pb-bg) 0%, var(--pb-bg-deep) 100%)' }}>
      <form className="mx-auto flex w-full max-w-md flex-col gap-6 px-6 py-10" noValidate onSubmit={onSubmit}>
        <div className="flex flex-col items-center gap-2 text-center">
          <Icon className="text-5xl" name="shield" />
          <h1 className="font-display text-2xl font-bold tracking-wider text-ink">TÉRMINOS Y PRIVACIDAD</h1>
          <p className="text-sm leading-relaxed text-ink-60">
            {habiaAceptadoOtra
              ? 'Actualizamos los Términos y Condiciones y el Aviso de Privacidad. Para seguir usando Pase de Batalla, revisa la nueva versión y acéptala.'
              : 'Para usar Pase de Batalla necesitas revisar y aceptar los Términos y Condiciones y el Aviso de Privacidad.'}
          </p>
          <p className="text-xs text-ink-50">Última actualización: {LEGAL.actualizacion}</p>
        </div>

        <div className="pb-card rounded-2xl p-4">
          <CasillaTerminos
            checked={acepta}
            disabled={guardando}
            error={errorCasilla}
            id="aceptar-terminos"
            onChange={(marcada) => {
              setAcepta(marcada)
              if (marcada) setErrorCasilla('')
            }}
          />
        </div>

        {error && <Notice tone="error">{error}</Notice>}

        <div className="flex flex-col gap-2">
          <BotonPrincipal className="w-full tracking-widest" disabled={guardando} type="submit">
            {guardando ? 'GUARDANDO...' : 'ACEPTAR Y CONTINUAR'}
          </BotonPrincipal>
          <BotonSecundario className="w-full" disabled={guardando} onClick={onSalir} size="sm">
            CERRAR SESIÓN
          </BotonSecundario>
        </div>
      </form>
    </div>
  )
}
