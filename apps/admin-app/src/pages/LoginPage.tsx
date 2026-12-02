import { useState } from 'react'
import type { FormEvent } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { AccessAppeal, accessBlockFrom } from '@shared/AccessAppeal'
import type { AccessBlock } from '@shared/AccessAppeal'
import { LEGAL } from '@shared/legal'
import { Button, Icon, InputField, Notice } from '@shared/ui'
import { apiPost, clearLoginNotice, readLoginNotice } from '../lib/api'
import { APP_NAME, setAdminSession } from '../lib/auth'

type AuthResponse = {
  user: { rol: string; terminos_aceptados?: string[] }
  token: string
}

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

  // Quien apela no tiene sesion: se identifica con el correo y la contraseña que acaba de escribir.
  async function sendAppeal(mensaje: string) {
    const response = await apiPost<{ bloqueo: AccessBlock | null }>('/auth/appeals', { correo, password, mensaje })
    setBlock(response.data.bloqueo)
    return response.message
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
      const response = await apiPost<AuthResponse>('/auth/login', { correo, password, app: APP_NAME })
      // Si la cuenta aun no acepta los terminos vigentes, el panel se lo pide antes de entrar (ProtectedAdminRoute).
      const terminos = response.data.user.terminos_aceptados?.includes(LEGAL.version) ? LEGAL.version : undefined
      setAdminSession({ token: response.data.token, role: response.data.user.rol, terminos })
      navigate('/dashboard')
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible iniciar sesión')
      // Cuenta desactivada o negocio suspendido: la API dice ademas si se puede apelar.
      setBlock(accessBlockFrom(err))
    } finally {
      setSending(false)
    }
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
