// Componentes visuales del diseño de Figma, comunes a user-app y admin-app.
import { useRef, useState } from 'react'
import type { ButtonHTMLAttributes, CSSProperties, InputHTMLAttributes, PointerEvent, ReactNode } from 'react'
import { alpha, dual, glow, shade, tone } from './colors'
import type { Tone } from './colors'
import { Icon } from './icons'
import type { IconName } from './icons'
import { islandForLevel } from './islands'
import type { Island } from './islands'

export { Icon }
export type { IconName }

type ButtonVariant = 'gold' | 'ghost' | 'purple' | 'green' | 'danger'

const buttonStyles: Record<ButtonVariant, CSSProperties> = {
  gold: {
    background: 'linear-gradient(135deg, #f59e0b 0%, #d97706 100%)',
    color: '#0d0a00',
    boxShadow: `0 4px 20px ${glow('#f59e0b', 40)}, inset 0 1px 0 rgba(255,255,255,0.2)`,
  },
  ghost: {
    border: '1px solid rgba(245,158,11,0.4)',
    color: 'var(--pb-gold-ink)',
    background: 'rgba(245,158,11,0.06)',
  },
  purple: {
    background: 'linear-gradient(135deg, #7c3aed 0%, #6d28d9 100%)',
    color: '#fff',
    boxShadow: `0 4px 20px ${glow('#7c3aed', 40)}`,
  },
  green: {
    background: 'linear-gradient(135deg, #10b981 0%, #059669 100%)',
    color: '#fff',
    boxShadow: `0 4px 16px ${glow('#10b981', 35)}`,
  },
  danger: {
    background: 'linear-gradient(135deg, #ef4444 0%, #dc2626 100%)',
    color: '#fff',
    boxShadow: `0 4px 16px ${glow('#ef4444', 35)}`,
  },
}

const buttonSizes = {
  sm: 'py-2 px-4 text-sm',
  md: 'py-3 px-6 text-base',
  lg: 'py-4 px-8 text-lg',
}

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & {
  variant?: ButtonVariant
  size?: keyof typeof buttonSizes
}

// Fondo de las pantallas de acceso: el fondo de la app arriba que baja a un ambar del color del proyecto.
export const GLOW_SCREEN_BACKGROUND = `linear-gradient(180deg, var(--pb-bg) 0%, var(--pb-bg) 35%, ${dual('#1a1408', '#fbf0d9')} 75%, ${dual('#2b1d06', '#f6dfae')} 100%)`

// Boton principal con brillo: relleno claro arriba, halo de color alrededor y texto blanco.
// El blanco solo no contrasta con el dorado claro: lleva un contorno oscuro del mismo tono para leerse bien.
const glowTones = {
  gold: {
    background: 'linear-gradient(180deg, #fbbf24 0%, #f59e0b 45%, #d97706 100%)',
    textShadow: '0 1px 1px #7c2d12, 0 0 1px #7c2d12, 0 0 6px rgba(124,45,18,0.55)',
    boxShadow: `0 0 0 1px rgba(253,230,138,0.5) inset, 0 1px 0 rgba(255,255,255,0.5) inset, 0 0 28px ${glow('#f59e0b', 45)}, 0 10px 32px ${glow('#f59e0b', 30)}`,
  },
  green: {
    background: 'linear-gradient(180deg, #34d399 0%, #10b981 45%, #059669 100%)',
    textShadow: '0 1px 1px #064e3b, 0 0 1px #064e3b, 0 0 6px rgba(6,78,59,0.55)',
    boxShadow: `0 0 0 1px rgba(167,243,208,0.5) inset, 0 1px 0 rgba(255,255,255,0.45) inset, 0 0 24px ${glow('#10b981', 45)}, 0 8px 26px ${glow('#10b981', 30)}`,
  },
} satisfies Record<string, CSSProperties>

type GlowButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & {
  tone?: keyof typeof glowTones
  // Version baja para ir junto a un campo de texto.
  compact?: boolean
  // Mismo tamaño que Button size="sm", para formularios dentro de tarjetas.
  small?: boolean
}

export function GlowButton({ tone = 'gold', compact = false, small = false, className = '', type = 'button', style, ...props }: GlowButtonProps) {
  const sizeClass = small ? 'rounded-xl py-2 px-4 text-sm' : compact ? 'rounded-[20px] min-h-12 px-5 text-sm' : 'rounded-[20px] min-h-[60px] px-8 text-lg'

  return (
    <button
      className={`inline-flex items-center justify-center gap-2 font-display font-bold tracking-wider text-white transition-all hover:brightness-110 active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-45 disabled:shadow-none disabled:hover:brightness-100 disabled:active:scale-100 ${sizeClass} ${className}`}
      style={{ ...glowTones[tone], ...style }}
      type={type}
      {...props}
    />
  )
}

export function Button({ variant = 'gold', size = 'md', className = '', type = 'button', style, ...props }: ButtonProps) {
  return (
    <button
      className={`font-display font-bold tracking-wider rounded-xl transition-all active:scale-95 disabled:cursor-not-allowed disabled:opacity-50 disabled:active:scale-100 ${buttonSizes[size]} ${className}`}
      style={{ ...buttonStyles[variant], ...style }}
      type={type}
      {...props}
    />
  )
}

// Boton pequeño de accion dentro de tarjetas (Editar, Desactivar, Confirmar...).
type ChipTone = 'neutral' | 'green' | 'red' | 'gold' | 'purple' | 'blue'

const chipTones: Record<ChipTone, CSSProperties> = {
  neutral: { background: 'var(--pb-veil-5)', color: 'var(--pb-ink-50)' },
  green: { background: alpha('var(--pb-green)', 15), color: 'var(--pb-green-ink)' },
  red: { background: alpha('var(--pb-red)', 10), color: 'var(--pb-red-ink)' },
  gold: { background: alpha('var(--pb-gold)', 15), color: 'var(--pb-gold-ink)' },
  purple: { background: alpha('var(--pb-purple)', 18), color: 'var(--pb-purple-ink)' },
  blue: { background: alpha('var(--pb-blue)', 15), color: 'var(--pb-blue-ink)' },
}

export function ChipButton({ tone = 'neutral', className = '', type = 'button', style, ...props }: ButtonHTMLAttributes<HTMLButtonElement> & { tone?: ChipTone }) {
  return (
    <button
      className={`py-1.5 px-3 rounded-xl text-xs font-display font-bold tracking-wide transition-all active:scale-95 disabled:cursor-not-allowed disabled:opacity-40 ${className}`}
      style={{ ...chipTones[tone], ...style }}
      type={type}
      {...props}
    />
  )
}

// `glow` es el color del halo de la tarjeta (cualquier color; de preferencia una variable del tema).
export function Card({ children, className = '', glow: halo }: { children: ReactNode; className?: string; glow?: string }) {
  return (
    <div
      className={`rounded-2xl p-4 ${className}`}
      style={{
        background: 'linear-gradient(160deg, var(--pb-card-1) 0%, var(--pb-card-2) 100%)',
        border: '1px solid var(--pb-veil-7)',
        boxShadow: halo ? `0 8px 32px ${shade(0.4)}, 0 0 0 1px ${alpha(halo, 18.82)}, 0 4px 16px ${alpha(halo, 12.55)}` : `0 8px 32px ${shade(0.4)}`,
      }}
    >
      {children}
    </div>
  )
}

