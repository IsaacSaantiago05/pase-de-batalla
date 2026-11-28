import { Icon } from './icons'
import { PASSWORD_REQUIREMENTS } from './password'

// Lista de requisitos bajo el campo de contraseña nueva: cada uno se pone verde con palomita al cumplirse.
export function PasswordRequirements({ value }: { value: string }) {
  return (
    <ul className="flex flex-col gap-1.5 pt-1">
      {PASSWORD_REQUIREMENTS.map((rule) => {
        const met = rule.test(value)
        return (
          <li className={`flex items-center gap-2 text-xs font-semibold transition-colors ${met ? 'text-green-hi' : 'text-ink-60'}`} key={rule.label}>
            <Icon className="text-sm" color={met ? 'var(--pb-icon-green)' : 'var(--pb-ink-30)'} name="check" />
            {rule.label}
            <span className="sr-only">{met ? '(cumplido)' : '(pendiente)'}</span>
          </li>
        )
      })}
    </ul>
  )
}
