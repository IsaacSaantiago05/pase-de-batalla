// Captcha propio (prueba de trabajo) del registro, de "Olvide mi contraseña" y, tras varios intentos fallidos, del
// inicio de sesion y la apelacion. Ver App\Support\Captcha y App\Support\LoginCaptcha en el backend.
//
// El servidor entrega una `sal` y el SHA-256 de `sal + numero`; aqui se prueban numeros desde 0 hasta dar con el.
// No hay casilla ni imagenes: el reto se resuelve en segundo plano mientras la persona llena el formulario.
import { useCallback, useEffect, useRef } from 'react'
import { ApiError } from './api'
import { sha256 } from './sha256'

export type CaptchaChallenge = {
  algoritmo: string
  sal: string
  reto: string
  maximo: number
  firma: string
  // Segundos que vale el reto desde que se entrego.
  vence_en: number
}

// Lo que se manda junto con el formulario, en el campo `captcha`.
export type CaptchaSolution = { sal: string; numero: number; reto: string; firma: string }

// Cada cuantos intentos se le devuelve el control al navegador para que la pantalla no se congele.
const ATTEMPTS_PER_PAUSE = 4000

// Se pide otro reto si al que se tiene le queda menos de esto (el formulario pudo quedarse abierto mucho rato).
const MIN_REMAINING_MS = 60_000

function hexToWords(hex: string): Uint32Array {
  const words = new Uint32Array(8)
  for (let i = 0; i < 8; i++) words[i] = Number.parseInt(hex.slice(i * 8, i * 8 + 8), 16)
  return words
}

function asciiBytes(text: string): Uint8Array {
  const bytes = new Uint8Array(text.length)
  for (let i = 0; i < text.length; i++) bytes[i] = text.charCodeAt(i) & 0xff
  return bytes
}

// Escribe los digitos de `value` en `buffer` a partir de `start`; devuelve cuantos escribio.
function writeDigits(buffer: Uint8Array, start: number, value: number): number {
  const digits = String(value)
  for (let i = 0; i < digits.length; i++) buffer[start + i] = digits.charCodeAt(i)
  return digits.length
}

// Pausa corta para que el navegador pinte y atienda toques. MessageChannel no se frena como setTimeout
// cuando la pestaña queda en segundo plano.
function pause(): Promise<void> {
  return new Promise((resolve) => {
    const channel = new MessageChannel()
    channel.port1.onmessage = () => {
      channel.port1.close()
      resolve()
    }
    channel.port2.postMessage(null)
  })
}

export async function solveCaptcha(challenge: CaptchaChallenge, signal?: AbortSignal): Promise<number> {
  if (challenge.algoritmo !== 'SHA-256' || !/^[0-9a-f]{64}$/.test(challenge.reto)) throw new Error('El reto de seguridad no es válido.')

  const target = hexToWords(challenge.reto)
  const prefix = asciiBytes(challenge.sal)
  const buffer = new Uint8Array(prefix.length + 16)
  buffer.set(prefix)

  for (let number = 0; number <= challenge.maximo; number++) {
    const length = prefix.length + writeDigits(buffer, prefix.length, number)
    const hash = sha256(buffer.subarray(0, length))
    if (hash[0] === target[0] && hash[1] === target[1] && hash[2] === target[2] && hash[3] === target[3] && hash[4] === target[4] && hash[5] === target[5] && hash[6] === target[6] && hash[7] === target[7]) {
      return number
    }

    if (number % ATTEMPTS_PER_PAUSE === ATTEMPTS_PER_PAUSE - 1) {
      await pause()
      if (signal?.aborted) throw new DOMException('Cancelado', 'AbortError')
    }
  }

  throw new Error('No se pudo resolver el reto de seguridad.')
}

// Inicio de sesion y apelacion: el servidor pide el captcha solo despues de varios intentos fallidos
// (App\Support\LoginCaptcha). Se envia sin captcha y, si la respuesta lo pide (422 con `errors.captcha`), se
// resuelve aqui y se repite el envio una vez. La persona solo nota una espera corta.
export async function sendWithCaptchaIfAsked<T>(
  send: (captcha?: CaptchaSolution) => Promise<T>,
  load: () => Promise<CaptchaChallenge>,
): Promise<T> {
  try {
    return await send()
  } catch (err) {
    if (!(err instanceof ApiError) || err.status !== 422 || !err.fields.captcha) throw err

    const challenge = await load()
    const numero = await solveCaptcha(challenge)

    return send({ sal: challenge.sal, reto: challenge.reto, firma: challenge.firma, numero })
  }
}

type Ready = { solution: CaptchaSolution; expiresAt: number }

// Prepara un reto resuelto desde que se abre la pantalla. Devuelve la funcion que lo entrega al enviar el formulario:
// espera si aun no termina, y en cuanto lo entrega empieza a preparar el siguiente (cada reto sirve una vez).
// `load` pide un reto nuevo al servidor (GET /api/auth/captcha).
export function useCaptcha(load: () => Promise<CaptchaChallenge>): () => Promise<CaptchaSolution> {
  const loadRef = useRef(load)
  const pending = useRef<Promise<Ready> | null>(null)
  const controller = useRef<AbortController | null>(null)

  useEffect(() => {
    loadRef.current = load
  }, [load])

  const prepare = useCallback((): Promise<Ready> => {
    controller.current?.abort()
    const abort = new AbortController()
    controller.current = abort
    const startedAt = Date.now()

    const promise = loadRef.current().then(async (challenge) => ({
      solution: { sal: challenge.sal, reto: challenge.reto, firma: challenge.firma, numero: await solveCaptcha(challenge, abort.signal) },
      expiresAt: startedAt + challenge.vence_en * 1000,
    }))
    // Si falla aqui nadie lo esta esperando todavia; el error se vuelve a ver al pedir el reto.
    promise.catch(() => undefined)
    pending.current = promise

    return promise
  }, [])

  useEffect(() => {
    void prepare()

    return () => controller.current?.abort()
  }, [prepare])

  return useCallback(async () => {
    let ready: Ready
    try {
      ready = await (pending.current ?? prepare())
    } catch {
      // Sin conexion al abrir la pantalla, por ejemplo: se intenta una vez mas.
      ready = await prepare()
    }

    if (ready.expiresAt - Date.now() < MIN_REMAINING_MS) ready = await prepare()

    void prepare()

    return ready.solution
  }, [prepare])
}
