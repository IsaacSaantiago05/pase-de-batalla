import react from '@vitejs/plugin-react'
import { fileURLToPath } from 'node:url'
import { defineConfig, searchForWorkspaceRoot } from 'vite'
import tailwindcss from '@tailwindcss/vite'
import { VitePWA } from 'vite-plugin-pwa'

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
  // three.js (la isla 3D) pesa unos 600 kB sin comprimir; va en su propio archivo y solo se descarga cuando hay
  // una isla en pantalla, asi que no se avisa por ese tamaño.
  build: { chunkSizeWarningLimit: 650 },
  plugins: [
    react(),
    tailwindcss(),
    VitePWA({
      registerType: 'autoUpdate',
      // Los modelos 3D y las miniaturas de la isla no se descargan al instalar: se guardan la primera vez que
      // se usan, para que la isla vuelva a cargar sin conexion. Si cambian, se actualizan en segundo plano.
      workbox: {
        runtimeCaching: [
          {
            urlPattern: ({ url }) => url.pathname.startsWith('/island/modelos/') || url.pathname.startsWith('/island/miniaturas/'),
            handler: 'StaleWhileRevalidate',
            options: { cacheName: 'isla-3d', expiration: { maxEntries: 200 } },
          },
        ],
      },
      manifest: {
        name: 'Pase de Batalla',
        short_name: 'PaseApp',
        start_url: '/',
        display: 'standalone',
        background_color: '#080c18',
        theme_color: '#080c18',
        icons: [],
      },
    }),
  ],
})
