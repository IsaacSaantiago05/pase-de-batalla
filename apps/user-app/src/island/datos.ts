// Datos de la isla que manda la API (rutas /island/*, solo para clientes).
import type { IconName } from '@shared/ui'
import { estaEnIsla } from './casillas'
import { tieneModelo } from './piezas'

export type EstadoPieza = 'BLOQUEADO' | 'DISPONIBLE' | 'DESBLOQUEADO'

export type PiezaCatalogo = {
  id: number
  nombre: string
  categoria: string
  descripcion: string | null
  recurso: string | null
  // null en las piezas de regalo, que no se ganan por nivel.
  nivel_requerido: number | null
  // Las de regalo nunca estan DISPONIBLE: se reciben al comprar en el negocio, no se desbloquean a mano.
  estado_usuario: EstadoPieza
  // Pieza que regala un negocio. `negocio_*` es el que se la dio al cliente o, si aun no la tiene, el que la regala.
  es_regalo: boolean
  negocio_id: number | null
  negocio_nombre: string | null
}

export type PiezaColocadaApi = {
  id: number
  elemento_id: number
  elemento: { id: number | null; nombre: string | null; categoria: string | null; recurso: string | null }
  posicion_x: number
  posicion_y: number
  posicion_z: number | null
  rotacion: number
  estado: boolean
}

export type IslaInfo = { nivel: number; etapa: string; radio: number; casillas: number }

export type RespuestaCatalogo = { elementos: PiezaCatalogo[] }
export type RespuestaIsla = { items: PiezaColocadaApi[]; isla: IslaInfo }

// Pieza lista para dibujarse en la isla.
export type PiezaEnIsla = { elementoId: number; recurso: string; x: number; y: number; rotacion: number }

// Solo cuentan como colocadas las piezas con modelo que caen en una casilla de la isla actual. Las que se
// guardaron con el editor anterior (coordenadas sueltas) quedan como piezas sin colocar.
export function piezasEnIsla(items: PiezaColocadaApi[], radio: number): PiezaEnIsla[] {
  return items
    .filter((item) => item.estado && tieneModelo(item.elemento.recurso) && estaEnIsla({ x: item.posicion_x, y: item.posicion_y }, radio))
    .map((item) => ({
      elementoId: item.elemento_id,
      recurso: item.elemento.recurso as string,
      x: item.posicion_x,
      y: item.posicion_y,
      rotacion: ((item.rotacion % 4) + 4) % 4,
    }))
}

export const CATEGORIAS: { clave: string; nombre: string; icono: IconName }[] = [
  { clave: 'ESTRUCTURA', nombre: 'Estructuras', icono: 'structure' },
  { clave: 'DECORACION', nombre: 'Decoración', icono: 'decoration' },
  { clave: 'MASCOTA', nombre: 'Mascotas', icono: 'pet' },
  { clave: 'PERSONAJE', nombre: 'Personajes', icono: 'user' },
  { clave: 'TERRENO', nombre: 'Bloques', icono: 'product' },
]

export const iconoCategoria = (categoria: string): IconName => CATEGORIAS.find((c) => c.clave === categoria)?.icono ?? 'element'

export const ETAPAS: Record<string, string> = {
  INICIAL: 'Isla inicial',
  BRONCE: 'Isla de bronce',
  PLATA: 'Isla de plata',
  ORO: 'Isla de oro',
  DIAMANTE: 'Isla de diamante',
}
