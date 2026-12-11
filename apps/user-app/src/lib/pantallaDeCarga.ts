import { useEffect } from 'react'

// Enlace con la pantalla de carga de index.html (el programa que la controla esta ahi mismo). Esa pantalla solo
// aparece si la app tarda mas de medio segundo en abrir; estas dos senales le dicen como va la carga.
declare global {
  interface Window {
    __pbCarga?: {
      // Ya llego y se ejecuto el codigo principal de la app.
      codigo: () => void
      // La primera pantalla ya se dibujo completa: se quita la pantalla de carga.
      lista: () => void
    }
  }
}

export function avisarCodigoCargado() {
  window.__pbCarga?.codigo()
}

// Va dentro del mismo Suspense que la pantalla: React no corre su efecto hasta que la pantalla (y su modulo, si se
// descarga aparte) ya esta dibujada.
export function FinDeCarga() {
  useEffect(() => {
    window.__pbCarga?.lista()
  }, [])

  return null
}
