import type { ReactNode } from 'react'
import { BotonVolver } from './BotonesJuego'

// Encabezado de las pantallas de la app de clientes: igual al ScreenHeader comun, pero con la flecha de volver
// de las pantallas de acceso.
export function ScreenHeader({ title, onBack, right }: { title: string; onBack?: () => void; right?: ReactNode }) {
  return (
    <div className="flex items-center justify-between gap-3 px-5 pt-5 pb-3">
      {onBack ? <BotonVolver onClick={onBack} /> : <div className="w-11" />}
      <h1 className="font-display font-bold text-xl tracking-wider text-ink text-center truncate">{title}</h1>
      <div className="w-11 flex justify-end">{right}</div>
    </div>
  )
}
