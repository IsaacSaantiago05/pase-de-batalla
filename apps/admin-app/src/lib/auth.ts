import { LEGAL } from '@shared/legal'
import { createSessionStore } from '@shared/session'
import type { StoredSession } from '@shared/session'

export type AdminSession = StoredSession & {
  // El administrador general aun no configura la verificacion en dos pasos: su sesion solo sirve para configurarla
  // (ProtectedAdminRoute muestra esa pantalla antes que nada del panel). Los administradores de negocio no la usan.
  dosFactoresPendiente?: boolean
}

// El panel solo acepta cuentas de administrador; las de cliente entran por la app.
export const APP_NAME = 'panel'
export const ADMIN_ROLES = ['ADMINISTRADOR_GENERAL', 'ADMINISTRADOR_NEGOCIO']
export const WRONG_ACCOUNT_MESSAGE = 'Esta cuenta es de cliente. Inicia sesión en la app de Pase de Batalla.'

export const sessionStore = createSessionStore<AdminSession>('pb_admin_session')

export const getAdminSession = sessionStore.get
export const setAdminSession = sessionStore.set
export const clearAdminSession = sessionStore.clear

// Sesion que entrega la API al iniciar sesion, al escribir el codigo de dos pasos o al activarlos.
export type PanelLogin = {
  user: { rol: string; terminos_aceptados?: string[]; dos_factores_activo?: boolean }
  token: string
}

export function sessionFrom({ user, token }: PanelLogin): AdminSession {
  return {
    token,
    role: user.rol,
    // Si la cuenta aun no acepta los terminos vigentes, el panel se lo pide antes de entrar (ProtectedAdminRoute).
    terminos: user.terminos_aceptados?.includes(LEGAL.version) ? LEGAL.version : undefined,
    dosFactoresPendiente: user.dos_factores_activo === false ? true : undefined,
  }
}
