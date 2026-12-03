"""
Convierte los modelos de los paquetes descargados a los .glb que usa la isla 3D. Los .glb quedan en
apps/user-app/public/island/modelos.

Uso (desde la raiz del repositorio):
    python design/island/convertir_modelos.py "C:/ruta/al/paquete"
    python design/island/convertir_modelos.py --mascotas "C:/ruta/a/cube-pets"

Sin opciones convierte el "Cube World Kit" de Quaternius (CC0), con el que se arman la isla y las piezas que se
ganan por nivel. Se descarga de https://quaternius.com/packs/cubeworldkit.html y trae una carpeta glTF por categoria
(Animals, Characters, Enemies, Environment, Blocks, Tools).

Que cambia respecto al original:
- Formato binario (.glb) en vez de .gltf con base64: pesa una cuarta parte menos.
- De las animaciones solo se queda la de reposo ("Idle"), que es la unica que usa la isla; el resto pesa mucho.
- La textura es una paleta de 32x32: se marca sin suavizado para que los colores no se mezclen de lejos.
- Algunos materiales vienen sin textura y con "metal" al maximo, y en la web se ven negros. Sus coordenadas de
  textura si apuntan al color correcto (tallos verdes, puerta de madera, armadura gris), asi que se les pone la
  textura del paquete y se les quita el metal.
- El sombrero del hongo apunta a un color casi negro de la paleta; se cambia al rojo de la misma paleta.

Con --mascotas convierte las "Cube Pets" de Kenney (CC0, https://kenney.nl/assets/cube-pets): las mascotas que
regalan los negocios. Se le pasa la carpeta del paquete (la que tiene "Models/GLB format"). De cada modelo:
- Solo se queda la animacion de reposo ("idle") de las ocho que trae.
- La textura (una paleta compartida, Textures/colormap.png) se guarda dentro del .glb, para que cada mascota sea
  un solo archivo como las demas piezas.
- Se llama Pet_<Animal>.glb, que es el `recurso` de la pieza (ver MASCOTAS).

Solo usa la biblioteca estandar de Python.
"""

import base64
import json
import struct
import sys
from pathlib import Path

RAIZ = Path(__file__).resolve().parents[2]
SALIDA = RAIZ / 'apps' / 'user-app' / 'public' / 'island' / 'modelos'

REPOSO = ['Idle']

# carpeta del paquete -> modelos y animaciones que se conservan
MODELOS = {
    'Animals': {nombre: REPOSO for nombre in ['Cat', 'Dog', 'Horse', 'Pig', 'Raccoon', 'Sheep', 'Wolf', 'Chick', 'Chicken']},
    'Characters': {nombre: REPOSO for nombre in ['Character_Female_1', 'Character_Female_2', 'Character_Male_1', 'Character_Male_2']},
    'Enemies': {nombre: REPOSO for nombre in ['Demon', 'Giant', 'Goblin', 'Skeleton', 'Skeleton_Armor', 'Wizard', 'Yeti', 'Zombie', 'Hedgehog']},
    'Environment': {nombre: [] for nombre in [
        'Bamboo', 'Bamboo_Mid', 'Bush', 'Cart', 'Chest_Closed', 'Chest_Open', 'Crystal_Big', 'Crystal_Small',
        'DeadTree_2', 'DeadTree_3', 'Door_Closed', 'Fence_Center', 'Flowers_1', 'Flowers_2', 'Grass_Big', 'Key',
        'Mushroom', 'Plant_2', 'Plant_3', 'Rock1', 'Rock2', 'Tree_1', 'Tree_2', 'Tree_3',
    ]},
    'Blocks': {nombre: [] for nombre in [
        'Block_Grass', 'Block_Dirt', 'Block_WoodPlanks', 'Block_Brick', 'Block_Crate', 'Block_Ice', 'Block_Snow',
        'Block_Cheese', 'Block_Crystal', 'Block_Metal', 'Block_Diamond',
    ]},
    'Tools': {nombre: [] for nombre in ['Sword_Wood', 'Sword_Stone', 'Sword_Gold', 'Sword_Diamond', 'Pickaxe_Diamond']},
}

