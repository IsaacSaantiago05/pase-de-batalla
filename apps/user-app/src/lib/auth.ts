import { createSessionStore } from '@shared/session'
import type { StoredSession } from '@shared/session'

export type Session = StoredSession

// Esta app solo acepta cuentas de cliente; las de administrador entran por el panel.
export const APP_NAME = 'cliente'
export const CLIENT_ROLE = 'CLIENTE'
export const WRONG_ACCOUNT_MESSAGE = 'Esta cuenta es del panel de administración. Inicia sesión en el panel.'

export const sessionStore = createSessionStore<Session>('pb_user_session')

export const getSession = sessionStore.get
export const setSession = sessionStore.set
export const clearSession = sessionStore.clear
