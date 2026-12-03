import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { ApiError } from '@shared/api'
import { PasswordRequirements } from '@shared/PasswordRequirements'
import { PASSWORD_REQUIREMENTS_ERROR, meetsAllRequirements } from '@shared/password'
import { Button, ChipButton, EmptyState, FieldLabel, Icon, InputField, Notice, SectionTitle, SkeletonList, StatusChip } from '@shared/ui'
import { AdminPage } from '../components/AdminLayout'
import { apiDelete, apiGet, apiPost, apiPut, listData } from '../lib/api'

type AdminItem = {
  id: number
  nombre: string
  correo: string
  rol: string
  negocio_id: number | null
  estado: boolean
  // Si ya configuro la verificacion en dos pasos. Solo viene en los administradores generales: los de negocio no la usan.
  dos_factores_activo?: boolean
}

type ListResponse = {
  data: AdminItem[]
}

type Business = {
  id: number
  nombre: string
  situacion?: string
}

type BusinessList = {
  data: Business[]
}

const purpleBackground = 'linear-gradient(180deg, var(--pb-bg-general) 0%, var(--pb-bg) 100%)'

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

export function AdministratorsPage() {
  const [items, setItems] = useState<AdminItem[]>([])
  // Falso hasta la primera respuesta, para no decir "sin administradores" antes de tiempo.
  const [loaded, setLoaded] = useState(false)
  const [businesses, setBusinesses] = useState<Business[]>([])
  const [nombre, setNombre] = useState('')
  const [correo, setCorreo] = useState('')
  const [password, setPassword] = useState('')
  const [negocioId, setNegocioId] = useState('')
  // Cuenta propia: su contraseña se cambia en Mi cuenta, no aqui.
  const [myId, setMyId] = useState<number | null>(null)
  // Restablecimiento en curso: a que cuenta y con que contraseña nueva.
  const [reset, setReset] = useState<{ id: number; password: string } | null>(null)
  const [savingReset, setSavingReset] = useState(false)
  // El resultado se muestra en la misma tarjeta de la cuenta, no arriba de la pantalla.
  const [resetError, setResetError] = useState('')
  const [resetDoneId, setResetDoneId] = useState<number | null>(null)
  // Cambio de correo en curso: de que cuenta y cual es el nuevo. Solo lo hace el administrador general, desde aqui.
  const [emailEdit, setEmailEdit] = useState<{ id: number; correo: string } | null>(null)
  const [savingEmail, setSavingEmail] = useState(false)
  const [emailError, setEmailError] = useState('')
  const [emailDoneId, setEmailDoneId] = useState<number | null>(null)
  // Quitar la verificacion en dos pasos de otro administrador general (perdio su telefono): a cual se le esta confirmando.
  const [twoFactorResetId, setTwoFactorResetId] = useState<number | null>(null)
  const [savingTwoFactor, setSavingTwoFactor] = useState(false)
  const [twoFactorError, setTwoFactorError] = useState('')
  const [twoFactorDoneId, setTwoFactorDoneId] = useState<number | null>(null)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')

  async function loadData() {
    try {
      const [adminsRes, businessesRes] = await Promise.all([
        apiGet<ListResponse>('/admin/administrators'),
        apiGet<BusinessList>('/businesses'),
      ])

      setItems(listData(adminsRes.data))
      setBusinesses(listData(businessesRes.data))
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible cargar datos')
    } finally {
      setLoaded(true)
    }
  }

  useEffect(() => {
    void loadData()
    apiGet<{ id: number }>('/auth/me').then((response) => setMyId(response.data.id)).catch(() => setMyId(null))
  }, [])

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setError('')
    setMessage('')

    if (!meetsAllRequirements(password)) {
      setError(`La contraseña del administrador nuevo no cumple los requisitos. ${PASSWORD_REQUIREMENTS_ERROR}`)
      return
    }

    try {
      await apiPost('/admin/administrators', {
        nombre,
        correo,
        password,
        password_confirmation: password,
        rol: 'ADMINISTRADOR_NEGOCIO',
        negocio_id: negocioId ? Number(negocioId) : null,
      })
      setNombre('')
      setCorreo('')
      setPassword('')
      setNegocioId('')
      setMessage('Administrador creado correctamente.')
      await loadData()
    } catch (err) {
      // La API explica en español que campo fallo (correo repetido, contraseña debil...).
      const fields = err instanceof ApiError ? Object.values(err.fields) : []
      setError(fields[0] ?? (err instanceof Error ? err.message : 'No fue posible crear administrador'))
    }
  }

  async function resetPassword(item: AdminItem) {
    if (!reset) return
    setResetError('')

    if (!meetsAllRequirements(reset.password)) {
      setResetError(PASSWORD_REQUIREMENTS_ERROR)
      return
    }

    setSavingReset(true)

    try {
      await apiPut(`/admin/administrators/${item.id}`, { password: reset.password, password_confirmation: reset.password })
      setReset(null)
      setResetDoneId(item.id)
    } catch (err) {
      if (err instanceof ApiError && err.fields.password) setResetError(err.fields.password)
      else setResetError(err instanceof Error ? err.message : 'No fue posible restablecer la contraseña')
    } finally {
      setSavingReset(false)
    }
  }

  async function saveEmail(item: AdminItem) {
    if (!emailEdit) return
    setEmailError('')
    const next = emailEdit.correo.trim()

    if (!EMAIL_PATTERN.test(next)) {
      setEmailError('Escribe un correo válido.')
      return
    }

    // Sin cambio no hay nada que guardar (ni sesiones que cerrar).
    if (next.toLowerCase() === item.correo.toLowerCase()) {
      setEmailEdit(null)
      return
    }

    setSavingEmail(true)

    try {
      const response = await apiPut<AdminItem>(`/admin/administrators/${item.id}`, { correo: next })
      setItems((current) => current.map((row) => (row.id === item.id ? { ...row, correo: response.data.correo } : row)))
      setEmailEdit(null)
      setEmailDoneId(item.id)
    } catch (err) {
      if (err instanceof ApiError && err.fields.correo) setEmailError(err.fields.correo)
      else setEmailError(err instanceof Error ? err.message : 'No fue posible cambiar el correo')
    } finally {
      setSavingEmail(false)
    }
  }

  async function resetTwoFactor(item: AdminItem) {
    setTwoFactorError('')
    setSavingTwoFactor(true)

    try {
      const response = await apiDelete<AdminItem>(`/admin/administrators/${item.id}/two-factor`)
      setItems((current) => current.map((row) => (row.id === item.id ? { ...row, dos_factores_activo: response.data.dos_factores_activo } : row)))
      setTwoFactorResetId(null)
      setTwoFactorDoneId(item.id)
    } catch (err) {
      setTwoFactorError(err instanceof Error ? err.message : 'No fue posible quitar la verificación en dos pasos')
    } finally {
      setSavingTwoFactor(false)
    }
  }

  // Al abrir una accion en una tarjeta se quitan los avisos de las anteriores.
  function clearDone() {
    setResetDoneId(null)
    setEmailDoneId(null)
    setTwoFactorDoneId(null)
  }

  const businessName = (id: number | null) => businesses.find((business) => business.id === id)?.nombre ?? (id ? `Negocio #${id}` : 'Sin negocio')

  return (
    <AdminPage background={purpleBackground} title="ADMINISTRADORES">
      <form className="pb-card flex flex-col gap-3 rounded-2xl p-5" onSubmit={onSubmit}>
        <p className="font-display text-sm font-bold uppercase tracking-widest text-purple-hi">Nuevo administrador de negocio</p>
        <div className="grid gap-3 md:grid-cols-2">
          <InputField label="Nombre" onChange={(e) => setNombre(e.target.value)} value={nombre} />
          <InputField label="Correo" onChange={(e) => setCorreo(e.target.value)} type="email" value={correo} />
          <InputField autoComplete="new-password" label="Contraseña" onChange={(e) => setPassword(e.target.value)} type="password" value={password} />
          <div className="flex flex-col gap-1.5">
            <FieldLabel htmlFor="admin-business">Negocio</FieldLabel>
            <select className="pb-input" id="admin-business" onChange={(e) => setNegocioId(e.target.value)} value={negocioId}>
              <option value="">Selecciona negocio</option>
              {/* A un negocio dado de baja ya no se le crean cuentas. */}
              {businesses
                .filter((business) => business.situacion !== 'BAJA')
                .map((business) => (
                  <option key={business.id} value={business.id}>
                    {`${business.nombre}${business.situacion === 'SUSPENDIDO' ? ' (suspendido)' : ''}`}
                  </option>
                ))}
            </select>
          </div>
        </div>
        {/* Requisitos de la contraseña temporal que se le entrega al negocio. */}
        {password !== '' && <PasswordRequirements value={password} />}
        <Button className="w-full tracking-widest" type="submit" variant="purple">
          CREAR ADMINISTRADOR
        </Button>
      </form>

      {error && <Notice tone="error">{error}</Notice>}
      {message && <Notice tone="success">{message}</Notice>}

      <SectionTitle className="text-ink-40">{loaded ? `Administradores registrados (${items.length})` : 'Administradores registrados'}</SectionTitle>
      {!loaded && <SkeletonList actions chip grid label="Cargando administradores..." lead="circle" lines={2} />}
      <div className="grid gap-3 md:grid-cols-2">
        {items.map((item) => (
          <div className="pb-card flex flex-col gap-3 rounded-2xl p-4" key={item.id} style={{ opacity: item.estado ? 1 : 0.6 }}>
            <div className="flex items-start gap-3">
              <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-lg" style={{ background: 'var(--pb-veil-5)', border: '1px solid var(--pb-veil-8)' }}>
                <Icon name="shield" />
              </div>
              <div className="min-w-0 flex-1">
                <div className="flex items-center gap-2">
                  <p className="truncate font-display text-sm font-bold text-ink">{item.nombre}</p>
                  <StatusChip status={item.estado ? 'ACTIVO' : 'INACTIVO'} />
                </div>
                <p className="mt-0.5 truncate text-xs text-ink-40">{item.correo}</p>
                <p className="mt-1.5 text-xs text-ink-50">
                  {item.rol === 'ADMINISTRADOR_GENERAL' ? 'Administrador general' : `Negocio: ${businessName(item.negocio_id)}`}
                </p>
                {item.dos_factores_activo !== undefined && (
                  <p className="mt-0.5 text-xs text-ink-50">
                    {item.dos_factores_activo ? 'Verificación en dos pasos activa' : 'Verificación en dos pasos sin configurar (la configura al entrar)'}
                  </p>
                )}
              </div>
            </div>

            {item.id === myId ? (
              <p className="text-xs text-ink-40">
                Esta es tu cuenta. Cambia tu contraseña en{' '}
                <Link className="font-semibold text-purple-hi underline" to="/account">
                  Mi cuenta
                </Link>
                .
              </p>
            ) : reset?.id === item.id ? (
              <div className="flex flex-col gap-2">
                <InputField
                  autoComplete="new-password"
                  error={resetError || undefined}
                  id={`reset-password-${item.id}`}
                  label="Contraseña nueva"
                  onChange={(e) => setReset({ id: item.id, password: e.target.value })}
                  type="password"
                  value={reset.password}
                />
                <PasswordRequirements value={reset.password} />
                <div className="flex flex-wrap gap-2">
                  <ChipButton disabled={savingReset} onClick={() => void resetPassword(item)} tone="green">
                    {savingReset ? 'Guardando...' : 'Guardar contraseña'}
                  </ChipButton>
                  <ChipButton disabled={savingReset} onClick={() => setReset(null)}>
                    Cancelar
                  </ChipButton>
                </div>
              </div>
            ) : emailEdit?.id === item.id ? (
              <div className="flex flex-col gap-2">
                <InputField
                  autoComplete="off"
                  error={emailError || undefined}
                  hint={<p className="text-xs text-ink-40">Con este correo iniciará sesión. Se cerrarán sus sesiones abiertas.</p>}
                  id={`change-email-${item.id}`}
                  label="Correo nuevo"
                  onChange={(e) => setEmailEdit({ id: item.id, correo: e.target.value })}
                  type="email"
                  value={emailEdit.correo}
                />
                <div className="flex flex-wrap gap-2">
                  <ChipButton disabled={savingEmail} onClick={() => void saveEmail(item)} tone="green">
                    {savingEmail ? 'Guardando...' : 'Guardar correo'}
                  </ChipButton>
                  <ChipButton disabled={savingEmail} onClick={() => setEmailEdit(null)}>
                    Cancelar
                  </ChipButton>
                </div>
              </div>
            ) : twoFactorResetId === item.id ? (
              <div className="flex flex-col gap-2">
                <p className="text-xs leading-relaxed text-ink-60">
                  Hazlo solo si perdió su teléfono y sus códigos de respaldo. Se cerrarán sus sesiones y la próxima vez que entre al panel tendrá que
                  configurarla de nuevo.
                </p>
                {twoFactorError && (
                  <p className="text-xs font-semibold text-red-hi" role="alert">
                    {twoFactorError}
                  </p>
                )}
                <div className="flex flex-wrap gap-2">
                  <ChipButton disabled={savingTwoFactor} onClick={() => void resetTwoFactor(item)} tone="red">
                    {savingTwoFactor ? 'Quitando...' : 'Sí, quitarla'}
                  </ChipButton>
                  <ChipButton disabled={savingTwoFactor} onClick={() => setTwoFactorResetId(null)}>
                    Cancelar
                  </ChipButton>
                </div>
              </div>
            ) : (
              <div className="flex flex-col gap-2">
                {twoFactorDoneId === item.id && (
                  <p className="text-xs font-semibold text-green-hi" role="status">
                    Verificación en dos pasos quitada y sesiones cerradas. La configurará de nuevo la próxima vez que entre.
                  </p>
                )}
                {resetDoneId === item.id && (
                  <p className="text-xs font-semibold text-green-hi" role="status">
                    Contraseña restablecida y sesiones cerradas. Entrégale la nueva y pídele que la cambie en "Mi cuenta".
                  </p>
                )}
                {emailDoneId === item.id && (
                  <p className="text-xs font-semibold text-green-hi" role="status">
                    Correo cambiado y sesiones cerradas. Avísale que ahora inicia sesión con el correo nuevo.
                  </p>
                )}
                <div className="flex flex-wrap gap-2">
                  <ChipButton
                    onClick={() => {
                      setResetError('')
                      clearDone()
                      setReset({ id: item.id, password: '' })
                    }}
                    tone="purple"
                  >
                    Restablecer contraseña
                  </ChipButton>
                  {/* El correo de un administrador solo se cambia aqui: el no puede cambiarlo desde su cuenta. */}
                  <ChipButton
                    onClick={() => {
                      setEmailError('')
                      clearDone()
                      setEmailEdit({ id: item.id, correo: item.correo })
                    }}
                  >
                    Cambiar correo
                  </ChipButton>
                  {item.dos_factores_activo && (
                    <ChipButton
                      onClick={() => {
                        setTwoFactorError('')
                        clearDone()
                        setTwoFactorResetId(item.id)
                      }}
                      tone="red"
                    >
                      Quitar verificación en dos pasos
                    </ChipButton>
                  )}
                </div>
              </div>
            )}
          </div>
        ))}
      </div>
      {loaded && items.length === 0 && !error && <EmptyState icon="shield" title="Sin administradores" />}
    </AdminPage>
  )
}
