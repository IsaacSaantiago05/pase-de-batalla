import { useEffect, useRef, useState } from 'react'
import { Link, Navigate } from 'react-router-dom'
import { ApiError } from '@shared/api'
import { Dialog } from '@shared/Dialog'
import { PasswordRequirements } from '@shared/PasswordRequirements'
import { PASSWORD_REQUIREMENTS_ERROR, meetsAllRequirements } from '@shared/password'
import { Button, ChipButton, EmptyState, FieldLabel, FilterTabs, Icon, InputField, Notice, SkeletonList, StatusChip, formatDate } from '@shared/ui'
import { AdminPage } from '../components/AdminLayout'
import { apiGet, apiPatch, apiPut, listData } from '../lib/api'
import { getAdminSession } from '../lib/auth'

type UserItem = {
  id: number
  nombre: string
  correo: string
  // Solo importa en los clientes: sin verificar no pueden canjear.
  correo_verificado: boolean
  estado: boolean
  fecha_registro: string | null
  rol: string | null
  // Nombre del negocio de un administrador de negocio.
  negocio?: string | null
}

type RoleFilter = 'TODOS' | 'CLIENTE' | 'ADMINISTRADOR_NEGOCIO' | 'ADMINISTRADOR_GENERAL'
type StatusFilter = 'TODOS' | 'ACTIVAS' | 'INACTIVAS'

const ROLE_FILTERS: { key: RoleFilter; label: string }[] = [
  { key: 'TODOS', label: 'Todas' },
  { key: 'CLIENTE', label: 'Clientes' },
  { key: 'ADMINISTRADOR_NEGOCIO', label: 'Administradores de negocio' },
  { key: 'ADMINISTRADOR_GENERAL', label: 'Administradores generales' },
]

const STATUS_FILTERS: { key: StatusFilter; label: string }[] = [
  { key: 'TODOS', label: 'Todas' },
  { key: 'ACTIVAS', label: 'Activas' },
  { key: 'INACTIVAS', label: 'Desactivadas' },
]

// Cuentas por pagina; si llega una pagina completa puede haber mas.
const PER_PAGE = 20

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

const purpleBackground = 'linear-gradient(180deg, var(--pb-bg-general) 0%, var(--pb-bg) 100%)'

function usersUrl(page: number, query: string, role: RoleFilter, status: StatusFilter) {
  const params = new URLSearchParams({ per_page: String(PER_PAGE), page: String(page) })
  if (query) params.set('buscar', query)
  if (role !== 'TODOS') params.set('rol', role)
  if (status !== 'TODOS') params.set('estado', status === 'ACTIVAS' ? '1' : '0')

  return `/users?${params.toString()}`
}

function roleLine(item: UserItem) {
  if (item.rol === 'CLIENTE') return 'Cliente'
  if (item.rol === 'ADMINISTRADOR_GENERAL') return 'Administrador general'
  if (item.rol === 'ADMINISTRADOR_NEGOCIO') return `Administrador de negocio · ${item.negocio ?? 'sin negocio'}`

  return item.rol ?? 'Sin rol'
}

