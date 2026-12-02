// "Verificación en dos pasos" en Mi cuenta: la propia cuenta cambia de telefono o pide codigos de respaldo nuevos,
// sin depender del administrador general. Las dos acciones piden la contraseña actual y un codigo (de la app o de
// respaldo, si perdio el telefono): una sesion abierta sola no basta.
import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { ApiError } from '@shared/api'
import { Button, InputField, Notice, formatDate } from '@shared/ui'
import { apiGet, apiPost } from '../lib/api'
import { AuthenticatorKey, CopyCodesButton, RecoveryCodeList } from './TwoFactorSetup'
import type { AuthenticatorSetup } from './TwoFactorSetup'

type Status = {
  activa: boolean
  activada_en: string | null
  codigos_respaldo_restantes: number
}

type Action = 'telefono' | 'codigos'

type Step =
  | { kind: 'idle' }
  // Contraseña y codigo antes de la accion elegida.
  | { kind: 'verify'; action: Action }
  // Cambiar de telefono: la clave nueva y el primer codigo del telefono nuevo.
  | { kind: 'scan'; setup: AuthenticatorSetup }
  // Codigos de respaldo nuevos (solo se muestran esta vez).
  | { kind: 'codes'; codes: string[]; message: string }

type Errors = { password?: string; code?: string; general?: string }

const messageOf = (err: unknown, fallback: string) => (err instanceof Error && err.message ? err.message : fallback)