export function ProgressBar({ current, max, color = 'var(--pb-gold)', height = 8 }: { current: number; max: number; color?: string; height?: number }) {
  const pct = max > 0 ? Math.min(100, Math.max(0, (current / max) * 100)) : 0

  return (
    <div
      aria-valuemax={max}
      aria-valuemin={0}
      aria-valuenow={current}
      className="w-full rounded-full overflow-hidden"
      role="progressbar"
      style={{ height, background: 'var(--pb-veil-8)' }}
    >
      <div
        className="h-full rounded-full transition-all duration-700"
        style={{ width: `${pct}%`, background: `linear-gradient(90deg, ${alpha(color, 60)} 0%, ${color} 100%)`, boxShadow: `0 0 8px ${glow(color, 37.65)}` }}
      />
    </div>
  )
}

export function LevelBadge({ level, size = 'md' }: { level: number | string; size?: 'sm' | 'md' | 'lg' }) {
  const sizes = { sm: 'text-xs px-2 py-0.5', md: 'text-sm px-3 py-1', lg: 'text-base px-4 py-1.5' }

  return (
    <span
      className={`inline-block font-display font-bold tracking-widest rounded-full ${sizes[size]}`}
      style={{ background: `linear-gradient(135deg, ${alpha('var(--pb-gold)', 13.33)}, ${alpha('var(--pb-gold)', 26.67)})`, border: `1px solid ${alpha('var(--pb-gold)', 40)}`, color: 'var(--pb-gold-hi)' }}
    >
      NV. {level}
    </span>
  )
}

export function BackButton({ onBack }: { onBack: () => void }) {
  return (
    <button
      aria-label="Volver"
      className="w-11 h-11 shrink-0 rounded-xl flex items-center justify-center transition-all active:scale-90"
      onClick={onBack}
      style={{ background: 'var(--pb-veil-6)', border: '1px solid var(--pb-veil-10)', color: 'var(--pb-body)' }}
      type="button"
    >
      <svg fill="none" height="18" stroke="currentColor" strokeLinecap="round" strokeLinejoin="round" strokeWidth="2.5" viewBox="0 0 24 24" width="18">
        <path d="M19 12H5M12 5l-7 7 7 7" />
      </svg>
    </button>
  )
}

export function ScreenHeader({ title, onBack, right }: { title: string; onBack?: () => void; right?: ReactNode }) {
  return (
    <div className="flex items-center justify-between gap-3 px-5 pt-5 pb-3">
      {onBack ? <BackButton onBack={onBack} /> : <div className="w-11" />}
      <h1 className="font-display font-bold text-xl tracking-wider text-ink text-center truncate">{title}</h1>
      <div className="w-11 flex justify-end">{right}</div>
    </div>
  )
}

export function ChevronRight({ size = 18 }: { size?: number }) {
  return (
    <svg className="text-ink-30" fill="none" height={size} stroke="currentColor" strokeLinecap="round" strokeWidth="2" viewBox="0 0 24 24" width={size}>
      <path d="M9 18l6-6-6-6" />
    </svg>
  )
}

// Estados del backend (y algunos del diseño) con su color.
const statusMap: Record<string, { label: string; tone: Tone }> = {
  COMPLETADO: { label: 'Completado', tone: 'green' },
  PENDIENTE: { label: 'Pendiente', tone: 'gold' },
  CANCELADO: { label: 'Cancelado', tone: 'red' },
  CONFIRMADO: { label: 'Confirmado', tone: 'blue' },
  ACTIVO: { label: 'Activo', tone: 'green' },
  ACTIVA: { label: 'Activa', tone: 'green' },
  INACTIVO: { label: 'Inactivo', tone: 'gray' },
  INACTIVA: { label: 'Inactiva', tone: 'gray' },
  SUSPENDIDO: { label: 'Suspendido', tone: 'red' },
  BAJA: { label: 'Dado de baja', tone: 'gray' },
  USADO: { label: 'Usado', tone: 'green' },
  EXPIRADO: { label: 'Expirado', tone: 'gray' },
  AGOTADA: { label: 'Agotada', tone: 'red' },
  ACEPTADA: { label: 'Aceptada', tone: 'green' },
  RECHAZADA: { label: 'Rechazada', tone: 'red' },
}

