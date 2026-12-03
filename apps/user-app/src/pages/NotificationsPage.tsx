import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { alpha } from '@shared/colors'
import { ChipButton, Icon, Notice, ScreenHeader, SectionTitle, SkeletonList } from '@shared/ui'
import type { IconName } from '@shared/ui'
import { Page, useGoBack } from '../components/AppLayout'
import { apiGet, apiPost, listData } from '../lib/api'
import { BellIcon, isSoundEnabled, markNotificationRead, notificationPath, notificationTone, playChime, setSoundEnabled, timeAgo, useNotifications } from '../lib/notifications'
import type { NotificationItem } from '../lib/notifications'

type ListPayload = { data: NotificationItem[] }

// Icono de cada tipo de aviso; cualquier otro usa la campana.
const TYPE_ICON: Record<string, IconName> = {
  CANJE_CONFIRMADO: 'check',
  CANJE_ENTREGADO: 'reward',
  CANJE_CANCELADO: 'close',
  PIEZA_REGALO: 'island',
}

// Avisos del cliente: su canje fue confirmado, entregado o cancelado, o un negocio le regalo una pieza para su isla.
// Los mas recientes primero.
export function NotificationsPage() {
  const navigate = useNavigate()
  const goBack = useGoBack()
  const { unread: pending, refresh } = useNotifications()
  const [rows, setRows] = useState<NotificationItem[] | null>(null)
  const [sound, setSound] = useState(isSoundEnabled)
  const [error, setError] = useState('')

  // Se vuelve a cargar cuando cambia el contador: asi un aviso que llega con la lista abierta aparece solo.
  useEffect(() => {
    apiGet<ListPayload>('/notifications')
      .then((response) => setRows(listData(response.data)))
      .catch((err) => setError(err instanceof Error ? err.message : 'No fue posible cargar las notificaciones'))
  }, [pending])

  const unread = rows?.filter((row) => !row.leida).length ?? 0

  // Abrir un aviso lo marca como leido y lleva a donde esta lo que anuncia: "Mis canjes" o "Mi isla".
  async function open(row: NotificationItem) {
    await markNotificationRead(row)
    refresh()
    navigate(notificationPath(row))
  }

  async function markAllRead() {
    setError('')

    try {
      await apiPost('/notifications/read-all', {})
      setRows((current) => current?.map((item) => ({ ...item, leida: true })) ?? null)
      refresh()
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible marcar las notificaciones')
    }
  }

  return (
    <Page>
      <ScreenHeader onBack={goBack} title="NOTIFICACIONES" />

      <div className="flex flex-col gap-4 px-5 pb-8">
        {error && <Notice tone="error">{error}</Notice>}
        {!rows && !error && <SkeletonList label="Cargando notificaciones..." lead="tile" lines={2} />}

        {rows && (
          <>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <SectionTitle className="text-ink-40">{unread > 0 ? `${unread} sin leer` : 'Todo al día'}</SectionTitle>
              <div className="flex flex-wrap gap-2">
                {/* Al encenderlo suena una vez: sirve de prueba y deja el sonido listo en el telefono. */}
                <ChipButton
                  aria-pressed={sound}
                  onClick={() => {
                    const next = !sound
                    setSoundEnabled(next)
                    setSound(next)
                    if (next) playChime()
                  }}
                  tone={sound ? 'green' : 'neutral'}
                >
                  {sound ? 'Sonido de avisos: encendido' : 'Sonido de avisos: apagado'}
                </ChipButton>
                {unread > 0 && (
                  <ChipButton onClick={() => void markAllRead()} tone="gold">
                    Marcar todas como leídas
                  </ChipButton>
                )}
              </div>
            </div>
            <p className="text-xs text-ink-40">El sonido se escucha cuando llega un aviso y tienes la app abierta. Con el teléfono bloqueado o la app cerrada no suena.</p>

            <div className="flex flex-col gap-2">
              {rows.map((row) => {
                const tone = notificationTone(row.tipo)
                const icon = TYPE_ICON[row.tipo ?? '']

                return (
                  <button
                    className="pb-card flex w-full items-start gap-3 rounded-2xl p-4 text-left transition-all active:scale-[0.99]"
                    key={row.id}
                    onClick={() => void open(row)}
                    style={row.leida ? { opacity: 0.65 } : { borderColor: alpha(tone.accent, 40) }}
                    type="button"
                  >
                    <span className="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-lg" style={{ background: alpha(tone.accent, 14.9), color: tone.icon }}>
                      {icon ? <Icon color="currentColor" name={icon} /> : <BellIcon size={18} />}
                    </span>
                    <span className="min-w-0 flex-1">
                      <span className="flex items-center gap-2">
                        <span className="font-display text-sm font-bold text-ink">{row.titulo}</span>
                        {!row.leida && <span aria-label="Sin leer" className="h-2 w-2 shrink-0 rounded-full" role="img" style={{ background: tone.accent }} />}
                      </span>
                      <span className="mt-0.5 block break-words text-sm text-ink-70">{row.mensaje}</span>
                      <span className="mt-1 block text-xs text-ink-40">{timeAgo(row.fecha)}</span>
                    </span>
                  </button>
                )
              })}
            </div>

            {rows.length === 0 && (
              <div className="py-12 text-center text-ink-30">
                <span className="mx-auto mb-2 flex justify-center opacity-70">
                  <BellIcon size={36} />
                </span>
                <p className="font-display font-bold">Sin notificaciones</p>
                <p className="mt-1 text-xs">Aquí verás cuando un negocio confirme, entregue o cancele uno de tus canjes, o te regale una pieza para tu isla.</p>
              </div>
            )}

            {rows.length > 0 && <p className="text-center text-xs text-ink-30">Se muestran las 20 más recientes. Las de más de 60 días se borran solas.</p>}
          </>
        )}
      </div>
    </Page>
  )
}
