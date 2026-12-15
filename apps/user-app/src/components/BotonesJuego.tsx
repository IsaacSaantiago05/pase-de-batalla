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

// Mismo contorno con otro color y grosor (los botones compactos llevan uno mas delgado).
function textoConContorno(color: string, px: number) {
  return [`0 ${px}px 0 ${color}`, `${px}px 0 0 ${color}`, `-${px}px 0 0 ${color}`, `0 -${px}px 0 ${color}`, `${px}px ${px}px 0 ${color}`, `-${px}px ${px}px 0 ${color}`, `${px}px -${px}px 0 ${color}`, `-${px}px -${px}px 0 ${color}`].join(', ')
}

// `compacto`: para botones dentro de tarjetas y dialogos, o con textos largos.
type BotonProps = ButtonHTMLAttributes<HTMLButtonElement> & { icono?: ReactNode; compacto?: boolean }

// Colores del boton con relleno: el dorado de la pantalla de inicio y sus variantes verde (guardar) y rojo (peligro).
const TONOS = {
  dorado: { relleno: 'linear-gradient(180deg, #ffe066 0%, #fbbf24 45%, #f59e0b 75%, #e07b0c 100%)', contorno: CONTORNO, sombra: 'rgba(160,72,0,0.45)' },
  verde: { relleno: 'linear-gradient(180deg, #a7f3c0 0%, #4ade80 40%, #16a34a 78%, #0f7a37 100%)', contorno: '#06240f', sombra: 'rgba(5,80,30,0.45)' },
  rojo: { relleno: 'linear-gradient(180deg, #ffb4a8 0%, #f87171 40%, #dc2626 78%, #a51b1b 100%)', contorno: '#2a0606', sombra: 'rgba(120,10,10,0.45)' },
}

function BotonColor({ children, className = '', compacto = false, grande = false, icono, style, tono, type = 'button', ...props }: BotonProps & { grande?: boolean; tono: keyof typeof TONOS }) {
  const { relleno, contorno, sombra } = TONOS[tono]
  const tamano = grande ? 'h-[4.5rem] gap-4 text-[2.5rem] rounded-2xl' : compacto ? 'min-h-12 gap-2 px-3 py-2 text-lg rounded-xl' : 'min-h-14 gap-3 px-3 py-2 text-2xl rounded-2xl'
  return (
    <button
      className={`flex w-full items-center justify-center text-center font-display font-bold leading-none tracking-wide text-white transition-transform enabled:active:translate-y-1 disabled:cursor-not-allowed disabled:opacity-60 ${tamano} ${className}`}
      style={{
        background: relleno,
        border: `3px solid ${contorno}`,
        boxShadow: `inset 0 3px 0 rgba(255,255,255,0.6), inset 0 -5px 0 ${sombra}, 0 ${compacto ? 4 : 5}px 0 ${contorno}, 0 10px 18px rgba(20,8,30,0.4)`,
        textShadow: textoConContorno(contorno, compacto ? 1.5 : 2),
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

// Boton principal dorado. `grande` es el de la pantalla de inicio; el normal, el de los formularios.
export function BotonDorado(props: BotonProps & { grande?: boolean }) {
  return <BotonColor tono="dorado" {...props} />
}

// Acciones de guardar o confirmar algo que salio bien.
export function BotonVerde(props: BotonProps) {
  return <BotonColor tono="verde" {...props} />
}

// Acciones de peligro (eliminar, reintentar tras un error, cerrar sesion).
export function BotonRojo(props: BotonProps) {
  return <BotonColor tono="rojo" {...props} />
}

// Boton oscuro de la fila de abajo de la pantalla de inicio: icono y texto claros sobre azul noche.
export function BotonOscuro({ children, className = '', compacto = false, icono, style, type = 'button', ...props }: BotonProps) {
  return (
    <button
      className={`flex items-center justify-center gap-2 rounded-xl text-center font-display font-bold leading-tight tracking-wide transition-transform enabled:active:translate-y-0.5 disabled:cursor-not-allowed disabled:opacity-60 ${compacto ? 'min-h-11 px-3 py-1.5 text-sm' : 'min-h-14 px-2 text-base'} ${className}`}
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
