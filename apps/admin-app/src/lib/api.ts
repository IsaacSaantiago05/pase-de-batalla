import { createAccess } from '@shared/access'
import { createApiClient } from '@shared/api'
import { getAdminSession, sessionStore } from './auth'

export { listData } from '@shared/api'
export type { ApiEnvelope } from '@shared/api'

const API_URL = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api'

// Sesion rechazada por la API (vencio, se cerro desde otro lado, o el negocio fue suspendido o dado de baja),
// cierre de sesion y aviso para la pantalla de acceso (ver packages/shared/src/access.ts).
const access = createAccess({
  apiUrl: API_URL,
  store: sessionStore,
  noticeKey: 'pb_admin_login_notice',
  expiredMessage: 'Tu sesión terminó. Inicia sesión de nuevo.',
})

export const { readLoginNotice, clearLoginNotice, signOut, rejectSession } = access

export const { apiGet, apiPost, apiPut, apiPatch, apiDelete, apiUpload } = createApiClient(API_URL, () => getAdminSession()?.token, { onUnauthorized: access.onUnauthorized })
