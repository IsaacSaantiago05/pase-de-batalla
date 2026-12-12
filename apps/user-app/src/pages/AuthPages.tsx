import { useState } from 'react'
import type { FormEvent, ReactNode } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { AccessAppeal, accessBlockFrom } from '@shared/AccessAppeal'
import type { AccessBlock } from '@shared/AccessAppeal'
import { sendWithCaptchaIfAsked, useCaptcha } from '@shared/captcha'
import type { CaptchaChallenge } from '@shared/captcha'
import { AVISO_SIMPLIFICADO, LEGAL } from '@shared/legal'
import { CasillaTerminos, TERMINOS_SIN_ACEPTAR } from '@shared/LegalAcceptance'
import { ThemeChoice } from '@shared/ThemeSelector'
import { dual } from '@shared/colors'
import { InputField, Notice } from '@shared/ui'
import { useGoBack } from '../components/AppLayout'
import { BotonDorado, BotonOscuro, BotonVolver, CONTORNO, FONDO_RESPALDO, IconoMas, IconoUsuario, TEXTO_CON_CONTORNO } from '../components/BotonesJuego'
import { PasswordRequirements } from '@shared/PasswordRequirements'
import { ApiError, apiGet, apiPost, clearLoginNotice, readLoginNotice } from '../lib/api'
import { APP_NAME, setSession } from '../lib/auth'
import { PASSWORD_REQUIREMENTS_ERROR, meetsAllRequirements } from '@shared/password'
import type { VerifyEmailState } from './VerifyEmailPage'

type AuthResponse = {
  user: { rol: string; terminos_aceptados?: string[] }
  token: string
  // Solo al registrarse: si el codigo para verificar el correo salio.
  verificacion?: { codigo_enviado: boolean }
}

type FieldErrors = Record<string, string>

// Reto del captcha que piden el registro, "Olvide mi contraseña" y, tras varios fallos, el inicio de sesion y la
// apelacion (se resuelve solo, ver @shared/captcha).
const loadCaptcha = () => apiGet<CaptchaChallenge>('/auth/captcha').then((response) => response.data)

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

// El backend responde las validaciones en ingles; se pasan a español las mas comunes.
function toSpanish(message: string): string {
  if (/already been taken/i.test(message)) return 'Este correo ya está registrado.'
  if (/is required/i.test(message)) return 'Este campo es obligatorio.'
  if (/valid email/i.test(message)) return 'Escribe un correo válido.'
  if (/at least 8/i.test(message)) return 'Debe tener mínimo 8 caracteres.'
  if (/confirmation does not match/i.test(message)) return 'Las contraseñas no coinciden.'
  if (/uppercase and one lowercase|at least one (symbol|number)/i.test(message)) return PASSWORD_REQUIREMENTS_ERROR
  return message
}

type Rules = Record<string, (value: string) => string | undefined>

function checkEmail(value: string) {
  if (!value.trim()) return 'Escribe tu correo.'
  if (!EMAIL_PATTERN.test(value.trim())) return 'Escribe un correo válido.'
  return undefined
}

// Mismas reglas del backend (LoginRequest / RegisterRequest).
const loginRules: Rules = {
  correo: checkEmail,
  password: (value) => (value ? undefined : 'Escribe tu contraseña.'),
}

const registerRules: Rules = {
  nombre: (value) => (value.trim() ? undefined : 'Escribe tu nombre de jugador.'),
  correo: checkEmail,
  password: (value) => (meetsAllRequirements(value) ? undefined : PASSWORD_REQUIREMENTS_ERROR),
  // La casilla de los terminos: 'si' cuando esta marcada.
  acepta_terminos: (value) => (value ? undefined : TERMINOS_SIN_ACEPTAR),
}

function validateAll(rules: Rules, values: Record<string, string>): FieldErrors {
  const errors: FieldErrors = {}
  for (const [field, check] of Object.entries(rules)) {
    const message = check(values[field] ?? '')
    if (message) errors[field] = message
  }
  return errors
}

