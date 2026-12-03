// Selector de tema (Automatico, Claro, Oscuro). Comun a user-app y admin-app.
// La preferencia se guarda en el navegador y se aplica al momento (ver theme.ts).
// ThemeChoice, al final, es la eleccion corta entre Oscuro y Claro de la pantalla para crear cuenta.
import { useId } from 'react'
import type { ReactNode } from 'react'
import { alpha } from './colors'
import { useThemePreference } from './theme'
import type { ThemePreference } from './theme'

const ICON_PROPS = { 'aria-hidden': true, className: 'shrink-0', fill: 'none', height: 16, stroke: 'currentColor', strokeLinecap: 'round', strokeLinejoin: 'round', strokeWidth: 2, viewBox: '0 0 24 24', width: 16 } as const

const OPTIONS: { key: ThemePreference; label: string; hint: string; icon: ReactNode }[] = [
  {
    key: 'auto',
    label: 'Automático',
    hint: 'Sigue el tema de tu dispositivo.',
    icon: (
      <svg {...ICON_PROPS}>
        <circle cx="12" cy="12" r="9" />
        <path d="M12 3v18a9 9 0 0 0 0-18z" fill="currentColor" stroke="none" />
      </svg>
    ),
  },
  {
    key: 'light',
    label: 'Claro',
    hint: 'Fondo claro, para lugares con mucha luz.',
    icon: (
      <svg {...ICON_PROPS}>
        <circle cx="12" cy="12" r="4" />
        <path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" />
      </svg>
    ),
  },
  {
    key: 'dark',
    label: 'Oscuro',
    hint: 'El tema original de la app.',
    icon: (
      <svg {...ICON_PROPS}>
        <path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z" />
      </svg>
    ),
  },
]

export function ThemeSelector({ className = '' }: { className?: string }) {
  const [preference, setPreference] = useThemePreference()
  const name = useId()
  const current = OPTIONS.find((option) => option.key === preference) ?? OPTIONS[2]

  return (
    <fieldset className={`pb-soft rounded-xl p-3 ${className}`}>
      <legend className="sr-only">Tema de la app</legend>
      <div aria-hidden="true" className="mb-2.5 flex items-baseline justify-between gap-3 px-1">
        <span className="text-sm font-semibold text-ink">Tema</span>
        <span className="text-right text-xs text-ink-40">{current.hint}</span>
      </div>
      {/* Botones de opcion nativos (ocultos a la vista): se manejan con las flechas del teclado. */}
      <div className="grid grid-cols-3 gap-1 rounded-xl p-1" style={{ background: 'var(--pb-veil-6)' }}>
        {OPTIONS.map((option) => {
          const active = option.key === preference

          return (
            <label
              className={`flex min-h-11 cursor-pointer items-center justify-center gap-1 rounded-lg px-1 font-display text-[13px] font-bold tracking-wide transition-colors has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-gold ${active ? 'text-gold-hi' : 'text-ink-50'}`}
              key={option.key}
              style={active ? { background: alpha('var(--pb-gold)', 18), boxShadow: `inset 0 0 0 1px ${alpha('var(--pb-gold)', 40)}` } : undefined}
            >
              <input checked={active} className="sr-only" name={name} onChange={() => setPreference(option.key)} type="radio" value={option.key} />
              {option.icon}
              {option.label}
            </label>
          )
        })}
      </div>
    </fieldset>
  )
}

// Al crear la cuenta: Oscuro o Claro, con el mismo aspecto que los campos del formulario. Se aplica al momento, asi
// la pantalla misma muestra como se vera la app. Si la preferencia guardada es Automatico, ninguna aparece marcada.
// Primero Oscuro, el tema original.
const CHOICES = OPTIONS.filter((option) => option.key !== 'auto').reverse()

export function ThemeChoice({ hint }: { hint?: string }) {
  const [preference, setPreference] = useThemePreference()
  const name = useId()
  const hintId = `${name}-hint`

  return (
    <fieldset aria-describedby={hint ? hintId : undefined} className="flex flex-col gap-1.5">
      <legend className="mb-1.5 font-display text-xs font-semibold uppercase tracking-widest text-ink-60">Tema de la app</legend>
      {/* Botones de opcion nativos (ocultos a la vista): se manejan con las flechas del teclado. */}
      <div className="grid grid-cols-2 gap-3">
        {CHOICES.map((option) => {
          const active = option.key === preference

          return (
            <label
              className={`flex min-h-12 cursor-pointer items-center justify-center gap-2 rounded-xl px-3 font-display text-sm font-bold tracking-wider transition-colors has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-gold ${active ? 'text-gold-hi' : 'text-ink-60'}`}
              key={option.key}
              style={
                active
                  ? { background: alpha('var(--pb-gold)', 16), border: `1px solid ${alpha('var(--pb-gold)', 55)}` }
                  : { background: 'var(--pb-field-bg)', border: '1px solid var(--pb-field-line)' }
              }
            >
              <input checked={active} className="sr-only" name={name} onChange={() => setPreference(option.key)} type="radio" value={option.key} />
              {option.icon}
              {option.label}
            </label>
          )
        })}
      </div>
      {hint && (
        <p className="text-xs text-ink-50" id={hintId}>
          {hint}
        </p>
      )}
    </fieldset>
  )
}
