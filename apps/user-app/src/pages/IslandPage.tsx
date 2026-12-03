import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { alpha } from '@shared/colors'
import { Button, ChipButton, EmptyState, FilterTabs, Icon, IslandView, LoadingState, Notice, ScreenHeader, SectionTitle } from '@shared/ui'
import { Page, useGoBack } from '../components/AppLayout'
import { casillasDeIsla, claveCasilla } from '../island/casillas'
import type { Casilla } from '../island/casillas'
import { CATEGORIAS, ETAPAS, piezasEnIsla } from '../island/datos'
import type { IslaInfo, PiezaCatalogo, PiezaColocadaApi, RespuestaCatalogo, RespuestaIsla } from '../island/datos'
import { Isla3D } from '../island/Isla3D'
import { MiniaturaPieza } from '../island/Miniatura'
import { tieneModelo } from '../island/piezas'
import { apiDelete, apiGet, apiPost } from '../lib/api'

type Aviso = { tono: 'success' | 'error' | 'info'; texto: string }
// Pieza "en la mano": se eligio del inventario (o se va a mover) y espera a que se toque una casilla libre.
type EnMano = { elementoId: number; mover: boolean }

const mensajeDe = (error: unknown, porDefecto: string) => (error instanceof Error && error.message ? error.message : porDefecto)

