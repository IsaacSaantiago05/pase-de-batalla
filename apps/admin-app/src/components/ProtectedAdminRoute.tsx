import { useEffect, useState } from 'react'
import { Navigate, Outlet, useNavigate } from 'react-router-dom'
import { LEGAL } from '@shared/legal'
import { AceptarTerminos } from '@shared/LegalAcceptance'
import { apiGet, apiPost, rejectSession, signOut } from '../lib/api'
import { ADMIN_ROLES, WRONG_ACCOUNT_MESSAGE, getAdminSession, setAdminSession } from '../lib/auth'

export function ProtectedAdminRoute() {
  const navigate = useNavigate()
  const session = getAdminSession()
  // Al aceptar los terminos cambia la sesion guardada: se vuelve a dibujar para dejar pasar.
  const [, redibujar] = useState(0)
  // Sesion guardada de una cuenta que no es de administrador (por ejemplo, un cliente que entro antes de separar el acceso por app).
  const foreign = session !== null && !ADMIN_ROLES.includes(session.role)

  // Se invalida en el servidor, se borra y la pantalla de acceso explica por que.
  useEffect(() => {
    if (foreign) rejectSession(WRONG_ACCOUNT_MESSAGE)
  }, [foreign])

  if (!session || foreign) {
    return <Navigate to="/login" replace />
  }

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
        onSalir={() => void signOut().then(() => navigate('/login', { replace: true }))}
      />
    )
  }

  return <Outlet />
}
