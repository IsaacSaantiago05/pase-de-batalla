import { useState } from 'react'
import type { FormEvent } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { AccessAppeal, accessBlockFrom } from '@shared/AccessAppeal'
import type { AccessBlock } from '@shared/AccessAppeal'
import { ApiError } from '@shared/api'
import { sendWithCaptchaIfAsked } from '@shared/captcha'
import type { CaptchaChallenge } from '@shared/captcha'
import { Button, Icon, InputField, Notice } from '@shared/ui'
import { apiGet, apiPost, clearLoginNotice, readLoginNotice } from '../lib/api'
import { APP_NAME, sessionFrom, setAdminSession } from '../lib/auth'
import type { PanelLogin } from '../lib/auth'

// Con la verificacion en dos pasos activa, la contraseña no da sesion: da el desafio que se manda junto con el codigo.
type Challenge = { desafio: string; vence_en: number }

type LoginResponse = Partial<PanelLogin> & { dos_factores?: Challenge }

// Reto del captcha que el servidor pide tras varios intentos fallidos (se resuelve solo, ver @shared/captcha).
const loadCaptcha = () => apiGet<CaptchaChallenge>('/auth/captcha').then((response) => response.data)

export function LoginPage() {
  const navigate = useNavigate()
  const [correo, setCorreo] = useState('admin@pasedebatalla.local')
  const [password, setPassword] = useState('AdminDev1234')
  const [error, setError] = useState('')
  const [sending, setSending] = useState(false)
  // Motivo por el que se cerro la sesion anterior (vencio, o el negocio fue suspendido), si lo hay.
  // Se queda hasta que se intenta entrar de nuevo, aunque la pagina se recargue.
  const [notice, setNotice] = useState(readLoginNotice)
  // La cuenta no puede entrar porque esta desactivada o su negocio suspendido: si puede apelar y en que va su
  // apelacion. Vale para el correo y la contraseña con los que se intento entrar: se quita en cuanto cambian.
  const [block, setBlock] = useState<AccessBlock | null>(null)
  // Segundo paso: la contraseña fue correcta y falta el codigo de la app de autenticacion (o uno de respaldo).
  const [challenge, setChallenge] = useState<Challenge | null>(null)
  const [codigo, setCodigo] = useState('')
  const [useRecoveryCode, setUseRecoveryCode] = useState(false)
  const [codeError, setCodeError] = useState('')

  // Quien apela no tiene sesion: se identifica con el correo y la contraseña que acaba de escribir.
  async function sendAppeal(mensaje: string) {
    const response = await sendWithCaptchaIfAsked(
      (captcha) => apiPost<{ bloqueo: AccessBlock | null }>('/auth/appeals', { correo, password, mensaje, captcha }),
      loadCaptcha,
    )
    setBlock(response.data.bloqueo)
    return response.message
  }

  function enter(login: PanelLogin) {
    setAdminSession(sessionFrom(login))
    navigate('/dashboard')
  }

  // Cuenta desactivada o negocio suspendido: la API dice ademas si se puede apelar.
  function showFailure(err: unknown) {
    setError(err instanceof Error ? err.message : 'No fue posible iniciar sesión')
    setBlock(accessBlockFrom(err))
  }

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setError('')
    setNotice('')
    setBlock(null)
    clearLoginNotice()
    setSending(true)

    try {
      // `app` le dice al servidor que se entra desde el panel: una cuenta de cliente se rechaza.
      // Tras varios intentos fallidos el servidor pide ademas el captcha: se resuelve solo y se reintenta.
      const response = await sendWithCaptchaIfAsked(
        (captcha) => apiPost<LoginResponse>('/auth/login', { correo, password, app: APP_NAME, captcha }),
        loadCaptcha,
      )
      const { dos_factores: nextChallenge, user, token } = response.data

      if (nextChallenge) {
        setChallenge(nextChallenge)
        setCodigo('')
        setCodeError('')
        setUseRecoveryCode(false)
      } else if (user && token) {
        enter({ user, token })
      }
    } catch (err) {
      showFailure(err)
    } finally {
      setSending(false)
    }
  }

  async function onSubmitCode(event: FormEvent) {
    event.preventDefault()
    if (!challenge) return
    setError('')
    setCodeError('')

    const value = codigo.trim()
    if (!useRecoveryCode && value.length !== 6) {
      setCodeError('Escribe el código de 6 dígitos de tu app de autenticación.')
      return
    }
    if (useRecoveryCode && value === '') {
      setCodeError('Escribe uno de tus códigos de respaldo.')
      return
    }

    setSending(true)
    try {
      const response = await apiPost<PanelLogin>(
        '/auth/two-factor/login',
        useRecoveryCode ? { desafio: challenge.desafio, codigo_respaldo: value } : { desafio: challenge.desafio, codigo: value },
      )
      enter(response.data)
    } catch (err) {
      const fields = err instanceof ApiError ? err.fields : {}
      if (fields.codigo || fields.codigo_respaldo) {
        setCodeError(fields.codigo ?? fields.codigo_respaldo)
      } else {
        // Paso demasiado tiempo, o la cuenta se bloqueo mientras tanto: de vuelta al correo y la contraseña.
        setChallenge(null)
        showFailure(err)
      }
    } finally {
      setSending(false)
    }
  }

  if (challenge) {
    return (
      <div className="flex flex-1 flex-col justify-center" style={{ background: 'linear-gradient(180deg, var(--pb-bg-business) 0%, var(--pb-bg) 100%)' }}>
        <form className="mx-auto flex w-full max-w-md flex-col gap-6 px-6 py-10" noValidate onSubmit={onSubmitCode}>
          <div className="flex flex-col items-center gap-2 text-center">
            <Icon className="text-5xl" name="lock" />
            <h1 className="font-display text-2xl font-bold tracking-wider text-ink">VERIFICACIÓN EN DOS PASOS</h1>
            <p className="text-sm leading-relaxed text-ink-60">
              {useRecoveryCode
                ? 'Escribe uno de los códigos de respaldo que guardaste al activar la verificación en dos pasos. Cada uno sirve una sola vez.'
                : 'Abre tu app de autenticación y escribe el código de 6 dígitos de Pase de Batalla.'}
            </p>
          </div>

          {useRecoveryCode ? (
            <InputField
              autoCapitalize="characters"
              autoComplete="off"
              autoFocus
              error={codeError || undefined}
              id="two-factor-recovery-code"
              key="recovery"
              label="Código de respaldo"
              maxLength={12}
              onChange={(e) => setCodigo(e.target.value)}
              placeholder="XXXX-XXXX"
              value={codigo}
            />
          ) : (
            <InputField
              autoComplete="one-time-code"
              autoFocus
              error={codeError || undefined}
              id="two-factor-code"
              inputMode="numeric"
              key="code"
              label="Código"
              maxLength={6}
              onChange={(e) => setCodigo(e.target.value.replace(/\D/g, '').slice(0, 6))}
              value={codigo}
            />
          )}

          <button
            className="self-center text-sm font-semibold underline"
            onClick={() => {
              setUseRecoveryCode((current) => !current)
              setCodigo('')
              setCodeError('')
            }}
            style={{ color: 'var(--pb-gold-ink)' }}
            type="button"
          >
            {useRecoveryCode ? 'Usar el código de la app' : 'Usar un código de respaldo'}
          </button>

          {useRecoveryCode && (
            <p className="text-center text-xs leading-relaxed text-ink-50">
              Si perdiste tu teléfono y tus códigos de respaldo, pide a otro administrador general que quite tu verificación en dos pasos, o quítala
              desde el servidor con el comando dos-factores:quitar.
            </p>
          )}

          <div className="flex flex-col gap-2">
            <Button className="w-full tracking-widest" disabled={sending} type="submit">
              {sending ? 'VERIFICANDO...' : 'VERIFICAR'}
            </Button>
            <Button
              className="w-full"
              disabled={sending}
              onClick={() => {
                setChallenge(null)
                setCodeError('')
              }}
              size="sm"
              variant="ghost"
            >
              VOLVER
            </Button>
          </div>
        </form>
      </div>
    )
  }

  return (
    <div className="flex flex-1 flex-col justify-center" style={{ background: 'linear-gradient(180deg, var(--pb-bg-business) 0%, var(--pb-bg) 100%)' }}>
      <form className="mx-auto flex w-full max-w-md flex-col gap-8 px-6 py-10" onSubmit={onSubmit}>
        <div className="flex flex-col items-center gap-2">
          <div className="flex h-16 w-16 items-center justify-center rounded-2xl text-4xl" style={{ background: 'rgba(245,158,11,0.15)', border: '1px solid rgba(245,158,11,0.3)' }}>
            <Icon name="business" />
          </div>
          <p className="font-display text-xs uppercase tracking-widest text-ink-40">Pase de Batalla</p>
          <h1 className="font-display text-3xl font-bold tracking-widest text-yellow">ADMINISTRACIÓN</h1>
          <p className="text-sm text-ink-40">Acceso para negocios y administración general</p>
        </div>

        <div className="flex flex-col gap-4">
          <InputField
            autoComplete="email"
            label="Correo electrónico"
            onChange={(e) => {
              setCorreo(e.target.value)
              setBlock(null)
            }}
            type="email"
            value={correo}
          />
          <InputField
            autoComplete="current-password"
            label="Contraseña"
            onChange={(e) => {
              setPassword(e.target.value)
              setBlock(null)
            }}
            type="password"
            value={password}
          />
        </div>

        {notice && !error && <Notice tone="info">{notice}</Notice>}
        {error && <Notice tone="error">{error}</Notice>}
        {block && <AccessAppeal block={block} onSend={sendAppeal} />}

        <Button className="w-full tracking-widest" disabled={sending} type="submit">
          {sending ? 'ENTRANDO...' : 'INICIAR SESIÓN'}
        </Button>

        <p className="text-center text-xs text-ink-50">
          Al usar el panel aceptas los{' '}
          <Link className="font-semibold underline" style={{ color: 'var(--pb-gold-ink)' }} to="/terms">
            Términos y Condiciones
          </Link>{' '}
          y el{' '}
          <Link className="font-semibold underline" style={{ color: 'var(--pb-gold-ink)' }} to="/privacy">
            Aviso de Privacidad
          </Link>
          .
        </p>
      </form>
    </div>
  )
}
