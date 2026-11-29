import { createSessionStore } from '@shared/session'
import type { StoredSession } from '@shared/session'

export type AdminSession = StoredSession

// El panel solo acepta cuentas de administrador; las de cliente entran por la app.
export const APP_NAME = 'panel'
export const ADMIN_ROLES = ['ADMINISTRADOR_GENERAL', 'ADMINISTRADOR_NEGOCIO']
export const WRONG_ACCOUNT_MESSAGE = 'Esta cuenta es de cliente. Inicia sesión en la app de Pase de Batalla.'

export const sessionStore = createSessionStore<AdminSession>('pb_admin_session')

export const getAdminSession = sessionStore.get
export const setAdminSession = sessionStore.set
export const clearAdminSession = sessionStore.clear