# Cube Pets de Kenney: archivo del paquete (animal-<nombre>.glb) -> recurso de la pieza de regalo.
MASCOTAS = {
    'beaver': 'Pet_Beaver', 'bee': 'Pet_Bee', 'bunny': 'Pet_Bunny', 'cat': 'Pet_Cat', 'caterpillar': 'Pet_Caterpillar',
    'chick': 'Pet_Chick', 'cow': 'Pet_Cow', 'crab': 'Pet_Crab', 'deer': 'Pet_Deer', 'dog': 'Pet_Dog',
    'elephant': 'Pet_Elephant', 'fish': 'Pet_Fish', 'fox': 'Pet_Fox', 'giraffe': 'Pet_Giraffe', 'hog': 'Pet_Hog',
    'koala': 'Pet_Koala', 'lion': 'Pet_Lion', 'monkey': 'Pet_Monkey', 'panda': 'Pet_Panda', 'parrot': 'Pet_Parrot',
    'penguin': 'Pet_Penguin', 'pig': 'Pet_Pig', 'polar': 'Pet_Polar', 'tiger': 'Pet_Tiger',
}
REPOSO_MASCOTAS = ['idle']

# Coordenadas de textura que se mueven a otro color de la paleta (centro de la celda de 32x32).
CAMBIOS_DE_COLOR = {
    # Celda (1, 0) casi negra -> celda (4, 0) roja.
    'Mushroom': [((1, 0), (4, 0))],
}

NEAREST = 9728
COMPONENTES = {'SCALAR': 1, 'VEC2': 2, 'VEC3': 3, 'VEC4': 4, 'MAT4': 16}
FORMATOS = {5120: 'b', 5121: 'B', 5122: 'h', 5123: 'H', 5125: 'I', 5126: 'f'}


def cargar(ruta: Path):
    gltf = json.loads(ruta.read_text(encoding='utf-8'))
    datos = bytearray(base64.b64decode(gltf['buffers'][0]['uri'].split(',', 1)[1]))
    return gltf, datos


def corregir_materiales(gltf):
    """Quita el metal y pone la textura a los materiales que vienen vacios."""
    usan_uv = set()
    for malla in gltf.get('meshes', []):
        for primitiva in malla['primitives']:
            if 'TEXCOORD_0' in primitiva['attributes'] and 'material' in primitiva:
                usan_uv.add(primitiva['material'])

    for indice, material in enumerate(gltf.get('materials', [])):
        pbr = material.setdefault('pbrMetallicRoughness', {})
        pbr['metallicFactor'] = 0
        pbr.setdefault('roughnessFactor', 0.5)
        if 'baseColorTexture' not in pbr and indice in usan_uv and gltf.get('textures'):
            pbr['baseColorTexture'] = {'index': 0}

    for sampler in gltf.get('samplers', []):
        sampler['magFilter'] = NEAREST
        sampler['minFilter'] = NEAREST


def cambiar_colores(gltf, datos, cambios):
    tam = 32
    vistos = set()
    for malla in gltf['meshes']:
        for primitiva in malla['primitives']:
            indice = primitiva['attributes'].get('TEXCOORD_0')
            if indice is None or indice in vistos:
                continue
            vistos.add(indice)
            accesor = gltf['accessors'][indice]
            vista = gltf['bufferViews'][accesor['bufferView']]
            inicio = vista.get('byteOffset', 0) + accesor.get('byteOffset', 0)
            paso = vista.get('byteStride', 8)
            for k in range(accesor['count']):
                pos = inicio + k * paso
                u, v = struct.unpack_from('<ff', datos, pos)
                celda = (int(u * tam), int(v * tam))
                for origen, destino in cambios:
                    if celda == origen:
                        struct.pack_into('<ff', datos, pos, (destino[0] + 0.5) / tam, (destino[1] + 0.5) / tam)


