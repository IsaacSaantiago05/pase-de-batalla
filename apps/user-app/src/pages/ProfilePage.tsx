import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { useNavigate } from 'react-router-dom'
import { alpha, dual } from '@shared/colors'
import { Dialog } from '@shared/Dialog'
import { ThemeSelector } from '@shared/ThemeSelector'
import { Button, ChevronRight, GlowButton, Icon, InputField, Notice, ScreenHeader, formatDate, formatPoints } from '@shared/ui'
import type { IconName } from '@shared/ui'
import { Page, useGoBack } from '../components/AppLayout'
import { PasswordRequirements } from '@shared/PasswordRequirements'
import { ApiError, apiGet, apiPost, apiPut, leaveAfter, listData, signOut } from '../lib/api'
import { PASSWORD_REQUIREMENTS_ERROR, meetsAllRequirements } from '@shared/password'
import { levelInfo } from '../lib/progress'
import type { BattlePassProgress } from '../lib/progress'
import { BadgeChip } from '../components/Badge'
import { ProfilePhoto } from '../components/ProfilePhoto'
import type { VerifyEmailState } from './VerifyEmailPage'

type Profile = {
  id: number
  nombre: string
  correo: string
  // Sin verificar, la cuenta no puede canjear recompensas.
  correo_verificado: boolean
  foto_url: string | null
  fecha_registro: string | null
}

type Panel = 'none' | 'data' | 'password'

// Errores de "Editar perfil" que se muestran junto a su campo.
type DataErrors = { nombre?: string; correo?: string; password_actual?: string }

const EMAIL_PASSWORD_REQUIRED = 'Escribe tu contraseña actual para cambiar el correo.'
const DELETE_PASSWORD_REQUIRED = 'Escribe tu contraseña para eliminar tu cuenta.'
// Lo que se lee en la pantalla de acceso despues de eliminar la cuenta.
const ACCOUNT_DELETED_NOTICE = 'Tu cuenta y tus datos se eliminaron.'
// Canjes que el negocio todavia no entrega: se cancelan al eliminar la cuenta.
const UNDELIVERED = ['PENDIENTE', 'CONFIRMADO']