function withField(errors: FieldErrors, field: string, message: string | undefined): FieldErrors {
  if ((errors[field] ?? undefined) === message) return errors
  const next = { ...errors }
  if (message) next[field] = message
  else delete next[field]
  return next
}

// Validacion en vivo: al salir de un campo con texto se revisa, y si ya tiene error
// se vuelve a revisar con cada tecla para que el mensaje desaparezca en cuanto se corrige.
// No marca campos vacios solo por pasar por ellos; eso se avisa al enviar.
function useLiveValidation(rules: Rules) {
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({})

  function onFieldChange(field: string, value: string) {
    setFieldErrors((prev) => (prev[field] ? withField(prev, field, rules[field](value)) : prev))
  }

  function onFieldBlur(field: string, value: string) {
    if (!value) return
    setFieldErrors((prev) => withField(prev, field, rules[field](value)))
  }

  return { fieldErrors, setFieldErrors, onFieldChange, onFieldBlur }
}

// Lleva el foco al primer campo con error para que se vea y se pueda corregir de inmediato.
function focusFirstError(errors: FieldErrors, order: string[]) {
  const first = order.find((field) => errors[field])
  if (first) document.getElementById(`auth-${first}`)?.focus()
}

// Marco comun de las pantallas de acceso, con el estilo de la pantalla de inicio: el atardecer de fondo, el letrero
// "Hecho en Diaz Ordaz", el titulo con contorno y el formulario en una tarjeta. El fondo, el letrero y el titulo son
// parte de la ilustracion (iguales en los dos temas); la tarjeta sigue el tema, para que los campos se lean bien.
function AuthShell({ title, subtitle, children }: { title: string; subtitle: string; children: ReactNode }) {
  const goBack = useGoBack('/welcome')

  return (
    <div className="relative flex flex-1 flex-col" style={{ background: FONDO_RESPALDO }}>
      {/* El atardecer se queda quieto mientras el formulario se desplaza (el de crear cuenta es largo). */}
      <div aria-hidden="true" className="pointer-events-none sticky top-0 -mb-[100dvh] h-dvh w-full overflow-hidden">
        <img alt="" className="h-full w-full select-none object-cover object-top" draggable={false} src="/inicio/fondo.webp" />
      </div>

      <div className="relative mx-auto flex w-full max-w-md flex-1 flex-col gap-4 px-5 pb-[max(2rem,env(safe-area-inset-bottom))] pt-[max(1.25rem,env(safe-area-inset-top))]">
        <div className="flex items-start">
          <BotonVolver onClick={goBack} />
        </div>

        <div className="-mt-6 flex flex-col items-center gap-1">
          <img
            alt="Hecho en Díaz Ordaz, Tamaulipas"
            className="w-[62%] max-w-[260px] select-none object-contain"
            draggable={false}
            src="/inicio/logo.webp"
            style={{ maxHeight: '20dvh', filter: 'drop-shadow(0 6px 10px rgba(30,10,40,0.45))' }}
          />
          <h1 className="mt-1 text-center font-display text-3xl font-bold uppercase tracking-wide text-white" style={{ textShadow: TEXTO_CON_CONTORNO }}>
            {title}
          </h1>
          <p className="text-center text-sm font-semibold" style={{ color: '#fff7e6', textShadow: `0 1px 2px ${CONTORNO}, 0 0 6px ${CONTORNO}` }}>
            {subtitle}
          </p>
        </div>

        <div
          className="rounded-2xl p-5"
          style={{
            background: 'linear-gradient(180deg, var(--pb-card-1) 0%, var(--pb-card-2) 100%)',
            border: `3px solid ${dual('#0b0f1a', CONTORNO)}`,
            boxShadow: `0 5px 0 ${dual('#0b0f1a', CONTORNO)}, 0 14px 28px rgba(20,8,30,0.45)`,
          }}
        >
          {children}
        </div>
      </div>
    </div>
  )
}

