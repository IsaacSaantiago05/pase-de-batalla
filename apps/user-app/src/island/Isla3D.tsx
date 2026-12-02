// Isla 3D del cliente. Si el equipo no tiene WebGL 2 (o el 3D falla) muestra `respaldo`, que es la imagen de la
// isla de siempre. three.js se descarga solo cuando esta isla aparece en pantalla.
import { Suspense, lazy, useEffect, useState } from 'react'
import type { ReactNode } from 'react'
import { alpha } from '@shared/colors'
import { ISLAND_SKY } from '@shared/ui'
import type { Casilla } from './casillas'
import type { PiezaEnIsla } from './datos'

const IslaEscena = lazy(() => import('./IslaEscena'))

function soportaWebGL2() {
  try {
    const contexto = document.createElement('canvas').getContext('webgl2')
    contexto?.getExtension('WEBGL_lose_context')?.loseContext()
    return contexto !== null
  } catch {
    return false
  }
}

// El sistema pide reducir el movimiento: mascotas y personajes quedan quietos.
function useMenosMovimiento() {
  const [menos, setMenos] = useState(() => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false)
  useEffect(() => {
    const consulta = window.matchMedia?.('(prefers-reduced-motion: reduce)')
    if (!consulta) return
    const cambiar = () => setMenos(consulta.matches)
    consulta.addEventListener('change', cambiar)
    return () => consulta.removeEventListener('change', cambiar)
  }, [])
  return menos
}

type Props = {
  radio: number
  piezas: PiezaEnIsla[]
  alto: number | string
  respaldo: ReactNode
  etiqueta: string
  editar?: boolean
  seleccion?: Casilla | null
  resaltarLibres?: boolean
  onTocarCasilla?: (casilla: Casilla) => void
  className?: string
  children?: ReactNode
}

export function Isla3D({ radio, piezas, alto, respaldo, etiqueta, editar = false, seleccion = null, resaltarLibres = false, onTocarCasilla, className = '', children }: Props) {
  const [soporta] = useState(soportaWebGL2)
  const [fallo, setFallo] = useState(false)
  const [lista, setLista] = useState(false)
  const menosMovimiento = useMenosMovimiento()

  if (!soporta || fallo) return <>{respaldo}</>

  return (
    // La escena no cambia con el tema (el cielo es fijo): con data-theme="dark" la rejilla, las casillas libres
    // y el aviso de carga usan siempre los mismos colores sobre el pasto y el cielo.
    <div className={`relative isolate overflow-hidden rounded-3xl ${className}`} data-theme="dark" style={{ height: alto, background: ISLAND_SKY }}>
      <Suspense fallback={null}>
        <IslaEscena
          alFallar={() => setFallo(true)}
          alListo={() => setLista(true)}
          animar={!menosMovimiento}
          editar={editar}
          etiqueta={etiqueta}
          onTocarCasilla={onTocarCasilla}
          piezas={piezas}
          radio={radio}
          resaltarLibres={resaltarLibres}
          seleccion={seleccion}
        />
      </Suspense>
      {!lista && (
        <p
          className="absolute bottom-3 left-1/2 -translate-x-1/2 rounded-full px-3 py-1 font-display text-xs font-bold tracking-wider"
          role="status"
          style={{ background: alpha('var(--pb-bg)', 75), color: 'var(--pb-ink-80)' }}
        >
          CARGANDO ISLA...
        </p>
      )}
      {children}
    </div>
  )
}