// Color de cada estado, para pintar otros elementos (un icono, un borde) igual que su etiqueta.
export const statusTone = (status: string): Tone => statusMap[status.toUpperCase()]?.tone ?? 'gray'

export function StatusChip({ status, label }: { status: string; label?: string }) {
  const cfg = statusMap[status.toUpperCase()] ?? { label: status, tone: 'gray' as const }
  const color = tone(cfg.tone)

  return (
    <span className="inline-block text-xs font-bold px-2 py-0.5 rounded-full font-display tracking-wide whitespace-nowrap" style={{ color: color.ink, background: alpha(color.fill, 12.55) }}>
      {label ?? cfg.label}
    </span>
  )
}

// `error` muestra el mensaje debajo del campo, lo marca en rojo y lo enlaza para lectores de pantalla.
// `valid` pone una palomita verde dentro del campo cuando lo escrito ya es correcto.
// `hint` va debajo del campo (por ejemplo, los requisitos de la contraseña) y tambien se enlaza al campo.
type InputFieldProps = InputHTMLAttributes<HTMLInputElement> & { label: string; error?: string; valid?: boolean; hint?: ReactNode }

export function InputField({ label, id, error, valid = false, hint, className = '', type, style, ...props }: InputFieldProps) {
  const inputId = id ?? `field-${label.toLowerCase().replace(/[^a-z0-9]+/g, '-')}`
  const errorId = `${inputId}-error`
  const hintId = `${inputId}-hint`
  const isPassword = type === 'password'
  const [visible, setVisible] = useState(false)
  const showValid = valid && !error
  const describedBy = [error ? errorId : '', hint ? hintId : ''].filter(Boolean).join(' ') || undefined
  // Espacio a la derecha para el ojo (48px) y la palomita (32px) sin que el texto quede debajo.
  const paddingRight = (isPassword ? 48 : 12) + (showValid ? 32 : 0)

  return (
    <div className={`flex flex-col gap-1.5 ${className}`}>
      <label className="text-xs font-display font-semibold tracking-widest uppercase text-ink-60" htmlFor={inputId}>
        {label}
      </label>
      <div className="relative">
        <input
          aria-describedby={describedBy}
          aria-invalid={error ? true : undefined}
          className={`pb-input ${error ? 'pb-input-error' : showValid ? 'pb-input-valid' : ''}`}
          id={inputId}
          style={isPassword || showValid ? { paddingRight, ...style } : style}
          type={isPassword && visible ? 'text' : type}
          {...props}
        />
        {showValid && (
          <span className={`pointer-events-none absolute inset-y-0 flex items-center text-lg ${isPassword ? 'right-12' : 'right-3.5'}`}>
            <Icon label="Correcto" name="success" />
          </span>
        )}
        {/* Ojo para ver lo que se escribio: evita errores sin pedir confirmar la contraseña. */}
        {isPassword && (
          <button
            aria-controls={inputId}
            aria-label={visible ? 'Ocultar contraseña' : 'Mostrar contraseña'}
            aria-pressed={visible}
            className="absolute inset-y-0 right-0 flex w-12 items-center justify-center text-ink-60 transition-colors hover:text-ink"
            onClick={() => setVisible((v) => !v)}
            type="button"
          >
            <svg aria-hidden="true" fill="none" height="20" stroke="currentColor" strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" viewBox="0 0 24 24" width="20">
              <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z" />
              <circle cx="12" cy="12" r="3" />
              {visible && <path d="M3 3l18 18" />}
            </svg>
          </button>
        )}
      </div>
      {error && (
        <p className="flex items-center gap-1.5 text-xs font-semibold text-red-hi" id={errorId}>
          <Icon color="currentColor" name="warning" />
          {error}
        </p>
      )}
      {hint && <div id={hintId}>{hint}</div>}
    </div>
  )
}

