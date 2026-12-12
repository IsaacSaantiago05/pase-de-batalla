import { Navigate, useNavigate } from 'react-router-dom'
import { BotonDorado, BotonOscuro, FONDO_RESPALDO, IconoJugar, IconoMas, IconoUsuario } from '../components/BotonesJuego'
import { getSession } from '../lib/auth'

// Pantalla de inicio (solo sin sesion): el atardecer sobre el rio Bravo, el logo "Hecho en Diaz Ordaz" y la isla
// de la ciudad, con los botones abajo. Las imagenes estan en public/inicio y son las mismas de la pantalla de carga
// de index.html, para que al terminar de cargar se pase de una a otra sin salto.
//
// Es una ilustracion: se ve igual en los dos temas (como el cielo de las islas). Por eso lleva data-theme="dark" y
// los botones (components/BotonesJuego, compartidos con las pantallas de acceso) usan sus propios colores.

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
          <BotonDorado grande icono={<IconoJugar />} onClick={() => navigate('/register')}>
            COMENZAR
          </BotonDorado>
          <div className="grid grid-cols-2 gap-3">
            <BotonOscuro icono={<IconoUsuario />} onClick={() => navigate('/login')}>
              INICIAR SESIÓN
            </BotonOscuro>
            <BotonOscuro icono={<IconoMas />} onClick={() => navigate('/register')}>
              CREAR CUENTA
            </BotonOscuro>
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
