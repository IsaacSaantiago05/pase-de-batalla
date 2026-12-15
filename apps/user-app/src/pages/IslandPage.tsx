import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { alpha } from '@shared/colors'
import { ISLANDS, islandForLevel } from '@shared/islands'
import type { Island } from '@shared/islands'
import { Icon, IslandView, LoadingState, Notice, ProgressBar, SectionTitle } from '@shared/ui'
import { BotonOscuro } from '../components/BotonesJuego'
import { ScreenHeader } from '../components/Encabezado'
import { Page, useGoBack } from '../components/AppLayout'
import { apiGet } from '../lib/api'
import { levelInfo } from '../lib/progress'
import type { BattlePassProgress } from '../lib/progress'

// Mis islas: la isla del nivel actual en grande y el camino de las 15 islas, una cada 10 niveles. Las que ya
// desbloqueo se pueden ver otra vez; las que faltan se muestran oscuras con el nivel que las desbloquea.
export function IslandPage() {
  const goBack = useGoBack()
  const [progress, setProgress] = useState<BattlePassProgress | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string | null>(null)
  // Isla que se esta viendo en grande; null = la del nivel actual.
  const [vista, setVista] = useState<Island | null>(null)
  // Al elegir una isla de la lista (que esta mas abajo) se sube hasta la vista grande para que se vea el cambio.
  const vistaRef = useRef<HTMLDivElement>(null)

  function ver(isla: Island | null) {
    setVista(isla)
    vistaRef.current?.scrollIntoView({ block: 'start' })
  }

  async function cargar() {
    setCargando(true)
    try {
      const respuesta = await apiGet<BattlePassProgress>('/battle-pass/progress')
      setProgress(respuesta.data)
      setError(null)
    } catch (requestError) {
      setError(requestError instanceof Error && requestError.message ? requestError.message : 'No se pudo cargar tu isla.')
    } finally {
      setCargando(false)
    }
  }

  useEffect(() => {
    void cargar()
  }, [])

  const nivel = levelInfo(progress).level
  const actual = islandForLevel(nivel)
  const mostrada = vista ?? actual
  const siguiente = ISLANDS.find((isla) => isla.numero === actual.numero + 1) ?? null

  return (
    <Page>
      <ScreenHeader onBack={goBack} title="MI ISLA" />

      {cargando && <LoadingState text="Cargando isla..." />}
      {!cargando && error && (
        <div className="flex flex-col gap-3 px-5">
          <Notice tone="error">{error}</Notice>
          <BotonOscuro className="w-full" compacto onClick={() => void cargar()}>
            VOLVER A INTENTAR
          </BotonOscuro>
        </div>
      )}

      {!cargando && !error && (
        <div className="flex flex-col gap-4 px-5 pb-6">
          <div className="scroll-mt-4 overflow-hidden rounded-3xl" ref={vistaRef} style={{ border: '1px solid var(--pb-veil-6)' }}>
            <IslandView island={mostrada} size="lg" />
          </div>

          <div>
            <p className="font-display text-sm font-bold tracking-wider text-gold-hi">
              ISLA {mostrada.numero} DE {ISLANDS.length} · {mostrada.nombre.toUpperCase()}
            </p>
            <p className="mt-1 text-sm text-ink-60">{mostrada.descripcion}</p>
            <p className="mt-1 font-mono-game text-xs text-ink-40">
              Niveles {mostrada.desde} a {mostrada.hasta}
              {mostrada.numero === actual.numero ? ` · Tú vas en el nivel ${nivel}` : ''}
            </p>
            {vista && vista.numero !== actual.numero && (
              <button className="mt-2 text-xs font-semibold text-gold-ink" onClick={() => ver(null)} type="button">
                Volver a mi isla actual
              </button>
            )}
          </div>

          {/* Cuanto falta para la siguiente isla: la barra va del primer nivel de la isla actual al de la siguiente. */}
          <section className="pb-card flex flex-col gap-2 rounded-2xl p-4" aria-label="Siguiente isla">
            {siguiente ? (
              <>
                <p className="text-sm text-ink-70">
                  {siguiente.desde - nivel === 1 ? 'Te falta 1 nivel' : `Te faltan ${siguiente.desde - nivel} niveles`} para desbloquear la isla{' '}
                  {siguiente.numero}: <span className="font-semibold text-ink">{siguiente.nombre}</span>.
                </p>
                <ProgressBar current={nivel - actual.desde} height={8} max={siguiente.desde - actual.desde} />
                <Link className="text-xs font-semibold text-gold-ink" to="/battle-pass">
                  Ver mi pase de batalla
                </Link>
              </>
            ) : (
              <p className="flex items-start gap-2 text-sm text-ink-70">
                <Icon className="mt-0.5 text-lg" name="trophy" />
                <span>Llegaste a la última isla. ¡Desbloqueaste todas!</span>
              </p>
            )}
          </section>

          {/* @container: las columnas dependen del ancho de la lista, no de la ventana (en escritorio la app es angosta). */}
          <section className="@container flex flex-col gap-3" aria-label="Todas las islas">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
              <SectionTitle>Todas las islas</SectionTitle>
              <p className="font-mono-game text-xs text-ink-40">
                {actual.numero} de {ISLANDS.length} desbloqueadas
              </p>
            </div>

            <div className="grid grid-cols-3 gap-2 @lg:grid-cols-5">
              {ISLANDS.map((isla) => {
                const desbloqueada = isla.numero <= actual.numero
                const esActual = isla.numero === actual.numero
                const viendo = isla.numero === mostrada.numero
                const contenido = (
                  <>
                    <img
                      alt=""
                      className="aspect-square w-full select-none object-contain"
                      draggable={false}
                      loading="lazy"
                      src={isla.imagen}
                      // Las bloqueadas se ven como silueta oscura, como las arenas que faltan.
                      style={desbloqueada ? undefined : { filter: 'grayscale(1) brightness(0.45)', opacity: 0.75 }}
                    />
                    <span className="w-full truncate text-center text-xs font-semibold text-ink-80">{isla.nombre}</span>
                    {desbloqueada ? (
                      <span className={`font-display text-[11px] font-bold tracking-wider ${esActual ? 'text-gold-ink' : 'text-ink-40'}`}>
                        {esActual ? 'ACTUAL' : `ISLA ${isla.numero}`}
                      </span>
                    ) : (
                      <span className="flex items-center gap-1 font-display text-[11px] font-bold tracking-wider text-ink-40">
                        <Icon color="currentColor" name="lockSolid" />
                        NIVEL {isla.desde}
                      </span>
                    )}
                  </>
                )
                const estilo = {
                  background: viendo ? alpha('var(--pb-gold)', 12) : 'var(--pb-veil-4)',
                  border: `1px solid ${viendo ? alpha('var(--pb-gold)', 45) : 'var(--pb-veil-6)'}`,
                }

                return desbloqueada ? (
                  <button
                    aria-label={`Ver la isla ${isla.numero}: ${isla.nombre}`}
                    aria-pressed={viendo}
                    className="flex min-w-0 flex-col items-center gap-1 rounded-xl p-2 transition-all active:scale-95"
                    key={isla.numero}
                    onClick={() => ver(esActual ? null : isla)}
                    style={estilo}
                    type="button"
                  >
                    {contenido}
                  </button>
                ) : (
                  <div
                    aria-label={`Isla ${isla.numero}, se desbloquea en el nivel ${isla.desde}`}
                    className="flex min-w-0 flex-col items-center gap-1 rounded-xl p-2"
                    key={isla.numero}
                    role="img"
                    style={estilo}
                  >
                    {contenido}
                  </div>
                )
              })}
            </div>
          </section>
        </div>
      )}
    </Page>
  )
}