export function ProfilePage() {
  const navigate = useNavigate()
  const goBack = useGoBack()
  const [profile, setProfile] = useState<Profile | null>(null)
  const [balance, setBalance] = useState<number | null>(null)
  const [progress, setProgress] = useState<BattlePassProgress | null>(null)
  const [redemptions, setRedemptions] = useState<number | null>(null)
  const [panel, setPanel] = useState<Panel>('none')
  const [nombre, setNombre] = useState('')
  const [correo, setCorreo] = useState('')
  // Contraseña actual que se pide solo al cambiar el correo, y los errores de ese formulario.
  const [emailPassword, setEmailPassword] = useState('')
  const [dataErrors, setDataErrors] = useState<DataErrors>({})
  const [closing, setClosing] = useState(false)
  const [passwordActual, setPasswordActual] = useState('')
  const [password, setPassword] = useState('')
  const [passwordConfirmation, setPasswordConfirmation] = useState('')
  const [passwordError, setPasswordError] = useState('')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  // Acaba de cambiar el correo: el servidor ya mando el codigo al nuevo.
  const [codeJustSent, setCodeJustSent] = useState(false)
  // Canjes sin recoger: se avisa de ellos antes de eliminar la cuenta.
  const [undelivered, setUndelivered] = useState(0)
  // Eliminar la cuenta: paso 1 explica lo que se pierde, paso 2 pide la contraseña.
  const [deleteStep, setDeleteStep] = useState<0 | 1 | 2>(0)
  const [deletePassword, setDeletePassword] = useState('')
  const [deleteError, setDeleteError] = useState('')
  const [deleting, setDeleting] = useState(false)

  useEffect(() => {
    apiGet<Profile>('/auth/me')
      .then((response) => {
        setProfile(response.data)
        setNombre(response.data.nombre)
        setCorreo(response.data.correo)
      })
      .catch((err) => setError(err instanceof Error ? err.message : 'No fue posible cargar el perfil'))
    apiGet<{ saldo_global: number }>('/points/balance').then((response) => setBalance(response.data.saldo_global)).catch(() => setBalance(null))
    apiGet<BattlePassProgress>('/battle-pass/progress').then((response) => setProgress(response.data)).catch(() => setProgress(null))
    apiGet<{ data: { estado: string }[] }>('/redemptions/my')
      .then((response) => {
        const rows = listData(response.data)
        setRedemptions(rows.length)
        setUndelivered(rows.filter((row) => UNDELIVERED.includes(row.estado)).length)
      })
      .catch(() => setRedemptions(null))
  }, [])

  // El correo escrito es distinto del que tiene la cuenta: cambiarlo pide la contraseña actual.
  const emailChanged = profile !== null && correo.trim().toLowerCase() !== profile.correo.toLowerCase()

  async function saveData(event: FormEvent) {
    event.preventDefault()
    setMessage('')
    setError('')
    setDataErrors({})

    if (emailChanged && emailPassword === '') {
      setDataErrors({ password_actual: EMAIL_PASSWORD_REQUIRED })
      document.getElementById('profile-email-password')?.focus()
      return
    }

    try {
      const response = await apiPut<Profile>('/profile', { nombre, correo: correo.trim(), ...(emailChanged ? { password_actual: emailPassword } : {}) })
      setProfile(response.data)
      setNombre(response.data.nombre)
      setCorreo(response.data.correo)
      setEmailPassword('')
      // El correo nuevo queda sin verificar y el servidor le manda su codigo.
      setCodeJustSent(emailChanged)
      setMessage(emailChanged ? 'Datos actualizados. Se cerraron tus otras sesiones y te enviamos un código para verificar tu nuevo correo.' : 'Datos actualizados.')
      setPanel('none')
    } catch (err) {
      // Lo que el servidor rechaza de un campo se muestra junto a ese campo.
      if (err instanceof ApiError && (err.fields.nombre || err.fields.correo || err.fields.password_actual)) {
        setDataErrors({ nombre: err.fields.nombre, correo: err.fields.correo, password_actual: err.fields.password_actual })
      } else {
        setError(err instanceof Error ? err.message : 'No fue posible actualizar el perfil')
      }
    }
  }

  // Cierra la sesion tambien en el servidor; sin conexion se borra de todos modos de este telefono.
  async function logout() {
    setClosing(true)
    await signOut()
    navigate('/welcome', { replace: true })
  }

  async function savePassword(event: FormEvent) {
    event.preventDefault()
    setMessage('')
    setError('')

    if (!meetsAllRequirements(password)) {
      setPasswordError(PASSWORD_REQUIREMENTS_ERROR)
      document.getElementById('profile-password')?.focus()
      return
    }

    try {
      await apiPut<Profile>('/profile', {
        password_actual: passwordActual,
        password,
        password_confirmation: passwordConfirmation,
      })
      setPasswordActual('')
      setPassword('')
      setPasswordConfirmation('')
      setMessage('Contraseña actualizada. Se cerraron tus otras sesiones.')
      setPanel('none')
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible cambiar la contraseña')
    }
  }

  function verifyEmail() {
    const state: VerifyEmailState = { volver: '/profile', ...(codeJustSent ? { codigoEnviado: true } : {}) }
    navigate('/verify-email', { state })
  }

  function closeDelete() {
    setDeleteStep(0)
    setDeletePassword('')
    setDeleteError('')
  }

  // Eliminar la cuenta: el servidor borra los datos y cierra todas las sesiones; aqui solo queda salir.
  async function deleteAccount() {
    if (deletePassword === '') {
      setDeleteError(DELETE_PASSWORD_REQUIRED)
      return
    }

    setDeleteError('')
    setDeleting(true)

    try {
      await leaveAfter(() => apiPost<null>('/profile/delete', { password_actual: deletePassword, confirmacion: true }), ACCOUNT_DELETED_NOTICE)
      navigate('/login', { replace: true })
    } catch (err) {
      setDeleteError(err instanceof ApiError && err.fields.password_actual ? err.fields.password_actual : err instanceof Error ? err.message : 'No fue posible eliminar la cuenta')
      setDeleting(false)
    }
  }

  function togglePanel(next: Panel) {
    setMessage('')
    setError('')
    setDataErrors({})
    setEmailPassword('')
    setPanel((current) => (current === next ? 'none' : next))
  }

  const info = levelInfo(progress)
  const menu = [
    { icon: 'edit' as IconName, label: 'Editar perfil', action: () => togglePanel('data'), open: panel === 'data' },
    { icon: 'key' as IconName, label: 'Cambiar contraseña', action: () => togglePanel('password'), open: panel === 'password' },
    { icon: 'history' as IconName, label: 'Ver historial', action: () => navigate('/history') },
    { icon: 'ticket' as IconName, label: 'Mis canjes', action: () => navigate('/redemptions') },
    { icon: 'business' as IconName, label: 'Negocios participantes', action: () => navigate('/businesses') },
    { icon: 'island' as IconName, label: 'Personalizar mi isla', action: () => navigate('/island') },
    { icon: 'clipboard' as IconName, label: 'Más información', action: () => navigate('/about') },
    { icon: 'receipt' as IconName, label: 'Términos y Condiciones', action: () => navigate('/terms') },
    { icon: 'shield' as IconName, label: 'Aviso de Privacidad', action: () => navigate('/privacy') },
  ]

  return (
    <Page>
      <ScreenHeader onBack={goBack} title="PERFIL" />

      <div className="pb-6">
        <div className="mb-5 px-5">
          <div className="flex flex-col items-center gap-3 rounded-3xl p-6" style={{ background: 'linear-gradient(135deg, var(--pb-navy-2), var(--pb-card-1))', border: '1px solid var(--pb-veil-7)', boxShadow: 'var(--pb-card-lift)' }}>
            <ProfilePhoto
              fotoUrl={profile?.foto_url ?? null}
              onChange={(foto_url) => setProfile((current) => (current ? { ...current, foto_url } : current))}
            />
            <div className="text-center">
              <p className="font-display text-2xl font-bold uppercase tracking-widest text-ink">{profile?.nombre ?? '-'}</p>
              <div className="mt-1 flex flex-wrap items-center justify-center gap-2">
                <span
                  className="inline-block rounded-full px-3 py-1 font-display text-xs font-bold"
                  style={{ background: alpha('var(--pb-gold)', 18), color: 'var(--pb-gold-hi)', border: `1px solid ${alpha('var(--pb-gold)', 30)}` }}
                >
                  NV. {info.level}
                </span>
                {/* Insignia mas alta que ha alcanzado en el pase de batalla. */}
                {info.badge && <BadgeChip badge={info.badge} />}
              </div>
            </div>

            <div className="mt-1 flex gap-6">
              {[
                { value: balance === null ? '-' : formatPoints(balance), label: 'Puntos', color: 'text-yellow' },
                { value: String(info.level), label: 'Nivel', color: 'text-purple-hi' },
                { value: redemptions === null ? '-' : String(redemptions), label: 'Canjes', color: 'text-green-hi' },
              ].map((stat, i) => (
                <div className="flex gap-6" key={stat.label}>
                  {i > 0 && <div className="w-px" style={{ background: 'var(--pb-veil-8)' }} />}
                  <div className="text-center">
                    <p className={`font-mono-game text-xl font-bold ${stat.color}`}>{stat.value}</p>
                    <p className="font-display text-xs uppercase tracking-wide text-ink-40">{stat.label}</p>
                  </div>
                </div>
              ))}
            </div>
          </div>
        </div>

        <div className="mb-5 px-5">
          <div className="overflow-hidden rounded-2xl" style={{ border: '1px solid var(--pb-veil-6)', boxShadow: 'var(--pb-soft-lift)' }}>
            {[
              { label: 'Nombre', value: profile?.nombre ?? '-' },
              { label: 'Correo', value: profile?.correo ?? '-' },
              { label: 'Miembro desde', value: formatDate(profile?.fecha_registro) },
            ].map((item, i) => (
              <div
                className="flex items-center justify-between gap-3 px-4 py-3"
                key={item.label}
                style={{ background: i % 2 === 0 ? dual('rgba(255,255,255,0.03)', '#ffffff') : dual('rgba(255,255,255,0.015)', '#f8fafd'), borderBottom: i < 2 ? '1px solid var(--pb-veil-4)' : 'none' }}
              >
                <span className="font-display text-xs font-bold uppercase tracking-wider text-ink-40">{item.label}</span>
                <span className="truncate text-sm font-semibold text-ink">{item.value}</span>
              </div>
            ))}
          </div>
        </div>

        {/* Correo sin verificar: se puede usar la app, pero no canjear. */}
        {profile && !profile.correo_verificado && (
          <div className="mb-5 px-5">
            <div className="flex flex-col gap-3 rounded-2xl p-4" style={{ background: alpha('var(--pb-gold)', 8), border: `1px solid ${alpha('var(--pb-gold)', 30)}` }}>
              <div className="flex items-start gap-3">
                <Icon className="mt-0.5 text-2xl" name="warning" />
                <div>
                  <p className="text-sm font-bold text-ink">Tu correo aún no está verificado</p>
                  <p className="mt-0.5 text-xs leading-relaxed text-ink-60">Verifícalo con el código que te enviamos para poder canjear recompensas.</p>
                </div>
              </div>
              <GlowButton className="w-full tracking-widest" onClick={verifyEmail} small>
                VERIFICAR CORREO
              </GlowButton>
            </div>
          </div>
        )}

        <div className="flex flex-col gap-3 px-5">
          {message && <Notice tone="success">{message}</Notice>}
          {error && <Notice tone="error">{error}</Notice>}
        </div>

        <div className="mt-2 px-5">
          <div className="flex flex-col gap-2">
            {menu.map((item) => (
              <div key={item.label}>
                <button className="pb-soft flex w-full items-center gap-3 rounded-xl px-4 py-3.5 text-left transition-all active:scale-[0.98]" onClick={item.action} type="button">
                  <Icon className="w-7 text-xl" name={item.icon} />
                  <span className="flex-1 text-sm font-semibold text-ink">{item.label}</span>
                  <span className={`transition-transform ${item.open ? 'rotate-90' : ''}`}>
                    <ChevronRight size={14} />
                  </span>
                </button>

                {item.open && panel === 'data' && (
                  <form className="pb-card mt-2 flex flex-col gap-4 rounded-2xl p-4" noValidate onSubmit={saveData}>
                    <InputField error={dataErrors.nombre} label="Nombre" onChange={(e) => setNombre(e.target.value)} value={nombre} />
                    <InputField autoComplete="email" error={dataErrors.correo} label="Correo" onChange={(e) => setCorreo(e.target.value)} type="email" value={correo} />
                    {/* Solo al cambiar el correo: asi una sesion abierta no basta para quedarse con la cuenta. */}
                    {emailChanged && (
                      <InputField
                        autoComplete="current-password"
                        error={dataErrors.password_actual}
                        hint={<p className="text-xs text-ink-40">Para cambiar tu correo confirma que eres tú. Se cerrarán tus otras sesiones.</p>}
                        id="profile-email-password"
                        label="Contraseña actual"
                        onChange={(e) => {
                          setEmailPassword(e.target.value)
                          if (e.target.value !== '') setDataErrors((current) => ({ ...current, password_actual: undefined }))
                        }}
                        type="password"
                        value={emailPassword}
                      />
                    )}
                    <GlowButton className="w-full tracking-widest" small tone="green" type="submit">
                      GUARDAR DATOS
                    </GlowButton>
                  </form>
                )}

                {item.open && panel === 'password' && (
                  <form className="pb-card mt-2 flex flex-col gap-4 rounded-2xl p-4" noValidate onSubmit={savePassword}>
                    <InputField autoComplete="current-password" label="Contraseña actual" onChange={(e) => setPasswordActual(e.target.value)} type="password" value={passwordActual} />
                    <InputField
                      autoComplete="new-password"
                      error={passwordError}
                      hint={<PasswordRequirements value={password} />}
                      id="profile-password"
                      label="Nueva contraseña"
                      onChange={(e) => {
                        setPassword(e.target.value)
                        if (meetsAllRequirements(e.target.value)) setPasswordError('')
                      }}
                      placeholder="Crea una contraseña segura"
                      type="password"
                      valid={meetsAllRequirements(password)}
                      value={password}
                    />
                    <InputField
                      autoComplete="new-password"
                      label="Confirmar contraseña"
                      onChange={(e) => setPasswordConfirmation(e.target.value)}
                      placeholder="Repite la nueva contraseña"
                      type="password"
                      value={passwordConfirmation}
                    />
                    <GlowButton className="w-full tracking-widest" small tone="green" type="submit">
                      CAMBIAR CONTRASEÑA
                    </GlowButton>
                  </form>
                )}
              </div>
            ))}

            {/* Tema claro u oscuro: se guarda en este telefono. */}
            <ThemeSelector className="mt-2" />

            <button
              className="mt-2 flex items-center gap-3 rounded-xl px-4 py-3.5 text-left transition-all active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-60"
              disabled={closing}
              onClick={() => void logout()}
              style={{ background: 'rgba(239,68,68,0.07)', border: '1px solid rgba(239,68,68,0.2)' }}
              type="button"
            >
              <Icon className="w-7 text-xl" name="logout" />
              <span className="flex-1 text-sm font-bold text-red-hi">{closing ? 'Cerrando sesión...' : 'Cerrar sesión'}</span>
            </button>

            {/* Discreto y al final: es definitivo, y el dialogo lo explica antes de pedir la contraseña. */}
            <button className="mt-3 min-h-11 self-center px-4 text-sm font-semibold text-ink-40 underline underline-offset-4" onClick={() => setDeleteStep(1)} type="button">
              Eliminar mi cuenta
            </button>
          </div>
        </div>
      </div>

      <Dialog
        busy={deleting}
        focusKey={deleteStep}
        footer={
          deleteStep === 2 ? (
            <>
              <Button disabled={deleting} onClick={() => setDeleteStep(1)} size="sm" variant="ghost">
                ATRÁS
              </Button>
              <Button disabled={deleting || deletePassword === ''} onClick={() => void deleteAccount()} size="sm" variant="danger">
                {deleting ? 'ELIMINANDO...' : 'ELIMINAR DEFINITIVAMENTE'}
              </Button>
            </>
          ) : (
            <>
              <Button onClick={closeDelete} size="sm" variant="ghost">
                CANCELAR
              </Button>
              <Button
                onClick={() => {
                  setDeleteError('')
                  setDeleteStep(2)
                }}
                size="sm"
                variant="danger"
              >
                CONTINUAR
              </Button>
            </>
          )
        }
        onClose={closeDelete}
        open={deleteStep > 0}
        title="Eliminar mi cuenta"
        tone="danger"
      >
        {deleteStep === 1 && (
          <>
            <p>
              Tu cuenta se elimina en el momento. <strong className="text-red-hi">No se puede deshacer.</strong>
            </p>
            <p className="font-display text-xs font-bold uppercase tracking-widest text-red-hi">Qué se borra</p>
            <ul className="flex list-disc flex-col gap-1.5 pl-5 marker:text-ink-30">
              <li>Tu nombre, tu correo, tu contraseña y tu foto.</li>
              <li>Tus puntos, tu nivel, tus insignias y tu isla.</li>
              <li>Tus avisos y tus sesiones en todos tus dispositivos.</li>
              <li>
                Los canjes que aún no te entregan se cancelan.
                {undelivered > 0 && <strong className="text-ink"> Tienes {undelivered === 1 ? '1 canje sin recoger' : `${undelivered} canjes sin recoger`}.</strong>}
              </li>
            </ul>
            <p className="font-display text-xs font-bold uppercase tracking-widest text-ink-50">Qué se conserva</p>
            <p>El historial de puntos y canjes de los negocios, ya sin tu nombre ni tu correo: ahí aparece como «Cuenta eliminada».</p>
            <p className="text-ink-50">Después podrás crear una cuenta nueva con el mismo correo, pero empezará de cero.</p>
          </>
        )}

        {deleteStep === 2 && (
          <>
            <p>Para confirmar que eres tú y eliminar tu cuenta, escribe tu contraseña.</p>
            <InputField
              autoComplete="current-password"
              data-autofocus
              error={deleteError}
              label="Contraseña"
              onChange={(e) => {
                setDeletePassword(e.target.value)
                if (e.target.value !== '') setDeleteError('')
              }}
              onKeyDown={(e) => {
                if (e.key === 'Enter' && !deleting) void deleteAccount()
              }}
              type="password"
              value={deletePassword}
            />
          </>
        )}
      </Dialog>
    </Page>
  )
}
