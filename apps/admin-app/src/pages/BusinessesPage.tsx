import { useEffect, useState } from 'react'
import type { FormEvent, ReactNode } from 'react'
import { Navigate } from 'react-router-dom'
import { Dialog } from '@shared/Dialog'
import { Button, ChipButton, EmptyState, Icon, InputField, LoadingState, Notice, SectionTitle, SkeletonList, StatusChip, formatDate, formatPoints } from '@shared/ui'
import { AdminPage } from '../components/AdminLayout'
import { apiGet, apiPatch, apiPost, listData } from '../lib/api'
import { getAdminSession } from '../lib/auth'

type Business = {
  id: number
  nombre: string
  descripcion: string | null
  direccion: string | null
  telefono: string | null
  correo: string | null
  estado: boolean
  // ACTIVO, SUSPENDIDO (se puede reactivar) o BAJA (definitiva).
  situacion: 'ACTIVO' | 'SUSPENDIDO' | 'BAJA'
  fecha_baja: string | null
  motivo_baja: string | null
}

type BusinessList = {
  data: Business[]
}

// Lo que pasaria al suspender o dar de baja (GET /businesses/{id}/impacto).
type Impact = {
  recompensas_activas: number
  productos_activos: number
  canjes_por_cancelar: number
  puntos_a_devolver: number
  clientes_afectados: number
  qr_vigentes: number
  administradores: { id: number; nombre: string; correo: string }[]
  tiene_historial: boolean
}

// Lo que la API hizo al suspender o dar de baja.
type Summary = {
  canjes_cancelados: number
  puntos_devueltos: number
  qr_cancelados: number
  administradores_sin_acceso: number
  administradores_borrados?: number
  eliminado_por_completo?: boolean
}

// Accion por confirmar. Dar de baja tiene dos pasos: revisar el impacto y escribir el nombre del negocio.
type PendingAction = {
  kind: 'suspend' | 'retire'
  business: Business
  impact: Impact | null
  step: 1 | 2
}

const purpleBackground = 'linear-gradient(180deg, var(--pb-bg-general) 0%, var(--pb-bg) 100%)'

const emptyForm = { nombre: '', descripcion: '', direccion: '', telefono: '', correo: '' }

// "1 canje" / "3 canjes", con separador de miles.
const count = (value: number, one: string, many: string) => `${formatPoints(value)} ${value === 1 ? one : many}`

// Misma comparacion que hace la API: sin espacios en los extremos y sin distinguir mayusculas.
const sameName = (a: string, b: string) => a.trim().toLowerCase() === b.trim().toLowerCase()

function refundLine(impact: Impact) {
  if (impact.canjes_por_cancelar === 0) return 'No tiene canjes pendientes de entregar.'

  return `Se ${impact.canjes_por_cancelar === 1 ? 'cancela' : 'cancelan'} ${count(impact.canjes_por_cancelar, 'canje sin entregar', 'canjes sin entregar')} y se ${impact.puntos_a_devolver === 1 ? 'devuelve' : 'devuelven'} ${count(impact.puntos_a_devolver, 'punto', 'puntos')} a ${count(impact.clientes_afectados, 'cliente', 'clientes')}.`
}

function qrLine(impact: Impact) {
  return impact.qr_vigentes === 0
    ? 'No tiene códigos QR vigentes.'
    : `Se ${impact.qr_vigentes === 1 ? 'cancela' : 'cancelan'} ${count(impact.qr_vigentes, 'código QR vigente', 'códigos QR vigentes')}.`
}

// Que pasa con sus recompensas y productos al darlo de baja.
function catalogLine(impact: Impact) {
  if (!impact.tiene_historial) return 'Se eliminan el negocio, sus recompensas y sus productos.'
  if (impact.recompensas_activas + impact.productos_activos === 0) return 'No tiene recompensas ni productos activos.'

  return `Se ${impact.recompensas_activas + impact.productos_activos === 1 ? 'desactiva' : 'desactivan'} para siempre ${count(impact.recompensas_activas, 'recompensa', 'recompensas')} y ${count(impact.productos_activos, 'producto', 'productos')}.`
}

