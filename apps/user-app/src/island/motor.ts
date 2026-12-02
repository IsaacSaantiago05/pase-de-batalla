// Dibuja la isla 3D con three.js: el terreno de bloques, las piezas en sus casillas y, al editar, la casilla
// elegida. La isla no se mueve sola; solo las mascotas y los personajes tienen su animacion de reposo. Se dibuja
// continuamente solo si hay alguno a la vista (a lo mas 30 cuadros por segundo); si el sistema pide reducir el
// movimiento, quedan quietos.
import * as THREE from 'three'
import { OrbitControls } from 'three/addons/controls/OrbitControls.js'
import { casillasDeIsla, claveCasilla, estaEnIsla } from './casillas'
import type { Casilla } from './casillas'
import type { PiezaEnIsla } from './datos'
import { armarPieza, bloque } from './modelos'
import type { PiezaArmada } from './modelos'
import { TAM_CASILLA } from './piezas'

export type OpcionesMotor = {
  editar: boolean
  animar: boolean
  // Colores del tema para marcar casillas (se leen de las variables CSS del contenedor).
  colorSeleccion: string
  colorLibre: string
  colorRejilla: string
  alTocar?: (casilla: Casilla) => void
  alListo?: () => void
  alFallar?: () => void
}

type Colocada = {
  datos: PiezaEnIsla
  armada: PiezaArmada | null
  // Animacion de reposo de mascotas y personajes.
  mezclador: THREE.AnimationMixer | null
}

const FPS_MAX = 30
const DIRECCION_CAMARA = new THREE.Vector3(1, 0.78, 1).normalize()

function texturaDeSombra(): THREE.Texture {
  const lienzo = document.createElement('canvas')
  lienzo.width = lienzo.height = 64
  const contexto = lienzo.getContext('2d')
  if (contexto) {
    const degradado = contexto.createRadialGradient(32, 32, 4, 32, 32, 32)
    degradado.addColorStop(0, 'rgba(0,0,0,0.55)')
    degradado.addColorStop(1, 'rgba(0,0,0,0)')
    contexto.fillStyle = degradado
    contexto.fillRect(0, 0, 64, 64)
  }
  return new THREE.CanvasTexture(lienzo)
}

export class MotorIsla {
  private readonly renderer: THREE.WebGLRenderer
  private readonly escena = new THREE.Scene()
  private readonly camara = new THREE.PerspectiveCamera(30, 1, 0.1, 400)
  private readonly controles: OrbitControls | null = null
  private readonly isla = new THREE.Group()
  private readonly terreno = new THREE.Group()
  private readonly grupoPiezas = new THREE.Group()
  private readonly marcas = new THREE.Group()
  private readonly piezas = new Map<number, Colocada>()
  private readonly reloj = new THREE.Clock()
  private readonly rayo = new THREE.Raycaster()
  private readonly tamano: ResizeObserver
  private readonly vista: IntersectionObserver

  // Recursos propios que se liberan al cerrar (los modelos quedan en cache para otras pantallas).
  private readonly planoSombra = new THREE.PlaneGeometry(1, 1).rotateX(-Math.PI / 2)
  private readonly materialSombra: THREE.MeshBasicMaterial
  private readonly planoMarca = new THREE.PlaneGeometry(TAM_CASILLA * 0.9, TAM_CASILLA * 0.9).rotateX(-Math.PI / 2)
  private readonly bordeMarca: THREE.EdgesGeometry
  private readonly materialSeleccion: THREE.MeshBasicMaterial
  private readonly materialBorde: THREE.LineBasicMaterial
  private readonly materialLibre: THREE.MeshBasicMaterial
  private readonly materialRejilla: THREE.LineBasicMaterial

  private pasto: THREE.InstancedMesh | null = null
  private celdas: Casilla[] = []
  private radio = 0
  private versionIsla = 0
  private seleccion: Casilla | null = null
  private resaltarLibres = false
  private visible = true
  private cuadro = 0
  private ultimoCuadro = 0
  private listo = false
  private destruido = false
  private toque: { x: number; y: number; t: number } | null = null
  private readonly contenedor: HTMLElement
  private readonly opciones: OpcionesMotor

