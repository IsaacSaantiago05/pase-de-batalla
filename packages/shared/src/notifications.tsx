// Notificaciones dentro de la app, comunes a user-app y admin-app: el timbre, la campana y el "centro"
// que pregunta al servidor cada cierto tiempo y muestra el aviso emergente cuando llega algo nuevo.
//
// Aqui no se usa el enrutador (packages/shared solo resuelve React): cada app le dice al centro cuando
// esta activo y que hacer al tocar un aviso (ver apps/*/src/lib/notifications.tsx).
import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react'
import type { ReactNode } from 'react'
import { alpha, dual, shade } from './colors'

export type NotificationItem = {
  id: string
  // CANJE_NUEVO (al negocio), o CANJE_CONFIRMADO / CANJE_ENTREGADO / CANJE_CANCELADO / PIEZA_REGALO (al cliente).
  tipo: string | null
  titulo: string
  mensaje: string
  canje_id: number | null
  recompensa_nombre: string | null
  cliente_nombre: string | null
  negocio_nombre?: string | null
  // Motivo de la cancelacion, si lo hay.
  motivo?: string | null
  puntos: number | null
  leida: boolean
  fecha: string
}

export type NotificationSummary = {
  no_leidas: number
  ultima: NotificationItem | null
}

type NotificationsState = {
  // Cuantas notificaciones tiene sin leer quien inicio sesion.
  unread: number
  // Vuelve a consultar el resumen (por ejemplo, despues de marcar una como leida).
  refresh: () => void
}

// Cuanto dura en pantalla el aviso emergente.
const TOAST_MS = 8_000

// Colores por tipo de aviso: el borde o fondo (`accent`) y el icono (`icon`). Son variables del tema:
// para darles transparencia se usa alpha() de colors.ts.
const TONES: Record<string, { accent: string; icon: string }> = {
  CANJE_CONFIRMADO: { accent: 'var(--pb-blue)', icon: 'var(--pb-icon-blue-hi)' },
  CANJE_ENTREGADO: { accent: 'var(--pb-green)', icon: 'var(--pb-icon-green-hi)' },
  CANJE_CANCELADO: { accent: 'var(--pb-red)', icon: 'var(--pb-icon-red-hi)' },
}

const DEFAULT_TONE = { accent: 'var(--pb-gold)', icon: 'var(--pb-icon-gold-hi)' }

export const notificationTone = (tipo: string | null) => TONES[tipo ?? ''] ?? DEFAULT_TONE

// --- Timbre ---------------------------------------------------------------------------------------
// Suena (y vibra, en Android) cuando llega una notificacion con la app abierta.
// En iPhone suena pero no vibra (Safari no lo permite) y respeta el interruptor de silencio del telefono.

export type SoundPreference = {
  isEnabled: () => boolean
  setEnabled: (enabled: boolean) => void
}

// Cada app guarda su preferencia con su propia clave: apagar el timbre del panel no apaga el de la app.
export function createSoundPreference(storageKey: string): SoundPreference {
  return {
    isEnabled() {
      try {
        return localStorage.getItem(storageKey) !== 'off'
      } catch {
        return true
      }
    },
    setEnabled(enabled) {
      try {
        localStorage.setItem(storageKey, enabled ? 'on' : 'off')
      } catch {
        // Sin almacenamiento disponible la preferencia dura solo esta visita.
      }
    },
  }
}

let audioContext: AudioContext | null = null

