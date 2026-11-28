import { createApiClient } from '@shared/api'
import { clearAdminSession, getAdminSession } from './auth'

export { listData } from '@shared/api'
export type { ApiEnvelope } from '@shared/api'

const API_URL = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api'

const LOGIN_NOTICE_KEY = 'pb_admin_login_notice'

// Una pantalla hace varias peticiones a la vez y todas responden 401: solo la primera redirige.
let leaving = false

// La API ya no acepta la sesion guardada: vencio, se cerro desde otro lado, o el negocio fue suspendido
// o dado de baja. Se borra y se manda al acceso, que muestra el motivo.
function onUnauthorized(message: string | null) {
  if (leaving) return
  leaving = true
  clearAdminSession()

  try {
    sessionStorage.setItem(LOGIN_NOTICE_KEY, !message || message === 'Unauthenticated.' ? 'Tu sesión terminó. Inicia sesión de nuevo.' : message)
  } catch {
    // Sin sessionStorage solo se pierde el aviso.
  }

  if (window.location.pathname === '/login') leaving = false
  else window.location.replace('/login')
}

// Aviso pendiente para la pantalla de acceso ('' si no hay).
export function readLoginNotice() {
  try {
    return sessionStorage.getItem(LOGIN_NOTICE_KEY) ?? ''
  } catch {
    return ''
  }
}

export function clearLoginNotice() {
  try {
    sessionStorage.removeItem(LOGIN_NOTICE_KEY)
  } catch {
    // Nada que limpiar.
  }
}

export const { apiGet, apiPost, apiPut, apiPatch, apiDelete, apiUpload } = createApiClient(API_URL, () => getAdminSession()?.token, { onUnauthorized })