  constructor(contenedor: HTMLElement, opciones: OpcionesMotor) {
    this.contenedor = contenedor
    this.opciones = opciones
    // Sin WebGL 2 esto lanza un error; quien crea el motor muestra la imagen de la isla en su lugar.
    this.renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true })
    this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2))
    const lienzo = this.renderer.domElement
    lienzo.style.display = 'block'
    lienzo.style.width = '100%'
    lienzo.style.height = '100%'
    // En la vista del inicio el dedo debe poder desplazar la pagina.
    if (!opciones.editar) lienzo.style.touchAction = 'pan-y'
    contenedor.appendChild(lienzo)

    this.escena.add(new THREE.HemisphereLight(0xffffff, 0xc9b79a, 2.4))
    const sol = new THREE.DirectionalLight(0xffffff, 2.2)
    sol.position.set(14, 30, 12)
    this.escena.add(sol)
    this.isla.add(this.terreno, this.grupoPiezas, this.marcas)
    this.escena.add(this.isla)

    this.materialSombra = new THREE.MeshBasicMaterial({ map: texturaDeSombra(), transparent: true, depthWrite: false, color: 0xffffff })
    this.bordeMarca = new THREE.EdgesGeometry(this.planoMarca)
    this.materialSeleccion = new THREE.MeshBasicMaterial({ color: opciones.colorSeleccion, transparent: true, opacity: 0.45, depthWrite: false })
    this.materialBorde = new THREE.LineBasicMaterial({ color: opciones.colorSeleccion })
    this.materialLibre = new THREE.MeshBasicMaterial({ color: opciones.colorLibre, transparent: true, opacity: 0.2, depthWrite: false })
    this.materialRejilla = new THREE.LineBasicMaterial({ color: opciones.colorRejilla, transparent: true, opacity: 0.35 })

    if (opciones.editar) {
      this.controles = new OrbitControls(this.camara, lienzo)
      this.controles.enablePan = false
      this.controles.minPolarAngle = 0.35
      this.controles.maxPolarAngle = 1.15
      this.controles.addEventListener('change', this.pedirCuadro)
      lienzo.addEventListener('pointerdown', this.alBajar)
      lienzo.addEventListener('pointerup', this.alSubir)
    }

    this.tamano = new ResizeObserver(() => {
      this.encuadrar(false)
      this.pedirCuadro()
    })
    this.tamano.observe(contenedor)
    this.vista = new IntersectionObserver(([entrada]) => {
      this.visible = entrada?.isIntersecting ?? true
      this.pedirCuadro()
    })
    this.vista.observe(contenedor)
    document.addEventListener('visibilitychange', this.pedirCuadro)
    this.encuadrar(true)
  }

  setAlTocar(alTocar: ((casilla: Casilla) => void) | undefined) {
    this.opciones.alTocar = alTocar
  }

  // Arma el terreno: una capa de pasto (las casillas) y capas de tierra cada vez mas chicas hacia abajo.
  async ponerIsla(radio: number) {
    if (radio === this.radio) return
    this.radio = radio
    const version = ++this.versionIsla
    let pasto, tierra
    try {
      ;[pasto, tierra] = await Promise.all([bloque('Block_Grass'), bloque('Block_Dirt')])
    } catch {
      if (!this.destruido) this.opciones.alFallar?.()
      return
    }
    if (this.destruido || version !== this.versionIsla) return

    this.vaciarTerreno()
    this.celdas = casillasDeIsla(radio)
    const capas = [radio, radio - 0.5, radio - 1.3, radio - 2.2, radio - 3, radio - 3.8].filter((r) => r > 0.4)
    const matriz = new THREE.Matrix4()
    capas.forEach((r, nivel) => {
      const casillas = nivel === 0 ? this.celdas : casillasDeIsla(r)
      const tipo = nivel === 0 ? pasto : tierra
      const malla = new THREE.InstancedMesh(tipo.geometria, tipo.material, casillas.length)
      casillas.forEach((c, i) => malla.setMatrixAt(i, matriz.makeTranslation(c.x * TAM_CASILLA, -nivel * TAM_CASILLA - TAM_CASILLA / 2, c.y * TAM_CASILLA)))
      malla.computeBoundingSphere()
      this.terreno.add(malla)
      if (nivel === 0) this.pasto = malla
    })

    // Al editar, una rejilla suave deja ver donde empieza y termina cada casilla.
    if (this.opciones.editar) {
      const puntos: number[] = []
      const mitad = TAM_CASILLA / 2
      for (const c of this.celdas) {
        const x = c.x * TAM_CASILLA
        const z = c.y * TAM_CASILLA
        const esquinas = [[x - mitad, z - mitad], [x + mitad, z - mitad], [x + mitad, z + mitad], [x - mitad, z + mitad]]
        esquinas.forEach(([ax, az], i) => {
          const [bx, bz] = esquinas[(i + 1) % 4]
          puntos.push(ax, 0.015, az, bx, 0.015, bz)
        })
      }
      const rejilla = new THREE.BufferGeometry().setAttribute('position', new THREE.Float32BufferAttribute(puntos, 3))
      const lineas = new THREE.LineSegments(rejilla, this.materialRejilla)
      lineas.userData.propia = true
      this.terreno.add(lineas)
    }

    this.encuadrar(true)
    this.actualizarMarcas()
    this.pedirCuadro()
    if (!this.listo) {
      this.listo = true
      this.opciones.alListo?.()
    }
  }

  // Sincroniza las piezas dibujadas con la lista: agrega, mueve, gira y quita sin recargar las demas.
  ponerPiezas(lista: PiezaEnIsla[]) {
    const presentes = new Set<number>()
    for (const datos of lista) {
      presentes.add(datos.elementoId)
      const actual = this.piezas.get(datos.elementoId)
      if (actual && actual.datos.recurso === datos.recurso) {
        actual.datos = datos
        if (actual.armada) this.ubicar(actual.armada.raiz, datos)
        continue
      }
      if (actual) this.quitar(datos.elementoId)

      const colocada: Colocada = { datos, armada: null, mezclador: null }
      this.piezas.set(datos.elementoId, colocada)
      armarPieza(datos.recurso)
        .then((armada) => {
          if (this.destruido || this.piezas.get(datos.elementoId) !== colocada) return
          colocada.armada = armada
          armada.raiz.userData.elementoId = datos.elementoId
          const sombra = new THREE.Mesh(this.planoSombra, this.materialSombra)
          const lado = Math.min(Math.max(armada.ancho * 0.8, 0.8), TAM_CASILLA)
          sombra.scale.set(lado, 1, lado)
          sombra.position.y = 0.02
          armada.cuerpo.add(sombra)
          this.ubicar(armada.raiz, colocada.datos)
          colocada.mezclador = this.animacionDeReposo(armada)
          this.grupoPiezas.add(armada.raiz)
          this.pedirCuadro()
        })
        .catch(() => {
          // Si un modelo no carga, la pieza no se dibuja pero sigue en la lista (y se puede quitar).
        })
    }
    for (const id of [...this.piezas.keys()]) {
      if (!presentes.has(id)) this.quitar(id)
    }
    this.actualizarMarcas()
    this.pedirCuadro()
  }

  marcar(seleccion: Casilla | null, resaltarLibres: boolean) {
    this.seleccion = seleccion
    this.resaltarLibres = resaltarLibres
    this.actualizarMarcas()
    this.pedirCuadro()
  }

  destruir() {
    this.destruido = true
    cancelAnimationFrame(this.cuadro)
    this.tamano.disconnect()
    this.vista.disconnect()
    document.removeEventListener('visibilitychange', this.pedirCuadro)
    const lienzo = this.renderer.domElement
    lienzo.removeEventListener('pointerdown', this.alBajar)
    lienzo.removeEventListener('pointerup', this.alSubir)
    this.controles?.dispose()
    for (const pieza of this.piezas.values()) pieza.mezclador?.stopAllAction()
    this.piezas.clear()
    this.vaciarTerreno()
    this.limpiarMarcas()
    this.materialSombra.map?.dispose()
    for (const recurso of [this.planoSombra, this.materialSombra, this.planoMarca, this.bordeMarca, this.materialSeleccion, this.materialBorde, this.materialLibre, this.materialRejilla]) recurso.dispose()
    this.renderer.dispose()
    // Libera el contexto de video enseguida: los navegadores permiten pocos a la vez.
    this.renderer.forceContextLoss()
    lienzo.remove()
  }

  // Quita el terreno anterior. Los bloques comparten geometria con el cache; la rejilla es propia del motor.
  private vaciarTerreno() {
    for (const hijo of [...this.terreno.children]) {
      this.terreno.remove(hijo)
      if ((hijo as THREE.InstancedMesh).isInstancedMesh) (hijo as THREE.InstancedMesh).dispose()
      else if (hijo.userData.propia) (hijo as THREE.LineSegments).geometry.dispose()
    }
    this.pasto = null
  }

  private ubicar(raiz: THREE.Object3D, datos: PiezaEnIsla) {
    raiz.position.set(datos.x * TAM_CASILLA, 0, datos.y * TAM_CASILLA)
    raiz.rotation.y = (datos.rotacion * Math.PI) / 2
  }

  private quitar(id: number) {
    const pieza = this.piezas.get(id)
    this.piezas.delete(id)
    if (pieza?.armada) this.grupoPiezas.remove(pieza.armada.raiz)
    pieza?.mezclador?.stopAllAction()
  }

  // Sin una animacion activa los personajes quedan con los brazos en cruz (la pose del modelo).
  private animacionDeReposo(armada: PiezaArmada): THREE.AnimationMixer | null {
    const nombre = armada.definicion.reposo
    const clip = nombre ? armada.animaciones.find((c) => c.name === nombre) : undefined
    if (!clip) return null
    const mezclador = new THREE.AnimationMixer(armada.cuerpo)
    mezclador.clipAction(clip).play()
    // Cada pieza empieza en otro momento de su animacion para que no se muevan todas igual.
    mezclador.update(Math.random() * 2)
    return mezclador
  }

  private hayAnimadas() {
    for (const pieza of this.piezas.values()) if (pieza.mezclador) return true
    return false
  }

  private limpiarMarcas() {
    for (const hijo of [...this.marcas.children]) {
      this.marcas.remove(hijo)
      if ((hijo as THREE.InstancedMesh).isInstancedMesh) (hijo as THREE.InstancedMesh).dispose()
    }
  }

  private actualizarMarcas() {
    this.limpiarMarcas()
    if (!this.opciones.editar || this.celdas.length === 0) return

    if (this.resaltarLibres) {
      const ocupadas = new Set([...this.piezas.values()].map((pieza) => claveCasilla(pieza.datos)))
      const libres = this.celdas.filter((casilla) => !ocupadas.has(claveCasilla(casilla)))
      if (libres.length > 0) {
        const malla = new THREE.InstancedMesh(this.planoMarca, this.materialLibre, libres.length)
        const matriz = new THREE.Matrix4()
        libres.forEach((c, i) => malla.setMatrixAt(i, matriz.makeTranslation(c.x * TAM_CASILLA, 0.03, c.y * TAM_CASILLA)))
        this.marcas.add(malla)
      }
    }

    if (this.seleccion && estaEnIsla(this.seleccion, this.radio)) {
      const x = this.seleccion.x * TAM_CASILLA
      const z = this.seleccion.y * TAM_CASILLA
      const relleno = new THREE.Mesh(this.planoMarca, this.materialSeleccion)
      relleno.position.set(x, 0.04, z)
      const borde = new THREE.LineSegments(this.bordeMarca, this.materialBorde)
      borde.position.set(x, 0.05, z)
      this.marcas.add(relleno, borde)
    }
  }

  // Ajusta el lienzo al contenedor y aleja la camara lo necesario para que quepa la isla.
  private encuadrar(reiniciarAngulo: boolean) {
    const ancho = this.contenedor.clientWidth || 1
    const alto = this.contenedor.clientHeight || 1
    this.renderer.setSize(ancho, alto, false)
    this.camara.aspect = ancho / alto
    this.camara.updateProjectionMatrix()

    // Que quepa a lo ancho (el diametro de la isla) y a lo alto (la cara de pasto, la tierra de abajo y las
    // piezas altas), con un poco de margen.
    const radio = this.radio || 3.2
    const diametro = radio * TAM_CASILLA * 2 + TAM_CASILLA
    const altura = diametro * 0.55 + 9
    const tanVertical = Math.tan(THREE.MathUtils.degToRad(this.camara.fov / 2))
    const margen = this.opciones.editar ? 1.08 : 1.02
    const distancia = Math.max((diametro / 2) * margen / (tanVertical * this.camara.aspect), (altura / 2) * margen / tanVertical)
    const objetivo = new THREE.Vector3(0, -radio * 0.4 - 1, 0)

    if (this.controles) {
      const direccion = reiniciarAngulo ? DIRECCION_CAMARA.clone() : this.camara.position.clone().sub(this.controles.target).normalize()
      this.controles.target.copy(objetivo)
      this.camara.position.copy(objetivo).addScaledVector(direccion, distancia)
      this.controles.minDistance = distancia * 0.55
      this.controles.maxDistance = distancia * 1.4
      this.controles.update()
    } else {
      this.camara.position.copy(objetivo).addScaledVector(DIRECCION_CAMARA, distancia)
      this.camara.lookAt(objetivo)
    }
  }

  private animando() {
    return this.opciones.animar && this.visible && !document.hidden && !this.destruido && this.hayAnimadas()
  }

  private readonly pedirCuadro = () => {
    if (this.destruido || this.cuadro) return
    this.cuadro = requestAnimationFrame(this.dibujar)
  }

  private readonly dibujar = (ahora: number) => {
    this.cuadro = 0
    if (this.destruido) return
    const animar = this.animando()
    if (animar && ahora - this.ultimoCuadro < 1000 / FPS_MAX - 2) {
      this.cuadro = requestAnimationFrame(this.dibujar)
      return
    }
    this.ultimoCuadro = ahora
    const dt = Math.min(this.reloj.getDelta(), 0.1)
    if (animar) {
      for (const pieza of this.piezas.values()) pieza.mezclador?.update(dt)
    }
    this.renderer.render(this.escena, this.camara)
    if (animar) this.cuadro = requestAnimationFrame(this.dibujar)
  }

  private readonly alBajar = (evento: PointerEvent) => {
    this.toque = { x: evento.clientX, y: evento.clientY, t: performance.now() }
  }

  // Un toque corto (sin arrastrar para girar la camara) elige la casilla.
  private readonly alSubir = (evento: PointerEvent) => {
    const toque = this.toque
    this.toque = null
    if (!toque || Math.hypot(evento.clientX - toque.x, evento.clientY - toque.y) > 8 || performance.now() - toque.t > 600) return
    const casilla = this.casillaEn(evento.clientX, evento.clientY)
    if (casilla) this.opciones.alTocar?.(casilla)
  }

  private casillaEn(x: number, y: number): Casilla | null {
    const caja = this.renderer.domElement.getBoundingClientRect()
    const punto = new THREE.Vector2(((x - caja.left) / caja.width) * 2 - 1, -((y - caja.top) / caja.height) * 2 + 1)
    this.rayo.setFromCamera(punto, this.camara)

    const golpePieza = this.rayo.intersectObjects(this.grupoPiezas.children, true)[0]
    if (golpePieza) {
      let objeto: THREE.Object3D | null = golpePieza.object
      while (objeto && objeto.userData.elementoId === undefined) objeto = objeto.parent
      const pieza = objeto ? this.piezas.get(objeto.userData.elementoId as number) : undefined
      if (pieza) return { x: pieza.datos.x, y: pieza.datos.y }
    }
    if (this.pasto) {
      const golpe = this.rayo.intersectObject(this.pasto)[0]
      if (golpe?.instanceId !== undefined) return this.celdas[golpe.instanceId] ?? null
    }
    return null
  }
}
