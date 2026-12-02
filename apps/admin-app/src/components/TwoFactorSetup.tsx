// Verificacion en dos pasos, obligatoria para el administrador general. La primera vez que entra la configura aqui:
// agrega la cuenta en su app de autenticacion (codigo QR o clave), escribe el primer codigo y guarda sus codigos
// de respaldo. Despues, cada inicio de sesion pide el codigo de la app (LoginPage).
import { useEffect, useRef, useState } from 'react'
import type { FormEvent } from 'react'
import { ApiError } from '@shared/api'
import { Button, ChipButton, Icon, InputField, LoadingState, Notice } from '@shared/ui'
import { apiPost } from '../lib/api'
import type { PanelLogin } from '../lib/auth'

export type AuthenticatorSetup = {
  secreto: string
  // otpauth://... : en el telefono abre la app de autenticacion con la cuenta lista para agregar.
  uri: string
  // Codigo QR (imagen SVG) con esa misma direccion.
  qr: string
}

type Activated = PanelLogin & { codigos_respaldo: string[] }

const SCREEN_BACKGROUND = 'linear-gradient(180deg, var(--pb-bg) 0%, var(--pb-bg-deep) 100%)'

const messageOf = (err: unknown, fallback: string) => (err instanceof Error && err.message ? err.message : fallback)

// La clave en grupos de 4 se copia a mano con menos errores.
const grouped = (secret: string) => secret.match(/.{1,4}/g)?.join(' ') ?? secret

// Codigo QR, la clave para escribirla a mano y el enlace para agregarla desde el mismo telefono.
export function AuthenticatorKey({ setup }: { setup: AuthenticatorSetup }) {
  return (
    <>
      <img alt="Código QR para agregar Pase de Batalla a tu app de autenticación" className="mx-auto h-48 w-48 rounded-xl" src={setup.qr} />
      <div className="flex flex-col gap-1.5">
        <p className="text-xs text-ink-50">¿No puedes escanearlo? Escribe esta clave en la app:</p>
        <p className="select-all break-all rounded-xl px-3 py-2 text-center font-mono text-sm tracking-wider text-ink" style={{ background: 'var(--pb-veil-5)' }}>
          {grouped(setup.secreto)}
        </p>
        <a className="text-center text-xs font-semibold underline" href={setup.uri} style={{ color: 'var(--pb-gold-ink)' }}>
          ¿Estás en el teléfono? Agrégala directo en la app
        </a>
      </div>
    </>
  )
}

// Los codigos de respaldo recien generados.
export function RecoveryCodeList({ codes }: { codes: string[] }) {
  return (
    <ul aria-label="Códigos de respaldo" className="pb-card grid grid-cols-2 gap-x-4 gap-y-2 rounded-2xl p-5">
      {codes.map((code) => (
        <li className="select-all text-center font-mono text-base tracking-widest text-ink" key={code}>
          {code}
        </li>
      ))}
    </ul>
  )
}

// Copia los codigos al portapapeles, que solo existe en https o en localhost (si no, no se muestra).
export function CopyCodesButton({ codes }: { codes: string[] }) {
  const [copied, setCopied] = useState(false)

  if (typeof navigator === 'undefined' || navigator.clipboard === undefined) return null

  function copy() {
    navigator.clipboard
      .writeText(codes.join('\n'))
      .then(() => setCopied(true))
      .catch(() => setCopied(false))
  }

  return (
    <Button className="w-full" onClick={copy} size="sm" variant="ghost">
      {copied ? 'CÓDIGOS COPIADOS' : 'COPIAR CÓDIGOS'}
    </Button>
  )
}

type SetupProps = {
  // La API ya la activo: entrega la sesion nueva (las anteriores se cerraron) y los codigos de respaldo.
  onActivated: (login: PanelLogin, recoveryCodes: string[]) => void
  onSalir: () => void
}

