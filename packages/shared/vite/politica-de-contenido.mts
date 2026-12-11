// Complemento de Vite comun a las dos apps: al compilar para produccion agrega a index.html la politica de
// seguridad de contenido (CSP), que le dice al navegador de donde puede cargar cada cosa la pagina. Si alguien
// lograra colar codigo en ella, no podria ejecutar programas de otro sitio ni mandar datos a otro servidor.
//
// Solo se aplica al compilar (`vite build`): el servidor de desarrollo de Vite inserta programas propios que la
// politica bloquearia.
//
// Va en una etiqueta <meta> para que funcione en cualquier alojamiento. Lo que una etiqueta no puede declarar
// (frame-ancestors, y las cabeceras HSTS, X-Content-Type-Options, Referrer-Policy y Permissions-Policy) lo tiene
// que mandar el servidor que entregue los archivos: ver "Cabeceras del alojamiento" en el README.
//
// No importa tipos de Vite a proposito: packages/shared no tiene node_modules.
import { createHash } from 'node:crypto'

const DEFAULT_API_URL = 'http://localhost:8000/api'

// De la direccion de la API deja solo el origen (esquema, host y puerto). Una direccion relativa, como "/api",
// es el mismo origen de la app y no necesita permiso aparte.
function originOf(url: string): string {
  try {
    return new URL(url).origin
  } catch {
    return ''
  }
}

export type PolicyOptions = {
  // Origenes adicionales a los que la app puede conectarse, ademas de si misma y de la API.
  connect?: string[]
}

export function contentPolicy(html: string, apiUrl: string, options: PolicyOptions = {}): string {
  const api = originOf(apiUrl)

  // Los programas escritos dentro de index.html (el que pone el tema antes de pintar y, en la app de clientes, el
  // de la pantalla de carga) se autorizan por su huella (sha256): si su texto cambia, la huella se recalcula sola
  // en la siguiente compilacion.
  // El navegador convierte los saltos de linea CRLF en LF antes de calcular la huella: sin hacer lo mismo aqui,
  // una compilacion hecha en Windows (git deja index.html con CRLF) bloquearia el programa del tema.
  const inlineScripts = [...html.matchAll(/<script(?![^>]*\ssrc=)[^>]*>([\s\S]*?)<\/script>/gi)].map(
    (match) => `'sha256-${createHash('sha256').update(match[1].replace(/\r\n?/g, '\n')).digest('base64')}'`,
  )

  return [
    "default-src 'self'",
    ["script-src 'self'", ...inlineScripts].join(' '),
    // React pone estilos en linea (style="...") en casi todos los componentes.
    "style-src 'self' 'unsafe-inline'",
    // data: y blob: son el codigo QR del panel y la vista previa de una foto antes de subirla; las fotos
    // guardadas las entrega la API.
    ["img-src 'self' data: blob:", api].filter(Boolean).join(' '),
    "font-src 'self'",
    ["connect-src 'self'", api, ...(options.connect ?? [])].filter(Boolean).join(' '),
    "worker-src 'self'",
    "manifest-src 'self'",
    "object-src 'none'",
    "base-uri 'self'",
    "form-action 'self'",
  ].join('; ')
}

export function politicaDeContenido(options: PolicyOptions = {}) {
  let apiUrl = DEFAULT_API_URL

  return {
    name: 'pase-de-batalla:politica-de-contenido',
    apply: 'build' as const,
    configResolved(config: { env: Record<string, unknown> }) {
      const configured = config.env.VITE_API_URL
      if (typeof configured === 'string' && configured !== '') apiUrl = configured
    },
    transformIndexHtml: {
      // Al final, cuando index.html ya tiene todo lo que agregan Vite y los demas complementos.
      order: 'post' as const,
      handler(html: string): string {
        const meta = `<meta http-equiv="Content-Security-Policy" content="${contentPolicy(html, apiUrl, options)}" />`
        const charset = html.match(/<meta charset=[^>]*>/i)

        // Despues de la codificacion (debe ir entre los primeros caracteres) y antes de cualquier programa.
        return charset ? html.replace(charset[0], `${charset[0]}\n    ${meta}`) : html.replace(/<head[^>]*>/i, (head) => `${head}\n    ${meta}`)
      },
    },
  }
}
