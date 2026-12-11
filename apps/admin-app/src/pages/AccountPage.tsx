import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { ApiError } from '@shared/api'
import { PasswordRequirements } from '@shared/PasswordRequirements'
import { PASSWORD_REQUIREMENTS_ERROR, meetsAllRequirements } from '@shared/password'
import { ThemeSelector } from '@shared/ThemeSelector'
import { Button, Icon, InputField, Notice, SectionTitle } from '@shared/ui'
import { AdminPage } from '../components/AdminLayout'
import { TwoFactorAccount } from '../components/TwoFactorAccount'
import { apiGet, apiPut } from '../lib/api'

type Me = {
  nombre: string
  correo: string
  rol: string
  // Solo viene cuando la cuenta usa la verificacion en dos pasos (administrador general, con ADMIN_TWO_FACTOR encendida).
  dos_factores_activo?: boolean
}

type FieldErrors = {
  actual?: string
  nueva?: string
  confirmacion?: string
}

// Errores del formulario "Cambiar correo" (solo lo ve el administrador general).
type EmailErrors = {
  correo?: string
  actual?: string
}

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

const ROLE_LABEL: Record<string, string> = {
  ADMINISTRADOR_GENERAL: 'Administrador general',
  ADMINISTRADOR_NEGOCIO: 'Administrador de negocio',
}