export function FieldLabel({ children, htmlFor }: { children: ReactNode; htmlFor?: string }) {
  return (
    <label className="text-xs font-display font-semibold tracking-widest uppercase text-ink-50" htmlFor={htmlFor}>
      {children}
    </label>
  )
}

export function SectionTitle({ children, className = '' }: { children: ReactNode; className?: string }) {
  return <p className={`text-xs font-display font-bold tracking-widest text-ink-50 uppercase ${className}`}>{children}</p>
}

const noticeTones = { error: 'red', success: 'green', info: 'blue' } as const

// Mensaje de exito o error en el estilo del diseño.
export function Notice({ tone: kind, children }: { tone: 'error' | 'success' | 'info'; children: ReactNode }) {
  const color = tone(noticeTones[kind])

  return (
    <p className="rounded-xl px-4 py-3 text-sm font-semibold" role={kind === 'error' ? 'alert' : 'status'} style={{ background: alpha(color.fill, 7.06), border: `1px solid ${alpha(color.fill, 20.78)}`, color: color.ink }}>
      {children}
    </p>
  )
}

export function FilterTabs<T extends string>({
  options,
  value,
  onChange,
  accent = 'gold',
}: {
  options: { key: T; label: string }[]
  value: T
  onChange: (value: T) => void
  accent?: 'gold' | 'purple'
}) {
  const active = accent === 'gold'
    ? { background: alpha('var(--pb-gold)', 18), border: `1px solid ${alpha('var(--pb-gold)', 40)}`, color: 'var(--pb-gold-hi)' }
    : { background: alpha('var(--pb-purple-ink)', 18), border: `1px solid ${alpha('var(--pb-purple-ink)', 40)}`, color: 'var(--pb-purple-ink)' }

  return (
    <div className="flex gap-2 overflow-x-auto" style={{ scrollbarWidth: 'none' }}>
      {options.map((option) => (
        <button
          className="px-3 py-1.5 rounded-xl text-xs font-display font-bold tracking-wide whitespace-nowrap transition-all"
          key={option.key}
          onClick={() => onChange(option.key)}
          style={value === option.key ? active : { background: 'var(--pb-veil-4)', border: '1px solid var(--pb-veil-6)', color: 'var(--pb-ink-40)' }}
          type="button"
        >
          {option.label}
        </button>
      ))}
    </div>
  )
}

export function EmptyState({ icon = 'empty', title = 'Sin registros', text }: { icon?: IconName; title?: string; text?: string }) {
  return (
    <div className="text-center py-12 text-ink-30">
      <Icon className="mx-auto mb-2 text-4xl opacity-70" color="currentColor" name={icon} />
      <p className="font-display font-bold">{title}</p>
      {text && <p className="text-xs mt-1">{text}</p>}
    </div>
  )
}

export function LoadingState({ text = 'Cargando...' }: { text?: string }) {
  return <p className="py-8 text-center text-sm font-display font-semibold tracking-widest uppercase text-ink-40">{text}</p>
}

// Esqueletos de carga: bloques con la forma del contenido que late mientras llega la respuesta (quietos si el sistema
// pide reducir el movimiento). Los estilos estan en theme.css (.pb-skeleton y .pb-skeleton-group).

// Un bloque. El tamaño y la forma van en `className` (por ejemplo "h-3 w-1/2" o "h-10 w-10 rounded-full").
export function Skeleton({ className = '', style }: { className?: string; style?: CSSProperties }) {
  return <span aria-hidden="true" className={`pb-skeleton block ${className}`} style={style} />
}

// Envuelve un esqueleto: lo anuncia como "Cargando..." a los lectores de pantalla y lo muestra pasados 200 ms, para
// que no parpadee cuando la respuesta llega enseguida.
export function SkeletonGroup({ label = 'Cargando...', className = '', children }: { label?: string; className?: string; children: ReactNode }) {
  return (
    <div aria-busy="true" className={`pb-skeleton-group ${className}`} role="status">
      <span className="sr-only">{label}</span>
      {children}
    </div>
  )
}