// Ultimo aviso antes de confirmar la baja.
function finalWarning(impact: Impact) {
  if (!impact.tiene_historial) return 'Al confirmar, el negocio se elimina por completo.'
  if (impact.administradores.length === 0) return 'Al confirmar, el negocio ya no se podrá reactivar.'

  return `Al confirmar se ${impact.administradores.length === 1 ? 'borra' : 'borran'} ${count(impact.administradores.length, 'cuenta de administrador', 'cuentas de administrador')} y el negocio ya no se podrá reactivar.`
}

// Resumen de lo que se hizo, para el aviso de arriba de la pantalla.
function summaryText(kind: PendingAction['kind'], name: string, summary: Summary) {
  if (summary.eliminado_por_completo) return `${name} no tenía historial y se eliminó por completo.`

  const parts = [kind === 'suspend' ? `${name} quedó suspendido.` : `${name} quedó dado de baja.`]

  if (summary.canjes_cancelados > 0) {
    parts.push(`Se ${summary.canjes_cancelados === 1 ? 'canceló' : 'cancelaron'} ${count(summary.canjes_cancelados, 'canje', 'canjes')} y se ${summary.puntos_devueltos === 1 ? 'devolvió' : 'devolvieron'} ${count(summary.puntos_devueltos, 'punto', 'puntos')}.`)
  }
  if (summary.qr_cancelados > 0) {
    parts.push(`Se ${summary.qr_cancelados === 1 ? 'canceló' : 'cancelaron'} ${count(summary.qr_cancelados, 'código QR', 'códigos QR')}.`)
  }
  if (kind === 'suspend' && summary.administradores_sin_acceso > 0) {
    parts.push(`${count(summary.administradores_sin_acceso, 'administrador quedó', 'administradores quedaron')} sin acceso.`)
  }
  if (kind === 'retire' && (summary.administradores_borrados ?? 0) > 0) {
    parts.push(`Se ${summary.administradores_borrados === 1 ? 'borró' : 'borraron'} ${count(summary.administradores_borrados ?? 0, 'cuenta de administrador', 'cuentas de administrador')}.`)
  }

  return parts.join(' ')
}

function Bullets({ children }: { children: ReactNode }) {
  return <ul className="flex list-disc flex-col gap-1.5 pl-5 marker:text-ink-30">{children}</ul>
}

function AdminList({ admins }: { admins: Impact['administradores'] }) {
  return (
    <ul className="flex flex-col gap-1.5">
      {admins.map((admin) => (
        <li className="pb-soft rounded-xl px-3 py-2" key={admin.id}>
          <p className="truncate text-sm font-semibold text-ink">{admin.nombre}</p>
          <p className="truncate text-xs text-ink-50">{admin.correo}</p>
        </li>
      ))}
    </ul>
  )
}

