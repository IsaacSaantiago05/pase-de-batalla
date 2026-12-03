import { useEffect, useRef, useState } from 'react'
import type { ChangeEvent, FormEvent } from 'react'
import { ApiError } from '@shared/api'
import { IMAGE_ACCEPT, REWARD_PRESET, prepareImage } from '@shared/image'
import { Button, ChipButton, EmptyState, FieldLabel, Icon, InputField, Notice, SectionTitle, SkeletonList, StatusChip, formatPoints } from '@shared/ui'
import { AdminPage } from '../components/AdminLayout'
import { apiDelete, apiGet, apiPatch, apiPost, apiPut, apiUpload, listData } from '../lib/api'
import { getAdminSession } from '../lib/auth'

type Reward = {
  id: number
  negocio_id: number
  negocio_nombre?: string | null
  nombre: string
  descripcion: string | null
  foto_url: string | null
  puntos_requeridos: number
  cantidad_disponible: number
  estado: boolean
}

type RewardListPayload = {
  data: Reward[]
}

const MAX_STOCK = 100000

const PER_PAGE = 20

type Business = { id: number; nombre: string; estado: boolean; situacion?: 'ACTIVO' | 'SUSPENDIDO' | 'BAJA' }

// En el filtro tambien estan los negocios suspendidos y dados de baja (sus recompensas siguen guardadas).
const filterLabel = (business: Business) =>
  business.situacion === 'BAJA' ? `${business.nombre} (dado de baja)` : business.situacion === 'SUSPENDIDO' ? `${business.nombre} (suspendido)` : business.nombre

// Edicion de nombre, descripcion y puntos de una recompensa ya creada.
type RewardEdit = { id: number; nombre: string; descripcion: string; puntos: string }

// Foto del articulo en miniatura con su boton de camara, que es el unico control para agregarla o cambiarla.
function PhotoPicker({ photoUrl, label, disabled, onPick }: { photoUrl: string | null; label: string; disabled: boolean; onPick: (file: File) => void }) {
  const input = useRef<HTMLInputElement>(null)

  function onChange(event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0]
    // Se limpia para poder elegir otra vez el mismo archivo.
    event.target.value = ''
    if (file) onPick(file)
  }

  return (
    <div className="relative shrink-0">
      <div className="flex h-16 w-16 items-center justify-center overflow-hidden rounded-2xl text-3xl" style={{ background: 'var(--pb-veil-4)', border: '1px solid var(--pb-veil-8)' }}>
        {photoUrl ? <img alt="" className="h-full w-full object-cover" src={photoUrl} /> : <Icon name="reward" />}
      </div>
      <button
        aria-label={label}
        className="absolute -bottom-1.5 -right-1.5 flex h-7 w-7 items-center justify-center rounded-full text-sm transition-all active:scale-90 disabled:cursor-not-allowed disabled:opacity-60"
        disabled={disabled}
        onClick={() => input.current?.click()}
        style={{ background: '#f59e0b', border: '2px solid var(--pb-card-2)', color: '#0d0a00' }}
        title={label}
        type="button"
      >
        <Icon color="currentColor" name="camera" />
      </button>
      <input accept={IMAGE_ACCEPT} className="hidden" onChange={onChange} ref={input} type="file" />
    </div>
  )
}

