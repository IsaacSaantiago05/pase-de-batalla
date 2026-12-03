import type { ReactNode } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { createNotificationCenter, createSoundPreference } from '@shared/notifications'
import type { NotificationItem, NotificationSummary } from '@shared/notifications'
import { apiGet, apiPatch } from './api'
import { getSession } from './auth'

// Notificaciones de la app: el cliente recibe un aviso cuando su canje se confirma, se entrega o se cancela, y
// cuando un negocio le regala una pieza para su isla.
// El timbre, la campana y el aviso emergente son los mismos del panel (packages/shared).

export { BellIcon, notificationTone, playChime, timeAgo } from '@shared/notifications'
export type { NotificationItem } from '@shared/notifications'

// Preferencia del sonido de la app (el panel guarda la suya aparte).
const sound = createSoundPreference('pb_user_notification_sound')

export const isSoundEnabled = sound.isEnabled
export const setSoundEnabled = sound.setEnabled

const center = createNotificationCenter({
  fetchSummary: () => apiGet<NotificationSummary>('/notifications/summary').then((response) => response.data),
  // Cada 30 segundos y solo con la app a la vista: asi muchos clientes abiertos no cargan el servidor.
  pollMs: 30_000,
  onlyWhileVisible: true,
  sound,
})

export const useNotifications = center.useNotifications

// Pantallas de acceso: ahi no hay sesion (o esta por cambiar) y no se consultan avisos.
const PUBLIC_PATHS = ['/welcome', '/login', '/register', '/forgot-password', '/reset-password']

// A donde lleva un aviso al tocarlo: una pieza regalada esta en "Mi isla"; los demas son de canjes.
export const notificationPath = (item: NotificationItem) => (item.tipo === 'PIEZA_REGALO' ? '/island' : '/redemptions')

// Marca el aviso como leido. Si falla (sin conexion), no pasa nada: se puede abrir igual.
export async function markNotificationRead(item: NotificationItem) {
  if (item.leida) return

  try {
    await apiPatch(`/notifications/${item.id}/read`, {})
  } catch {
    // Se reintenta la proxima vez que lo abra.
  }
}

export function NotificationsProvider({ children }: { children: ReactNode }) {
  const { pathname } = useLocation()
  const navigate = useNavigate()
  // Se vuelve a leer en cada cambio de pantalla: asi reacciona al iniciar o cerrar sesion.
  const enabled = getSession()?.role === 'CLIENTE' && !PUBLIC_PATHS.includes(pathname)

  // Tocar el aviso emergente lo marca como leido y lleva a donde esta lo que anuncia, igual que en la lista.
  async function open(item: NotificationItem) {
    await markNotificationRead(item)
    navigate(notificationPath(item))
  }

  return (
    <center.NotificationsProvider enabled={enabled} onOpen={open}>
      {children}
    </center.NotificationsProvider>
  )
}
