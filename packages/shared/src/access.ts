// Entrada y salida de la sesion, comun a user-app y admin-app:
//  - que hacer cuando la API ya no acepta la sesion guardada (401),
//  - cerrar sesion invalidandola tambien en el servidor,
//  - sacar una sesion guardada que no es de esta app,
//  - y el aviso que la pantalla de acceso muestra despues.
//
// Cada app acepta solo sus cuentas (la del cliente a los clientes y el panel a los administradores). Lo decide
// el servidor al iniciar sesion; aqui solo se atiende lo que pasa despues.
import type { SessionStore, StoredSession } from './session'

type AccessOptions<T extends StoredSession> = {
  apiUrl: string
  store: SessionStore<T>
  // Clave de sessionStorage donde se deja el aviso para la pantalla de acceso (una por app).
  noticeKey: string
  // Aviso cuando la sesion simplemente vencio o se cerro desde otro lado.
  expiredMessage: string
  loginPath?: string
}

// Cuanto se espera al servidor al cerrar sesion antes de seguir sin el.
const LOGOUT_TIMEOUT_MS = 4_000

export function createAccess<T extends StoredSession>({ apiUrl, store, noticeKey, expiredMessage, loginPath = '/login' }: AccessOptions<T>) {
  // Una pantalla hace varias peticiones a la vez y todas responden 401: solo la primera redirige.
  let leaving = false

  function setLoginNotice(message: string) {
    try {
      sessionStorage.setItem(noticeKey, message)
    } catch {
      // Sin sessionStorage solo se pierde el aviso.
    }
  }

  // Aviso pendiente para la pantalla de acceso ('' si no hay).
  function readLoginNotice() {
    try {
      return sessionStorage.getItem(noticeKey) ?? ''
    } catch {
      return ''
    }
  }

  function clearLoginNotice() {
    try {
      sessionStorage.removeItem(noticeKey)
    } catch {
      // Nada que limpiar.
    }
  }

  // Invalida un token en el servidor. Nunca falla: sin conexion (o si el token ya no servia) no hay nada mas que hacer.
  async function revoke(token: string) {
    try {
      await fetch(`${apiUrl}/auth/logout`, {
        method: 'POST',
        headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
        // La peticion termina aunque la pagina cambie mientras tanto.
        keepalive: true,
        signal: typeof AbortSignal.timeout === 'function' ? AbortSignal.timeout(LOGOUT_TIMEOUT_MS) : undefined,
      })
    } catch {
      // Sin conexion o sin respuesta a tiempo.
    }
  }

  // La API ya no acepta la sesion guardada: vencio, se cerro desde otro lado, o (en el panel) el negocio fue
  // suspendido o dado de baja. Se borra y se manda al acceso, que muestra el motivo.
  function onUnauthorized(message: string | null) {
    // Sin sesion guardada no hay nada que cerrar: es la respuesta tardia de una peticion hecha antes de salir.
    if (leaving || store.get() === null) return
    leaving = true
    store.clear()
    setLoginNotice(!message || message === 'Unauthenticated.' ? expiredMessage : message)

    if (window.location.pathname === loginPath) leaving = false
    else window.location.replace(loginPath)
  }

  // Boton de cerrar sesion: invalida la sesion en el servidor y la borra de este navegador.
  // Sin conexion se borra de todos modos.
  async function signOut() {
    const token = store.get()?.token
    // Mientras se cierra, el 401 de otra peticion en curso no debe mostrarse como "tu sesion termino".
    leaving = true

    try {
      if (token) await revoke(token)
    } finally {
      store.clear()
      leaving = false
    }
  }

  // Para una accion que termina la sesion en el propio servidor (eliminar la cuenta): mientras corre, el 401 de
  // otra peticion en curso no se muestra como "tu sesion termino"; si sale bien, se borra la sesion de este
  // navegador y se deja el aviso para la pantalla de acceso. Si falla, la sesion sigue y el error llega a quien llamo.
  async function leaveAfter<R>(action: () => Promise<R>, notice: string): Promise<R> {
    leaving = true

    try {
      const result = await action()
      store.clear()
      setLoginNotice(notice)
      return result
    } finally {
      leaving = false
    }
  }

  // La sesion guardada es de una cuenta que esta app no acepta (quedo de antes de separar el acceso por app):
  // se invalida, se borra y se deja el motivo para la pantalla de acceso.
  function rejectSession(message: string) {
    const token = store.get()?.token
    if (!token) return

    void revoke(token)
    store.clear()
    setLoginNotice(message)
  }

  return { onUnauthorized, readLoginNotice, clearLoginNotice, signOut, rejectSession, leaveAfter }
}
