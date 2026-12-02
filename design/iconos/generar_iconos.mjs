// Genera los iconos de las dos apps (los que usa el manifest de la PWA, el del iPhone y el de la pestaña).
//
// El dibujo es el emblema que ya muestran las apps: la isla de la pantalla de bienvenida (app del cliente) y
// la tienda del acceso al panel. Los trazos salen de packages/shared/src/icon-data.ts (Phosphor Icons, MIT).
//
// Uso (desde la raiz del repositorio). Necesita la libreria `sharp`, que no es dependencia del proyecto:
//   mkdir temporal && cd temporal && npm init -y && npm i sharp && cd ..
//   node design/iconos/generar_iconos.mjs temporal/node_modules
//
// Para cambiar el icono por un logotipo propio, reemplaza los archivos de apps/*/public con los mismos nombres
// y tamaños (o cambia aqui el dibujo y vuelve a generar).

import { readFileSync, writeFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..', '..')
const modules = process.argv[2]

if (!modules) {
  console.error('Falta la carpeta node_modules que contiene sharp. Ver el uso al inicio de este archivo.')
  process.exit(1)
}

const sharp = createRequire(import.meta.url)(join(resolve(modules), 'sharp'))

// Trazos de los iconos (lienzo de 256 x 256), tomados del mismo archivo que usan las apps.
const source = readFileSync(join(root, 'packages/shared/src/icon-data.ts'), 'utf8')
const phosphor = JSON.parse(source.slice(source.indexOf('{', source.indexOf('PHOSPHOR_SUBSET')), source.lastIndexOf('}') + 1))

function body(name) {
  const icon = phosphor.icons[name]
  if (!icon) throw new Error(`No existe el icono ${name} en icon-data.ts`)
  return icon.body
}

const APPS = [
  {
    dir: 'apps/user-app/public',
    icon: body('island-duotone'),
    color: '#fbbf24',
    // Mismo fondo que el emblema de la pantalla de bienvenida.
    background: '<linearGradient id="fondo" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#1a2a0a"/><stop offset="1" stop-color="#0a1628"/></linearGradient>',
  },
  {
    dir: 'apps/admin-app/public',
    icon: body('storefront-duotone'),
    color: '#fcd34d',
    // El ambar translucido del acceso al panel, sobre el fondo oscuro de la app.
    background: '<linearGradient id="fondo" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#33271a"/><stop offset="1" stop-color="#1d1812"/></linearGradient>',
  },
]

const SIZE = 512

// `share` es la parte del lado que ocupa el dibujo. `rounded` deja esquinas redondeadas y borde dorado (icono
// normal); sin el, el fondo llena todo el cuadro para que el sistema lo recorte a su forma (maskable y iPhone).
function svg({ icon, color, background }, { share, rounded }) {
  const drawing = SIZE * share
  const offset = (SIZE - drawing) / 2
  const scale = drawing / 256
  const frame = rounded
    ? `<rect x="6" y="6" width="${SIZE - 12}" height="${SIZE - 12}" rx="112" fill="url(#fondo)" stroke="#f59e0b" stroke-opacity="0.45" stroke-width="12"/>`
    : `<rect width="${SIZE}" height="${SIZE}" fill="url(#fondo)"/>`

  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${SIZE} ${SIZE}" width="${SIZE}" height="${SIZE}"><defs>${background}</defs>${frame}<g transform="translate(${offset} ${offset}) scale(${scale})" color="${color}">${icon}</g></svg>`
}

async function png(markup, size, file) {
  await sharp(Buffer.from(markup), { density: 300 }).resize(size, size).png({ compressionLevel: 9 }).toFile(file)
  console.log(file)
}

for (const app of APPS) {
  const dir = join(root, app.dir)
  const normal = svg(app, { share: 0.62, rounded: true })
  // Zona segura de un icono maskable: el circulo central del 80 %. El dibujo queda dentro con margen.
  const maskable = svg(app, { share: 0.5, rounded: false })
  const apple = svg(app, { share: 0.62, rounded: false })

  writeFileSync(join(dir, 'favicon.svg'), `${normal}\n`)
  console.log(join(dir, 'favicon.svg'))

  await png(normal, 192, join(dir, 'pwa-192x192.png'))
  await png(normal, 512, join(dir, 'pwa-512x512.png'))
  await png(maskable, 512, join(dir, 'maskable-icon-512x512.png'))
  await png(apple, 180, join(dir, 'apple-touch-icon.png'))
}
