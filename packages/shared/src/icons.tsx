import { Icon as IconifyIcon, addCollection } from '@iconify/react'
import type { CSSProperties } from 'react'
import { PHOSPHOR_SUBSET } from './icon-data'

// Los iconos vienen embebidos (sin peticiones a la API de Iconify), asi funcionan offline.
addCollection(PHOSPHOR_SUBSET)

// Nombre por funcion -> icono de Phosphor (estilo duotone) y su color por defecto: una variable del tema
// (--pb-icon-*, en theme.css) para que el icono tambien se lea sobre el fondo claro.
const ICONS = {
  points: ['ph:star-duotone', 'var(--pb-icon-gold)'],
  pointsSolid: ['ph:star-fill', 'var(--pb-icon-gold)'],
  reward: ['ph:gift-duotone', 'var(--pb-icon-purple-hi)'],
  island: ['ph:island-duotone', 'var(--pb-icon-green-hi)'],
  user: ['ph:user-duotone', 'currentColor'],
  avatar: ['ph:user-circle-duotone', 'var(--pb-icon-gold-hi)'],
  scan: ['ph:scan-duotone', 'var(--pb-icon-green-hi)'],
  camera: ['ph:camera-duotone', 'var(--pb-icon-green-hi)'],
  qr: ['ph:qr-code-duotone', 'var(--pb-icon-blue)'],
  sword: ['ph:sword-duotone', 'var(--pb-icon-gold-hi)'],
  key: ['ph:key-duotone', 'var(--pb-icon-gold-hi)'],
  shield: ['ph:shield-check-duotone', 'var(--pb-icon-violet)'],
  check: ['ph:check-bold', 'currentColor'],
  close: ['ph:x-bold', 'currentColor'],
  lock: ['ph:lock-duotone', 'currentColor'],
  lockSolid: ['ph:lock-simple-fill', 'currentColor'],
  business: ['ph:storefront-duotone', 'var(--pb-icon-gold-hi)'],
  phone: ['ph:phone-duotone', 'currentColor'],
  location: ['ph:map-pin-duotone', 'currentColor'],
  ticket: ['ph:ticket-duotone', 'var(--pb-icon-purple-hi)'],
  palette: ['ph:palette-duotone', 'var(--pb-icon-purple-hi)'],
  target: ['ph:target-duotone', 'var(--pb-icon-gold)'],
  trophy: ['ph:trophy-duotone', 'var(--pb-icon-gold)'],
  coins: ['ph:coins-duotone', 'var(--pb-icon-gold)'],
  money: ['ph:currency-circle-dollar-duotone', 'var(--pb-icon-green)'],
  calendar: ['ph:calendar-duotone', 'var(--pb-icon-blue)'],
  history: ['ph:clock-counter-clockwise-duotone', 'var(--pb-icon-blue)'],
  structure: ['ph:house-duotone', 'var(--pb-icon-amber)'],
  decoration: ['ph:tree-duotone', 'var(--pb-icon-green-hi)'],
  pet: ['ph:dog-duotone', 'var(--pb-icon-amber)'],
  terrain: ['ph:plant-duotone', 'var(--pb-icon-lime)'],
  element: ['ph:puzzle-piece-duotone', 'var(--pb-icon-violet)'],
  arrowRight: ['ph:arrow-right-bold', 'currentColor'],
  edit: ['ph:pencil-simple-duotone', 'var(--pb-icon-gold-hi)'],
  stats: ['ph:chart-bar-duotone', 'var(--pb-icon-blue)'],
  logout: ['ph:sign-out-duotone', 'var(--pb-icon-red-hi)'],
  pending: ['ph:hourglass-duotone', 'currentColor'],
  adjust: ['ph:scales-duotone', 'var(--pb-icon-violet)'],
  clients: ['ph:users-three-duotone', 'var(--pb-icon-purple)'],
  clipboard: ['ph:clipboard-text-duotone', 'var(--pb-icon-blue)'],
  product: ['ph:package-duotone', 'var(--pb-icon-amber)'],
  receipt: ['ph:receipt-duotone', 'var(--pb-icon-blue)'],
  construction: ['ph:barricade-duotone', 'var(--pb-icon-gold)'],
  empty: ['ph:tray-duotone', 'currentColor'],
  success: ['ph:check-circle-duotone', 'var(--pb-icon-green)'],
  error: ['ph:x-circle-duotone', 'var(--pb-icon-red)'],
  warning: ['ph:warning-circle-duotone', 'var(--pb-icon-gold)'],
  // Decoracion de la isla.
  cloud: ['ph:cloud-fill', '#cbd5e1'],
  house: ['ph:house-fill', '#fbbf24'],
  tree: ['ph:tree-fill', '#047857'],
  pine: ['ph:tree-evergreen-fill', '#065f46'],
  flower: ['ph:flower-fill', '#f9a8d4'],
  dog: ['ph:dog-fill', '#92400e'],
  fountain: ['ph:drop-fill', '#38bdf8'],
  rock: ['ph:mountains-fill', '#64748b'],
  castle: ['ph:castle-turret-fill', '#e2e8f0'],
} as const satisfies Record<string, readonly [string, string]>

export type IconName = keyof typeof ICONS

type IconProps = {
  name: IconName
  className?: string
  // Color del icono; 'currentColor' hereda el color del texto.
  color?: string
  style?: CSSProperties
  label?: string
}

// Icono de la interfaz. Mide 1em: el tamaño se controla con clases text-* igual que el texto.
export function Icon({ name, className = '', color, style, label }: IconProps) {
  const [icon, defaultColor] = ICONS[name]

  return (
    <IconifyIcon
      aria-hidden={label ? undefined : true}
      aria-label={label}
      className={`inline-block shrink-0 align-[-0.125em] ${className}`}
      icon={icon}
      role={label ? 'img' : undefined}
      style={{ color: color ?? defaultColor, ...style }}
    />
  )
}
