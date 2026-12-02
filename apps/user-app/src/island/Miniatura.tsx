// Imagen de una pieza (public/island/miniaturas). Si falta, muestra el icono de su categoria.
import { useState } from 'react'
import { Icon } from '@shared/ui'
import { iconoCategoria } from './datos'
import { miniatura, tieneModelo } from './piezas'

export function MiniaturaPieza({ recurso, categoria, bloqueada = false, tam = 64 }: { recurso: string | null; categoria: string; bloqueada?: boolean; tam?: number }) {
  const [sinImagen, setSinImagen] = useState(false)
  const estilo = { width: tam, height: tam, opacity: bloqueada ? 0.6 : 1, filter: bloqueada ? 'grayscale(1)' : undefined }

  if (!tieneModelo(recurso) || sinImagen) {
    return (
      <span className="flex items-center justify-center" style={estilo}>
        <Icon className="text-4xl" name={iconoCategoria(categoria)} />
      </span>
    )
  }

  return <img alt="" className="select-none object-contain" draggable={false} height={tam} loading="lazy" onError={() => setSinImagen(true)} src={miniatura(recurso)} style={estilo} width={tam} />
}
