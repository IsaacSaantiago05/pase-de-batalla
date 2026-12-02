import { createAccess } from '@shared/access'
import { createApiClient } from '@shared/api'
import { getSession, sessionStore } from './auth'

export { ApiError, listData } from '@shared/api'
export type { ApiEnvelope } from '@shared/api'

const API_URL = import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api'

// Sesion rechazada por la API, cierre de sesion y aviso para la pantalla de acceso (ver packages/shared/src/access.ts).
const access = createAccess({
  apiUrl: API_URL,
  store: sessionStore,
  noticeKey: 'pb_user_login_notice',
  expiredMessage: 'Tu sesión terminó. Vuelve a iniciar sesión.',
})

export const { readLoginNotice, clearLoginNotice, signOut, rejectSession, leaveAfter } = access

export const { apiGet, apiPost, apiPut, apiPatch, apiDelete, apiUpload } = createApiClient(API_URL, () => getSession()?.token, { onUnauthorized: access.onUnauthorized })