// Tarjeta de lista: imagen (`square`), icono (`tile`), circulo chico o foto de perfil (`avatar`) a la izquierda, lineas de texto, una etiqueta a la derecha y, si se pide, una
// fila de botones abajo (como las tarjetas del panel). `lines` cuenta las lineas debajo del titulo.
export function SkeletonCard({
  lead = 'square',
  lines = 2,
  chip = false,
  actions = false,
}: {
  lead?: 'square' | 'tile' | 'circle' | 'avatar' | 'none'
  lines?: number
  chip?: boolean
  actions?: boolean
}) {
  return (
    <div className="pb-card flex flex-col gap-3 rounded-2xl p-4">
      <div className="flex items-center gap-4">
        {lead === 'square' && <Skeleton className="h-14 w-14 shrink-0 rounded-2xl" />}
        {lead === 'tile' && <Skeleton className="h-10 w-10 shrink-0 rounded-xl" />}
        {lead === 'circle' && <Skeleton className="h-10 w-10 shrink-0 rounded-full" />}
        {lead === 'avatar' && <Skeleton className="h-14 w-14 shrink-0 rounded-full" />}
        <div className="flex min-w-0 flex-1 flex-col gap-2">
          <Skeleton className="h-4 w-3/5" />
          {Array.from({ length: lines }, (_, index) => (
            <Skeleton className={`h-3 ${index % 2 === 0 ? 'w-2/5' : 'w-1/3'}`} key={index} />
          ))}
        </div>
        {chip && <Skeleton className="h-5 w-16 shrink-0 rounded-full" />}
      </div>
      {actions && (
        <div className="flex gap-2">
          <Skeleton className="h-7 w-16 rounded-lg" />
          <Skeleton className="h-7 w-24 rounded-lg" />
        </div>
      )}
    </div>
  )
}

// Varias tarjetas de lista, en una columna (o en dos desde tablet con `grid`).
export function SkeletonList({
  count = 4,
  grid = false,
  label,
  ...card
}: { count?: number; grid?: boolean; label?: string } & Parameters<typeof SkeletonCard>[0]) {
  return (
    <SkeletonGroup className={`grid gap-3 ${grid ? 'md:grid-cols-2' : ''}`} label={label}>
      {Array.from({ length: count }, (_, index) => (
        <SkeletonCard key={index} {...card} />
      ))}
    </SkeletonGroup>
  )
}

// Cielo detras de la isla, de dia o de noche segun la isla. Es parte de la escena, por eso no cambia con el tema.
const SKIES = {
  dia: {
    fondo: 'linear-gradient(180deg, #5b9fe6 0%, #8cc4f2 45%, #cfe6f7 78%, #f6dcc8 100%)',
    // Brillo del sol en la esquina.
    brillo: 'radial-gradient(circle, rgba(255,247,214,0.85) 0%, rgba(255,247,214,0) 65%)',
    nube: 'white',
    nubeOpacidad: 1,
    sombra: 'rgba(30,58,95,0.35)',
  },
  noche: {
    fondo: 'linear-gradient(180deg, #0b1230 0%, #18214a 45%, #2e2858 78%, #4a3466 100%)',
    // Resplandor suave de la luna.
    brillo: 'radial-gradient(circle, rgba(214,224,255,0.4) 0%, rgba(214,224,255,0) 60%)',
    nube: '#8e97c8',
    nubeOpacidad: 0.35,
    sombra: 'rgba(0,0,0,0.5)',
  },
}

// Nubes suaves del cielo: posicion vertical, ancho, duracion y retraso de la deriva.
const SKY_CLOUDS = [
  { top: '10%', width: 120, duration: 38, delay: -6, opacity: 0.85 },
  { top: '26%', width: 80, duration: 30, delay: -20, opacity: 0.6 },
  { top: '6%', width: 64, duration: 46, delay: -32, opacity: 0.5 },
]