// Alta, suspension y baja de negocios: solo el administrador general (la API tambien lo restringe).
export function BusinessesPage() {
  const isGeneral = getAdminSession()?.role === 'ADMINISTRADOR_GENERAL'
  const [items, setItems] = useState<Business[]>([])
  // Falso hasta la primera respuesta, para no decir "sin negocios" antes de tiempo.
  const [loaded, setLoaded] = useState(false)
  const [form, setForm] = useState(emptyForm)
  const [saving, setSaving] = useState(false)
  const [updatingId, setUpdatingId] = useState<number | null>(null)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [showRetired, setShowRetired] = useState(false)
  // Dialogo de confirmacion: accion, texto escrito y estado del envio.
  const [action, setAction] = useState<PendingAction | null>(null)
  const [reason, setReason] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [working, setWorking] = useState(false)
  const [dialogError, setDialogError] = useState('')

  async function loadData() {
    try {
      // 100 por pagina: la lista incluye tambien los negocios dados de baja.
      const response = await apiGet<BusinessList>('/businesses?per_page=100')
      setItems(listData(response.data))
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible cargar los negocios')
    } finally {
      setLoaded(true)
    }
  }

  useEffect(() => {
    if (isGeneral) void loadData()
  }, [isGeneral])

  if (!isGeneral) {
    return <Navigate replace to="/dashboard" />
  }

  const current = items.filter((business) => business.situacion !== 'BAJA')
  const retired = items.filter((business) => business.situacion === 'BAJA')

  const setField = (field: keyof typeof emptyForm) => (value: string) => setForm((previous) => ({ ...previous, [field]: value }))

  async function onSubmit(event: FormEvent) {
    event.preventDefault()
    setError('')
    setMessage('')
    setSaving(true)

    // Los campos opcionales vacios se mandan como null para no guardar cadenas vacias.
    const payload = Object.fromEntries(Object.entries(form).map(([key, value]) => [key, value.trim() === '' ? null : value.trim()]))

    try {
      await apiPost('/businesses', payload)
      setForm(emptyForm)
      setMessage('Negocio creado correctamente.')
      await loadData()
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible crear el negocio')
    } finally {
      setSaving(false)
    }
  }

  async function reactivate(business: Business) {
    setError('')
    setMessage('')
    setUpdatingId(business.id)

    try {
      await apiPatch(`/businesses/${business.id}/status`, { estado: true })
      setMessage(`${business.nombre} volvió a estar activo. Sus administradores ya pueden entrar y sus recompensas se ven otra vez.`)
      await loadData()
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible reactivar el negocio')
    } finally {
      setUpdatingId(null)
    }
  }

  // Abre el dialogo y consulta que pasaria, para mostrarlo antes de confirmar.
  async function openAction(kind: PendingAction['kind'], business: Business) {
    setError('')
    setMessage('')
    setReason('')
    setConfirmation('')
    setDialogError('')
    setAction({ kind, business, impact: null, step: 1 })

    try {
      const response = await apiGet<Impact>(`/businesses/${business.id}/impacto`)
      // Si mientras tanto se cerro el dialogo o se abrio otro, esta respuesta ya no aplica.
      setAction((open) => (open && open.kind === kind && open.business.id === business.id ? { ...open, impact: response.data } : open))
    } catch (err) {
      setDialogError(err instanceof Error ? err.message : 'No fue posible consultar el impacto')
    }
  }

  function closeAction() {
    if (!working) setAction(null)
  }

  async function confirmAction() {
    if (!action) return
    const { kind, business } = action
    setDialogError('')
    setWorking(true)

    try {
      const summary =
        kind === 'suspend'
          ? (await apiPatch<{ resumen: Summary }>(`/businesses/${business.id}/status`, { estado: false })).data.resumen
          : (await apiPost<{ resumen: Summary }>(`/businesses/${business.id}/baja`, { confirmacion: confirmation, motivo: reason.trim() === '' ? null : reason.trim() })).data.resumen

      setAction(null)
      setMessage(summaryText(kind, business.nombre, summary))
      await loadData()
    } catch (err) {
      setDialogError(err instanceof Error ? err.message : 'No fue posible completar la acción')
    } finally {
      setWorking(false)
    }
  }

  const impact = action?.impact ?? null
  const nameMatches = action !== null && sameName(confirmation, action.business.nombre)

  return (
    <AdminPage background={purpleBackground} title="NEGOCIOS">
      <form className="pb-card flex flex-col gap-3 rounded-2xl p-5" onSubmit={onSubmit}>
        <p className="font-display text-sm font-bold uppercase tracking-widest text-purple-hi">Nuevo negocio</p>
        <div className="grid gap-3 md:grid-cols-2">
          <InputField label="Nombre" maxLength={150} onChange={(e) => setField('nombre')(e.target.value)} required value={form.nombre} />
          <InputField label="Correo de contacto" maxLength={150} onChange={(e) => setField('correo')(e.target.value)} type="email" value={form.correo} />
          <InputField label="Teléfono" maxLength={40} onChange={(e) => setField('telefono')(e.target.value)} type="tel" value={form.telefono} />
          <InputField label="Dirección" maxLength={255} onChange={(e) => setField('direccion')(e.target.value)} value={form.direccion} />
          <InputField className="md:col-span-2" label="Descripción" onChange={(e) => setField('descripcion')(e.target.value)} value={form.descripcion} />
        </div>
        <Button className="w-full tracking-widest" disabled={saving || form.nombre.trim() === ''} type="submit" variant="purple">
          {saving ? 'CREANDO...' : 'CREAR NEGOCIO'}
        </Button>
      </form>

      {error && <Notice tone="error">{error}</Notice>}
      {message && <Notice tone="success">{message}</Notice>}

      <SectionTitle className="text-ink-40">{loaded ? `Negocios registrados (${current.length})` : 'Negocios registrados'}</SectionTitle>
      {!loaded && <SkeletonList actions chip grid label="Cargando negocios..." lead="circle" lines={2} />}
      <div className="grid gap-3 md:grid-cols-2">
        {current.map((business) => (
          <div className="pb-card flex min-w-0 flex-col gap-3 rounded-2xl p-4" key={business.id}>
            <div className="flex items-start gap-3" style={{ opacity: business.estado ? 1 : 0.65 }}>
              <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-lg" style={{ background: 'var(--pb-veil-5)', border: '1px solid var(--pb-veil-8)' }}>
                <Icon name="business" />
              </div>
              <div className="min-w-0 flex-1">
                <div className="flex items-center gap-2">
                  <p className="truncate font-display text-sm font-bold text-ink">{business.nombre}</p>
                  <StatusChip status={business.situacion} />
                </div>
                {business.descripcion && <p className="mt-0.5 truncate text-xs text-ink-50">{business.descripcion}</p>}
                <p className="mt-1.5 truncate text-xs text-ink-40">{[business.correo, business.telefono].filter(Boolean).join(' · ') || 'Sin datos de contacto'}</p>
                {business.direccion && <p className="truncate text-xs text-ink-40">{business.direccion}</p>}
              </div>
            </div>
            <div className="flex flex-wrap gap-2">
              {business.estado ? (
                <ChipButton disabled={updatingId === business.id} onClick={() => void openAction('suspend', business)} tone="gold">
                  Suspender
                </ChipButton>
              ) : (
                <ChipButton disabled={updatingId === business.id} onClick={() => void reactivate(business)} tone="green">
                  {updatingId === business.id ? 'Reactivando...' : 'Reactivar'}
                </ChipButton>
              )}
              <ChipButton disabled={updatingId === business.id} onClick={() => void openAction('retire', business)} tone="red">
                Dar de baja
              </ChipButton>
            </div>
          </div>
        ))}
      </div>
      {loaded && current.length === 0 && !error && <EmptyState icon="business" title="Sin negocios" />}

      {retired.length > 0 && (
        <section className="flex flex-col gap-3">
          <button
            aria-controls="retired-businesses"
            aria-expanded={showRetired}
            className="flex items-center justify-between gap-3 rounded-xl px-1 py-2 text-left"
            onClick={() => setShowRetired((shown) => !shown)}
            type="button"
          >
            <span className="font-display text-xs font-bold uppercase tracking-widest text-ink-40">Dados de baja ({retired.length})</span>
            <span className="font-display text-xs font-bold tracking-wide text-ink-50">{showRetired ? 'Ocultar' : 'Ver'}</span>
          </button>
          {showRetired && (
            <div className="grid gap-3 md:grid-cols-2" id="retired-businesses">
              {retired.map((business) => (
                <div className="pb-soft flex items-start gap-3 rounded-2xl p-4" key={business.id}>
                  <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-lg opacity-50" style={{ background: 'var(--pb-veil-5)', border: '1px solid var(--pb-veil-8)' }}>
                    <Icon name="business" />
                  </div>
                  <div className="min-w-0 flex-1">
                    <div className="flex items-center gap-2">
                      <p className="truncate font-display text-sm font-bold text-ink-70">{business.nombre}</p>
                      <StatusChip status="BAJA" />
                    </div>
                    <p className="mt-1 text-xs text-ink-50">Baja: {formatDate(business.fecha_baja)}</p>
                    <p className="mt-0.5 break-words text-xs text-ink-40">{business.motivo_baja ? `Motivo: ${business.motivo_baja}` : 'Sin motivo registrado'}</p>
                  </div>
                </div>
              ))}
            </div>
          )}
        </section>
      )}

      {/* Suspender: una confirmacion con lo que va a pasar. */}
      <Dialog
        busy={working}
        footer={
          <>
            <Button disabled={working} onClick={closeAction} size="sm" variant="ghost">
              CANCELAR
            </Button>
            <Button disabled={working || !impact} onClick={() => void confirmAction()} size="sm">
              {working ? 'SUSPENDIENDO...' : 'SUSPENDER'}
            </Button>
          </>
        }
        onClose={closeAction}
        open={action?.kind === 'suspend'}
        title={`Suspender a ${action?.business.nombre ?? ''}`}
      >
        {!impact && !dialogError && <LoadingState text="Calculando..." />}
        {impact && (
          <>
            <p>El negocio deja de operar hasta que lo reactives:</p>
            <Bullets>
              <li>Sus recompensas y productos dejan de verse en la app y no se pueden canjear.</li>
              <li>{refundLine(impact)}</li>
              <li>{qrLine(impact)} No podrá generar nuevos.</li>
              <li>{impact.administradores.length === 0 ? 'No tiene administradores registrados.' : 'Estas cuentas pierden el acceso al panel:'}</li>
            </Bullets>
            {impact.administradores.length > 0 && <AdminList admins={impact.administradores} />}
            <p className="text-ink-50">Podrás reactivarlo después. Los canjes y QR cancelados no se recuperan; los clientes conservan todos sus puntos.</p>
          </>
        )}
        {dialogError && <Notice tone="error">{dialogError}</Notice>}
      </Dialog>

      {/* Dar de baja: doble confirmacion. Paso 1, revisar el impacto; paso 2, escribir el nombre del negocio. */}
      <Dialog
        busy={working}
        focusKey={action?.step}
        footer={
          action?.step === 2 ? (
            <>
              <Button disabled={working} onClick={() => setAction((open) => (open ? { ...open, step: 1 } : open))} size="sm" variant="ghost">
                ATRÁS
              </Button>
              <Button disabled={working || !nameMatches} onClick={() => void confirmAction()} size="sm" variant="danger">
                {working ? 'DANDO DE BAJA...' : 'DAR DE BAJA DEFINITIVAMENTE'}
              </Button>
            </>
          ) : (
            <>
              <Button disabled={working} onClick={closeAction} size="sm" variant="ghost">
                CANCELAR
              </Button>
              <Button
                disabled={!impact}
                onClick={() => {
                  setDialogError('')
                  setAction((open) => (open ? { ...open, step: 2 } : open))
                }}
                size="sm"
                variant="danger"
              >
                CONTINUAR
              </Button>
            </>
          )
        }
        onClose={closeAction}
        open={action?.kind === 'retire'}
        title={`Dar de baja a ${action?.business.nombre ?? ''}`}
        tone="danger"
      >
        {!impact && !dialogError && <LoadingState text="Calculando..." />}

        {impact && action?.step === 1 && (
          <>
            <p>
              Es la salida definitiva del negocio. <strong className="text-red-hi">No se puede deshacer.</strong>
            </p>
            {!impact.tiene_historial && <Notice tone="info">Este negocio no tiene historial: se eliminará por completo.</Notice>}
            <Bullets>
              <li>{catalogLine(impact)}</li>
              <li>{refundLine(impact)}</li>
              <li>{qrLine(impact)}</li>
            </Bullets>

            <p className="font-display text-xs font-bold uppercase tracking-widest text-red-hi">Cuentas que se borrarán</p>
            {impact.administradores.length > 0 ? <AdminList admins={impact.administradores} /> : <p className="text-ink-50">No tiene cuentas de administrador.</p>}

            <p className="font-display text-xs font-bold uppercase tracking-widest text-green-hi">Qué se conserva</p>
            <Bullets>
              {impact.tiene_historial && <li>El historial de ventas y de puntos del negocio.</li>}
              <li>Los clientes conservan todos sus puntos y su nivel.</li>
            </Bullets>

            <InputField label="Motivo (opcional)" maxLength={255} onChange={(e) => setReason(e.target.value)} placeholder="Por ejemplo: cerró el local" value={reason} />
          </>
        )}

        {impact && action?.step === 2 && (
          <>
            <p>
              Para confirmar, escribe el nombre del negocio: <strong className="break-words text-ink">{action.business.nombre}</strong>
            </p>
            <InputField
              autoCapitalize="off"
              autoComplete="off"
              autoCorrect="off"
              data-autofocus
              label="Nombre del negocio"
              onChange={(e) => setConfirmation(e.target.value)}
              spellCheck={false}
              valid={nameMatches}
              value={confirmation}
            />
            <p className="text-ink-50">{finalWarning(impact)}</p>
          </>
        )}

        {dialogError && <Notice tone="error">{dialogError}</Notice>}
      </Dialog>
    </AdminPage>
  )
}
