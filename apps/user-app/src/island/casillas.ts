// Casillas de la isla: coordenadas enteras (x, y) con (0, 0) en el centro. El radio lo decide el servidor
// (backend/app/Support/IslandGrid.php) y llega en GET /island/layout; aqui se usa la misma regla para saber
// que casillas tiene la isla.

export type Casilla = { x: number; y: number }

export const claveCasilla = ({ x, y }: Casilla) => `${x},${y}`

export const estaEnIsla = ({ x, y }: Casilla, radio: number) =>
  Number.isInteger(x) && Number.isInteger(y) && Math.sqrt(x * x + y * y) <= radio

// Todas las casillas, de la mas cercana al centro a la mas lejana.
export function casillasDeIsla(radio: number): Casilla[] {
  const limite = Math.ceil(radio)
  const casillas: Casilla[] = []
  for (let x = -limite; x <= limite; x++) {
    for (let y = -limite; y <= limite; y++) {
      if (estaEnIsla({ x, y }, radio)) casillas.push({ x, y })
    }
  }
  return casillas.sort((a, b) => a.x * a.x + a.y * a.y - (b.x * b.x + b.y * b.y) || a.y - b.y || a.x - b.x)
}