def compactar(gltf, datos, animaciones):
    """Deja solo las animaciones pedidas y reconstruye el buffer con lo que se sigue usando."""
    gltf['animations'] = [a for a in gltf.get('animations', []) if a['name'] in animaciones]
    if not gltf['animations']:
        gltf.pop('animations')

    usados = set()
    for malla in gltf.get('meshes', []):
        for primitiva in malla['primitives']:
            usados.update(primitiva['attributes'].values())
            if 'indices' in primitiva:
                usados.add(primitiva['indices'])
            for destino in primitiva.get('targets', []):
                usados.update(destino.values())
    for piel in gltf.get('skins', []):
        if 'inverseBindMatrices' in piel:
            usados.add(piel['inverseBindMatrices'])
    for animacion in gltf.get('animations', []):
        for muestreo in animacion['samplers']:
            usados.update([muestreo['input'], muestreo['output']])

    viejos_accesores = gltf['accessors']
    mapa_accesores = {viejo: nuevo for nuevo, viejo in enumerate(sorted(usados))}
    vistas_usadas = {viejos_accesores[i]['bufferView'] for i in usados if 'bufferView' in viejos_accesores[i]}
    vistas_usadas.update(img['bufferView'] for img in gltf.get('images', []) if 'bufferView' in img)
    mapa_vistas = {viejo: nuevo for nuevo, viejo in enumerate(sorted(vistas_usadas))}

    nuevo = bytearray()
    vistas = []
    for viejo in sorted(vistas_usadas):
        vista = dict(gltf['bufferViews'][viejo])
        inicio = vista.get('byteOffset', 0)
        trozo = datos[inicio:inicio + vista['byteLength']]
        nuevo += b'\0' * ((4 - len(nuevo) % 4) % 4)
        vista['byteOffset'] = len(nuevo)
        vista['buffer'] = 0
        nuevo += trozo
        vistas.append(vista)

    accesores = []
    for viejo in sorted(usados):
        accesor = dict(viejos_accesores[viejo])
        if 'bufferView' in accesor:
            accesor['bufferView'] = mapa_vistas[accesor['bufferView']]
        accesores.append(accesor)

    for malla in gltf.get('meshes', []):
        for primitiva in malla['primitives']:
            primitiva['attributes'] = {k: mapa_accesores[v] for k, v in primitiva['attributes'].items()}
            if 'indices' in primitiva:
                primitiva['indices'] = mapa_accesores[primitiva['indices']]
            if 'targets' in primitiva:
                primitiva['targets'] = [{k: mapa_accesores[v] for k, v in t.items()} for t in primitiva['targets']]
    for piel in gltf.get('skins', []):
        if 'inverseBindMatrices' in piel:
            piel['inverseBindMatrices'] = mapa_accesores[piel['inverseBindMatrices']]
    for animacion in gltf.get('animations', []):
        for muestreo in animacion['samplers']:
            muestreo['input'] = mapa_accesores[muestreo['input']]
            muestreo['output'] = mapa_accesores[muestreo['output']]
    for imagen in gltf.get('images', []):
        if 'bufferView' in imagen:
            imagen['bufferView'] = mapa_vistas[imagen['bufferView']]

    gltf['accessors'] = accesores
    gltf['bufferViews'] = vistas
    gltf['buffers'] = [{'byteLength': len(nuevo)}]
    return nuevo


def a_glb(gltf, datos) -> bytes:
    gltf.setdefault('asset', {})['generator'] = 'Pase de Batalla (design/island/convertir_modelos.py)'
    texto = json.dumps(gltf, separators=(',', ':'), ensure_ascii=False).encode('utf-8')
    texto += b' ' * ((4 - len(texto) % 4) % 4)
    datos = bytes(datos) + b'\0' * ((4 - len(datos) % 4) % 4)
    total = 12 + 8 + len(texto) + 8 + len(datos)
    return (struct.pack('<III', 0x46546C67, 2, total)
            + struct.pack('<II', len(texto), 0x4E4F534A) + texto
            + struct.pack('<II', len(datos), 0x004E4942) + datos)


def cargar_glb(ruta: Path):
    """Lee un .glb: su descripcion (JSON) y sus datos binarios."""
    contenido = ruta.read_bytes()
    magia, _version, total = struct.unpack_from('<III', contenido, 0)
    if magia != 0x46546C67:
        sys.exit(f'{ruta} no es un .glb')
    gltf, datos, pos = None, bytearray(), 12
    while pos < total:
        largo, tipo = struct.unpack_from('<II', contenido, pos)
        trozo = contenido[pos + 8:pos + 8 + largo]
        if tipo == 0x4E4F534A:
            gltf = json.loads(trozo.decode('utf-8'))
        elif tipo == 0x004E4942:
            datos = bytearray(trozo)
        pos += 8 + largo
    return gltf, datos


