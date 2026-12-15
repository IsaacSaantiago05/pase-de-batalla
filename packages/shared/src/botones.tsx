// Botones de las pantallas comunes (terminos, apelacion). Cada app puede poner los suyos con <BotonesProvider>:
// la de clientes usa sus botones de juego; el panel, sin proveedor, se queda con los Button de siempre.
import { createContext, useContext } from 'react'
import type { ButtonHTMLAttributes, ComponentType, ReactNode } from 'react'
import { Button } from './ui'

type BotonBase = ButtonHTMLAttributes<HTMLButtonElement>
export type BotonesApp = { Principal: ComponentType<BotonBase>; Secundario: ComponentType<BotonBase> }

const BotonesContext = createContext<BotonesApp | null>(null)

export function BotonesProvider({ botones, children }: { botones: BotonesApp; children: ReactNode }) {
  return <BotonesContext.Provider value={botones}>{children}</BotonesContext.Provider>
}

// `size` solo aplica al Button de siempre.
type Props = BotonBase & { size?: 'sm' | 'md' | 'lg' }

export function BotonPrincipal({ size, ...props }: Props) {
  const app = useContext(BotonesContext)
  return app ? <app.Principal {...props} /> : <Button size={size} {...props} />
}

export function BotonSecundario({ size, ...props }: Props) {
  const app = useContext(BotonesContext)
  return app ? <app.Secundario {...props} /> : <Button size={size} variant="ghost" {...props} />
}
