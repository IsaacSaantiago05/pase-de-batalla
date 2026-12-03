// Como se dibuja cada pieza del catalogo de la isla. La clave es el `recurso` que manda la API
// (backend/database/seeders/IslandElementSeeder.php) y casi siempre coincide con el archivo .glb de
// public/island/modelos (modelos "Cube World Kit" de Quaternius, CC0; ver design/island/convertir_modelos.py).
//
// Las medidas estan en unidades de la escena: una casilla (un bloque de pasto) mide 2 x 2. Cada modelo se escala
// para no pasar de `ancho` (lo mas largo en el suelo) ni de `alto`, o lleva una `escala` fija.

export const TAM_CASILLA = 2

export type DefinicionPieza = {
  modelo?: string
  ancho?: number
  alto?: number
  // Escala fija, en vez de ajustar el modelo a un ancho o un alto.
  escala?: number
  // Cuanto se entierra en el pasto (espadas clavadas).
  hundir?: number
  // Animacion de reposo de mascotas y personajes (sin ella quedan con los brazos en cruz).
  reposo?: string
}

// Mascotas que regalan los negocios: modelos "Cube Pets" de Kenney (CC0), convertidos con
// design/island/convertir_modelos.py --mascotas. Todas son un cubo del mismo tamaño con orejas, cola o alas
// distintas: van a la misma escala para que el cuerpo de todas mida lo mismo (la mitad de una casilla).
const MASCOTA_DE_REGALO: DefinicionPieza = { escala: 0.8, reposo: 'idle' }

const MASCOTAS_DE_REGALO = [
  'Pet_Beaver',
  'Pet_Bee',
  'Pet_Bunny',
  'Pet_Cat',
  'Pet_Caterpillar',
  'Pet_Chick',
  'Pet_Cow',
  'Pet_Crab',
  'Pet_Deer',
  'Pet_Dog',
  'Pet_Elephant',
  'Pet_Fish',
  'Pet_Fox',
  'Pet_Giraffe',
  'Pet_Hog',
  'Pet_Koala',
  'Pet_Lion',
  'Pet_Monkey',
  'Pet_Panda',
  'Pet_Parrot',
  'Pet_Penguin',
  'Pet_Pig',
  'Pet_Polar',
  'Pet_Tiger',
]

export const PIEZAS: Record<string, DefinicionPieza> = {
  // Estructuras ("casa" se arma con bloques en modelos.ts).
  casa: {},
  Chest_Closed: { ancho: 1.4 },
  Chest_Open: { alto: 2 },
  Cart: { ancho: 1.7 },

  // Decoracion.
  Tree_1: { ancho: 2.8, alto: 3.2 },
  Tree_2: { ancho: 2.6, alto: 3.4 },
  Tree_3: { ancho: 3.6, alto: 3.8 },
  DeadTree_2: { alto: 2.6 },
  DeadTree_3: { ancho: 3, alto: 3 },
  Bush: { ancho: 1.9 },
  Flowers_1: { ancho: 1.8 },
  Flowers_2: { ancho: 1.7 },
  Grass_Big: { alto: 1.3 },
  Rock1: { ancho: 1.4 },
  Rock2: { ancho: 1.8 },
  Fence_Center: { ancho: 2 },
  Plant_2: { ancho: 1.9 },
  Plant_3: { ancho: 2 },
  Bamboo_Mid: { alto: 2.4 },
  Bamboo: { alto: 3.6 },
  Crystal_Small: { alto: 1.8 },
  Crystal_Big: { alto: 2.8 },
  Mushroom: { ancho: 1.5 },
  Key: { ancho: 1.4 },
  Sword_Wood: { alto: 1.8, hundir: 0.3 },
  Sword_Stone: { alto: 1.8, hundir: 0.3 },
  Sword_Gold: { alto: 1.8, hundir: 0.3 },
  Sword_Diamond: { alto: 1.8, hundir: 0.3 },
  Pickaxe_Diamond: { alto: 1.6, hundir: 0.2 },

  // Bloques.
  Block_Crate: { ancho: 1.5 },
  Block_Brick: { ancho: 1.5 },
  Block_Ice: { ancho: 1.5 },
  Block_Snow: { ancho: 1.5 },
  Block_Cheese: { ancho: 1.5 },
  Block_Crystal: { ancho: 1.5 },
  Block_Metal: { ancho: 1.5 },
  Block_Diamond: { ancho: 1.5 },

  // Mascotas.
  Dog: { ancho: 1.5, reposo: 'Idle' },
  Cat: { ancho: 1.4, reposo: 'Idle' },
  Pig: { ancho: 1.5, reposo: 'Idle' },
  Sheep: { ancho: 1.5, reposo: 'Idle' },
  Horse: { ancho: 2, reposo: 'Idle' },
  Raccoon: { ancho: 1.3, reposo: 'Idle' },
  Wolf: { ancho: 1.6, reposo: 'Idle' },
  Chick: { ancho: 0.7, reposo: 'Idle' },
  Chicken: { ancho: 1, reposo: 'Idle' },
  Hedgehog: { ancho: 0.9, reposo: 'Idle' },

  // Personajes.
  Character_Male_1: { alto: 2, reposo: 'Idle' },
  Character_Male_2: { alto: 2, reposo: 'Idle' },
  Character_Female_1: { alto: 2, reposo: 'Idle' },
  Character_Female_2: { alto: 2, reposo: 'Idle' },
  Goblin: { alto: 1.7, reposo: 'Idle' },
  Skeleton: { alto: 2, reposo: 'Idle' },
  Skeleton_Armor: { alto: 2.1, reposo: 'Idle' },
  Zombie: { alto: 2, reposo: 'Idle' },
  Demon: { alto: 2.2, reposo: 'Idle' },
  Wizard: { alto: 2.5, reposo: 'Idle' },
  Yeti: { alto: 2.4, reposo: 'Idle' },
  Giant: { alto: 2.9, reposo: 'Idle' },

  // Mascotas que regalan los negocios (IslandElementSeeder::REGALOS).
  ...Object.fromEntries(MASCOTAS_DE_REGALO.map((recurso) => [recurso, MASCOTA_DE_REGALO])),
}

export const tieneModelo = (recurso: string | null | undefined): recurso is string => !!recurso && recurso in PIEZAS

// Imagen de la pieza para el catalogo y el inventario (generada desde los mismos modelos).
export const miniatura = (recurso: string) => `/island/miniaturas/${recurso}.webp`
