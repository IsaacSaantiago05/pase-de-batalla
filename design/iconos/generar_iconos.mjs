// Genera los iconos de las dos apps (los que usa el manifest de la PWA, el del iPhone y el de la pestaña).
//
// App del cliente: el letrero "Hecho en Díaz Ordaz" (apps/user-app/public/inicio/logo.webp). Solo, con fondo
// transparente, en el icono normal y en el de la pestaña (Android lo pone en medio de su pantalla de apertura,
// sobre el color `background_color` del manifest); encima de un recorte del atardecer
// (apps/user-app/public/inicio/fondo.webp) en el "maskable" (el icono instalado en Android) y en el del iPhone.
//
// Panel: la tienda del acceso al panel. Los trazos salen de packages/shared/src/icon-data.ts (Phosphor Icons, MIT).
//
// Uso (desde la raiz del repositorio). Necesita la libreria `sharp`, que no es dependencia del proyecto:
//   mkdir temporal && cd temporal && npm init -y && npm i sharp && cd ..
//   node design/iconos/generar_iconos.mjs temporal/node_modules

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

// ---------------------------------------------------------------------------------------------------------------
// App del cliente: logo y atardecer.

const USER = join(root, 'apps/user-app/public')
const LOGO = join(USER, 'inicio/logo.webp')
const FONDO = join(USER, 'inicio/fondo.webp')

// Recorte cuadrado del atardecer: nubes arriba y el sol abajo, asomando bajo el logo.
const RECORTE = { left: 180, top: 0, width: 600, height: 600 }

// El logo, de `ancho` pixeles, centrado en un cuadro de `lado` (transparente o sobre el atardecer).
async function icono(lado, ancho, conFondo, archivo) {
  const logo = await sharp(LOGO).resize({ width: Math.round(ancho), withoutEnlargement: false }).png().toBuffer()
  const base = conFondo
    ? sharp(FONDO).extract(RECORTE).resize(lado, lado)
    : sharp({ create: { width: lado, height: lado, channels: 4, background: { r: 0, g: 0, b: 0, alpha: 0 } } })

  // Con paleta (hasta 256 colores) pesan una fraccion: el dibujo es pixel art y no se nota. Se descargan al
  // instalar la app.
  const plano = await base.composite([{ input: logo, gravity: 'center' }]).png().toBuffer()
  await sharp(plano).png({ palette: true, quality: 90, effort: 10, compressionLevel: 9 }).toFile(archivo)
  console.log(archivo)
}

// Icono normal: el logo ocupa casi todo el ancho (es mas ancho que alto).
await icono(192, 192 * 0.94, false, join(USER, 'pwa-192x192.png'))
await icono(512, 512 * 0.94, false, join(USER, 'pwa-512x512.png'))
await icono(64, 64, false, join(USER, 'favicon.png'))
// Maskable: Android solo garantiza el circulo central del 80 %; el logo (1.42 : 1) cabe entero dentro con el
// 64 % del ancho.
await icono(512, 512 * 0.64, true, join(USER, 'maskable-icon-512x512.png'))
// iPhone: redondea poco las esquinas, el logo puede ser mas grande.
await icono(180, 180 * 0.82, true, join(USER, 'apple-touch-icon.png'))

// ---------------------------------------------------------------------------------------------------------------
// Panel: el emblema de la tienda.

const source = readFileSync(join(root, 'packages/shared/src/icon-data.ts'), 'utf8')
const phosphor = JSON.parse(source.slice(source.indexOf('{', source.indexOf('PHOSPHOR_SUBSET')), source.lastIndexOf('}') + 1))

function body(name) {
  const icon = phosphor.icons[name]
  if (!icon) throw new Error(`No existe el icono ${name} en icon-data.ts`)
  return icon.body
}

const ADMIN = {
  dir: 'apps/admin-app/public',
  icon: body('storefront-duotone'),
  color: '#fcd34d',
  // El ambar translucido del acceso al panel, sobre el fondo oscuro de la app.
  background: '<linearGradient id="fondo" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#33271a"/><stop offset="1" stop-color="#1d1812"/></linearGradient>',
}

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

const dir = join(root, ADMIN.dir)
const normal = svg(ADMIN, { share: 0.62, rounded: true })
// Zona segura de un icono maskable: el circulo central del 80 %. El dibujo queda dentro con margen.
const maskable = svg(ADMIN, { share: 0.5, rounded: false })
const apple = svg(ADMIN, { share: 0.62, rounded: false })

writeFileSync(join(dir, 'favicon.svg'), `${normal}\n`)
console.log(join(dir, 'favicon.svg'))

await png(normal, 192, join(dir, 'pwa-192x192.png'))
await png(normal, 512, join(dir, 'pwa-512x512.png'))
await png(maskable, 512, join(dir, 'maskable-icon-512x512.png'))
await png(apple, 180, join(dir, 'apple-touch-icon.png'))
