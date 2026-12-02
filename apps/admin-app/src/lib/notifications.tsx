import type { ReactNode } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { createNotificationCenter, createSoundPreference } from '@shared/notifications'
import type { NotificationSummary } from '@shared/notifications'
import { apiGet } from './api'
import { getAdminSession } from './auth'

// Notificaciones del panel: el negocio recibe un aviso cuando un cliente canjea una de sus recompensas.
// El timbre, la campana y el aviso emergente son los mismos de la app del cliente (packages/shared).

export { BellIcon, playChime, timeAgo } from '@shared/notifications'
export type { NotificationItem } from '@shared/notifications'

// Preferencia del timbre del panel (la app del cliente guarda la suya aparte).
const sound = createSoundPreference('pb_admin_notification_sound')

export const isSoundEnabled = sound.isEnabled
export const setSoundEnabled = sound.setEnabled

const center = createNotificationCenter({
  fetchSummary: () => apiGet<NotificationSummary>('/notifications/summary').then((response) => response.data),
  // Cada cuanto se pregunta al servidor si llego algo nuevo mientras el panel esta abierto.
  pollMs: 20_000,
  sound,
})

export const useNotifications = center.useNotifications

// Solo trabaja para el administrador de negocio: es el unico rol del panel que recibe notificaciones.
export function NotificationsProvider({ children }: { children: ReactNode }) {
  const { pathname } = useLocation()
  const navigate = useNavigate()
  // Se vuelve a leer en cada cambio de pantalla: asi reacciona al iniciar o cerrar sesion. Mientras la cuenta no
  // configura la verificacion en dos pasos, su sesion no puede consultar nada (ver ProtectedAdminRoute).
  const session = getAdminSession()
  const enabled = session?.role === 'ADMINISTRADOR_NEGOCIO' && !session.dosFactoresPendiente && pathname !== '/login'

  return (
    <center.NotificationsProvider enabled={enabled} onOpen={() => navigate('/notifications')}>
      {children}
    </center.NotificationsProvider>
  )
}