function getAudioContext() {
  if (audioContext) return audioContext

  const Ctor = window.AudioContext ?? (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext
  if (!Ctor) return null

  audioContext = new Ctor()
  return audioContext
}

// Mantiene listo el sonido. Los navegadores solo dejan sonar despues de un toque, y Safari en iPhone ademas
// lo vuelve a pausar al salir de la pagina o al entrar una llamada: por eso se reactiva en cada toque, no solo en el primero.
// Se escuchan varios eventos porque Safari solo cuenta como "toque valido" el final del gesto (touchend / click).
const UNLOCK_EVENTS = ['pointerup', 'touchend', 'click', 'keydown'] as const

function keepAudioUnlocked() {
  const unlock = () => {
    const context = getAudioContext()
    if (context && context.state !== 'running') void context.resume().catch(() => {})
  }

  UNLOCK_EVENTS.forEach((name) => window.addEventListener(name, unlock, { passive: true }))

  return () => UNLOCK_EVENTS.forEach((name) => window.removeEventListener(name, unlock))
}

// Timbre de dos notas, generado en el momento (no necesita un archivo de audio).
export function playChime() {
  try {
    // El navegador solo deja vibrar despues de un toque en la pagina; antes de eso ni se intenta.
    if (navigator.userActivation?.hasBeenActive ?? true) navigator.vibrate?.([120, 60, 120])
  } catch {
    // Algunos navegadores no permiten vibrar; no es un error.
  }

  const context = getAudioContext()
  if (!context) return
  void context.resume().catch(() => {})

  const start = context.currentTime + 0.02
  const notes = [
    { frequency: 880, at: 0 },
    { frequency: 1174.66, at: 0.16 },
  ]

  for (const note of notes) {
    const oscillator = context.createOscillator()
    const gain = context.createGain()

    oscillator.type = 'sine'
    oscillator.frequency.value = note.frequency
    gain.gain.setValueAtTime(0.0001, start + note.at)
    gain.gain.exponentialRampToValueAtTime(0.25, start + note.at + 0.02)
    gain.gain.exponentialRampToValueAtTime(0.0001, start + note.at + 0.32)

    oscillator.connect(gain).connect(context.destination)
    oscillator.start(start + note.at)
    oscillator.stop(start + note.at + 0.34)
  }
}

export function BellIcon({ size = 20 }: { size?: number }) {
  return (
    <svg aria-hidden="true" fill="none" height={size} stroke="currentColor" strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" viewBox="0 0 24 24" width={size}>
      <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
      <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
    </svg>
  )
}

// "hace 5 min", "hace 2 h"... y la fecha completa cuando ya paso mas de un dia.
export function timeAgo(value: string) {
  const minutes = Math.floor((Date.now() - new Date(value).getTime()) / 60_000)

  if (Number.isNaN(minutes)) return ''
  if (minutes < 1) return 'hace un momento'
  if (minutes < 60) return `hace ${minutes} min`
  if (minutes < 60 * 24) return `hace ${Math.floor(minutes / 60)} h`

  return new Date(value).toLocaleString('es-MX', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
}

// --- Centro de notificaciones ---------------------------------------------------------------------

type CenterOptions = {
  // GET /notifications/summary con el cliente HTTP de la app.
  fetchSummary: () => Promise<NotificationSummary>
  // Cada cuanto se pregunta al servidor si llego algo nuevo.
  pollMs: number
  // true: no se consulta mientras la app esta en segundo plano (se consulta al volver a ella).
  onlyWhileVisible?: boolean
  sound: SoundPreference
}

type ProviderProps = {
  // Hay alguien con sesion que recibe notificaciones y no esta en una pantalla de acceso.
  enabled: boolean
  // Se toco el aviso emergente.
  onOpen: (item: NotificationItem) => void | Promise<void>
  children: ReactNode
}

// Crea el proveedor y el hook de una app. Consulta el resumen cada cierto tiempo y, cuando llega una
// notificacion nueva, muestra el aviso emergente y toca el timbre.
export function createNotificationCenter(options: CenterOptions) {
  const Context = createContext<NotificationsState>({ unread: 0, refresh: () => {} })

  const useNotifications = () => useContext(Context)

  function NotificationsProvider({ enabled, onOpen, children }: ProviderProps) {
    const [unread, setUnread] = useState(0)
    const [toast, setToast] = useState<NotificationItem | null>(null)
    // La notificacion mas reciente que ya se vio (y cuantas habia sin leer). La primera consulta solo la
    // anota, sin avisar de lo que ya estaba ahi.
    const lastSeen = useRef<{ id: string | null; at: number | null; unread: number }>({ id: null, at: null, unread: 0 })
    const started = useRef(false)
    // Se lee al momento de consultar: asi reacciona al iniciar o cerrar sesion sin recrear `refresh`.
    // Este efecto va antes que el de las consultas para que ya este al dia cuando aquel arranca.
    const enabledRef = useRef(enabled)
    useEffect(() => {
      enabledRef.current = enabled
    }, [enabled])

    const refresh = useCallback(() => {
      if (!enabledRef.current) return

      options
        .fetchSummary()
        .then(({ no_leidas, ultima }) => {
          setUnread(no_leidas)

          // `ultima` es la mas reciente SIN LEER. Al leer la mas nueva pasa a ser una anterior, que no es
          // un aviso nuevo: solo se avisa si es posterior a la ultima vista (o del mismo segundo y ahora
          // hay mas sin leer que antes).
          const seen = lastSeen.current
          const at = ultima ? new Date(ultima.fecha).getTime() : null
          const isNew = ultima !== null && at !== null && ultima.id !== seen.id && (seen.at === null || at > seen.at || (at === seen.at && no_leidas > seen.unread))

          if (started.current && ultima && isNew) {
            setToast(ultima)
            if (options.sound.isEnabled()) playChime()
          }

          // La referencia nunca retrocede a una notificacion mas vieja.
          lastSeen.current = ultima && at !== null && (seen.at === null || at >= seen.at) ? { id: ultima.id, at, unread: no_leidas } : { ...seen, unread: no_leidas }
          started.current = true
        })
        // Sin conexion o con la sesion vencida no se molesta al usuario: se reintenta en la siguiente vuelta.
        .catch(() => {})
    }, [])

    useEffect(() => {
      if (!enabled) {
        setUnread(0)
        setToast(null)
        lastSeen.current = { id: null, at: null, unread: 0 }
        started.current = false
        return
      }

      refresh()
      const stopUnlocking = keepAudioUnlocked()
      const timer = window.setInterval(() => {
        if (options.onlyWhileVisible && document.hidden) return
        refresh()
      }, options.pollMs)
      // Al volver a la app se consulta de inmediato, sin esperar a la siguiente vuelta.
      const onVisible = () => {
        if (!document.hidden) refresh()
      }
      document.addEventListener('visibilitychange', onVisible)

      return () => {
        window.clearInterval(timer)
        document.removeEventListener('visibilitychange', onVisible)
        stopUnlocking()
      }
    }, [enabled, refresh])

    useEffect(() => {
      if (!toast) return
      const timer = window.setTimeout(() => setToast(null), TOAST_MS)

      return () => window.clearTimeout(timer)
    }, [toast])

    const tone = notificationTone(toast?.tipo ?? null)

    return (
      <Context.Provider value={{ unread, refresh }}>
        {children}

        {toast && (
          <div className="pointer-events-none fixed inset-x-0 top-3 z-50 flex justify-center px-3 anim-fade-up" role="status">
            <div
              className="pointer-events-auto flex w-full max-w-md items-start gap-3 rounded-2xl p-4"
              style={{ background: `linear-gradient(135deg, ${dual('#1f2a44', '#ffffff')}, var(--pb-card-2))`, border: `1px solid ${alpha(tone.accent, 45.1)}`, boxShadow: `0 18px 40px ${shade(0.6)}` }}
            >
              <button
                className="flex min-w-0 flex-1 items-start gap-3 text-left"
                onClick={() => {
                  const opened = toast
                  setToast(null)
                  // Al terminar (por ejemplo, de marcarlo como leido) se actualiza el contador.
                  void Promise.resolve(onOpen(opened)).finally(refresh)
                }}
                type="button"
              >
                <span className="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl" style={{ background: alpha(tone.accent, 14.9), color: tone.icon }}>
                  <BellIcon size={18} />
                </span>
                <span className="min-w-0">
                  <span className="block font-display text-sm font-bold text-ink">{toast.titulo}</span>
                  <span className="block text-sm text-ink-70">{toast.mensaje}</span>
                </span>
              </button>
              <button aria-label="Cerrar aviso" className="shrink-0 rounded-lg px-2 py-1 text-sm text-ink-40 hover:text-ink-80" onClick={() => setToast(null)} type="button">
                ✕
              </button>
            </div>
          </div>
        )}
      </Context.Provider>
    )
  }

  return { NotificationsProvider, useNotifications }
}