export function LoginPage() {
  const navigate = useNavigate()
  const [correo, setCorreo] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState('')
  // Motivo por el que se cerro la sesion anterior (vencio, o la cuenta no es de esta app), si lo hay.
  // Se queda hasta que se intenta entrar de nuevo, aunque la pagina se recargue.
  const [notice, setNotice] = useState(readLoginNotice)
  const { fieldErrors, setFieldErrors, onFieldChange, onFieldBlur } = useLiveValidation(loginRules)
  const [sending, setSending] = useState(false)
  // La cuenta no puede entrar porque esta suspendida: si puede apelar y en que va su apelacion. Vale para el
  // correo y la contraseña con los que se intento entrar, asi que se quita en cuanto cambian.
  const [block, setBlock] = useState<AccessBlock | null>(null)

  // Quien apela no tiene sesion: se identifica con el correo y la contraseña que acaba de escribir.
  async function sendAppeal(mensaje: string) {
    const response = await sendWithCaptchaIfAsked(
      (captcha) => apiPost<{ bloqueo: AccessBlock | null }>('/auth/appeals', { correo: correo.trim(), password, mensaje, captcha }),
      loadCaptcha,
    )
    setBlock(response.data.bloqueo)
    return response.message
  }

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setError('')
    setNotice('')
    setBlock(null)
    clearLoginNotice()

    const errors = validateAll(loginRules, { correo, password })
    setFieldErrors(errors)
    if (Object.keys(errors).length > 0) {
      focusFirstError(errors, ['correo', 'password'])
      return
    }

    setSending(true)

    try {
      // Credenciales incorrectas se muestran como aviso general: no se indica cual de los dos campos fallo.
      // `app` le dice al servidor que se entra desde la app del cliente: una cuenta de administrador se rechaza.
      // Tras varios intentos fallidos el servidor pide ademas el captcha: se resuelve solo y se reintenta.
      const response = await sendWithCaptchaIfAsked(
        (captcha) => apiPost<AuthResponse>('/auth/login', { correo: correo.trim(), password, app: APP_NAME, captcha }),
        loadCaptcha,
      )
      // Si la cuenta aun no acepta los terminos vigentes, la app se lo pide antes de entrar (ProtectedRoute).
      const terminos = response.data.user.terminos_aceptados?.includes(LEGAL.version) ? LEGAL.version : undefined
      setSession({ token: response.data.token, role: response.data.user.rol, terminos })
      navigate('/home')
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible iniciar sesión')
      // Cuenta suspendida: la API dice ademas si se puede apelar.
      setBlock(accessBlockFrom(err))
    } finally {
      setSending(false)
    }
  }

  return (
    <AuthShell subtitle="Continúa tu aventura" title="Iniciar Sesión">
      <form className="flex flex-col gap-8" noValidate onSubmit={onSubmit}>
        <div className="flex flex-col gap-4">
          <InputField
            autoComplete="email"
            error={fieldErrors.correo}
            id="auth-correo"
            label="Correo electrónico"
            onBlur={(e) => onFieldBlur('correo', e.target.value)}
            onChange={(e) => {
              setCorreo(e.target.value)
              setBlock(null)
              onFieldChange('correo', e.target.value)
            }}
            placeholder="tu@correo.com"
            type="email"
            valid={!checkEmail(correo)}
            value={correo}
          />
          <InputField
            autoComplete="current-password"
            error={fieldErrors.password}
            id="auth-password"
            label="Contraseña"
            onBlur={(e) => onFieldBlur('password', e.target.value)}
            onChange={(e) => {
              setPassword(e.target.value)
              setBlock(null)
              onFieldChange('password', e.target.value)
            }}
            placeholder="••••••••"
            type="password"
            value={password}
          />
          <Link className="inline-flex min-h-11 items-center self-end text-sm font-semibold" style={{ color: 'var(--pb-gold-ink)' }} to="/forgot-password">
            ¿Olvidaste tu contraseña?
          </Link>
        </div>

        {notice && !error && <Notice tone="info">{notice}</Notice>}
        {error && <Notice tone="error">{error}</Notice>}
        {block && <AccessAppeal block={block} onSend={sendAppeal} />}

        <div className="flex flex-col gap-3">
          <BotonDorado disabled={sending} type="submit">
            {sending ? 'ENTRANDO...' : 'INICIAR SESIÓN'}
          </BotonDorado>
          <BotonOscuro icono={<IconoMas />} onClick={() => navigate('/register')}>
            CREAR CUENTA NUEVA
          </BotonOscuro>
        </div>
      </form>
    </AuthShell>
  )
}