// Isla flotante del cliente sobre su cielo: la que corresponde a `level` o, con `island`, una isla en particular.
export function IslandView({
  level = 1,
  island,
  size = 'lg',
  animate = true,
}: {
  level?: number
  island?: Island
  size?: 'sm' | 'md' | 'lg'
  animate?: boolean
}) {
  const h = size === 'lg' ? 260 : size === 'md' ? 200 : 160
  const isla = island ?? islandForLevel(level)
  const sky = SKIES[isla.noche ? 'noche' : 'dia']
  const tiltRef = useRef<HTMLDivElement>(null)

  // Inclinacion leve hacia el dedo o el mouse para dar sensacion de 3D.
  function onPointerMove(event: PointerEvent<HTMLDivElement>) {
    if (!animate || !tiltRef.current) return
    const box = event.currentTarget.getBoundingClientRect()
    const x = (event.clientX - box.left) / box.width - 0.5
    const y = (event.clientY - box.top) / box.height - 0.5
    tiltRef.current.style.transform = `rotateX(${(-y * 10).toFixed(2)}deg) rotateY(${(x * 14).toFixed(2)}deg)`
  }

  function onPointerLeave() {
    if (tiltRef.current) tiltRef.current.style.transform = ''
  }

  return (
    <div
      aria-hidden="true"
      // isolate: el z-index interno no compite con el encabezado fijo de la pagina.
      className="relative isolate flex items-center justify-center overflow-hidden rounded-3xl"
      onPointerLeave={onPointerLeave}
      onPointerMove={onPointerMove}
      style={{ height: h, background: sky.fondo }}
    >
      {/* Brillo del sol o de la luna. */}
      <div className="absolute" style={{ top: '-30%', right: '-10%', width: '70%', height: '90%', background: sky.brillo }} />

      {SKY_CLOUDS.map((cloud, i) => (
        <div
          className={`absolute ${animate ? 'anim-cloud' : ''}`}
          key={i}
          style={{
            top: cloud.top,
            // Posicion fija si no hay animacion (o el sistema pide reducir movimiento).
            left: `${10 + i * 30}%`,
            width: cloud.width,
            height: cloud.width * 0.32,
            opacity: cloud.opacity * sky.nubeOpacidad,
            background: sky.nube,
            borderRadius: 999,
            filter: 'blur(6px)',
            animationDuration: `${cloud.duration}s`,
            animationDelay: `${cloud.delay}s`,
          }}
        />
      ))}

      {/* Sombra en el "suelo" que se encoge cuando la isla sube. */}
      <div
        className={`absolute ${animate ? 'anim-island-shadow' : ''}`}
        style={{ bottom: '6%', width: '46%', height: '7%', background: sky.sombra, borderRadius: '50%', filter: 'blur(8px)' }}
      />

      {/* Caja fija: las islas mas anchas (la 15) se ajustan dentro sin crecer mas que las otras. */}
      <div className="relative z-10 h-[86%] w-[88%]" style={{ perspective: 700 }}>
        <div className="h-full w-full transition-transform duration-300 ease-out" ref={tiltRef} style={{ transformStyle: 'preserve-3d' }}>
          <img
            alt=""
            className={`h-full w-full select-none object-contain ${animate ? 'anim-island' : ''}`}
            draggable={false}
            src={isla.imagen}
            style={{ filter: 'drop-shadow(0 18px 18px rgba(15,23,42,0.35))' }}
          />
        </div>
      </div>
    </div>
  )
}

export const formatPoints = (value: number) => value.toLocaleString('es-MX')

export function formatDate(value: string | null | undefined, withTime = false) {
  if (!value) return '-'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return value

  return date.toLocaleDateString('es-MX', withTime ? { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' } : { day: '2-digit', month: 'short', year: 'numeric' })
}
