import { useEffect, useState } from 'react'
import { Navigate, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { LEGAL } from '@shared/legal'
import { AceptarTerminos } from '@shared/LegalAcceptance'
import { apiGet, apiPost, rejectSession, signOut } from '../lib/api'
import { ADMIN_ROLES, WRONG_ACCOUNT_MESSAGE, getAdminSession, sessionFrom, setAdminSession } from '../lib/auth'
import { RecoveryCodes, TwoFactorSetup } from './TwoFactorSetup'

export function ProtectedAdminRoute() {
  const navigate = useNavigate()
  const location = useLocation()
  const session = getAdminSession()
  // Al aceptar los terminos cambia la sesion guardada: se vuelve a dibujar para dejar pasar.
  const [, redibujar] = useState(0)
  // Codigos de respaldo recien creados al activar la verificacion en dos pasos: se muestran una vez y ya.
  const [recoveryCodes, setRecoveryCodes] = useState<string[] | null>(null)
  // Sesion guardada de una cuenta que no es de administrador (por ejemplo, un cliente que entro antes de separar el acceso por app).
  const foreign = session !== null && !ADMIN_ROLES.includes(session.role)

  // Se invalida en el servidor, se borra y la pantalla de acceso explica por que.
  useEffect(() => {
    if (foreign) rejectSession(WRONG_ACCOUNT_MESSAGE)
  }, [foreign])

  if (!session || foreign) {
    return <Navigate to="/login" replace />
  }

  const salir = () => void signOut().then(() => navigate('/login', { replace: true }))

  // Las cuentas del panel no pasan por un registro: aceptan los Terminos y el Aviso de Privacidad la primera
  // vez que entran, y de nuevo si los documentos cambian.
  if (session.terminos !== LEGAL.version) {
    return (
      <AceptarTerminos
        aceptar={() => apiPost('/auth/terms', { acepta_terminos: true, terminos_version: LEGAL.version })}
        consultar={() => apiGet<{ terminos_aceptados?: string[] }>('/auth/me').then((response) => response.data.terminos_aceptados ?? [])}
        onAceptado={() => {
          setAdminSession({ ...session, terminos: LEGAL.version })
          redibujar((n) => n + 1)
        }}
        onSalir={salir}
      />
    )
  }

  // Verificacion en dos pasos obligatoria para el administrador general: hasta configurarla, la sesion no sirve para
  // nada mas del panel.
  if (session.dosFactoresPendiente) {
    return (
      <TwoFactorSetup
        onActivated={(login, codes) => {
          setAdminSession(sessionFrom(login))
          setRecoveryCodes(codes)
        }}
        onSalir={salir}
      />
    )
  }

  if (recoveryCodes) {
    return (
      <RecoveryCodes
        codes={recoveryCodes}
        onContinue={() => {
          setRecoveryCodes(null)
          // Se vuelve a abrir la misma pantalla para que lo que depende de la sesion (los avisos del negocio) la lea de nuevo.
          navigate(`${location.pathname}${location.search}`, { replace: true })
        }}
      />
    )
  }

  return <Outlet />
}