export function RegisterPage() {
  const navigate = useNavigate()
  const [nombre, setNombre] = useState('')
  const [correo, setCorreo] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState('')
  const { fieldErrors, setFieldErrors, onFieldChange, onFieldBlur } = useLiveValidation(registerRules)
  const [sending, setSending] = useState(false)
  // Casilla "Acepto los Terminos y Condiciones y el Aviso de Privacidad".
  const [acepta, setAcepta] = useState(false)
  const fieldOrder = ['nombre', 'correo', 'password', 'acepta_terminos']
  const takeCaptcha = useCaptcha(loadCaptcha)

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setError('')

    const errors = validateAll(registerRules, { nombre, correo, password, acepta_terminos: acepta ? 'si' : '' })
    setFieldErrors(errors)
    if (Object.keys(errors).length > 0) {
      focusFirstError(errors, fieldOrder)
      return
    }

    setSending(true)

    try {
      // Normalmente ya esta resuelto: se empezo a calcular al abrir la pantalla.
      const captcha = await takeCaptcha()
      const response = await apiPost<AuthResponse>('/auth/register', {
        captcha,
        nombre: nombre.trim(),
        correo: correo.trim(),
        password,
        // Ya no se pide repetirla (el ojo permite revisarla); el backend la sigue exigiendo.
        password_confirmation: password,
        // La version es la de los documentos que esta app muestra: es la que queda guardada como aceptada.
        acepta_terminos: true,
        terminos_version: LEGAL.version,
      })
      setSession({ token: response.data.token, role: response.data.user.rol, terminos: LEGAL.version })
      // La cuenta ya existe y puede entrar; se le ofrece verificar su correo con el codigo que se le acaba de mandar.
      const verificacion: VerifyEmailState = { codigoEnviado: response.data.verificacion?.codigo_enviado ?? false }
      navigate('/verify-email', { state: verificacion })
    } catch (err) {
      // Errores por campo del servidor (por ejemplo, correo ya registrado) se muestran bajo su campo.
      if (err instanceof ApiError && Object.keys(err.fields).length > 0) {
        const serverErrors: FieldErrors = {}
        for (const [field, message] of Object.entries(err.fields)) {
          serverErrors[field] = toSpanish(message)
        }
        setFieldErrors(serverErrors)
        focusFirstError(serverErrors, fieldOrder)
        // Un error que no es de un campo visible (la version de los terminos) se muestra como aviso general.
        const hidden = Object.keys(serverErrors).find((field) => !fieldOrder.includes(field))
        if (hidden) setError(serverErrors[hidden])
      } else {
        setError(err instanceof Error ? err.message : 'No fue posible registrar la cuenta')
      }
    } finally {
      setSending(false)
    }
  }

  return (
    <AuthShell subtitle="Comienza tu aventura hoy" title="Crear Cuenta">
      <form className="flex flex-col gap-6" noValidate onSubmit={onSubmit}>
        {/* Quien llega por primera vez elige como ver la app; se guarda en este telefono y se cambia despues en Perfil. */}
        <ThemeChoice hint="Puedes cambiarlo cuando quieras en tu perfil." />

        <div className="flex flex-col gap-4">
          <InputField
            autoCapitalize="none"
            autoComplete="nickname"
            error={fieldErrors.nombre}
            id="auth-nombre"
            label="Nombre de jugador"
            onBlur={(e) => onFieldBlur('nombre', e.target.value)}
            onChange={(e) => {
              setNombre(e.target.value)
              onFieldChange('nombre', e.target.value)
            }}
            spellCheck={false}
            placeholder="ej. JUGADOR01"
            value={nombre}
          />
          <InputField
            autoComplete="email"
            error={fieldErrors.correo}
            id="auth-correo"
            label="Correo electrónico"
            onBlur={(e) => onFieldBlur('correo', e.target.value)}
            onChange={(e) => {
              setCorreo(e.target.value)
              onFieldChange('correo', e.target.value)
            }}
            placeholder="tu@correo.com"
            type="email"
            valid={!checkEmail(correo)}
            value={correo}
          />
          <InputField
            autoComplete="new-password"
            error={fieldErrors.password}
            hint={<PasswordRequirements value={password} />}
            id="auth-password"
            label="Contraseña"
            onBlur={(e) => onFieldBlur('password', e.target.value)}
            onChange={(e) => {
              setPassword(e.target.value)
              onFieldChange('password', e.target.value)
            }}
            placeholder="Crea una contraseña segura"
            type="password"
            valid={meetsAllRequirements(password)}
            value={password}
          />
        </div>

        {/* Sin marcar la casilla no se crea la cuenta; el servidor guarda la version aceptada y la fecha. */}
        <div className="flex flex-col gap-3 rounded-xl p-3" style={{ background: 'var(--pb-veil-3)', border: '1px solid var(--pb-veil-6)' }}>
          <CasillaTerminos
            checked={acepta}
            disabled={sending}
            error={fieldErrors.acepta_terminos}
            id="auth-acepta_terminos"
            onChange={(marcada) => {
              setAcepta(marcada)
              onFieldChange('acepta_terminos', marcada ? 'si' : '')
            }}
          />
          <p className="text-xs leading-relaxed text-ink-60">{AVISO_SIMPLIFICADO}</p>
        </div>

        {error && <Notice tone="error">{error}</Notice>}

        <div className="flex flex-col gap-3">
          <BotonDorado disabled={sending} type="submit">
            {sending ? 'CREANDO...' : 'CREAR CUENTA'}
          </BotonDorado>
          <BotonOscuro icono={<IconoUsuario />} onClick={() => navigate('/login')}>
            YA TENGO UNA CUENTA
          </BotonOscuro>
        </div>
      </form>
    </AuthShell>
  )
}

