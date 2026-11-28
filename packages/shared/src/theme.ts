// Tema claro u oscuro de la app. Comun a user-app y admin-app.
//
// La preferencia se guarda en este navegador: 'dark' (la de siempre), 'light' o 'auto' (sigue al telefono).
// El tema que resulta se escribe en <html data-theme="...">; los colores de cada tema estan en theme.css.
// Cada index.html repite la lectura en un script corto para que la pantalla no parpadee al abrir la app.
import { useSyncExternalStore } from 'react'

export type ThemePreference = 'auto' | 'light' | 'dark'
export type ThemeName = 'light' | 'dark'

const STORAGE_KEY = 'pb_theme'
// Quien no ha elegido ve el tema oscuro, que es la identidad de la app.
const DEFAULT_PREFERENCE: ThemePreference = 'dark'
// Color de la barra del navegador en el telefono (igual al fondo de la app en cada tema).
const BAR_COLOR: Record<ThemeName, string> = { dark: '#080c18', light: '#f3f5fa' }

const SYSTEM_LIGHT = '(prefers-color-scheme: light)'

const listeners = new Set<() => void>()

export function getThemePreference(): ThemePreference {
  try {
    const stored = localStorage.getItem(STORAGE_KEY)
    if (stored === 'auto' || stored === 'light' || stored === 'dark') return stored
  } catch {
    // Sin almacenamiento disponible se usa el tema por defecto.
  }

  return DEFAULT_PREFERENCE
}

export function resolveTheme(preference: ThemePreference): ThemeName {
  if (preference === 'auto') return window.matchMedia(SYSTEM_LIGHT).matches ? 'light' : 'dark'

  return preference
}

// Pone el tema en la pagina. Se puede llamar las veces que haga falta.
export function applyTheme(preference: ThemePreference = getThemePreference()) {
  const theme = resolveTheme(preference)
  document.documentElement.dataset.theme = theme
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', BAR_COLOR[theme])
}

export function setThemePreference(preference: ThemePreference) {
  try {
    localStorage.setItem(STORAGE_KEY, preference)
  } catch {
    // Sin almacenamiento disponible la preferencia dura solo esta visita.
  }

  applyTheme(preference)
  listeners.forEach((listener) => listener())
}

// Se llama una vez al arrancar la app: aplica el tema y lo mantiene al dia si cambia el del telefono
// (con la preferencia 'auto') o si se cambia desde otra pestaña.
export function initTheme() {
  applyTheme()

  const refresh = () => {
    applyTheme()
    listeners.forEach((listener) => listener())
  }

  window.matchMedia(SYSTEM_LIGHT).addEventListener('change', refresh)
  window.addEventListener('storage', (event) => {
    if (event.key === STORAGE_KEY || event.key === null) refresh()
  })
}

function subscribe(listener: () => void) {
  listeners.add(listener)

  return () => {
    listeners.delete(listener)
  }
}

// Preferencia actual y como cambiarla, para el selector de tema.
export function useThemePreference(): [ThemePreference, (preference: ThemePreference) => void] {
  const preference = useSyncExternalStore(subscribe, getThemePreference, () => DEFAULT_PREFERENCE)

  return [preference, setThemePreference]
}
