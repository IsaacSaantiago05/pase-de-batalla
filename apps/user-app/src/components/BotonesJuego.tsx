import type { ButtonHTMLAttributes, ReactNode } from 'react'

// Botones con estilo de juego de la pantalla de inicio (SplashPage) y de las de acceso (AuthPages): contorno
// oscuro grueso, relieve y se "hunden" al tocarlos. Son parte de la ilustracion del atardecer, asi que se ven
// igual en los dos temas; los colores salen de la imagen de referencia.

// Mientras llega la imagen del atardecer (public/inicio/fondo.webp) se ve este degradado con sus mismos colores.
export const FONDO_RESPALDO = 'linear-gradient(180deg, #3b3f7a 0%, #c0507a 30%, #f08a3c 45%, #6a7a3a 60%, #c86a4a 80%, #3a2f5a 100%)'

export const CONTORNO = '#2a1606'
const CONTORNO_OSCURO = '#0b0f1a'
const TEXTO_CLARO = '#f4ecda'

// Texto blanco con contorno oscuro (titulos y el boton dorado), para leerse sobre el atardecer.
export const TEXTO_CON_CONTORNO = [
  `0 2px 0 ${CONTORNO}`,
  `2px 0 0 ${CONTORNO}`,
  `-2px 0 0 ${CONTORNO}`,
  `0 -2px 0 ${CONTORNO}`,
  `2px 2px 0 ${CONTORNO}`,
  `-2px 2px 0 ${CONTORNO}`,
  `2px -2px 0 ${CONTORNO}`,
  `-2px -2px 0 ${CONTORNO}`,
].join(', ')

type BotonProps = ButtonHTMLAttributes<HTMLButtonElement> & { icono?: ReactNode }

// Boton principal dorado. `grande` es el de la pantalla de inicio; el normal, el de los formularios.
export function BotonDorado({ children, className = '', grande = false, icono, style, type = 'button', ...props }: BotonProps & { grande?: boolean }) {
  return (
    <button
      className={`flex w-full items-center justify-center rounded-2xl font-display font-bold leading-none tracking-wide text-white transition-transform enabled:active:translate-y-1 disabled:opacity-60 ${grande ? 'h-[4.5rem] gap-4 text-[2.5rem]' : 'min-h-14 gap-3 px-3 text-2xl'} ${className}`}
      style={{
        background: 'linear-gradient(180deg, #ffe066 0%, #fbbf24 45%, #f59e0b 75%, #e07b0c 100%)',
        border: `3px solid ${CONTORNO}`,
        boxShadow: `inset 0 3px 0 rgba(255,255,255,0.6), inset 0 -5px 0 rgba(160,72,0,0.45), 0 5px 0 ${CONTORNO}, 0 10px 18px rgba(20,8,30,0.45)`,
        textShadow: TEXTO_CON_CONTORNO,
        ...style,
      }}
      type={type}
      {...props}
    >
      {icono}
      {children}
    </button>
  )
}

// Boton oscuro de la fila de abajo de la pantalla de inicio: icono y texto claros sobre azul noche.
export function BotonOscuro({ children, className = '', icono, style, type = 'button', ...props }: BotonProps) {
  return (
    <button
      className={`flex min-h-14 items-center justify-center gap-2 rounded-xl px-2 font-display text-base font-bold leading-tight tracking-wide transition-transform enabled:active:translate-y-0.5 disabled:opacity-60 ${className}`}
      style={{
        background: 'linear-gradient(180deg, #34405e 0%, #232c45 55%, #1b2236 100%)',
        border: `3px solid ${CONTORNO_OSCURO}`,
        boxShadow: `inset 0 2px 0 rgba(255,255,255,0.14), 0 4px 0 ${CONTORNO_OSCURO}, 0 8px 14px rgba(10,6,24,0.4)`,
        color: TEXTO_CLARO,
        ...style,
      }}
      type={type}
      {...props}
    >
      {icono}
      <span>{children}</span>
    </button>
  )
}

// Boton "Volver" de las pantallas de acceso, con el mismo estilo oscuro.
export function BotonVolver({ onClick }: { onClick: () => void }) {
  return (
    <BotonOscuro aria-label="Volver" className="h-11 min-h-11 w-11 px-0" onClick={onClick}>
      <svg aria-hidden="true" className="h-5 w-5" fill="none" stroke={TEXTO_CLARO} strokeLinecap="round" strokeLinejoin="round" strokeWidth="3" viewBox="0 0 24 24">
        <path d="M19 12H5M12 5l-7 7 7 7" />
      </svg>
    </BotonOscuro>
  )
}

export function IconoJugar() {
  return (
    <svg aria-hidden="true" className="h-9 w-9 shrink-0" viewBox="0 0 24 24">
      <path d="M5 3.5 L20 12 L5 20.5 Z" fill="#7a3f0c" stroke={CONTORNO} strokeLinejoin="round" strokeWidth="2" />
    </svg>
  )
}

export function IconoUsuario() {
  return (
    <svg aria-hidden="true" className="h-6 w-6 shrink-0" viewBox="0 0 24 24">
      <circle cx="12" cy="7.5" fill={TEXTO_CLARO} r="4.5" />
      <path d="M3.5 21 C3.5 15.8 7.3 13 12 13 C16.7 13 20.5 15.8 20.5 21 Z" fill={TEXTO_CLARO} />
    </svg>
  )
}

export function IconoMas() {
  return (
    <svg aria-hidden="true" className="h-6 w-6 shrink-0" viewBox="0 0 24 24">
      <path d="M12 3 V21 M3 12 H21" stroke={TEXTO_CLARO} strokeLinecap="round" strokeWidth="4.5" />
    </svg>
  )
}