export function RewardsAdminPage() {
  const isGeneral = getAdminSession()?.role === 'ADMINISTRADOR_GENERAL'
  const [rows, setRows] = useState<Reward[]>([])
  // Hasta que llega la primera respuesta se muestra el esqueleto en lugar de "Sin recompensas".
  const [loaded, setLoaded] = useState(false)
  const [showForm, setShowForm] = useState(false)
  const [nombre, setNombre] = useState('')
  const [descripcion, setDescripcion] = useState('')
  const [puntos, setPuntos] = useState('')
  const [stock, setStock] = useState('')
  const [negocioId, setNegocioId] = useState('')
  // Foto elegida para la recompensa nueva: ya reducida, se sube en cuanto la recompensa existe.
  const [newPhoto, setNewPhoto] = useState<{ file: File; preview: string } | null>(null)
  const [saving, setSaving] = useState(false)
  // Recompensa cuya foto se esta subiendo o quitando.
  const [busyPhotoId, setBusyPhotoId] = useState<number | null>(null)
  // Edicion de la cantidad disponible: en que recompensa y con que valor.
  const [stockEdit, setStockEdit] = useState<{ id: number; value: string } | null>(null)
  const [stockError, setStockError] = useState('')
  const [savingStock, setSavingStock] = useState(false)
  const [edit, setEdit] = useState<RewardEdit | null>(null)
  const [editError, setEditError] = useState('')
  const [savingEdit, setSavingEdit] = useState(false)
  // Negocios para el administrador general: todos para el filtro de la lista y solo los activos para crear una
  // recompensa. `filterBusinessId` es el negocio elegido en el filtro ('' = todos).
  const [businesses, setBusinesses] = useState<Business[]>([])
  const activeBusinesses = businesses.filter((business) => business.estado)
  const [filterBusinessId, setFilterBusinessId] = useState('')
  const filterQuery = isGeneral && filterBusinessId ? `&negocio_id=${filterBusinessId}` : ''
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  // La lista llega de 20 en 20 ("Ver mas"). El total y las agotadas vienen aparte, porque no se pueden contar
  // con lo que ya esta en pantalla.
  const [page, setPage] = useState(1)
  const [hasMore, setHasMore] = useState(false)
  const [loadingMore, setLoadingMore] = useState(false)
  const [summary, setSummary] = useState<{ total: number; agotadas: number } | null>(null)
  // Cada carga tiene un numero: si llega la respuesta de una vieja se ignora.
  const requestRef = useRef(0)

  const loadSummary = () => {
    apiGet<{ total: number; agotadas: number }>(`/rewards/summary${filterQuery ? `?${filterQuery.slice(1)}` : ''}`)
      .then((response) => setSummary(response.data))
      .catch(() => setSummary(null))
  }

  const loadRewards = async () => {
    const requestId = ++requestRef.current
    loadSummary()

    try {
      const response = await apiGet<RewardListPayload>(`/rewards?per_page=${PER_PAGE}&page=1${filterQuery}`)
      if (requestId !== requestRef.current) return
      const list = listData(response.data)
      setRows(list)
      setPage(1)
      setHasMore(list.length === PER_PAGE)
    } catch (err) {
      if (requestId === requestRef.current) setError(err instanceof Error ? err.message : 'No fue posible cargar recompensas')
    } finally {
      setLoaded(true)
    }
  }

  async function loadMore() {
    const requestId = ++requestRef.current
    setLoadingMore(true)

    try {
      const response = await apiGet<RewardListPayload>(`/rewards?per_page=${PER_PAGE}&page=${page + 1}${filterQuery}`)
      if (requestId !== requestRef.current) return
      const list = listData(response.data)
      // Sin repetir las que ya estan en pantalla (si se creo una mientras tanto, la lista se recorre una).
      setRows((current) => {
        const seen = new Set(current.map((row) => row.id))
        return [...current, ...list.filter((row) => !seen.has(row.id))]
      })
      setPage(page + 1)
      setHasMore(list.length === PER_PAGE)
    } catch (err) {
      if (requestId === requestRef.current) setError(err instanceof Error ? err.message : 'No fue posible cargar más recompensas')
    } finally {
      setLoadingMore(false)
    }
  }

  // Al cambiar el filtro se vuelve a la primera pagina de ese negocio.
  useEffect(() => {
    setLoaded(false)
    setRows([])
    setHasMore(false)
    setSummary(null)
    setError('')
    setEdit(null)
    setStockEdit(null)
    void loadRewards()
  }, [filterQuery])

  useEffect(() => {
    if (!isGeneral) return
    apiGet<Business[]>('/businesses?per_page=100')
      .then((response) => setBusinesses([...listData(response.data)].sort((a, b) => a.nombre.localeCompare(b.nombre, 'es'))))
      .catch(() => setBusinesses([]))
  }, [isGeneral])

  // La vista previa de la foto nueva ocupa memoria del navegador: se libera al cambiarla o salir.
  useEffect(() => {
    return () => {
      if (newPhoto) URL.revokeObjectURL(newPhoto.preview)
    }
  }, [newPhoto])

  // Tras guardar, la API devuelve la recompensa actualizada: se cambia solo esa tarjeta.
  const replaceRow = (saved: Reward) => setRows((current) => current.map((row) => (row.id === saved.id ? saved : row)))

  const imageError = (err: unknown, fallback: string) => (err instanceof ApiError && err.fields.imagen ? err.fields.imagen : err instanceof Error ? err.message : fallback)

  async function pickNewPhoto(file: File) {
    setError('')

    try {
      const prepared = await prepareImage(file, REWARD_PRESET)
      setNewPhoto({ file: prepared, preview: URL.createObjectURL(prepared) })
    } catch (err) {
      setError(imageError(err, 'No fue posible leer la foto'))
    }
  }

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setMessage('')
    setError('')
    if (isGeneral && !negocioId) {
      setError('Elige el negocio de la recompensa.')
      return
    }
    setSaving(true)

    try {
      const payload: Record<string, unknown> = {
        nombre,
        descripcion: descripcion.trim() || null,
        puntos_requeridos: Number(puntos),
        cantidad_disponible: Number(stock),
      }

      if (negocioId.trim()) {
        payload.negocio_id = Number(negocioId)
      }

      const created = await apiPost<Reward>('/rewards', payload)
      let photoProblem = ''

      if (newPhoto) {
        try {
          const form = new FormData()
          form.append('imagen', newPhoto.file)
          await apiUpload<Reward>(`/rewards/${created.data.id}/photo`, form)
        } catch (err) {
          photoProblem = imageError(err, 'error al subirla')
        }
      }

      if (photoProblem) setError(`La recompensa se creó, pero la foto no se pudo subir: ${photoProblem} Puedes agregarla desde su tarjeta.`)
      else setMessage('Recompensa creada correctamente.')

      setNombre('')
      setDescripcion('')
      setPuntos('')
      setStock('')
      setNegocioId('')
      setNewPhoto(null)
      setShowForm(false)
      await loadRewards()
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible crear la recompensa')
    } finally {
      setSaving(false)
    }
  }

  async function toggleStatus(row: Reward) {
    setMessage('')
    setError('')

    try {
      // Se cambia solo esa tarjeta (sin recargar la lista, para no perder lo que ya se cargo con "Ver mas").
      const response = await apiPatch<Reward>(`/rewards/${row.id}/status`, {
        estado: !row.estado,
      })
      replaceRow(response.data)
      loadSummary()
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible actualizar estado')
    }
  }

  async function changePhoto(row: Reward, file: File) {
    setMessage('')
    setError('')
    setBusyPhotoId(row.id)

    try {
      const form = new FormData()
      form.append('imagen', await prepareImage(file, REWARD_PRESET))
      const response = await apiUpload<Reward>(`/rewards/${row.id}/photo`, form)
      replaceRow(response.data)
    } catch (err) {
      setError(imageError(err, 'No fue posible subir la foto'))
    } finally {
      setBusyPhotoId(null)
    }
  }

  async function removePhoto(row: Reward) {
    setMessage('')
    setError('')
    setBusyPhotoId(row.id)

    try {
      const response = await apiDelete<Reward>(`/rewards/${row.id}/photo`)
      replaceRow(response.data)
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible quitar la foto')
    } finally {
      setBusyPhotoId(null)
    }
  }

  async function saveStock(row: Reward) {
    if (!stockEdit) return
    setStockError('')

    const text = stockEdit.value.trim()
    if (!/^\d+$/.test(text) || Number(text) > MAX_STOCK) {
      setStockError(`Escribe un número entero entre 0 y ${MAX_STOCK.toLocaleString('es-MX')}.`)
      return
    }

    setSavingStock(true)

    try {
      const response = await apiPut<Reward>(`/rewards/${row.id}`, { cantidad_disponible: Number(text) })
      replaceRow(response.data)
      loadSummary()
      setStockEdit(null)
    } catch (err) {
      if (err instanceof ApiError && err.fields.cantidad_disponible) setStockError(err.fields.cantidad_disponible)
      else setStockError(err instanceof Error ? err.message : 'No fue posible guardar la cantidad')
    } finally {
      setSavingStock(false)
    }
  }

  function openEdit(row: Reward) {
    setMessage('')
    setError('')
    setEditError('')
    setStockEdit(null)
    setEdit({ id: row.id, nombre: row.nombre, descripcion: row.descripcion ?? '', puntos: String(row.puntos_requeridos) })
  }

  async function saveEdit() {
    if (!edit) return
    setEditError('')

    const nombreText = edit.nombre.trim()
    const puntosText = edit.puntos.trim()
    if (nombreText === '') {
      setEditError('Escribe el nombre de la recompensa.')
      return
    }
    if (!/^\d+$/.test(puntosText) || Number(puntosText) < 1) {
      setEditError('Los puntos requeridos deben ser un número entero mayor a 0.')
      return
    }

    setSavingEdit(true)

    try {
      const response = await apiPut<Reward>(`/rewards/${edit.id}`, {
        nombre: nombreText,
        descripcion: edit.descripcion.trim() || null,
        puntos_requeridos: Number(puntosText),
      })
      replaceRow(response.data)
      setEdit(null)
      setMessage('Recompensa actualizada.')
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.fields).length > 0) setEditError(Object.values(err.fields)[0])
      else setEditError(err instanceof Error ? err.message : 'No fue posible guardar los cambios')
    } finally {
      setSavingEdit(false)
    }
  }

  // Activas pero sin existencias: los clientes no las ven hasta que se repongan.
  const soldOut = summary?.agotadas ?? rows.filter((row) => row.estado && row.cantidad_disponible <= 0).length

  return (
    <AdminPage title="RECOMPENSAS">
      <button
        className="flex w-full items-center justify-center gap-2 rounded-2xl py-3 font-display text-sm font-bold tracking-widest transition-all active:scale-95"
        onClick={() => setShowForm((current) => !current)}
        style={{ background: 'linear-gradient(135deg, rgba(16,185,129,0.15), rgba(16,185,129,0.05))', border: '1px solid rgba(16,185,129,0.3)', color: 'var(--pb-green-ink)' }}
        type="button"
      >
        <span>{showForm ? '−' : '+'}</span> NUEVA RECOMPENSA
      </button>

      {showForm && (
        <form className="flex flex-col gap-3 rounded-2xl p-5" onSubmit={onSubmit} style={{ background: 'linear-gradient(135deg, var(--pb-card-1), var(--pb-card-2))', border: '1px solid rgba(16,185,129,0.2)' }}>
          <p className="font-display text-sm font-bold uppercase tracking-widest text-success">Nueva Recompensa</p>
          <div className="flex items-center gap-4">
            <PhotoPicker disabled={saving} label={newPhoto ? 'Cambiar foto del artículo' : 'Agregar foto del artículo'} onPick={(file) => void pickNewPhoto(file)} photoUrl={newPhoto?.preview ?? null} />
            <div className="min-w-0">
              <p className="font-display text-xs font-semibold uppercase tracking-widest text-ink-50">Foto del artículo</p>
              <p className="text-xs text-ink-40">Opcional. Usa el botón de cámara; acepta JPG, PNG o WebP.</p>
              {newPhoto && (
                <ChipButton className="mt-1.5" disabled={saving} onClick={() => setNewPhoto(null)} tone="red">
                  Quitar foto
                </ChipButton>
              )}
            </div>
          </div>
          <InputField label="Nombre" onChange={(e) => setNombre(e.target.value)} placeholder="ej. Bebida gratis" value={nombre} />
          <div className="flex flex-col gap-1.5">
            <FieldLabel htmlFor="reward-description">Descripción</FieldLabel>
            <textarea className="pb-input" id="reward-description" onChange={(e) => setDescripcion(e.target.value)} placeholder="Descripción breve..." rows={2} value={descripcion} />
          </div>
          <div className="grid gap-3 md:grid-cols-2">
            <InputField inputMode="numeric" label="Puntos requeridos" onChange={(e) => setPuntos(e.target.value)} placeholder="ej. 300" value={puntos} />
            <InputField inputMode="numeric" label="Cantidad disponible" onChange={(e) => setStock(e.target.value)} placeholder="ej. 20" value={stock} />
          </div>
          {isGeneral && (
            <div className="flex flex-col gap-1.5">
              <FieldLabel htmlFor="reward-business">Negocio</FieldLabel>
              <select className="pb-input" id="reward-business" onChange={(e) => setNegocioId(e.target.value)} value={negocioId}>
                <option value="">Elige un negocio</option>
                {activeBusinesses.map((business) => (
                  <option key={business.id} value={business.id}>
                    {business.nombre}
                  </option>
                ))}
              </select>
            </div>
          )}
          <Button className="w-full tracking-widest" disabled={saving} type="submit" variant="green">
            {saving ? 'GUARDANDO...' : 'GUARDAR'}
          </Button>
        </form>
      )}

      {message && <Notice tone="success">{message}</Notice>}
      {error && <Notice tone="error">{error}</Notice>}
      {soldOut > 0 && (
        <Notice tone="info">
          {soldOut === 1 ? 'Hay 1 recompensa agotada: los clientes no la ven' : `Hay ${soldOut} recompensas agotadas: los clientes no las ven`} hasta que repongas existencias con "Editar cantidad".
        </Notice>
      )}

      {isGeneral && businesses.length > 0 && (
        <div className="flex flex-col gap-1.5">
          <FieldLabel htmlFor="rewards-filter-business">Ver recompensas de</FieldLabel>
          <select className="pb-input" id="rewards-filter-business" onChange={(e) => setFilterBusinessId(e.target.value)} value={filterBusinessId}>
            <option value="">Todos los negocios</option>
            {businesses.map((business) => (
              <option key={business.id} value={business.id}>
                {filterLabel(business)}
              </option>
            ))}
          </select>
        </div>
      )}

      <SectionTitle className="text-ink-40">Recompensas{loaded ? ` (${summary?.total ?? rows.length})` : ''}</SectionTitle>

      <div className="grid gap-3 md:grid-cols-2">
        {rows.map((row) => {
          const status = !row.estado ? 'INACTIVA' : row.cantidad_disponible > 0 ? 'ACTIVA' : 'AGOTADA'
          const busyPhoto = busyPhotoId === row.id
          const editingStock = stockEdit?.id === row.id
          const editing = edit?.id === row.id ? edit : null

          return (
            <div className="pb-card rounded-2xl p-4" key={row.id} style={{ opacity: row.estado ? 1 : 0.6 }}>
              <div className="flex items-start gap-4">
                <PhotoPicker
                  disabled={busyPhoto}
                  label={row.foto_url ? 'Cambiar foto del artículo' : 'Agregar foto del artículo'}
                  onPick={(file) => void changePhoto(row, file)}
                  photoUrl={row.foto_url}
                />
                <div className="min-w-0 flex-1">
                  <div className="mb-1 flex items-center justify-between gap-2">
                    <p className="truncate font-display text-base font-bold text-ink">{row.nombre}</p>
                    <StatusChip status={status} />
                  </div>
                  {row.descripcion && <p className="mb-2 text-xs text-ink-50">{row.descripcion}</p>}
                  <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-40">
                    <span className="font-mono-game text-yellow"><Icon className="mr-1" name="pointsSolid" />
                      {formatPoints(row.puntos_requeridos)} pts</span>
                    <span>·</span>
                    <span className={row.cantidad_disponible > 0 ? '' : 'font-semibold text-red-hi'}>{row.cantidad_disponible} disponibles</span>
                    {isGeneral && (
                      <>
                        <span>·</span>
                        <span>{row.negocio_nombre ?? `Negocio #${row.negocio_id}`}</span>
                      </>
                    )}
                  </div>
                </div>
              </div>

              {editing ? (
                <div className="mt-3 flex flex-col gap-3">
                  <InputField
                    id={`reward-name-${row.id}`}
                    label="Nombre"
                    maxLength={150}
                    onChange={(e) => setEdit({ ...editing, nombre: e.target.value })}
                    value={editing.nombre}
                  />
                  <div className="flex flex-col gap-1.5">
                    <FieldLabel htmlFor={`reward-description-${row.id}`}>Descripción</FieldLabel>
                    <textarea
                      className="pb-input"
                      id={`reward-description-${row.id}`}
                      onChange={(e) => setEdit({ ...editing, descripcion: e.target.value })}
                      placeholder="Descripción breve..."
                      rows={2}
                      value={editing.descripcion}
                    />
                  </div>
                  <InputField
                    hint={<p className="text-xs text-ink-40">Los canjes que ya se hicieron conservan los puntos que costaron.</p>}
                    id={`reward-points-${row.id}`}
                    inputMode="numeric"
                    label="Puntos requeridos"
                    onChange={(e) => setEdit({ ...editing, puntos: e.target.value })}
                    value={editing.puntos}
                  />
                  {editError && <Notice tone="error">{editError}</Notice>}
                  <div className="flex flex-wrap gap-2">
                    <ChipButton disabled={savingEdit} onClick={() => void saveEdit()} tone="green">
                      {savingEdit ? 'Guardando...' : 'Guardar cambios'}
                    </ChipButton>
                    <ChipButton disabled={savingEdit} onClick={() => setEdit(null)}>
                      Cancelar
                    </ChipButton>
                  </div>
                </div>
              ) : editingStock ? (
                <div className="mt-3 flex flex-col gap-2">
                  <InputField
                    error={stockError || undefined}
                    id={`reward-stock-${row.id}`}
                    inputMode="numeric"
                    label="Cantidad disponible"
                    onChange={(e) => setStockEdit({ id: row.id, value: e.target.value })}
                    value={stockEdit.value}
                  />
                  <div className="flex flex-wrap gap-2">
                    <ChipButton disabled={savingStock} onClick={() => void saveStock(row)} tone="green">
                      {savingStock ? 'Guardando...' : 'Guardar cantidad'}
                    </ChipButton>
                    <ChipButton disabled={savingStock} onClick={() => setStockEdit(null)}>
                      Cancelar
                    </ChipButton>
                  </div>
                </div>
              ) : (
                <div className="mt-3 flex flex-wrap gap-2">
                  <ChipButton onClick={() => openEdit(row)}>Editar</ChipButton>
                  <ChipButton
                    onClick={() => {
                      setEdit(null)
                      setStockError('')
                      setStockEdit({ id: row.id, value: String(row.cantidad_disponible) })
                    }}
                    tone="gold"
                  >
                    Editar cantidad
                  </ChipButton>
                  {busyPhoto ? (
                    <span className="self-center text-xs font-semibold text-ink-50" role="status">
                      Guardando foto...
                    </span>
                  ) : (
                    row.foto_url && (
                      // Tono neutro: en la misma fila el rojo queda para "Desactivar".
                      <ChipButton onClick={() => void removePhoto(row)}>Quitar foto</ChipButton>
                    )
                  )}
                  <ChipButton className="ml-auto" onClick={() => void toggleStatus(row)} tone={row.estado ? 'red' : 'green'}>
                    {row.estado ? 'Desactivar' : 'Activar'}
                  </ChipButton>
                </div>
              )}
            </div>
          )
        })}
      </div>
      {!loaded && !error && <SkeletonList actions chip grid label="Cargando recompensas..." lines={3} />}
      {loaded && rows.length > 0 && hasMore && (
        <Button className="w-full tracking-widest" disabled={loadingMore} onClick={() => void loadMore()} size="sm" variant="ghost">
          {loadingMore ? 'CARGANDO...' : 'VER MÁS'}
        </Button>
      )}
      {loaded && rows.length === 0 && !error && (
        <EmptyState
          icon="reward"
          text={filterQuery ? 'Este negocio aún no tiene recompensas.' : 'Crea la primera con el botón de arriba.'}
          title="Sin recompensas"
        />
      )}
    </AdminPage>
  )
}