export function ForgotPasswordPage() {
  const [correo, setCorreo] = useState('')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [sending, setSending] = useState(false)
  const takeCaptcha = useCaptcha(loadCaptcha)

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setError('')
    setMessage('')
    setSending(true)

    try {
      const captcha = await takeCaptcha()
      // El servidor responde lo mismo aunque el correo no tenga cuenta: no se puede saber desde aqui.
      const response = await apiPost<null>('/auth/forgot-password', { correo: correo.trim(), captcha })
      setMessage(response.message)
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible enviar la solicitud')
    } finally {
      setSending(false)
    }
  }

  return (
    <AuthShell subtitle="Te enviaremos un enlace a tu correo" title="Recuperar Contraseña">
      <form className="flex flex-col gap-6" onSubmit={onSubmit}>
        <InputField autoComplete="email" label="Correo electrónico" onChange={(e) => setCorreo(e.target.value)} placeholder="tu@correo.com" type="email" value={correo} />
        {error && <Notice tone="error">{error}</Notice>}
        {message && <Notice tone="success">{message}</Notice>}
        <BotonDorado disabled={sending} type="submit">
          {sending ? 'ENVIANDO...' : 'ENVIAR'}
        </BotonDorado>
        <Link className="inline-flex min-h-11 items-center justify-center text-sm font-semibold" style={{ color: 'var(--pb-gold-ink)' }} to="/login">
          Volver a iniciar sesión
        </Link>
      </form>
    </AuthShell>
  )
}

