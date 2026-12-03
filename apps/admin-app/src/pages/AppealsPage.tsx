import { useEffect, useState } from 'react'
import { Navigate } from 'react-router-dom'
import { Dialog } from '@shared/Dialog'
import { Button, ChipButton, EmptyState, FieldLabel, Icon, Notice, SectionTitle, SkeletonList, StatusChip, formatDate } from '@shared/ui'
import { AdminPage } from '../components/AdminLayout'
import { apiGet, apiPatch, listData } from '../lib/api'
import { getAdminSession } from '../lib/auth'

type Appeal = {
  id: number
  // CUENTA: la cuenta de quien apela esta desactivada. NEGOCIO: su negocio esta suspendido.
  tipo: 'CUENTA' | 'NEGOCIO'
  estado: 'PENDIENTE' | 'ACEPTADA' | 'RECHAZADA'
  mensaje: string
  respuesta: string | null
  fecha: string
  resuelta_en: string | null
  // Null si se dio por aceptada al reactivar la cuenta o el negocio desde otra pantalla.
  resuelta_por: string | null
  usuario: { id: number; nombre: string; correo: string; rol: string | null } | null
  negocio: { id: number; nombre: string; situacion: string } | null
}

type AppealList = { data: Appeal[] }

type Decision = 'ACEPTADA' | 'RECHAZADA'

// Mismo limite que la API (ResolveAppealRequest).
const MAX_RESPONSE = 1000

const purpleBackground = 'linear-gradient(180deg, var(--pb-bg-general) 0%, var(--pb-bg) 100%)'

// De que se apela, para el titulo de la tarjeta.
function subjectOf(appeal: Appeal) {
  if (appeal.tipo === 'NEGOCIO') return `Negocio suspendido: ${appeal.negocio?.nombre ?? 'sin nombre'}`
  if (appeal.usuario?.rol === 'CLIENTE') return 'Cuenta de cliente desactivada'

  return 'Cuenta de administrador desactivada'
}

// Lo que pasa al aceptar o rechazar, para el dialogo de confirmacion.
function effectOf(appeal: Appeal, decision: Decision) {
  if (decision === 'RECHAZADA') return 'La suspensión se mantiene. Podrá enviar otra apelación cuando pasen 7 días.'
  if (appeal.tipo === 'NEGOCIO') {
    return `${appeal.negocio?.nombre ?? 'El negocio'} vuelve a estar activo: sus administradores pueden entrar al panel y sus recompensas y productos se ven otra vez en la app. Los canjes y códigos QR cancelados al suspenderlo no se recuperan.`
  }

  return `La cuenta de ${appeal.usuario?.nombre ?? 'esta persona'} vuelve a estar activa y puede iniciar sesión.`
}

function AppealCard({ appeal, onResolve }: { appeal: Appeal; onResolve?: (decision: Decision) => void }) {
  return (
    <div className="pb-card flex min-w-0 flex-col gap-3 rounded-2xl p-4">
      <div className="flex items-start gap-3">
        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-lg" style={{ background: 'var(--pb-veil-5)', border: '1px solid var(--pb-veil-8)' }}>
          <Icon name={appeal.tipo === 'NEGOCIO' ? 'business' : 'user'} />
        </div>
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-2">
            <p className="break-words font-display text-sm font-bold text-ink">{subjectOf(appeal)}</p>
            <StatusChip status={appeal.estado} />
          </div>
          <p className="mt-0.5 break-all text-xs text-ink-50">{appeal.usuario ? `${appeal.usuario.nombre} · ${appeal.usuario.correo}` : 'Cuenta que ya no existe'}</p>
          <p className="mt-1 text-xs text-ink-40">Enviada el {formatDate(appeal.fecha, true)}</p>
        </div>
      </div>

      <p className="pb-soft whitespace-pre-line break-words rounded-xl px-3 py-2 text-sm text-ink-70">{appeal.mensaje}</p>

      {appeal.estado !== 'PENDIENTE' && (
        <div className="flex flex-col gap-1 text-xs text-ink-50">
          <p>
            {appeal.resuelta_por
              ? `${appeal.estado === 'ACEPTADA' ? 'Aceptada' : 'Rechazada'} el ${formatDate(appeal.resuelta_en, true)} por ${appeal.resuelta_por}.`
              : `Se dio por aceptada el ${formatDate(appeal.resuelta_en, true)}, al reactivar ${appeal.tipo === 'NEGOCIO' ? 'el negocio' : 'la cuenta'} desde el panel.`}
          </p>
          {appeal.respuesta && (
            <p className="whitespace-pre-line break-words">
              <span className="font-semibold text-ink-70">Respuesta:</span> {appeal.respuesta}
            </p>
          )}
        </div>
      )}

      {onResolve && (
        <div className="flex flex-wrap gap-2">
          <ChipButton onClick={() => onResolve('ACEPTADA')} tone="green">
            Aceptar
          </ChipButton>
          <ChipButton onClick={() => onResolve('RECHAZADA')} tone="red">
            Rechazar
          </ChipButton>
        </div>
      )}
    </div>
  )
}