def incrustar_imagenes(gltf, datos, carpeta: Path):
    """Mete en el .glb las imagenes que el modelo trae en archivos aparte (solo PNG dentro de la carpeta del modelo)."""
    base = carpeta.resolve()
    for imagen in gltf.get('images', []):
        uri = imagen.pop('uri', None)
        if uri is None:
            continue
        archivo = (base / uri).resolve()
        if base not in archivo.parents or archivo.suffix.lower() != '.png':
            sys.exit(f'Imagen inesperada en el modelo: {uri}')
        contenido = archivo.read_bytes()
        datos += b'\0' * ((4 - len(datos) % 4) % 4)
        gltf['bufferViews'].append({'buffer': 0, 'byteOffset': len(datos), 'byteLength': len(contenido)})
        datos += contenido
        imagen['bufferView'] = len(gltf['bufferViews']) - 1
        imagen['mimeType'] = 'image/png'


def quitar_transformacion_vacia(gltf):
    """El paquete marca la textura con KHR_texture_transform sin mover nada: se quita para no pedir esa extension."""
    for material in gltf.get('materials', []):
        textura = material.get('pbrMetallicRoughness', {}).get('baseColorTexture', {})
        extensiones = textura.get('extensions', {})
        if extensiones.get('KHR_texture_transform') in ({'texCoord': 0}, {}):
            extensiones.pop('KHR_texture_transform')
        if 'extensions' in textura and not extensiones:
            textura.pop('extensions')

    restantes = json.dumps(gltf.get('materials', []))
    if 'KHR_texture_transform' not in restantes and 'KHR_texture_transform' in gltf.get('extensionsUsed', []):
        gltf['extensionsUsed'].remove('KHR_texture_transform')
        if not gltf['extensionsUsed']:
            gltf.pop('extensionsUsed')


def convertir_mascotas(paquete: Path):
    origenes = paquete / 'Models' / 'GLB format'
    SALIDA.mkdir(parents=True, exist_ok=True)

    total_antes = total_despues = 0
    for animal, recurso in MASCOTAS.items():
        origen = origenes / f'animal-{animal}.glb'
        gltf, datos = cargar_glb(origen)
        incrustar_imagenes(gltf, datos, origenes)
        quitar_transformacion_vacia(gltf)
        datos = compactar(gltf, datos, REPOSO_MASCOTAS)
        glb = a_glb(gltf, datos)
        (SALIDA / f'{recurso}.glb').write_bytes(glb)
        total_antes += origen.stat().st_size
        total_despues += len(glb)
        print(f'{recurso:20s} {origen.stat().st_size // 1024:5d} KB -> {len(glb) // 1024:4d} KB')

    print(f'Total: {total_antes // 1024} KB -> {total_despues // 1024} KB en {SALIDA}')


def main():
    if len(sys.argv) >= 3 and sys.argv[1] == '--mascotas':
        convertir_mascotas(Path(sys.argv[2]))
        return
    if len(sys.argv) < 2 or sys.argv[1].startswith('--'):
        sys.exit('Indica la carpeta del paquete: python design/island/convertir_modelos.py [--mascotas] "C:/ruta/al/paquete"')
    paquete = Path(sys.argv[1])
    SALIDA.mkdir(parents=True, exist_ok=True)

    total_antes = total_despues = 0
    for carpeta, modelos in MODELOS.items():
        for nombre, animaciones in modelos.items():
            origen = paquete / carpeta / 'glTF' / f'{nombre}.gltf'
            gltf, datos = cargar(origen)
            corregir_materiales(gltf)
            if nombre in CAMBIOS_DE_COLOR:
                cambiar_colores(gltf, datos, CAMBIOS_DE_COLOR[nombre])
            datos = compactar(gltf, datos, animaciones)
            glb = a_glb(gltf, datos)
            (SALIDA / f'{nombre}.glb').write_bytes(glb)
            total_antes += origen.stat().st_size
            total_despues += len(glb)
            print(f'{nombre:20s} {origen.stat().st_size // 1024:5d} KB -> {len(glb) // 1024:4d} KB')

    print(f'Total: {total_antes // 1024} KB -> {total_despues // 1024} KB en {SALIDA}')


if __name__ == '__main__':
    main()
