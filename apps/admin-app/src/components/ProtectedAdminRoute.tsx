import { useEffect } from 'react'
import { Navigate, Outlet } from 'react-router-dom'
import { rejectSession } from '../lib/api'
import { ADMIN_ROLES, WRONG_ACCOUNT_MESSAGE, getAdminSession } from '../lib/auth'

export function ProtectedAdminRoute() {
  const session = getAdminSession()
  // Sesion guardada de una cuenta que no es de administrador (por ejemplo, un cliente que entro antes de separar el acceso por app).
  const foreign = session !== null && !ADMIN_ROLES.includes(session.role)

  // Se invalida en el servidor, se borra y la pantalla de acceso explica por que.
  useEffect(() => {
    if (foreign) rejectSession(WRONG_ACCOUNT_MESSAGE)
  }, [foreign])

  if (!session || foreign) {
    return <Navigate to="/login" replace />
  }

  return <Outlet />
}
