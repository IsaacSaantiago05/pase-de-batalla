import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { Button, GlowButton, Icon, InputField, LoadingState, Notice, ScreenHeader } from '@shared/ui'
import { Page, useGoBack } from '../components/AppLayout'
import { ApiError, apiGet, apiPost } from '../lib/api'

// De donde se llega: recien creada la cuenta (el codigo ya salio, o no pudo salir), o desde Perfil o una
// recompensa. `volver` es a donde regresar al terminar.
export type VerifyEmailState = { codigoEnviado?: boolean; volver?: string }

type Account = { correo: string; correo_verificado: boolean }

type CodeSent = { correo_verificado: boolean; reenviar_en?: number }

const CODE_LENGTH = 6
const CODE_ERROR = 'Escribe el código de 6 dígitos que te enviamos.'

// Verificar el correo de la cuenta con el codigo de 6 digitos que llega por correo. Se puede dejar para
// despues: sin verificar solo queda bloqueado canjear recompensas.
export function VerifyEmailPage() {
  const navigate = useNavigate()
  const location = useLocation()
  const state = (location.state as VerifyEmailState | null) ?? {}
  const destination = state.volver ?? '/home'
  const goBack = useGoBack(destination)
  // Salir de la pantalla (atras, "Ahora no" o al terminar): si se llego desde Perfil o una recompensa se vuelve
  // ahi; recien creada la cuenta se entra a la app, sin regresar al formulario de registro.
  const leave = () => (state.volver ? goBack() : navigate(destination, { replace: true }))

  const [account, setAccount] = useState<Account | null>(null)
  const [verified, setVerified] = useState(false)
  const [code, setCode] = useState('')
  const [codeError, setCodeError] = useState('')
  // Ya salio un codigo hacia el correo (al crear la cuenta o al pedirlo aqui).
  const [sent, setSent] = useState(state.codigoEnviado === true)
  // Segundos que faltan para poder pedir otro codigo.
  const [wait, setWait] = useState(state.codigoEnviado === true ? 60 : 0)
  const [sending, setSending] = useState(false)
  const [checking, setChecking] = useState(false)
  const [message, setMessage] = useState('')
  // Al crear la cuenta el codigo no pudo salir (fallo el servidor de correo): se avisa y se ofrece pedirlo.
  const [error, setError] = useState(state.codigoEnviado === false ? 'No pudimos enviarte el código al crear tu cuenta. Toca «Enviar código» para intentarlo de nuevo.' : '')

  useEffect(() => {
    apiGet<Account>('/auth/me')
      .then((response) => {
        setAccount(response.data)
        setVerified(response.data.correo_verificado)
      })
      .catch((err) => setError(err instanceof Error ? err.message : 'No fue posible cargar tu cuenta'))
  }, [])

  // Cuenta regresiva para "Reenviar código".
  useEffect(() => {
    if (wait <= 0) return
    const timer = window.setTimeout(() => setWait((seconds) => seconds - 1), 1000)
    return () => window.clearTimeout(timer)
  }, [wait])

  async function sendCode() {
    setMessage('')
    setError('')
    setCodeError('')
    setSending(true)

    try {
      const response = await apiPost<CodeSent>('/auth/email/code', {})

      if (response.data.correo_verificado) {
        setVerified(true)
      } else {
        setSent(true)
        setCode('')
        setWait(response.data.reenviar_en ?? 60)
        setMessage(response.message)
      }
    } catch (err) {
      // Ya habia un codigo reciente: el servidor dice cuanto falta para pedir otro.
      const seconds = err instanceof ApiError ? (err.data as { reenviar_en?: number } | null)?.reenviar_en : undefined
      if (seconds) {
        setSent(true)
        setWait(seconds)
      }
      setError(err instanceof Error ? err.message : 'No fue posible enviar el código')
    } finally {
      setSending(false)
    }
  }

  async function verify(event: FormEvent) {
    event.preventDefault()
    setMessage('')
    setError('')

    if (code.length !== CODE_LENGTH) {
      setCodeError(CODE_ERROR)
      document.getElementById('verify-code')?.focus()
      return
    }

    setChecking(true)

    try {
      await apiPost<Account>('/auth/email/verify', { codigo: code })
      setVerified(true)
    } catch (err) {
      // Codigo incorrecto, vencido o sin intentos: el motivo va junto al campo.
      if (err instanceof ApiError && err.fields.codigo) {
        setCodeError(err.fields.codigo)
        setCode('')
        document.getElementById('verify-code')?.focus()
      } else {
        setError(err instanceof Error ? err.message : 'No fue posible verificar el código')
      }
    } finally {
      setChecking(false)
    }
  }

  return (
    <Page>
      <ScreenHeader onBack={leave} title="VERIFICAR CORREO" />

      <div className="mx-auto flex w-full max-w-md flex-1 flex-col gap-5 px-5 pb-8">
        {!account && !error && <LoadingState />}

        {account && verified && (
          <>
            <div className="pb-card flex flex-col items-center gap-3 rounded-2xl p-6 text-center">
              <Icon className="text-6xl" name="success" />
              <p className="font-display text-xl font-bold tracking-wide text-ink">Correo verificado</p>
              <p className="text-sm text-ink-60">
                <span className="block break-all font-semibold text-ink">{account.correo}</span>{' '}
                Tu correo ya está confirmado. Puedes canjear recompensas.
              </p>
            </div>
            <GlowButton className="w-full tracking-widest" onClick={leave} tone="green">
              CONTINUAR
            </GlowButton>
          </>
        )}

        {account && !verified && (
          <>
            <div className="pb-card flex flex-col items-center gap-3 rounded-2xl p-5 text-center">
              <Icon className="text-5xl" name="shield" />
              {/* El correo va en su propio renglon: asi solo se parte cuando de verdad no cabe. */}
              <p className="text-sm leading-relaxed text-ink-60">
                {sent ? 'Te enviamos un código de 6 dígitos a' : 'Te enviaremos un código de 6 dígitos a'}{' '}
                <span className="block break-all font-semibold text-ink">{account.correo}</span>{' '}
                {sent ? 'Escríbelo aquí para confirmar que el correo es tuyo.' : 'Así confirmamos que el correo es tuyo.'}
              </p>
              <p className="text-xs text-ink-40">Sin verificar puedes ganar puntos y subir de nivel; solo no puedes canjear recompensas.</p>
            </div>

            {message && <Notice tone="success">{message}</Notice>}
            {error && <Notice tone="error">{error}</Notice>}

            {sent ? (
              <form className="flex flex-col gap-5" noValidate onSubmit={verify}>
                <InputField
                  autoComplete="one-time-code"
                  error={codeError}
                  hint={<p className="text-xs text-ink-40">Vence a los 15 minutos. Si no lo ves, revisa la carpeta de spam.</p>}
                  id="verify-code"
                  inputMode="numeric"
                  label="Código de verificación"
                  onChange={(e) => {
                    // Solo digitos, aunque se pegue con espacios o guiones. Sin `maxLength`: recortaria lo pegado
                    // antes de quitarle los espacios y el codigo quedaria incompleto.
                    const digits = e.target.value.replace(/\D/g, '').slice(0, CODE_LENGTH)
                    setCode(digits)
                    if (digits.length === CODE_LENGTH) setCodeError('')
                  }}
                  pattern="[0-9]*"
                  placeholder="000000"
                  style={{ fontFamily: 'var(--font-mono-game)', fontSize: '1.5rem', letterSpacing: '0.4em', textAlign: 'center' }}
                  value={code}
                />
                <GlowButton className="w-full tracking-widest" disabled={checking} type="submit">
                  {checking ? 'VERIFICANDO...' : 'VERIFICAR'}
                </GlowButton>
                <Button className="w-full" disabled={sending || wait > 0} onClick={() => void sendCode()} variant="ghost">
                  {sending ? 'Enviando...' : wait > 0 ? `Reenviar código (${wait} s)` : 'Reenviar código'}
                </Button>
              </form>
            ) : (
              <GlowButton className="w-full tracking-widest" disabled={sending} onClick={() => void sendCode()}>
                {sending ? 'ENVIANDO...' : 'ENVIAR CÓDIGO'}
              </GlowButton>
            )}

            <button className="min-h-11 text-center text-sm font-semibold text-ink-40" onClick={leave} type="button">
              Ahora no
            </button>
          </>
        )}

        {!account && error && <Notice tone="error">{error}</Notice>}
      </div>
    </Page>
  )
}