// Cuenta del administrador que inicio sesion: sus datos, el cambio de su propia contraseña y, para el
// administrador general, el de su propio correo (el de un administrador de negocio se cambia en Administradores).
export function AccountPage() {
  const [me, setMe] = useState<Me | null>(null)
  const [actual, setActual] = useState('')
  const [nueva, setNueva] = useState('')
  const [confirmacion, setConfirmacion] = useState('')
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({})
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  // Cambio del correo propio: correo nuevo y contraseña actual, con sus mensajes junto al formulario.
  const [newEmail, setNewEmail] = useState('')
  const [emailPassword, setEmailPassword] = useState('')
  const [emailErrors, setEmailErrors] = useState<EmailErrors>({})
  const [savingEmail, setSavingEmail] = useState(false)
  const [emailError, setEmailError] = useState('')
  const [emailMessage, setEmailMessage] = useState('')

  useEffect(() => {
    apiGet<Me>('/auth/me')
      .then((response) => setMe(response.data))
      .catch((err) => setError(err instanceof Error ? err.message : 'No fue posible cargar tu cuenta'))
  }, [])

  function validate(): FieldErrors {
    const errors: FieldErrors = {}

    if (actual === '') errors.actual = 'Escribe tu contraseña actual.'
    // Los mismos requisitos que valida la API; la lista bajo el campo los va marcando.
    if (!meetsAllRequirements(nueva)) errors.nueva = PASSWORD_REQUIREMENTS_ERROR
    else if (nueva === actual) errors.nueva = 'La contraseña nueva debe ser distinta de la actual.'
    if (confirmacion !== nueva) errors.confirmacion = 'La confirmación no coincide con la contraseña nueva.'

    return errors
  }

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setError('')
    setMessage('')

    const errors = validate()
    setFieldErrors(errors)
    if (Object.keys(errors).length > 0) return

    setSaving(true)

    try {
      // La API exige la contraseña actual y cierra las demas sesiones abiertas.
      await apiPut('/profile', { password: nueva, password_confirmation: confirmacion, password_actual: actual })
      setActual('')
      setNueva('')
      setConfirmacion('')
      setMessage('Contraseña actualizada. Se cerraron tus otras sesiones abiertas.')
    } catch (err) {
      if (err instanceof ApiError && (err.fields.password_actual || err.fields.password)) {
        setFieldErrors({ actual: err.fields.password_actual, nueva: err.fields.password })
      } else {
        setError(err instanceof Error ? err.message : 'No fue posible cambiar la contraseña')
      }
    } finally {
      setSaving(false)
    }
  }

  async function onSubmitEmail(event: FormEvent) {
    event.preventDefault()
    if (!me) return
    setEmailError('')
    setEmailMessage('')

    const next = newEmail.trim()
    const errors: EmailErrors = {}
    if (!EMAIL_PATTERN.test(next)) errors.correo = 'Escribe un correo válido.'
    else if (next.toLowerCase() === me.correo.toLowerCase()) errors.correo = 'Escribe un correo distinto del actual.'
    if (emailPassword === '') errors.actual = 'Escribe tu contraseña actual para cambiar el correo.'

    setEmailErrors(errors)
    if (Object.keys(errors).length > 0) return

    setSavingEmail(true)

    try {
      // La API exige la contraseña actual y cierra las demas sesiones abiertas.
      const response = await apiPut<Me>('/profile', { correo: next, password_actual: emailPassword })
      setMe(response.data)
      setNewEmail('')
      setEmailPassword('')
      setEmailMessage('Correo actualizado. Desde ahora inicias sesión con el nuevo; se cerraron tus otras sesiones abiertas.')
    } catch (err) {
      if (err instanceof ApiError && (err.fields.correo || err.fields.password_actual)) {
        setEmailErrors({ correo: err.fields.correo, actual: err.fields.password_actual })
      } else {
        setEmailError(err instanceof Error ? err.message : 'No fue posible cambiar el correo')
      }
    } finally {
      setSavingEmail(false)
    }
  }

  return (
    <AdminPage title="MI CUENTA">
      {me && (
        <div className="pb-card flex items-center gap-3 rounded-2xl p-5">
          <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-xl" style={{ background: 'var(--pb-veil-5)', border: '1px solid var(--pb-veil-8)' }}>
            <Icon name="user" />
          </div>
          <div className="min-w-0">
            <p className="truncate font-display text-base font-bold text-ink">{me.nombre}</p>
            <p className="truncate text-sm text-ink-50">{me.correo}</p>
            <p className="mt-0.5 text-xs text-ink-40">{ROLE_LABEL[me.rol] ?? me.rol}</p>
            {/* El correo de un administrador de negocio lo cambia el administrador general, desde Administradores. */}
            {me.rol === 'ADMINISTRADOR_NEGOCIO' && <p className="mt-1.5 text-xs text-ink-40">Para cambiar tu correo, pídeselo al administrador general.</p>}
          </div>
        </div>
      )}

      {/* Tema claro u oscuro del panel: se guarda en este navegador. */}
      <SectionTitle className="text-ink-40">Apariencia</SectionTitle>
      <ThemeSelector />

      {/* Solo el administrador general cambia su propio correo; pide la contraseña para que una sesion abierta no baste. */}
      {me?.rol === 'ADMINISTRADOR_GENERAL' && (
        <>
          <SectionTitle className="text-ink-40">Cambiar correo</SectionTitle>
          <form className="pb-card flex flex-col gap-3 rounded-2xl p-5" noValidate onSubmit={onSubmitEmail}>
            <InputField
              autoComplete="off"
              error={emailErrors.correo}
              id="account-new-email"
              label="Correo nuevo"
              onChange={(e) => setNewEmail(e.target.value)}
              placeholder={me.correo}
              type="email"
              value={newEmail}
            />
            <InputField
              autoComplete="current-password"
              error={emailErrors.actual}
              id="account-email-password"
              label="Contraseña actual"
              onChange={(e) => setEmailPassword(e.target.value)}
              type="password"
              value={emailPassword}
            />
            <p className="text-xs text-ink-40">Con el correo nuevo iniciarás sesión en el panel. Se cerrarán tus otras sesiones abiertas.</p>
            <Button className="w-full tracking-widest" disabled={savingEmail} type="submit">
              {savingEmail ? 'GUARDANDO...' : 'CAMBIAR CORREO'}
            </Button>
            {emailMessage && <Notice tone="success">{emailMessage}</Notice>}
            {emailError && <Notice tone="error">{emailError}</Notice>}
          </form>
        </>
      )}

      <SectionTitle className="text-ink-40">Cambiar contraseña</SectionTitle>
      <form className="pb-card flex flex-col gap-3 rounded-2xl p-5" noValidate onSubmit={onSubmit}>
        <InputField
          autoComplete="current-password"
          error={fieldErrors.actual}
          label="Contraseña actual"
          onChange={(e) => setActual(e.target.value)}
          type="password"
          value={actual}
        />
        <div className="grid gap-3 md:grid-cols-2">
          <InputField
            autoComplete="new-password"
            error={fieldErrors.nueva}
            label="Contraseña nueva"
            onChange={(e) => setNueva(e.target.value)}
            type="password"
            value={nueva}
          />
          <InputField
            autoComplete="new-password"
            error={fieldErrors.confirmacion}
            label="Confirmar contraseña nueva"
            onChange={(e) => setConfirmacion(e.target.value)}
            type="password"
            value={confirmacion}
          />
        </div>
        <PasswordRequirements value={nueva} />
        <p className="text-xs text-ink-40">
          Si recibiste una contraseña temporal, cámbiala aquí por una que solo tú conozcas.
        </p>
        <Button className="w-full tracking-widest" disabled={saving} type="submit">
          {saving ? 'GUARDANDO...' : 'CAMBIAR CONTRASEÑA'}
        </Button>
      </form>

      {message && <Notice tone="success">{message}</Notice>}
      {error && <Notice tone="error">{error}</Notice>}

      {/* Solo el administrador general usa la verificacion en dos pasos: aqui cambia de telefono o pide codigos de respaldo nuevos. */}
      {me?.rol === 'ADMINISTRADOR_GENERAL' && me.dos_factores_activo !== undefined && (
        <>
          <SectionTitle className="text-ink-40">Verificación en dos pasos</SectionTitle>
          <TwoFactorAccount />
        </>
      )}

      <SectionTitle className="text-ink-40">Legal</SectionTitle>
      <div className="pb-card flex flex-col rounded-2xl px-5 py-2 text-sm font-semibold">
        <Link className="inline-flex min-h-11 items-center underline" style={{ color: 'var(--pb-gold-ink)' }} to="/terms">
          Términos y Condiciones
        </Link>
        <Link className="inline-flex min-h-11 items-center underline" style={{ color: 'var(--pb-gold-ink)' }} to="/privacy">
          Aviso de Privacidad
        </Link>
      </div>
    </AdminPage>
  )
}