export function ResetPasswordPage() {
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  // El token y el correo llegan en el enlace del correo de recuperacion; no se le piden a la persona.
  const token = searchParams.get('token') ?? ''
  const correo = searchParams.get('correo') ?? ''
  const [password, setPassword] = useState('')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [passwordError, setPasswordError] = useState('')
  const [sending, setSending] = useState(false)

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setError('')
    setMessage('')

    if (!meetsAllRequirements(password)) {
      setPasswordError(PASSWORD_REQUIREMENTS_ERROR)
      document.getElementById('auth-password')?.focus()
      return
    }

    setSending(true)

    try {
      const response = await apiPost<null>('/auth/reset-password', {
        token,
        correo,
        password,
        password_confirmation: password,
      })

      // El servidor ya cerro todas las sesiones de esta cuenta; se entra de nuevo con la contraseña nueva.
      setMessage(response.message)
      setTimeout(() => navigate('/login'), 2500)
    } catch (err) {
      // Si el servidor rechaza la contraseña, el motivo va bajo el campo.
      if (err instanceof ApiError && err.fields.password) {
        setPasswordError(toSpanish(err.fields.password))
        document.getElementById('auth-password')?.focus()
      } else {
        setError(err instanceof Error ? toSpanish(err.message) : 'No fue posible restablecer la contraseña')
      }
      setSending(false)
    }
  }

  // Enlace abierto a medias (copiado incompleto, o se entro a la pantalla sin el enlace).
  if (!token || !correo) {
    return (
      <AuthShell subtitle="Elige una contraseña nueva" title="Nueva Contraseña">
        <div className="flex flex-col gap-6">
          <Notice tone="error">El enlace para restablecer la contraseña no está completo. Ábrelo de nuevo desde el correo o pide uno nuevo.</Notice>
          <BotonDorado onClick={() => navigate('/forgot-password')}>PEDIR UN ENLACE NUEVO</BotonDorado>
          <Link className="inline-flex min-h-11 items-center justify-center text-sm font-semibold" style={{ color: 'var(--pb-gold-ink)' }} to="/login">
            Volver a iniciar sesión
          </Link>
        </div>
      </AuthShell>
    )
  }

  return (
    <AuthShell subtitle="Elige una contraseña nueva" title="Nueva Contraseña">
      <form className="flex flex-col gap-6" noValidate onSubmit={onSubmit}>
        <div className="flex flex-col gap-4">
          <p className="rounded-xl px-4 py-3 text-center text-sm text-ink-60" style={{ background: 'var(--pb-veil-3)', border: '1px solid var(--pb-veil-6)' }}>
            Cuenta: <span className="break-all font-semibold text-ink">{correo}</span>
          </p>
          {/* Para que el gestor de contraseñas guarde la nueva con la cuenta correcta. */}
          <input autoComplete="username" hidden name="username" readOnly type="email" value={correo} />
          <InputField
            autoComplete="new-password"
            error={passwordError}
            hint={<PasswordRequirements value={password} />}
            id="auth-password"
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
        </div>
        {error && <Notice tone="error">{error}</Notice>}
        {message && <Notice tone="success">{message}</Notice>}
        {/* Despues de guardarla el boton se queda desactivado: el enlace ya se uso. */}
        <BotonDorado disabled={sending} type="submit">
          {message ? 'GUARDADA' : sending ? 'GUARDANDO...' : 'GUARDAR CONTRASEÑA'}
        </BotonDorado>
        <Link className="inline-flex min-h-11 items-center justify-center text-sm font-semibold" style={{ color: 'var(--pb-gold-ink)' }} to="/login">
          Volver a iniciar sesión
        </Link>
      </form>
    </AuthShell>
  )
}
