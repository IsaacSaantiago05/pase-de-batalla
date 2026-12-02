import { useEffect } from 'react'
import { Navigate, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { LEGAL } from '@shared/legal'
import { AceptarTerminos } from '@shared/LegalAcceptance'
import { apiGet, apiPost, rejectSession, signOut } from '../lib/api'
import { CLIENT_ROLE, WRONG_ACCOUNT_MESSAGE, getSession, setSession } from '../lib/auth'

export function ProtectedRoute() {
  const navigate = useNavigate()
  const location = useLocation()
  const session = getSession()
  // Sesion guardada de una cuenta que no es de cliente: quedo de cuando la app dejaba entrar a los administradores.
  const foreign = session !== null && session.role !== CLIENT_ROLE

  // Se invalida en el servidor, se borra y la pantalla de acceso explica por que.
  useEffect(() => {
    if (foreign) rejectSession(WRONG_ACCOUNT_MESSAGE)
  }, [foreign])

  if (!session) {
    return <Navigate to="/welcome" replace />
  }

  if (foreign) {
    return <Navigate to="/login" replace />
  }

  // La cuenta aun no acepta la version vigente de los Terminos y del Aviso de Privacidad (cuenta anterior a
  // pedir la aceptacion, o documentos que cambiaron): se le pide antes de entrar.
  if (session.terminos !== LEGAL.version) {
    return (
      <AceptarTerminos
        aceptar={() => apiPost('/auth/terms', { acepta_terminos: true, terminos_version: LEGAL.version })}
        consultar={() => apiGet<{ terminos_aceptados?: string[] }>('/auth/me').then((response) => response.data.terminos_aceptados ?? [])}
        onAceptado={() => {
          setSession({ ...session, terminos: LEGAL.version })
          // Misma direccion: hace que la app se vuelva a dibujar ya con la sesion al dia (pantalla y navegacion).
          navigate(`${location.pathname}${location.search}`, { replace: true })
        }}
        onSalir={() => void signOut().then(() => navigate('/login', { replace: true }))}
      />
    )
  }

  return <Outlet />
}
