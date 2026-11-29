import { useEffect } from 'react'
import { Navigate, Outlet } from 'react-router-dom'
import { rejectSession } from '../lib/api'
import { CLIENT_ROLE, WRONG_ACCOUNT_MESSAGE, getSession } from '../lib/auth'

export function ProtectedRoute() {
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

  return <Outlet />
}
