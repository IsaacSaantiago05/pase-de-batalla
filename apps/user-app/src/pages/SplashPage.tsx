import type { ReactNode } from 'react'
import { Navigate, useNavigate } from 'react-router-dom'
import { getSession } from '../lib/auth'

// Pantalla de inicio (solo sin sesion): el atardecer sobre el rio Bravo, el logo "Hecho en Diaz Ordaz" y la isla
// de la ciudad, con los botones abajo. Las imagenes estan en public/inicio y son las mismas de la pantalla de carga
// de index.html, para que al terminar de cargar se pase de una a otra sin salto.
//
// Es una ilustracion: se ve igual en los dos temas (como el cielo de las islas). Por eso lleva data-theme="dark" y
// los botones usan sus propios colores, tomados de la imagen de referencia.

// Mientras llega la foto del fondo se ve este degradado con sus mismos colores.
const FONDO_RESPALDO = 'linear-gradient(180deg, #3b3f7a 0%, #c0507a 30%, #f08a3c 45%, #6a7a3a 60%, #c86a4a 80%, #3a2f5a 100%)'

const CONTORNO = '#2a1606'
const TEXTO_CON_CONTORNO = [
  `0 2px 0 ${CONTORNO}`,
  `2px 0 0 ${CONTORNO}`,
  `-2px 0 0 ${CONTORNO}`,
  `0 -2px 0 ${CONTORNO}`,
  `2px 2px 0 ${CONTORNO}`,
  `-2px 2px 0 ${CONTORNO}`,
  `2px -2px 0 ${CONTORNO}`,
  `-2px -2px 0 ${CONTORNO}`,
].join(', ')

export function SplashPage() {
  const navigate = useNavigate()

  if (getSession()) {
    return <Navigate to="/home" replace />
  }

  return (
    <div className="relative flex flex-1 flex-col overflow-hidden" data-theme="dark" style={{ background: FONDO_RESPALDO }}>
      <img alt="" className="pointer-events-none absolute inset-0 h-full w-full select-none object-cover object-top" draggable={false} src="/inicio/fondo.webp" />

      <div className="relative mx-auto flex w-full max-w-md flex-1 flex-col items-center px-4 pb-[max(1.25rem,env(safe-area-inset-bottom))] pt-[max(1.25rem,env(safe-area-inset-top))]">
        <h1 className="sr-only">Pase de Batalla</h1>
        <img
          alt="Hecho en Díaz Ordaz, Tamaulipas"
          className="w-[92%] max-w-[420px] shrink-0 select-none object-contain"
          draggable={false}
          src="/inicio/logo.webp"
          style={{ maxHeight: '32dvh', filter: 'drop-shadow(0 6px 10px rgba(30,10,40,0.45))' }}
        />

        {/* La isla es un poco mas ancha que la pantalla, como en la ilustracion; ocupa el espacio que quede y se
            apoya abajo, para que el boton COMENZAR quede encima de su borde. */}
        <div className="-mx-12 flex min-h-0 w-[calc(100%+6rem)] flex-1 items-end justify-center">
          <img alt="" className="max-h-full w-full select-none object-contain object-bottom" draggable={false} src="/inicio/isla.webp" />
        </div>

        <div className="relative z-10 -mt-16 flex w-full max-w-sm flex-col gap-3">
          <BotonComenzar onClick={() => navigate('/register')} />
          <div className="grid grid-cols-2 gap-3">
            <BotonSecundario icono={<IconoUsuario />} onClick={() => navigate('/login')}>
              INICIAR SESIÓN
            </BotonSecundario>
            <BotonSecundario icono={<IconoMas />} onClick={() => navigate('/register')}>
              CREAR CUENTA
            </BotonSecundario>
          </div>
        </div>

        <p className="mt-5 flex w-full items-center gap-3 font-display text-xs font-semibold tracking-[0.3em]" style={{ color: 'rgba(250,236,210,0.85)' }}>
          <span aria-hidden="true" className="h-px flex-1" style={{ background: 'rgba(250,236,210,0.45)' }} />
          DÍAZ ORDAZ · TAMAULIPAS
          <span aria-hidden="true" className="h-px flex-1" style={{ background: 'rgba(250,236,210,0.45)' }} />
        </p>
      </div>
    </div>
  )
}

// Boton grande dorado con contorno oscuro y relieve, como en la ilustracion. Al tocarlo se "hunde".
function BotonComenzar({ onClick }: { onClick: () => void }) {
  return (
    <button
      className="flex h-[4.5rem] w-full items-center justify-center gap-4 rounded-2xl font-display text-[2.5rem] font-bold leading-none tracking-wide text-white transition-transform active:translate-y-1"
      onClick={onClick}
      style={{
        background: 'linear-gradient(180deg, #ffe066 0%, #fbbf24 45%, #f59e0b 75%, #e07b0c 100%)',
        border: `3px solid ${CONTORNO}`,
        boxShadow: `inset 0 3px 0 rgba(255,255,255,0.6), inset 0 -5px 0 rgba(160,72,0,0.45), 0 5px 0 ${CONTORNO}, 0 10px 18px rgba(20,8,30,0.45)`,
        textShadow: TEXTO_CON_CONTORNO,
      }}
      type="button"
    >
      <svg aria-hidden="true" className="h-9 w-9 shrink-0" viewBox="0 0 24 24">
        <path d="M5 3.5 L20 12 L5 20.5 Z" fill="#7a3f0c" stroke={CONTORNO} strokeLinejoin="round" strokeWidth="2" />
      </svg>
      COMENZAR
    </button>
  )
}

// Botones oscuros de la fila de abajo: icono blanco y texto claro sobre azul noche.
function BotonSecundario({ children, icono, onClick }: { children: ReactNode; icono: ReactNode; onClick: () => void }) {
  return (
    <button
      className="flex min-h-14 items-center justify-center gap-2 rounded-xl px-2 font-display text-base font-bold leading-tight tracking-wide transition-transform active:translate-y-0.5"
      onClick={onClick}
      style={{
        background: 'linear-gradient(180deg, #34405e 0%, #232c45 55%, #1b2236 100%)',
        border: '3px solid #0b0f1a',
        boxShadow: 'inset 0 2px 0 rgba(255,255,255,0.14), 0 4px 0 #0b0f1a, 0 8px 14px rgba(10,6,24,0.4)',
        color: '#f4ecda',
      }}
      type="button"
    >
      {icono}
      <span>{children}</span>
    </button>
  )
}

function IconoUsuario() {
  return (
    <svg aria-hidden="true" className="h-6 w-6 shrink-0" viewBox="0 0 24 24">
      <circle cx="12" cy="7.5" fill="#f4ecda" r="4.5" />
      <path d="M3.5 21 C3.5 15.8 7.3 13 12 13 C16.7 13 20.5 15.8 20.5 21 Z" fill="#f4ecda" />
    </svg>
  )
}

function IconoMas() {
  return (
    <svg aria-hidden="true" className="h-6 w-6 shrink-0" viewBox="0 0 24 24">
      <path d="M12 3 V21 M3 12 H21" stroke="#f4ecda" strokeLinecap="round" strokeWidth="4.5" />
    </svg>
  )
}