// Todas las cuentas de la plataforma (menos las que su dueño elimino): solo el administrador general. Aqui corrige el
// correo de un cliente, le restablece la contraseña y desactiva o reactiva cualquier cuenta que no sea la suya. Los
// datos de acceso de los administradores se cambian en Administradores.
export function UsersPage() {
  const isGeneral = getAdminSession()?.role === 'ADMINISTRADOR_GENERAL'
  const [search, setSearch] = useState('')
  // Lo escrito en el buscador, ya sin espacios, un momento despues de dejar de escribir.
  const [query, setQuery] = useState('')
  const [role, setRole] = useState<RoleFilter>('TODOS')
  const [status, setStatus] = useState<StatusFilter>('TODOS')
  const [items, setItems] = useState<UserItem[] | null>(null)
  const [page, setPage] = useState(1)
  const [hasMore, setHasMore] = useState(false)
  const [loadingMore, setLoadingMore] = useState(false)
  const [error, setError] = useState('')
  // Solo cuenta la respuesta de la ultima consulta: si los filtros cambian, las anteriores se ignoran.
  const requestRef = useRef(0)
  const [myId, setMyId] = useState<number | null>(null)
  // Cambio en curso dentro de una tarjeta: correo nuevo o contraseña nueva.
  const [edit, setEdit] = useState<{ id: number; kind: 'correo' | 'password'; value: string } | null>(null)
  const [saving, setSaving] = useState(false)
  const [editError, setEditError] = useState('')
  // Resultado de la ultima accion, en la tarjeta de esa cuenta.
  const [done, setDone] = useState<{ id: number; text: string } | null>(null)
  // Cuenta que se va a desactivar o reactivar (dialogo de confirmacion).
  const [statusTarget, setStatusTarget] = useState<UserItem | null>(null)
  const [working, setWorking] = useState(false)
  const [dialogError, setDialogError] = useState('')

  useEffect(() => {
    const timer = window.setTimeout(() => setQuery(search.trim()), 300)
    return () => window.clearTimeout(timer)
  }, [search])

  useEffect(() => {
    if (!isGeneral) return
    const requestId = ++requestRef.current

    apiGet<UserItem[]>(usersUrl(1, query, role, status))
      .then((response) => {
        if (requestId !== requestRef.current) return
        const rows = listData(response.data)
        setError('')
        setItems(rows)
        setPage(1)
        setHasMore(rows.length === PER_PAGE)
      })
      .catch((err) => {
        if (requestId !== requestRef.current) return
        setItems((current) => current ?? [])
        setError(err instanceof Error ? err.message : 'No fue posible cargar las cuentas')
      })
  }, [isGeneral, query, role, status])

  useEffect(() => {
    if (isGeneral) apiGet<{ id: number }>('/auth/me').then((response) => setMyId(response.data.id)).catch(() => setMyId(null))
  }, [isGeneral])

  if (!isGeneral) {
    return <Navigate replace to="/dashboard" />
  }

  async function loadMore() {
    const requestId = ++requestRef.current
    setLoadingMore(true)

    try {
      const response = await apiGet<UserItem[]>(usersUrl(page + 1, query, role, status))
      if (requestId !== requestRef.current) return
      const rows = listData(response.data)
      // Sin repetir cuentas que ya estan en pantalla (la lista pudo cambiar entre una pagina y otra).
      setItems((current) => {
        const seen = new Set((current ?? []).map((row) => row.id))
        return [...(current ?? []), ...rows.filter((row) => !seen.has(row.id))]
      })
      setPage(page + 1)
      setHasMore(rows.length === PER_PAGE)
    } catch (err) {
      if (requestId === requestRef.current) setError(err instanceof Error ? err.message : 'No fue posible cargar más cuentas')
    } finally {
      setLoadingMore(false)
    }
  }

  function replaceItem(updated: UserItem) {
    setItems((current) => (current ?? []).map((row) => (row.id === updated.id ? { ...row, ...updated } : row)))
  }

  function startEdit(item: UserItem, kind: 'correo' | 'password') {
    setEditError('')
    setDone(null)
    setEdit({ id: item.id, kind, value: kind === 'correo' ? item.correo : '' })
  }

  async function saveEmail(item: UserItem) {
    if (!edit) return
    setEditError('')
    const next = edit.value.trim()

    if (!EMAIL_PATTERN.test(next)) {
      setEditError('Escribe un correo válido.')
      return
    }

    // Sin cambio no hay nada que guardar (ni sesiones que cerrar).
    if (next.toLowerCase() === item.correo.toLowerCase()) {
      setEdit(null)
      return
    }

    setSaving(true)

    try {
      const response = await apiPut<UserItem>(`/users/${item.id}`, { correo: next })
      replaceItem(response.data)
      setEdit(null)
      setDone({ id: item.id, text: 'Correo corregido y sesiones cerradas. Avísale que entre con el correo nuevo y lo verifique desde la app para poder canjear.' })
    } catch (err) {
      if (err instanceof ApiError && err.fields.correo) setEditError(err.fields.correo)
      else setEditError(err instanceof Error ? err.message : 'No fue posible corregir el correo')
    } finally {
      setSaving(false)
    }
  }

  async function savePassword(item: UserItem) {
    if (!edit) return
    setEditError('')

    if (!meetsAllRequirements(edit.value)) {
      setEditError(PASSWORD_REQUIREMENTS_ERROR)
      return
    }

    setSaving(true)

    try {
      await apiPut(`/users/${item.id}`, { password: edit.value, password_confirmation: edit.value })
      setEdit(null)
      setDone({ id: item.id, text: 'Contraseña restablecida y sesiones cerradas. Entrégasela y pídele que la cambie desde su perfil en la app.' })
    } catch (err) {
      if (err instanceof ApiError && err.fields.password) setEditError(err.fields.password)
      else setEditError(err instanceof Error ? err.message : 'No fue posible restablecer la contraseña')
    } finally {
      setSaving(false)
    }
  }

  function openStatus(item: UserItem) {
    setEdit(null)
    setDone(null)
    setDialogError('')
    setStatusTarget(item)
  }

  function closeStatus() {
    if (!working) setStatusTarget(null)
  }

  async function confirmStatus() {
    if (!statusTarget) return
    const target = statusTarget
    setDialogError('')
    setWorking(true)

    try {
      const response = await apiPatch<UserItem>(`/users/${target.id}/status`, { estado: !target.estado })
      replaceItem(response.data)
      setStatusTarget(null)
      setDone({
        id: target.id,
        text: target.estado ? 'Cuenta desactivada. Sus sesiones abiertas dejaron de funcionar.' : 'Cuenta reactivada. Ya puede iniciar sesión.',
      })
    } catch (err) {
      setDialogError(err instanceof Error ? err.message : 'No fue posible cambiar el estado de la cuenta')
    } finally {
      setWorking(false)
    }
  }

  const filtered = query !== '' || role !== 'TODOS' || status !== 'TODOS'
  const deactivating = statusTarget?.estado ?? false

  return (
    <AdminPage background={purpleBackground} title="USUARIOS">
      <p className="text-sm text-ink-50">Todas las cuentas de la plataforma: clientes y administradores. Las que su dueño eliminó ya no aparecen.</p>

      <div className="pb-card flex flex-col gap-3 rounded-2xl p-4">
        <InputField autoComplete="off" id="users-search" label="Buscar" onChange={(e) => setSearch(e.target.value)} placeholder="Nombre o correo" type="search" value={search} />
        <div className="flex flex-col gap-1.5">
          <FieldLabel>Tipo de cuenta</FieldLabel>
          <FilterTabs accent="purple" onChange={setRole} options={ROLE_FILTERS} value={role} />
        </div>
        <div className="flex flex-col gap-1.5">
          <FieldLabel>Estado</FieldLabel>
          <FilterTabs accent="purple" onChange={setStatus} options={STATUS_FILTERS} value={status} />
        </div>
      </div>

      {error && <Notice tone="error">{error}</Notice>}

      {items === null && !error && <SkeletonList actions chip grid label="Cargando cuentas..." lead="circle" lines={3} />}

      {items !== null && (
        <div className="grid gap-3 md:grid-cols-2">
          {items.map((item) => {
            const isClient = item.rol === 'CLIENTE'
            const editing = edit?.id === item.id ? edit : null

            return (
              <div className="pb-card flex min-w-0 flex-col gap-3 rounded-2xl p-4" key={item.id} style={{ opacity: item.estado ? 1 : 0.75 }}>
                <div className="flex items-start gap-3">
                  <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-lg" style={{ background: 'var(--pb-veil-5)', border: '1px solid var(--pb-veil-8)' }}>
                    <Icon name={isClient ? 'avatar' : 'shield'} />
                  </div>
                  <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-2">
                      <p className="break-words font-display text-sm font-bold text-ink">{item.nombre}</p>
                      <StatusChip label={item.estado ? 'Activa' : 'Desactivada'} status={item.estado ? 'ACTIVA' : 'INACTIVA'} />
                    </div>
                    <p className="mt-0.5 break-all text-xs text-ink-40">{item.correo}</p>
                    <p className="mt-1.5 text-xs text-ink-50">{roleLine(item)}</p>
                    {isClient && !item.correo_verificado && <p className="mt-0.5 text-xs text-ink-50">Correo sin verificar: no puede canjear hasta verificarlo.</p>}
                    <p className="mt-0.5 text-xs text-ink-40">Registrada el {formatDate(item.fecha_registro)}</p>
                  </div>
                </div>

                {item.id === myId ? (
                  <p className="text-xs text-ink-40">
                    Esta es tu cuenta. Tus datos se cambian en{' '}
                    <Link className="font-semibold text-purple-hi underline" to="/account">
                      Mi cuenta
                    </Link>
                    .
                  </p>
                ) : editing ? (
                  <div className="flex flex-col gap-2">
                    {editing.kind === 'correo' ? (
                      <InputField
                        autoComplete="off"
                        error={editError || undefined}
                        hint={
                          <p className="text-xs text-ink-40">
                            Queda sin verificar y se cierran sus sesiones abiertas. No se le envía nada: pide su código desde la app.
                          </p>
                        }
                        id={`user-email-${item.id}`}
                        label="Correo nuevo"
                        onChange={(e) => setEdit({ ...editing, value: e.target.value })}
                        type="email"
                        value={editing.value}
                      />
                    ) : (
                      <>
                        <InputField
                          autoComplete="new-password"
                          error={editError || undefined}
                          hint={<p className="text-xs text-ink-40">Se cierran sus sesiones abiertas.</p>}
                          id={`user-password-${item.id}`}
                          label="Contraseña nueva"
                          onChange={(e) => setEdit({ ...editing, value: e.target.value })}
                          type="password"
                          value={editing.value}
                        />
                        <PasswordRequirements value={editing.value} />
                      </>
                    )}
                    <div className="flex flex-wrap gap-2">
                      <ChipButton disabled={saving} onClick={() => void (editing.kind === 'correo' ? saveEmail(item) : savePassword(item))} tone="green">
                        {saving ? 'Guardando...' : editing.kind === 'correo' ? 'Guardar correo' : 'Guardar contraseña'}
                      </ChipButton>
                      <ChipButton disabled={saving} onClick={() => setEdit(null)}>
                        Cancelar
                      </ChipButton>
                    </div>
                  </div>
                ) : (
                  <div className="flex flex-col gap-2">
                    {done?.id === item.id && (
                      <p className="text-xs font-semibold text-green-hi" role="status">
                        {done.text}
                      </p>
                    )}
                    {!isClient && (
                      <p className="text-xs text-ink-40">
                        {item.rol === 'ADMINISTRADOR_GENERAL' ? 'Su correo, su contraseña y su verificación en dos pasos' : 'Su correo y su contraseña'} se
                        cambian en{' '}
                        <Link className="font-semibold text-purple-hi underline" to="/administrators">
                          Administradores
                        </Link>
                        .
                      </p>
                    )}
                    <div className="flex flex-wrap gap-2">
                      {isClient && (
                        <>
                          <ChipButton onClick={() => startEdit(item, 'correo')}>Corregir correo</ChipButton>
                          <ChipButton onClick={() => startEdit(item, 'password')} tone="purple">
                            Restablecer contraseña
                          </ChipButton>
                        </>
                      )}
                      <ChipButton onClick={() => openStatus(item)} tone={item.estado ? 'red' : 'green'}>
                        {item.estado ? 'Desactivar' : 'Reactivar'}
                      </ChipButton>
                    </div>
                  </div>
                )}
              </div>
            )
          })}
        </div>
      )}

      {items !== null && items.length === 0 && !error && (
        <EmptyState
          icon="clients"
          text={filtered ? 'Prueba con otra parte del nombre o del correo, u otro filtro.' : undefined}
          title={filtered ? 'Ninguna cuenta coincide' : 'Sin cuentas'}
        />
      )}

      {items !== null && hasMore && (
        <Button className="w-full tracking-widest" disabled={loadingMore} onClick={() => void loadMore()} size="sm" variant="ghost">
          {loadingMore ? 'CARGANDO...' : 'VER MÁS'}
        </Button>
      )}

      <Dialog
        busy={working}
        footer={
          <>
            <Button disabled={working} onClick={closeStatus} size="sm" variant="ghost">
              CANCELAR
            </Button>
            <Button disabled={working} onClick={() => void confirmStatus()} size="sm" variant={deactivating ? 'danger' : 'green'}>
              {deactivating ? (working ? 'DESACTIVANDO...' : 'DESACTIVAR') : working ? 'REACTIVANDO...' : 'REACTIVAR'}
            </Button>
          </>
        }
        onClose={closeStatus}
        open={statusTarget !== null}
        title={`${deactivating ? 'Desactivar' : 'Reactivar'} la cuenta de ${statusTarget?.nombre ?? ''}`}
        tone={deactivating ? 'danger' : 'default'}
      >
        {statusTarget &&
          (deactivating ? (
            <>
              <p>
                No podrá iniciar sesión ni usar la plataforma, en ningún negocio, y las sesiones que tenga abiertas dejan de funcionar al momento. No se borra nada de su
                cuenta.
              </p>
              <p className="text-ink-50">Desde la pantalla de inicio de sesión puede enviarte una apelación para que lo revises.</p>
            </>
          ) : (
            <>
              <p>Podrá iniciar sesión y usar la plataforma de nuevo.</p>
              <p className="text-ink-50">Si había enviado una apelación que sigue pendiente, queda como aceptada (no se le envía correo).</p>
            </>
          ))}
        {dialogError && <Notice tone="error">{dialogError}</Notice>}
      </Dialog>
    </AdminPage>
  )
}