export function TwoFactorAccount() {
  const [status, setStatus] = useState<Status | null>(null)
  const [step, setStep] = useState<Step>({ kind: 'idle' })
  const [password, setPassword] = useState('')
  const [code, setCode] = useState('')
  const [useRecovery, setUseRecovery] = useState(false)
  const [newCode, setNewCode] = useState('')
  const [errors, setErrors] = useState<Errors>({})
  const [saving, setSaving] = useState(false)

  function loadStatus() {
    apiGet<Status>('/auth/two-factor')
      .then((response) => setStatus(response.data))
      .catch(() => setStatus(null))
  }

  useEffect(loadStatus, [])

  function start(action: Action) {
    setPassword('')
    setCode('')
    setUseRecovery(false)
    setNewCode('')
    setErrors({})
    setStep({ kind: 'verify', action })
  }

  function cancel() {
    setPassword('')
    setCode('')
    setNewCode('')
    setErrors({})
    setStep({ kind: 'idle' })
  }

  async function onVerify(event: FormEvent) {
    event.preventDefault()
    if (step.kind !== 'verify') return

    const found: Errors = {}
    if (password === '') found.password = 'Escribe tu contraseña actual.'
    if (useRecovery ? code.trim() === '' : code.length !== 6) {
      found.code = useRecovery ? 'Escribe uno de tus códigos de respaldo.' : 'Escribe el código de 6 dígitos de tu app de autenticación.'
    }
    setErrors(found)
    if (Object.keys(found).length > 0) return

    setSaving(true)
    const body = { password_actual: password, ...(useRecovery ? { codigo_respaldo: code } : { codigo: code }) }

    try {
      if (step.action === 'codigos') {
        const response = await apiPost<{ codigos_respaldo: string[] }>('/auth/two-factor/recovery-codes', body)
        setStep({ kind: 'codes', codes: response.data.codigos_respaldo, message: 'Estos son tus códigos de respaldo nuevos. Los anteriores ya no sirven.' })
        loadStatus()
      } else {
        const response = await apiPost<AuthenticatorSetup>('/auth/two-factor/change', body)
        setNewCode('')
        setStep({ kind: 'scan', setup: response.data })
      }
      setPassword('')
      setCode('')
    } catch (err) {
      if (err instanceof ApiError && (err.fields.password_actual || err.fields.codigo || err.fields.codigo_respaldo)) {
        setErrors({ password: err.fields.password_actual, code: err.fields.codigo ?? err.fields.codigo_respaldo })
      } else {
        setErrors({ general: messageOf(err, 'No se pudo comprobar. Inténtalo de nuevo.') })
      }
    } finally {
      setSaving(false)
    }
  }

  async function onConfirmChange(event: FormEvent) {
    event.preventDefault()

    if (newCode.length !== 6) {
      setErrors({ code: 'Escribe el código de 6 dígitos que muestra la app en tu teléfono nuevo.' })
      return
    }

    setErrors({})
    setSaving(true)

    try {
      const response = await apiPost<{ codigos_respaldo: string[] }>('/auth/two-factor/change/confirm', { codigo: newCode })
      setStep({
        kind: 'codes',
        codes: response.data.codigos_respaldo,
        message: 'Listo: desde ahora entras con el código de tu teléfono nuevo y se cerraron tus otras sesiones. Estos son tus códigos de respaldo nuevos; los anteriores ya no sirven.',
      })
      loadStatus()
    } catch (err) {
      setErrors({ code: err instanceof ApiError && err.fields.codigo ? err.fields.codigo : messageOf(err, 'No se pudo confirmar. Inténtalo de nuevo.') })
    } finally {
      setSaving(false)
    }
  }

  if (step.kind === 'codes') {
    return (
      <div className="pb-card flex flex-col gap-3 rounded-2xl p-5">
        <Notice tone="success">{step.message}</Notice>
        <p className="text-sm text-ink-60">Solo se muestran esta vez. Guárdalos en un lugar seguro, fuera de tu teléfono. Cada uno sirve una sola vez.</p>
        <RecoveryCodeList codes={step.codes} />
        <CopyCodesButton codes={step.codes} />
        <Button className="w-full tracking-widest" onClick={cancel}>
          YA LOS GUARDÉ
        </Button>
      </div>
    )
  }

  if (step.kind === 'scan') {
    return (
      <form className="pb-card flex flex-col gap-4 rounded-2xl p-5" noValidate onSubmit={onConfirmChange}>
        <p className="text-sm font-semibold text-ink">1. En la app de tu teléfono nuevo, agrega una cuenta y escanea este código.</p>
        <AuthenticatorKey setup={step.setup} />
        <p className="text-sm font-semibold text-ink">2. Escribe el código de 6 dígitos que muestra el teléfono nuevo.</p>
        <InputField
          autoComplete="one-time-code"
          disabled={saving}
          error={errors.code}
          id="two-factor-change-code"
          inputMode="numeric"
          label="Código del teléfono nuevo"
          maxLength={6}
          onChange={(e) => setNewCode(e.target.value.replace(/\D/g, '').slice(0, 6))}
          value={newCode}
        />
        <p className="text-xs text-ink-40">Hasta que lo confirmes sigues entrando con tu teléfono de siempre. La clave nueva vence en 15 minutos.</p>
        <div className="flex flex-col gap-2">
          <Button className="w-full tracking-widest" disabled={saving} type="submit">
            {saving ? 'CONFIRMANDO...' : 'CONFIRMAR'}
          </Button>
          <Button className="w-full" disabled={saving} onClick={cancel} size="sm" variant="ghost">
            CANCELAR
          </Button>
        </div>
      </form>
    )
  }

  if (step.kind === 'verify') {
    return (
      <form className="pb-card flex flex-col gap-3 rounded-2xl p-5" noValidate onSubmit={onVerify}>
        <p className="text-sm font-semibold text-ink">{step.action === 'telefono' ? 'Cambiar de teléfono' : 'Códigos de respaldo nuevos'}</p>
        <p className="text-xs text-ink-50">Para confirmar que eres tú, escribe tu contraseña y un código.</p>
        <InputField
          autoComplete="current-password"
          disabled={saving}
          error={errors.password}
          id="two-factor-password"
          label="Contraseña actual"
          onChange={(e) => setPassword(e.target.value)}
          type="password"
          value={password}
        />
        {useRecovery ? (
          <InputField
            autoComplete="off"
            disabled={saving}
            error={errors.code}
            id="two-factor-recovery"
            label="Código de respaldo"
            maxLength={20}
            onChange={(e) => setCode(e.target.value)}
            placeholder="XXXX-XXXX"
            value={code}
          />
        ) : (
          <InputField
            autoComplete="one-time-code"
            disabled={saving}
            error={errors.code}
            id="two-factor-current-code"
            inputMode="numeric"
            label="Código de tu app de autenticación"
            maxLength={6}
            onChange={(e) => setCode(e.target.value.replace(/\D/g, '').slice(0, 6))}
            value={code}
          />
        )}
        <button
          className="self-start text-xs font-semibold underline"
          disabled={saving}
          onClick={() => {
            setUseRecovery((current) => !current)
            setCode('')
            setErrors((current) => ({ ...current, code: undefined }))
          }}
          style={{ color: 'var(--pb-gold-ink)' }}
          type="button"
        >
          {useRecovery ? 'Usar el código de la app' : '¿Perdiste el teléfono? Usa un código de respaldo'}
        </button>
        {errors.general && <Notice tone="error">{errors.general}</Notice>}
        <div className="flex flex-col gap-2">
          <Button className="w-full tracking-widest" disabled={saving} type="submit">
            {saving ? 'COMPROBANDO...' : 'CONTINUAR'}
          </Button>
          <Button className="w-full" disabled={saving} onClick={cancel} size="sm" variant="ghost">
            CANCELAR
          </Button>
        </div>
      </form>
    )
  }

  return (
    <div className="pb-card flex flex-col gap-3 rounded-2xl p-5">
      {status?.activa && (
        <p className="text-sm text-ink-60">
          Activa desde el {formatDate(status.activada_en)}.{' '}
          {status.codigos_respaldo_restantes === 1 ? 'Te queda 1 código de respaldo.' : `Te quedan ${status.codigos_respaldo_restantes} códigos de respaldo.`}
        </p>
      )}
      <p className="text-xs text-ink-40">
        Si cambias de teléfono, agrega aquí la cuenta en el nuevo. Si gastaste o perdiste tus códigos de respaldo, genera otros.
      </p>
      <div className="grid gap-2 md:grid-cols-2">
        <Button className="w-full" onClick={() => start('telefono')} size="sm" variant="ghost">
          CAMBIAR DE TELÉFONO
        </Button>
        <Button className="w-full" onClick={() => start('codigos')} size="sm" variant="ghost">
          CÓDIGOS DE RESPALDO NUEVOS
        </Button>
      </div>
    </div>
  )
}