// Apelaciones de cuentas desactivadas y negocios suspendidos: solo el administrador general (la API tambien lo restringe).
export function AppealsPage() {
  const isGeneral = getAdminSession()?.role === 'ADMINISTRADOR_GENERAL'
  const [pending, setPending] = useState<Appeal[] | null>(null)
  const [resolved, setResolved] = useState<Appeal[]>([])
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  // Dialogo de confirmacion: que apelacion, que se decide y la respuesta escrita.
  const [action, setAction] = useState<{ appeal: Appeal; decision: Decision } | null>(null)
  const [respuesta, setRespuesta] = useState('')
  const [working, setWorking] = useState(false)
  const [dialogError, setDialogError] = useState('')

  async function loadData() {
    try {
      const [pendingRes, resolvedRes] = await Promise.all([
        apiGet<AppealList>('/admin/appeals?estado=PENDIENTE'),
        apiGet<AppealList>('/admin/appeals?estado=RESUELTA'),
      ])
      setPending(listData(pendingRes.data))
      setResolved(listData(resolvedRes.data))
    } catch (err) {
      setPending((current) => current ?? [])
      setError(err instanceof Error ? err.message : 'No fue posible cargar las apelaciones')
    }
  }

  useEffect(() => {
    if (isGeneral) void loadData()
  }, [isGeneral])

  if (!isGeneral) {
    return <Navigate replace to="/dashboard" />
  }

  function openAction(appeal: Appeal, decision: Decision) {
    setError('')
    setMessage('')
    setRespuesta('')
    setDialogError('')
    setAction({ appeal, decision })
  }

  function closeAction() {
    if (!working) setAction(null)
  }

  async function confirmAction() {
    if (!action) return
    const { appeal, decision } = action
    setDialogError('')
    setWorking(true)

    try {
      const response = await apiPatch<Appeal & { correo_enviado: boolean }>(`/admin/appeals/${appeal.id}/status`, {
        estado: decision,
        respuesta: respuesta.trim() === '' ? null : respuesta.trim(),
      })
      const who = appeal.usuario?.nombre ?? 'quien apeló'
      const mail = response.data.correo_enviado
        ? `Se le avisó por correo a ${who}.`
        : `No se pudo enviar el correo de aviso a ${who}${decision === 'RECHAZADA' ? '; verá la respuesta al intentar iniciar sesión' : ''}.`

      setAction(null)
      setMessage(`${response.message} ${mail}`)
      await loadData()
    } catch (err) {
      setDialogError(err instanceof Error ? err.message : 'No fue posible resolver la apelación')
    } finally {
      setWorking(false)
    }
  }

  const accepting = action?.decision === 'ACEPTADA'

  return (
    <AdminPage background={purpleBackground} title="APELACIONES">
      <p className="text-sm text-ink-50">
        Quien no puede entrar porque su cuenta fue desactivada o su negocio suspendido puede pedir, desde la pantalla de inicio de sesión, que lo revises. Tu respuesta le llega por
        correo.
      </p>

      {error && <Notice tone="error">{error}</Notice>}
      {message && <Notice tone="success">{message}</Notice>}

      {pending === null && !error && <SkeletonList actions chip grid label="Cargando apelaciones..." lead="circle" lines={2} />}

      {pending !== null && (
        <>
          <SectionTitle className="text-ink-40">Pendientes ({pending.length})</SectionTitle>
          <div className="grid gap-3 md:grid-cols-2">
            {pending.map((appeal) => (
              <AppealCard appeal={appeal} key={appeal.id} onResolve={(decision) => openAction(appeal, decision)} />
            ))}
          </div>
          {pending.length === 0 && !error && <EmptyState icon="clipboard" text="Cuando alguien apele una suspensión aparecerá aquí." title="Sin apelaciones pendientes" />}
        </>
      )}

      {resolved.length > 0 && (
        <>
          <SectionTitle className="text-ink-40">Resueltas ({resolved.length})</SectionTitle>
          <div className="grid gap-3 md:grid-cols-2">
            {resolved.map((appeal) => (
              <AppealCard appeal={appeal} key={appeal.id} />
            ))}
          </div>
        </>
      )}

      <Dialog
        busy={working}
        footer={
          <>
            <Button disabled={working} onClick={closeAction} size="sm" variant="ghost">
              CANCELAR
            </Button>
            <Button disabled={working} onClick={() => void confirmAction()} size="sm" variant={accepting ? 'green' : 'danger'}>
              {accepting ? (working ? 'ACEPTANDO...' : 'ACEPTAR') : working ? 'RECHAZANDO...' : 'RECHAZAR'}
            </Button>
          </>
        }
        onClose={closeAction}
        open={action !== null}
        title={`${accepting ? 'Aceptar' : 'Rechazar'} la apelación de ${action?.appeal.usuario?.nombre ?? ''}`}
      >
        {action && (
          <>
            <p>{effectOf(action.appeal, action.decision)}</p>
            {action.appeal.usuario && (
              <p className="text-ink-50">
                Se le avisa por correo a <span className="break-all font-semibold text-ink-70">{action.appeal.usuario.correo}</span>.
              </p>
            )}
            <div className="flex flex-col gap-1.5">
              <FieldLabel htmlFor="appeal-response">Respuesta (opcional)</FieldLabel>
              <textarea
                className="pb-input"
                id="appeal-response"
                maxLength={MAX_RESPONSE}
                onChange={(e) => setRespuesta(e.target.value)}
                placeholder={accepting ? 'Por ejemplo: fue un error, disculpa.' : 'Por ejemplo: por qué se mantiene la suspensión.'}
                rows={4}
                value={respuesta}
              />
            </div>
          </>
        )}
        {dialogError && <Notice tone="error">{dialogError}</Notice>}
      </Dialog>
    </AdminPage>
  )
}
