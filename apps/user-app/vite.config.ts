import react from '@vitejs/plugin-react'
import { fileURLToPath } from 'node:url'
import { defineConfig, searchForWorkspaceRoot } from 'vite'
import tailwindcss from '@tailwindcss/vite'
import { VitePWA } from 'vite-plugin-pwa'
import { politicaDeContenido } from '../../packages/shared/vite/politica-de-contenido.mts'

// Codigo compartido entre las dos apps (packages/shared), importado como @shared/...
const sharedDir = fileURLToPath(new URL('../../packages/shared/src', import.meta.url))

// https://vite.dev/config/
export default defineConfig({
  resolve: {
    alias: { '@shared': sharedDir },
    // packages/shared no tiene node_modules: React e Iconify se resuelven desde la app.
    dedupe: ['react', 'react-dom', '@iconify/react'],
  },
  server: {
    fs: { allow: [searchForWorkspaceRoot(process.cwd()), sharedDir] },
  },
  // Modo presentacion (scripts/presentacion.ps1): la app compilada se sirve con `vite preview` detras de un tunel
  // de Cloudflare. Las llamadas a /api se pasan a la API de la laptop por la misma direccion, asi el celular no
  // necesita llegar a localhost. El Host y los X-Forwarded-* del tunel pasan tal cual: la API los usa para armar
  // las direcciones de las fotos con https y el dominio del tunel (TRUSTED_PROXIES=127.0.0.1).
  preview: {
    allowedHosts: ['.trycloudflare.com'],
    proxy: {
      '/api': { target: process.env.PB_API_PROXY ?? 'http://127.0.0.1:8000', changeOrigin: false },
    },
  },
  plugins: [
    react(),
    tailwindcss(),
    VitePWA({
      registerType: 'autoUpdate',
      // Las imagenes de las islas no se descargan al instalar: se guardan la primera vez que se ven, para que
      // vuelvan a cargar sin conexion. Si cambian, se actualizan en segundo plano.
      workbox: {
        // Las tipografias tambien se guardan al instalar, para que la app se vea igual sin conexion.
        globPatterns: ['**/*.{js,css,html,woff2}'],
        // /.well-known/ (security.txt) se pide al servidor: no es una pantalla de la app.
        navigateFallbackDenylist: [/^\/\.well-known\//],
        runtimeCaching: [
          {
            urlPattern: ({ url }) => url.pathname.startsWith('/island/islas/'),
            handler: 'StaleWhileRevalidate',
            options: { cacheName: 'islas', expiration: { maxEntries: 30 } },
          },
        ],
      },
      // Las imagenes de la pantalla de inicio y de carga si se guardan al instalar: se ven al abrir la app.
      includeAssets: ['favicon.png', 'apple-touch-icon.png', 'inicio/*.webp'],
      manifest: {
        id: '/',
        name: 'Pase de Batalla',
        short_name: 'PaseApp',
        description: 'Gana puntos con tus compras, sube de nivel y desbloquea nuevas islas.',
        lang: 'es-MX',
        start_url: '/',
        scope: '/',
        display: 'standalone',
        // Android arma su pantalla de apertura con este color y el icono (no admite una imagen de fondo): es el
        // morado del cielo de inicio/fondo.webp, que es lo que se ve justo despues (index.html).
        background_color: '#4b4f86',
        theme_color: '#080c18',
        // Generados con design/iconos/generar_iconos.mjs a partir de inicio/logo.webp. Los normales son el logo
        // con fondo transparente (Android lo pone en medio de su pantalla de apertura); el "maskable" es el logo
        // sobre el atardecer y llena todo el cuadro para que Android lo recorte a la forma de sus iconos.
        icons: [
          { src: 'pwa-192x192.png', sizes: '192x192', type: 'image/png' },
          { src: 'pwa-512x512.png', sizes: '512x512', type: 'image/png' },
          { src: 'maskable-icon-512x512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
        ],
      },
    }),
    // Despues de VitePWA: la politica se calcula sobre el index.html ya terminado.
    politicaDeContenido(),
  ],
})
