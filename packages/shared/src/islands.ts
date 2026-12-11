// Islas del cliente: una cada 10 niveles (15 islas para los 150 niveles), inspiradas en Ciudad Gustavo Díaz Ordaz,
// Tamaulipas. Las imagenes estan en apps/user-app/public/island/islas (isla-01.webp ... isla-15.webp), recortadas
// con fondo transparente; los textos con que se generaron estan en design/island/prompts-islas-diaz-ordaz.md.

export type Island = {
  // 1 a 15.
  numero: number
  nombre: string
  descripcion: string
  // Niveles que cubre (el primero desbloquea la isla).
  desde: number
  hasta: number
  // Las islas de noche se dibujan sobre el cielo nocturno.
  noche: boolean
  imagen: string
}

export const LEVELS_PER_ISLAND = 10

const DATOS: { nombre: string; descripcion: string; noche?: boolean }[] = [
  { nombre: 'Monte y mezquital', descripcion: 'El comienzo: monte, mezquites y nopales.' },
  { nombre: 'Ranchito', descripcion: 'Una casita de adobe con su corral y su nopalera.' },
  { nombre: 'Campos de maíz', descripcion: 'Surcos de maíz, un tractor y el canal de riego.' },
  { nombre: 'Rancho ganadero', descripcion: 'Vacas, pacas de zacate y el papalote del rancho.' },
  { nombre: 'Orilla del río Bravo', descripcion: 'Pesca y fogata a la orilla del río.' },
  { nombre: 'Carne asada', descripcion: 'El asador, la mesa y la hielera del patio.' },
  { nombre: 'Música norteña', descripcion: 'Escenario con acordeón, bajo sexto y pista de baile.' },
  { nombre: 'Feria del pueblo', descripcion: 'Rueda de la fortuna, carrusel y puestos.' },
  { nombre: 'Campo de béisbol', descripcion: 'El estadio del pueblo con sus gradas y lámparas.' },
  { nombre: 'Iglesia', descripcion: 'La iglesia del pueblo con su torre y sus vitrales.' },
  { nombre: 'Plaza principal', descripcion: 'El kiosco rojo y la estatua de Benito Juárez.' },
  { nombre: 'Letras monumentales', descripcion: 'Las letras de colores de Díaz Ordaz, de noche.', noche: true },
  { nombre: 'Monumento a Hidalgo', descripcion: 'El obelisco en medio del cruce, con sus tiendas.' },
  { nombre: 'El Chalán', descripcion: 'El ferri que cruza el río Bravo de una orilla a la otra.' },
  { nombre: 'Vida nocturna', descripcion: 'La calle de noche: negocios encendidos y puestos.', noche: true },
]

export const ISLANDS: Island[] = DATOS.map((isla, index) => ({
  numero: index + 1,
  nombre: isla.nombre,
  descripcion: isla.descripcion,
  desde: index * LEVELS_PER_ISLAND + 1,
  hasta: (index + 1) * LEVELS_PER_ISLAND,
  noche: isla.noche ?? false,
  imagen: `/island/islas/isla-${String(index + 1).padStart(2, '0')}.webp`,
}))

// Isla que corresponde a un nivel. Fuera de rango queda en la primera o en la ultima.
export function islandForLevel(level: number): Island {
  const index = Math.ceil(Math.max(1, level) / LEVELS_PER_ISLAND) - 1

  return ISLANDS[Math.min(Math.max(index, 0), ISLANDS.length - 1)]
}