export function TwoFactorSetup({ onActivated, onSalir }: SetupProps) {
  const [setup, setSetup] = useState<AuthenticatorSetup | null>(null)
  const [loadError, setLoadError] = useState('')
  const [codigo, setCodigo] = useState('')
  const [error, setError] = useState('')
  const [saving, setSaving] = useState(false)
  // Cada clave que se pide reemplaza a la anterior: se pide una sola vez al abrir la pantalla.
  const requested = useRef(false)

  function requestKey() {
    setLoadError('')
    apiPost<AuthenticatorSetup>('/auth/two-factor/setup', {})
      .then((response) => setSetup(response.data))
      .catch((err) => setLoadError(messageOf(err, 'No se pudo generar la clave. Revisa tu conexión e inténtalo de nuevo.')))
  }

  useEffect(() => {
    if (requested.current) return
    requested.current = true
    requestKey()
  }, [])

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setError('')

    if (codigo.length !== 6) {
      setError('Escribe el código de 6 dígitos de tu app de autenticación.')
      document.getElementById('two-factor-setup-code')?.focus()
      return
    }

    setSaving(true)
    try {
      const response = await apiPost<Activated>('/auth/two-factor/confirm', { codigo })
      onActivated(response.data, response.data.codigos_respaldo)
    } catch (err) {
      setError(err instanceof ApiError && err.fields.codigo ? err.fields.codigo : messageOf(err, 'No se pudo activar. Inténtalo de nuevo.'))
      setSaving(false)
    }
  }

  return (
    <div className="flex flex-1 flex-col justify-center" style={{ background: SCREEN_BACKGROUND }}>
      <form className="mx-auto flex w-full max-w-md flex-col gap-6 px-6 py-10" noValidate onSubmit={onSubmit}>
        <div className="flex flex-col items-center gap-2 text-center">
          <Icon className="text-5xl" name="lock" />
          <h1 className="font-display text-2xl font-bold tracking-wider text-ink">VERIFICACIÓN EN DOS PASOS</h1>
          <p className="text-sm leading-relaxed text-ink-60">
            Para proteger el panel, cada vez que inicies sesión te pediremos, además de tu contraseña, un código de una app de autenticación en tu
            teléfono (por ejemplo, Google Authenticator o Microsoft Authenticator).
          </p>
        </div>

        <div className="pb-card flex flex-col gap-4 rounded-2xl p-5">
          <p className="text-sm font-semibold text-ink">1. En la app, agrega una cuenta y escanea este código.</p>
          {setup ? (
            <AuthenticatorKey setup={setup} />
          ) : loadError ? (
            <div className="flex flex-col items-start gap-2">
              <Notice tone="error">{loadError}</Notice>
              <ChipButton onClick={requestKey}>Reintentar</ChipButton>
            </div>
          ) : (
            <LoadingState text="Generando la clave..." />
          )}

          <p className="text-sm font-semibold text-ink">2. Escribe el código de 6 dígitos que muestra la app.</p>
          <InputField
            autoComplete="one-time-code"
            disabled={!setup || saving}
            error={error || undefined}
            id="two-factor-setup-code"
            inputMode="numeric"
            label="Código"
            maxLength={6}
            onChange={(e) => setCodigo(e.target.value.replace(/\D/g, '').slice(0, 6))}
            value={codigo}
          />
        </div>

        <div className="flex flex-col gap-2">
          <Button className="w-full tracking-widest" disabled={!setup || saving} type="submit">
            {saving ? 'ACTIVANDO...' : 'ACTIVAR'}
          </Button>
          <Button className="w-full" disabled={saving} onClick={onSalir} size="sm" variant="ghost">
            CERRAR SESIÓN
          </Button>
        </div>
      </form>
    </div>
  )
}

// Se muestran una sola vez, justo despues de activar la verificacion en dos pasos.
export function RecoveryCodes({ codes, onContinue }: { codes: string[]; onContinue: () => void }) {
  return (
    <div className="flex flex-1 flex-col justify-center" style={{ background: SCREEN_BACKGROUND }}>
      <div className="mx-auto flex w-full max-w-md flex-col gap-6 px-6 py-10">
        <div className="flex flex-col items-center gap-2 text-center">
          <Icon className="text-5xl" name="key" />
          <h1 className="font-display text-2xl font-bold tracking-wider text-ink">CÓDIGOS DE RESPALDO</h1>
          <p className="text-sm leading-relaxed text-ink-60">
            La verificación en dos pasos quedó activa. Si pierdes tu teléfono, puedes entrar con uno de estos códigos en lugar del de la app. Cada uno
            sirve una sola vez.
          </p>
        </div>

        <Notice tone="info">Solo se muestran esta vez. Guárdalos en un lugar seguro, fuera de tu teléfono.</Notice>

        <RecoveryCodeList codes={codes} />

        <div className="flex flex-col gap-2">
          <CopyCodesButton codes={codes} />
          <Button className="w-full tracking-widest" onClick={onContinue}>
            YA LOS GUARDÉ
          </Button>
        </div>
      </div>
    </div>
  )
}
