// Carga de los modelos .glb y armado de cada pieza a su tamaño, apoyada en el pasto y centrada en su casilla.
import * as THREE from 'three'
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js'
import type { GLTF } from 'three/addons/loaders/GLTFLoader.js'
import { clone as clonarConHuesos } from 'three/addons/utils/SkeletonUtils.js'
import { PIEZAS, TAM_CASILLA } from './piezas'
import type { DefinicionPieza } from './piezas'

const RUTA_MODELOS = '/island/modelos/'

const cargador = new GLTFLoader()
const modelos = new Map<string, Promise<GLTF>>()

// Cada archivo se descarga una sola vez y se reutiliza en todas las piezas y pantallas.
export function cargarModelo(nombre: string): Promise<GLTF> {
  let modelo = modelos.get(nombre)
  if (!modelo) {
    modelo = cargador.loadAsync(`${RUTA_MODELOS}${nombre}.glb`)
    modelo.catch(() => modelos.delete(nombre))
    modelos.set(nombre, modelo)
  }
  return modelo
}

export type PiezaArmada = {
  // Grupo que se coloca en la casilla y se gira.
  raiz: THREE.Group
  // El modelo ya escalado y su sombra (lo que anima la animacion de reposo).
  cuerpo: THREE.Object3D
  animaciones: THREE.AnimationClip[]
  definicion: DefinicionPieza
  // Lo mas largo de la pieza en el suelo, para su sombra.
  ancho: number
}

// Deja el objeto a la escala pedida, con la base en y = 0 y centrado en x/z.
function ajustar(objeto: THREE.Object3D, definicion: DefinicionPieza): number {
  const caja = new THREE.Box3().setFromObject(objeto)
  const tam = caja.getSize(new THREE.Vector3())
  const escalas = [
    definicion.ancho ? definicion.ancho / Math.max(tam.x, tam.z, 0.01) : Infinity,
    definicion.alto ? definicion.alto / Math.max(tam.y, 0.01) : Infinity,
  ]
  const menor = Math.min(...escalas)
  const escala = definicion.escala ?? (Number.isFinite(menor) ? menor : 1)
  objeto.scale.multiplyScalar(escala)

  const ajustada = new THREE.Box3().setFromObject(objeto)
  const centro = ajustada.getCenter(new THREE.Vector3())
  objeto.position.x -= centro.x
  objeto.position.z -= centro.z
  objeto.position.y -= ajustada.min.y + (definicion.hundir ?? 0)
  return Math.max(tam.x, tam.z) * escala
}

// Casa de una casilla: un bloque de tablas, techo escalonado de ladrillo, puerta y dos ventanas de hielo.
async function armarCasa(): Promise<THREE.Group> {
  const [tablas, ladrillo, puerta, hielo] = await Promise.all(['Block_WoodPlanks', 'Block_Brick', 'Door_Closed', 'Block_Ice'].map(cargarModelo))
  const casa = new THREE.Group()
  const partes: [GLTF, [number, number, number], [number, number, number], number][] = [
    // modelo, escala (x, y, z), centro en el suelo (x, z) + rotacion, altura de la base
    [tablas, [0.8, 0.8, 0.8], [0, 0, 0], 0],
    [ladrillo, [0.95, 0.25, 0.95], [0, 0, 0], 1.6],
    [ladrillo, [0.65, 0.25, 0.65], [0, 0, 0], 2.1],
    [ladrillo, [0.35, 0.25, 0.35], [0, 0, 0], 2.6],
    [puerta, [0.28, 0.28, 0.28], [0, 0.83, 0], 0],
    [hielo, [0.03, 0.2, 0.2], [0.81, 0, 0], 0.75],
    [hielo, [0.03, 0.2, 0.2], [-0.81, 0, 0], 0.75],
  ]
  for (const [modelo, escala, [x, z], base] of partes) {
    const parte = modelo.scene.clone()
    parte.scale.set(...escala)
    const caja = new THREE.Box3().setFromObject(parte)
    const centro = caja.getCenter(new THREE.Vector3())
    parte.position.set(x - centro.x, base - caja.min.y, z - centro.z)
    casa.add(parte)
  }
  return casa
}

export async function armarPieza(recurso: string): Promise<PiezaArmada> {
  const definicion = PIEZAS[recurso] ?? {}
  const raiz = new THREE.Group()
  const cuerpo = new THREE.Group()
  raiz.add(cuerpo)

  if (recurso === 'casa') {
    cuerpo.add(await armarCasa())
    return { raiz, cuerpo, animaciones: [], definicion, ancho: 1.7 }
  }

  const modelo = await cargarModelo(definicion.modelo ?? recurso)
  const copia = clonarConHuesos(modelo.scene)
  cuerpo.add(copia)
  const ancho = ajustar(copia, definicion)
  return { raiz, cuerpo, animaciones: modelo.animations, definicion, ancho }
}

type Bloque = { geometria: THREE.BufferGeometry; material: THREE.Material }
const bloques = new Map<string, Promise<Bloque>>()

// Geometria y material de un bloque centrado en el origen (el terreno de la isla dibuja cientos a la vez).
// Se arma una vez por tipo y lo comparten todas las islas.
export function bloque(nombre: string): Promise<Bloque> {
  let encontrado = bloques.get(nombre)
  if (!encontrado) {
    encontrado = armarBloque(nombre)
    encontrado.catch(() => bloques.delete(nombre))
    bloques.set(nombre, encontrado)
  }
  return encontrado
}

async function armarBloque(nombre: string): Promise<Bloque> {
  const modelo = await cargarModelo(nombre)
  modelo.scene.updateMatrixWorld(true)
  let malla: THREE.Mesh | null = null
  modelo.scene.traverse((nodo) => {
    if (!malla && (nodo as THREE.Mesh).isMesh) malla = nodo as THREE.Mesh
  })
  if (!malla) throw new Error(`El modelo ${nombre} no tiene malla`)
  const encontrada = malla as THREE.Mesh
  const geometria = encontrada.geometry.clone().applyMatrix4(encontrada.matrixWorld)
  geometria.computeBoundingBox()
  const centro = geometria.boundingBox!.getCenter(new THREE.Vector3())
  geometria.translate(-centro.x, -centro.y, -centro.z)
  const escala = TAM_CASILLA / Math.max(...geometria.boundingBox!.getSize(new THREE.Vector3()).toArray())
  geometria.scale(escala, escala, escala)
  return { geometria, material: encontrada.material as THREE.Material }
}