export function IslandPage() {
  const goBack = useGoBack()
  const [catalogo, setCatalogo] = useState<PiezaCatalogo[]>([])
  const [items, setItems] = useState<PiezaColocadaApi[]>([])
  const [isla, setIsla] = useState<IslaInfo | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [aviso, setAviso] = useState<Aviso | null>(null)
  const [guardando, setGuardando] = useState(false)
  const [guardado, setGuardado] = useState(false)
  const [seleccion, setSeleccion] = useState<Casilla | null>(null)
  const [enMano, setEnMano] = useState<EnMano | null>(null)
  const [categoria, setCategoria] = useState('TODAS')
  const [desbloqueando, setDesbloqueando] = useState<number | null>(null)
  const escena = useRef<HTMLDivElement>(null)

  const cargar = useCallback(async () => {
    try {
      const [respuestaCatalogo, respuestaIsla] = await Promise.all([apiGet<RespuestaCatalogo>('/island/catalog'), apiGet<RespuestaIsla>('/island/layout')])
      setCatalogo(respuestaCatalogo.data.elementos)
      setItems(respuestaIsla.data.items)
      setIsla(respuestaIsla.data.isla)
      setError(null)
    } catch (requestError) {
      setError(mensajeDe(requestError, 'No se pudo cargar tu isla.'))
    } finally {
      setCargando(false)
    }
  }, [])

  useEffect(() => {
    void cargar()
  }, [cargar])

  const radio = isla?.radio ?? 0
  const colocadas = useMemo(() => piezasEnIsla(items, radio), [items, radio])
  const porCasilla = useMemo(() => new Map(colocadas.map((pieza) => [claveCasilla(pieza), pieza])), [colocadas])
  const porId = useMemo(() => new Map(catalogo.map((pieza) => [pieza.id, pieza])), [catalogo])
  const inventario = useMemo(() => {
    const enIsla = new Set(colocadas.map((pieza) => pieza.elementoId))
    return catalogo.filter((pieza) => pieza.estado_usuario === 'DESBLOQUEADO' && tieneModelo(pieza.recurso) && !enIsla.has(pieza.id))
  }, [catalogo, colocadas])
  const libres = useMemo(() => casillasDeIsla(radio).filter((casilla) => !porCasilla.has(claveCasilla(casilla))), [radio, porCasilla])

  const ocupante = seleccion ? porCasilla.get(claveCasilla(seleccion)) : undefined
  const piezaElegida = ocupante ? porId.get(ocupante.elementoId) : undefined
  const piezaEnMano = enMano ? porId.get(enMano.elementoId) : undefined
  const desbloqueadas = catalogo.filter((pieza) => pieza.estado_usuario === 'DESBLOQUEADO').length
  const porDesbloquear = catalogo.filter((pieza) => pieza.estado_usuario === 'DISPONIBLE').length

  // Guarda en el servidor y muestra el cambio de inmediato; si falla, lo deshace.
  async function guardarCambio(cambio: (actual: PiezaColocadaApi[]) => PiezaColocadaApi[], peticion: () => Promise<unknown>, textoError: string) {
    const antes = items
    setItems(cambio(items))
    setGuardando(true)
    setGuardado(false)
    try {
      await peticion()
      setGuardado(true)
    } catch (requestError) {
      setItems(antes)
      setAviso({ tono: 'error', texto: mensajeDe(requestError, textoError) })
    } finally {
      setGuardando(false)
    }
  }

  function colocar(elementoId: number, casilla: Casilla, rotacion: number) {
    const pieza = porId.get(elementoId)
    if (!pieza) return
    const nuevo: PiezaColocadaApi = {
      id: items.find((item) => item.elemento_id === elementoId)?.id ?? -elementoId,
      elemento_id: elementoId,
      elemento: { id: pieza.id, nombre: pieza.nombre, categoria: pieza.categoria, recurso: pieza.recurso },
      posicion_x: casilla.x,
      posicion_y: casilla.y,
      posicion_z: null,
      rotacion,
      estado: true,
    }
    setAviso(null)
    void guardarCambio(
      (actual) => [...actual.filter((item) => item.elemento_id !== elementoId), nuevo],
      () => apiPost('/island/layout', { elemento_id: elementoId, posicion_x: casilla.x, posicion_y: casilla.y, rotacion }),
      'No se pudo guardar la pieza.',
    )
  }

  function guardarEnInventario(elementoId: number) {
    setAviso(null)
    setSeleccion(null)
    void guardarCambio(
      (actual) => actual.filter((item) => item.elemento_id !== elementoId),
      () => apiDelete(`/island/layout/${elementoId}`),
      'No se pudo quitar la pieza.',
    )
  }

  function tocarCasilla(casilla: Casilla) {
    if (guardando) return
    const enEsaCasilla = porCasilla.get(claveCasilla(casilla))
    if (enMano) {
      if (enEsaCasilla && enEsaCasilla.elementoId !== enMano.elementoId) {
        setAviso({ tono: 'info', texto: 'Esa casilla ya tiene una pieza. Toca una casilla libre.' })
        return
      }
      const rotacion = enMano.mover ? (colocadas.find((pieza) => pieza.elementoId === enMano.elementoId)?.rotacion ?? 0) : 0
      colocar(enMano.elementoId, casilla, rotacion)
      setEnMano(null)
      setSeleccion(casilla)
      return
    }
    setAviso(null)
    setSeleccion((actual) => (actual && actual.x === casilla.x && actual.y === casilla.y ? null : casilla))
  }

  // Elegir una pieza del inventario: si hay una casilla libre elegida va ahi; si no, espera a que se toque una.
  function tomarPieza(elementoId: number) {
    if (guardando) return
    if (seleccion && !porCasilla.has(claveCasilla(seleccion))) {
      colocar(elementoId, seleccion, 0)
      return
    }
    setSeleccion(null)
    setEnMano({ elementoId, mover: false })
    setAviso(null)
    escena.current?.scrollIntoView({ behavior: 'smooth', block: 'center' })
  }

  function ponerDondeHayaEspacio() {
    if (!enMano) return
    const casilla = libres[0]
    if (!casilla) {
      setAviso({ tono: 'info', texto: 'Tu isla está llena. Guarda alguna pieza para hacer espacio.' })
      return
    }
    colocar(enMano.elementoId, casilla, 0)
    setEnMano(null)
    setSeleccion(casilla)
  }

  async function desbloquear(pieza: PiezaCatalogo) {
    setDesbloqueando(pieza.id)
    setAviso(null)
    try {
      await apiPost('/island/unlock', { elemento_id: pieza.id })
      setCatalogo((actual) => actual.map((item) => (item.id === pieza.id ? { ...item, estado_usuario: 'DESBLOQUEADO' } : item)))
      setAviso({ tono: 'success', texto: `Desbloqueaste ${pieza.nombre}. Ya la puedes poner en tu isla.` })
    } catch (requestError) {
      setAviso({ tono: 'error', texto: mensajeDe(requestError, 'No se pudo desbloquear la pieza.') })
    } finally {
      setDesbloqueando(null)
    }
  }

  // Piezas que regalan los negocios: las que ya tiene y las que aun puede ganar comprando ahi.
  const regalos = catalogo.filter((pieza) => pieza.es_regalo)
  const visibles = categoria === 'TODAS' ? catalogo : categoria === 'REGALOS' ? regalos : catalogo.filter((pieza) => pieza.categoria === categoria)
  const pestanas = [
    { key: 'TODAS', label: `Todas (${catalogo.length})` },
    ...(regalos.length > 0 ? [{ key: 'REGALOS', label: `Regalos (${regalos.length})` }] : []),
    ...CATEGORIAS.map((c) => ({ key: c.clave, label: `${c.nombre} (${catalogo.filter((pieza) => pieza.categoria === c.clave).length})` })),
  ]

  return (
    // La pantalla sigue el tema elegido (claro u oscuro); solo la escena 3D conserva sus colores.
    <Page>
      <ScreenHeader onBack={goBack} title="MI ISLA" />

      {cargando && <LoadingState text="Cargando isla..." />}
      {!cargando && error && (
        <div className="flex flex-col gap-3 px-5">
          <Notice tone="error">{error}</Notice>
          <Button onClick={() => void cargar()} size="sm" variant="ghost">
            VOLVER A INTENTAR
          </Button>
        </div>
      )}

      {!cargando && !error && isla && (
        <div className="flex flex-col gap-4 px-5 pb-6">
          <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <p className="font-display text-sm font-bold tracking-wider text-gold-hi">
              {(ETAPAS[isla.etapa] ?? 'Tu isla').toUpperCase()} · NIVEL {isla.nivel}
            </p>
            <p aria-live="polite" className="font-mono-game text-xs text-ink-50" role="status">
              {guardando ? 'Guardando...' : guardado ? 'Cambios guardados' : `${colocadas.length} de ${isla.casillas} casillas ocupadas`}
            </p>
          </div>

          <div ref={escena}>
            <Isla3D
              alto="min(62vh, 440px)"
              editar
              etiqueta={`Tu isla en 3D con ${colocadas.length} piezas. Toca una casilla para poner, girar o mover piezas.`}
              onTocarCasilla={tocarCasilla}
              piezas={colocadas}
              radio={isla.radio}
              resaltarLibres={enMano !== null}
              respaldo={<IslandView animate={false} size="lg" />}
              seleccion={seleccion}
            />
          </div>

          {aviso && <Notice tone={aviso.tono}>{aviso.texto}</Notice>}

          {/* Lo que se puede hacer con la casilla o la pieza elegida. */}
          <section className="pb-card flex flex-col gap-3 rounded-2xl p-4" aria-label="Casilla elegida">
            {piezaEnMano ? (
              <>
                <div className="flex items-center gap-3">
                  <MiniaturaPieza categoria={piezaEnMano.categoria} recurso={piezaEnMano.recurso} tam={56} />
                  <div className="min-w-0">
                    <p className="font-display text-base font-bold text-ink">{piezaEnMano.nombre}</p>
                    <p className="text-sm text-ink-60">Toca una casilla libre de la isla para {enMano?.mover ? 'moverla' : 'ponerla'}.</p>
                  </div>
                </div>
                <div className="flex flex-wrap gap-2">
                  {!enMano?.mover && (
                    <ChipButton disabled={guardando} onClick={ponerDondeHayaEspacio} tone="green">
                      PONER DONDE HAYA ESPACIO
                    </ChipButton>
                  )}
                  <ChipButton onClick={() => setEnMano(null)}>CANCELAR</ChipButton>
                </div>
              </>
            ) : seleccion && ocupante && piezaElegida ? (
              <>
                <div className="flex items-center gap-3">
                  <MiniaturaPieza categoria={piezaElegida.categoria} recurso={piezaElegida.recurso} tam={56} />
                  <div className="min-w-0">
                    <p className="font-display text-base font-bold text-ink">{piezaElegida.nombre}</p>
                    <p className="text-sm text-ink-60">
                      {piezaElegida.es_regalo && piezaElegida.negocio_nombre
                        ? `Regalo de ${piezaElegida.negocio_nombre}`
                        : (CATEGORIAS.find((c) => c.clave === piezaElegida.categoria)?.nombre ?? piezaElegida.categoria)}
                    </p>
                  </div>
                </div>
                <div className="flex flex-wrap gap-2">
                  <ChipButton disabled={guardando} onClick={() => colocar(ocupante.elementoId, seleccion, (ocupante.rotacion + 1) % 4)} tone="gold">
                    GIRAR
                  </ChipButton>
                  <ChipButton
                    disabled={guardando}
                    onClick={() => {
                      setEnMano({ elementoId: ocupante.elementoId, mover: true })
                      setSeleccion(null)
                    }}
                    tone="blue"
                  >
                    MOVER
                  </ChipButton>
                  <ChipButton disabled={guardando} onClick={() => guardarEnInventario(ocupante.elementoId)} tone="purple">
                    GUARDAR EN INVENTARIO
                  </ChipButton>
                  <ChipButton onClick={() => setSeleccion(null)}>LISTO</ChipButton>
                </div>
              </>
            ) : seleccion ? (
              <>
                <p className="font-display text-base font-bold text-ink">Casilla libre</p>
                {inventario.length > 0 ? (
                  <>
                    <p className="text-sm text-ink-60">Elige qué poner aquí:</p>
                    <div className="flex gap-2 overflow-x-auto pb-1" style={{ scrollbarWidth: 'none' }}>
                      {inventario.map((pieza) => (
                        <button
                          aria-label={`Poner ${pieza.nombre} aquí`}
                          className="flex w-20 shrink-0 flex-col items-center gap-1 rounded-xl p-2 transition-all active:scale-95"
                          disabled={guardando}
                          key={pieza.id}
                          onClick={() => colocar(pieza.id, seleccion, 0)}
                          style={{ background: 'var(--pb-veil-5)', border: '1px solid var(--pb-veil-7)' }}
                          type="button"
                        >
                          <MiniaturaPieza categoria={pieza.categoria} recurso={pieza.recurso} tam={48} />
                          <span className="w-full truncate text-center text-xs font-semibold text-ink-80">{pieza.nombre}</span>
                        </button>
                      ))}
                    </div>
                  </>
                ) : (
                  <p className="text-sm text-ink-60">
                    No tienes piezas sin colocar. {porDesbloquear > 0 ? 'Desbloquea más en el catálogo de abajo.' : 'Sube de nivel en el pase para ganar más.'}
                  </p>
                )}
                <div>
                  <ChipButton onClick={() => setSeleccion(null)}>CERRAR</ChipButton>
                </div>
              </>
            ) : (
              <p className="flex items-start gap-2 text-sm text-ink-60">
                <Icon className="mt-0.5 text-lg" name="island" />
                <span>Toca una casilla de la isla para poner una pieza, o toca una pieza para girarla, moverla o guardarla. Arrastra para ver la isla desde otro lado.</span>
              </p>
            )}
          </section>

          <section className="flex flex-col gap-3" aria-label="Piezas sin colocar">
            <SectionTitle>Piezas sin colocar ({inventario.length})</SectionTitle>
            {inventario.length === 0 ? (
              <p className="text-sm text-ink-40">
                {desbloqueadas === 0 ? 'Desbloquea tu primera pieza en el catálogo.' : 'Todas tus piezas están en la isla.'}
              </p>
            ) : (
              <div className="grid grid-cols-4 gap-2 sm:grid-cols-6">
                {inventario.map((pieza) => {
                  const elegida = enMano?.elementoId === pieza.id
                  return (
                    <button
                      aria-label={`Poner ${pieza.nombre} en la isla`}
                      aria-pressed={elegida}
                      className="flex min-w-0 flex-col items-center gap-1 rounded-xl p-2 transition-all active:scale-95"
                      disabled={guardando}
                      key={pieza.id}
                      onClick={() => tomarPieza(pieza.id)}
                      style={{
                        background: elegida ? alpha('var(--pb-gold)', 15) : 'var(--pb-veil-4)',
                        border: `1px solid ${elegida ? alpha('var(--pb-gold)', 45) : 'var(--pb-veil-6)'}`,
                      }}
                      type="button"
                    >
                      <MiniaturaPieza categoria={pieza.categoria} recurso={pieza.recurso} tam={48} />
                      <span className="w-full truncate text-center text-xs font-semibold text-ink-80">{pieza.nombre}</span>
                    </button>
                  )
                })}
              </div>
            )}
          </section>

          <section className="flex flex-col gap-3" aria-label="Catálogo de piezas">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
              <SectionTitle>Catálogo</SectionTitle>
              <p className="font-mono-game text-xs text-ink-40">
                {desbloqueadas} de {catalogo.length} desbloqueadas
              </p>
            </div>
            <FilterTabs onChange={setCategoria} options={pestanas} value={categoria} />

            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
              {visibles.map((pieza) => {
                const enIsla = colocadas.some((colocada) => colocada.elementoId === pieza.id)
                return (
                  <article
                    className="flex flex-col items-center gap-1.5 rounded-2xl p-3 text-center"
                    key={pieza.id}
                    style={{
                      background: 'linear-gradient(160deg, var(--pb-card-1) 0%, var(--pb-card-2) 100%)',
                      border: `1px solid ${pieza.estado_usuario === 'DISPONIBLE' ? alpha('var(--pb-green)', 40) : 'var(--pb-veil-6)'}`,
                    }}
                  >
                    <MiniaturaPieza bloqueada={pieza.estado_usuario === 'BLOQUEADO'} categoria={pieza.categoria} recurso={pieza.recurso} tam={72} />
                    <p className="font-display text-sm font-bold leading-tight text-ink">{pieza.nombre}</p>
                    {/* Las de regalo dicen de que negocio son en lugar de su descripcion. */}
                    {pieza.es_regalo ? (
                      <p className="break-words text-xs leading-snug text-ink-50">
                        {pieza.estado_usuario === 'DESBLOQUEADO'
                          ? `Regalo de ${pieza.negocio_nombre ?? 'un negocio'}.`
                          : `Gánala con tu primera compra en ${pieza.negocio_nombre ?? 'el negocio'}.`}
                      </p>
                    ) : (
                      pieza.descripcion && <p className="text-xs leading-snug text-ink-50">{pieza.descripcion}</p>
                    )}

                    {pieza.estado_usuario === 'BLOQUEADO' &&
                      (pieza.es_regalo ? (
                        pieza.negocio_id !== null && (
                          <Link
                            className="mt-auto w-full rounded-xl px-3 py-1.5 font-display text-xs font-bold tracking-wide transition-all active:scale-95"
                            style={{ background: alpha('var(--pb-gold)', 15), color: 'var(--pb-gold-ink)' }}
                            to={`/businesses/${pieza.negocio_id}`}
                          >
                            VER NEGOCIO
                          </Link>
                        )
                      ) : (
                        <p className="mt-auto flex items-center gap-1 pt-1 font-display text-xs font-bold tracking-wider text-ink-40">
                          <Icon color="currentColor" name="lockSolid" />
                          NIVEL {pieza.nivel_requerido}
                        </p>
                      ))}
                    {pieza.estado_usuario === 'DISPONIBLE' && (
                      <ChipButton className="mt-auto w-full" disabled={desbloqueando !== null} onClick={() => void desbloquear(pieza)} tone="green">
                        {desbloqueando === pieza.id ? 'DESBLOQUEANDO...' : 'DESBLOQUEAR'}
                      </ChipButton>
                    )}
                    {pieza.estado_usuario === 'DESBLOQUEADO' &&
                      (enIsla ? (
                        <p className="mt-auto flex items-center gap-1 pt-1 font-display text-xs font-bold tracking-wider text-green-ink">
                          <Icon color="currentColor" name="check" />
                          EN TU ISLA
                        </p>
                      ) : tieneModelo(pieza.recurso) ? (
                        <ChipButton className="mt-auto w-full" disabled={guardando} onClick={() => tomarPieza(pieza.id)} tone="gold">
                          PONER EN LA ISLA
                        </ChipButton>
                      ) : null)}
                  </article>
                )
              })}
            </div>
            {visibles.length === 0 && <EmptyState icon="island" title="No hay piezas en esta categoría" />}
          </section>
        </div>
      )}
    </Page>
  )
}
