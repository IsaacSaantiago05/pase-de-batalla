import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
import './index.css'
import { initTheme } from '@shared/theme'
import App from './App.tsx'
import { avisarCodigoCargado } from './lib/pantallaDeCarga'

// La pantalla de carga (si se esta viendo) avanza su barra: ya llego el codigo de la app.
avisarCodigoCargado()

// Tema claro u oscuro segun lo guardado en este navegador.
initTheme()

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <BrowserRouter>
      <App />
    </BrowserRouter>
  </StrictMode>,
)
