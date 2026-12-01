// Parte de la isla 3D que usa three.js. Se carga aparte (React.lazy desde Isla3D) para que la libreria solo se
// descargue cuando hay una isla en pantalla.
import { useEffect, useLayoutEffect, useRef } from 'react'
import type { Casilla } from './casillas'
import type { PiezaEnIsla } from './datos'
import { MotorIsla } from './motor'

export type PropsEscena = {
  radio: number
  piezas: PiezaEnIsla[]
  editar: boolean
  animar: boolean
  seleccion: Casilla | null
  resaltarLibres: boolean
  etiqueta: string
  onTocarCasilla?: (casilla: Casilla) => void
  alListo: () => void
  alFallar: () => void
}

export default function IslaEscena(props: PropsEscena) {
  const { radio, piezas, editar, animar, seleccion, resaltarLibres, etiqueta } = props
  const contenedor = useRef<HTMLDivElement>(null)
  const motor = useRef<MotorIsla | null>(null)
  // Ultimos valores, para que el motor (que vive fuera de React) siempre llame a las funciones actuales.
  const ultimo = useRef(props)
  useLayoutEffect(() => {
    ultimo.current = props
  })

  useEffect(() => {
    const elemento = contenedor.current
    if (!elemento) return
    const estilo = getComputedStyle(elemento)
    let creado: MotorIsla
    try {
      creado = new MotorIsla(elemento, {
        editar,
        animar,
        colorSeleccion: estilo.getPropertyValue('--pb-gold').trim() || 'orange',
        colorLibre: estilo.getPropertyValue('--pb-ink').trim() || 'white',
        colorRejilla: estilo.getPropertyValue('--pb-bg').trim() || 'black',
        alTocar: (casilla) => ultimo.current.onTocarCasilla?.(casilla),
        alListo: () => ultimo.current.alListo(),
        alFallar: () => ultimo.current.alFallar(),
      })
    } catch {
      ultimo.current.alFallar()
      return
    }
    motor.current = creado
    void creado.ponerIsla(ultimo.current.radio)
    creado.ponerPiezas(ultimo.current.piezas)
    creado.marcar(ultimo.current.seleccion, ultimo.current.resaltarLibres)
    return () => {
      creado.destruir()
      motor.current = null
    }
  }, [editar, animar])

  useEffect(() => {
    void motor.current?.ponerIsla(radio)
  }, [radio])

  useEffect(() => {
    motor.current?.ponerPiezas(piezas)
  }, [piezas])

  const seleccionX = seleccion?.x
  const seleccionY = seleccion?.y
  useEffect(() => {
    motor.current?.marcar(seleccionX === undefined || seleccionY === undefined ? null : { x: seleccionX, y: seleccionY }, resaltarLibres)
  }, [seleccionX, seleccionY, resaltarLibres])

  return <div aria-label={etiqueta} className="absolute inset-0" ref={contenedor} role="img" />
}
