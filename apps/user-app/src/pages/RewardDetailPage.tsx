import { useEffect, useState } from 'react'
import { useLocation, useNavigate, useParams } from 'react-router-dom'
import { alpha, dual, glow } from '@shared/colors'
import { Button, Icon, Notice, ScreenHeader, Skeleton, SkeletonGroup, formatPoints } from '@shared/ui'
import { Page, useGoBack } from '../components/AppLayout'
import { apiGet, apiPost } from '../lib/api'
import type { VerifyEmailState } from './VerifyEmailPage'

type Reward = {
  id: number
  negocio_id: number
  negocio_nombre?: string | null
  nombre: string
  descripcion: string | null
  foto_url?: string | null
  puntos_requeridos: number
  cantidad_disponible: number
  estado: boolean
}

type BalancePayload = {
  saldo_global: number
}

type CreateRedemptionPayload = {
  canje: { id: number }
  saldo_global: number
}

type Step = 'detail' | 'confirm' | 'done'

const divider = <div className="h-px" style={{ background: 'var(--pb-veil-6)' }} />

export function RewardDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const location = useLocation()
  const goBack = useGoBack('/rewards')
  const [reward, setReward] = useState<Reward | null>(null)
  const [balance, setBalance] = useState<number | null>(null)
  const [step, setStep] = useState<Step>('detail')
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [emailVerified, setEmailVerified] = useState(true)
  // Numero del canje recien hecho, para decirlo en el negocio.
  const [redemptionId, setRedemptionId] = useState<number | null>(null)

  useEffect(() => {
    // Desde la lista la recompensa llega ya cargada; si se entra directo por enlace se pide por su id (asi se
    // encuentra aunque en la lista quede detras de "Ver mas"). La API responde 404 si ya no se puede canjear.
    const fromList = (location.state as { reward?: Reward } | null)?.reward
    const rewardRequest: Promise<Reward> =
      fromList && String(fromList.id) === id
        ? Promise.resolve(fromList)
        : apiGet<Reward>(`/rewards/${encodeURIComponent(id ?? '')}`).then((response) => response.data)

    Promise.all([rewardRequest, apiGet<BalancePayload>('/points/balance')])
      .then(([found, balanceResponse]) => {
        setBalance(balanceResponse.data.saldo_global)
        setReward(found)
      })
      .catch((err) => setError(err instanceof Error ? err.message : 'No fue posible cargar la recompensa'))

    // Para canjear hace falta el correo verificado. Si la consulta falla no se bloquea nada aqui: el servidor
    // lo vuelve a comprobar al canjear.
    apiGet<{ correo_verificado?: boolean }>('/auth/me')
      .then((response) => setEmailVerified(response.data.correo_verificado !== false))
      .catch(() => setEmailVerified(true))
  }, [id, location.state])

  async function redeem() {
    if (!reward) return
    setError('')
    setSaving(true)

    try {
      const response = await apiPost<CreateRedemptionPayload>('/redemptions', { recompensa_id: reward.id })
      setBalance(response.data.saldo_global)
      setRedemptionId(response.data.canje?.id ?? null)
      setReward({ ...reward, cantidad_disponible: reward.cantidad_disponible - 1 })
      setStep('done')
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No fue posible realizar el canje')
      setStep('detail')
    } finally {
      setSaving(false)
    }
  }

  if (reward && step === 'done') {
    return (
      <Page background={`linear-gradient(180deg, ${dual('#021a0e', '#dcf5e8')} 0%, var(--pb-bg) 100%)`} className="items-center justify-center gap-8 px-6 py-10">
        <div className="flex w-full max-w-sm flex-col items-center gap-6 text-center anim-scale-in">
          <div className="flex h-28 w-28 items-center justify-center rounded-full text-5xl" style={{ background: alpha('var(--pb-green)', 12.5), border: '3px solid var(--pb-green)', boxShadow: `0 0 48px ${glow('var(--pb-green)', 40)}` }}>
            <Icon color="var(--pb-icon-green-hi)" name="reward" />
          </div>
          <div>
            <p className="font-display text-3xl font-bold tracking-wide text-success">¡Canjeado!</p>
            <p className="mt-1 text-lg font-semibold text-ink">{reward.nombre}</p>
            <p className="mt-1 text-sm text-ink-40">{reward.negocio_nombre ?? `Negocio #${reward.negocio_id}`}</p>
          </div>
          <div className="flex w-full flex-col gap-2 rounded-2xl p-4" style={{ background: alpha('var(--pb-green)', 6.25), border: `1px solid ${alpha('var(--pb-green)', 19)}` }}>
            {redemptionId !== null && (
              <div className="flex justify-between">
                <span className="text-sm text-ink-60">Número de canje</span>
                <span className="font-mono-game font-bold text-ink">#{redemptionId}</span>
              </div>
            )}
            <div className="flex justify-between">
              <span className="text-sm text-ink-60">Puntos descontados</span>
              <span className="font-mono-game font-bold text-red-hi">-{formatPoints(reward.puntos_requeridos)}</span>
            </div>
            <div className="flex justify-between">
              <span className="text-sm text-ink-60">Nuevo total</span>
              <span className="font-mono-game font-bold text-yellow">{balance === null ? '-' : formatPoints(balance)}</span>
            </div>
          </div>
          <p className="text-xs text-ink-40">
            {redemptionId !== null
              ? `Cuando el negocio lo confirme, pasa a recogerlo y di tu número de canje (#${redemptionId}). Lo ves también en "Mis canjes".`
              : 'Muestra tu canje en el negocio para recibir la recompensa.'}
          </p>
        </div>
        <div className="flex w-full max-w-sm flex-col gap-3">
          <Button className="w-full tracking-widest" onClick={() => navigate('/redemptions')}>
            VER MIS CANJES
          </Button>
          <button className="text-center text-sm font-semibold text-ink-40" onClick={() => navigate('/rewards')} type="button">
            Seguir explorando
          </button>
        </div>
      </Page>
    )
  }

  if (reward && step === 'confirm') {
    return (
      <Page background="linear-gradient(180deg, var(--pb-bg) 0%, var(--pb-bg-deep) 100%)" className="items-center justify-center gap-6 px-6 py-10">
        <div className="flex w-full max-w-sm flex-col items-center gap-5 text-center anim-scale-in">
          {reward.foto_url ? (
            <img alt="" className="h-28 w-28 rounded-3xl object-cover" src={reward.foto_url} style={{ border: '1px solid var(--pb-veil-10)' }} />
          ) : (
            <Icon className="text-7xl" name="reward" />
          )}
          <div>
            <p className="font-display text-2xl font-bold tracking-wide text-ink">{reward.nombre}</p>
            <p className="mt-1 text-sm text-ink-50">{reward.negocio_nombre ?? `Negocio #${reward.negocio_id}`}</p>
          </div>
          <div className="pb-card w-full rounded-2xl p-5">
            <p className="mb-1 font-display text-lg font-bold text-ink">¿Deseas canjear esta recompensa?</p>
            <p className="text-sm text-ink-50">
              Se descontarán <span className="font-mono-game font-bold text-yellow">{formatPoints(reward.puntos_requeridos)}</span> puntos.
            </p>
            {balance !== null && (
              <p className="mt-1 text-sm text-ink-50">
                Te {balance - reward.puntos_requeridos === 1 ? 'quedará' : 'quedarán'}{' '}
                <span className="font-mono-game font-bold text-ink">{formatPoints(Math.max(0, balance - reward.puntos_requeridos))}</span>{' '}
                {balance - reward.puntos_requeridos === 1 ? 'punto' : 'puntos'}.
              </p>
            )}
          </div>
        </div>
        <div className="flex w-full max-w-sm flex-col gap-3">
          <Button className="w-full tracking-widest" disabled={saving} onClick={() => void redeem()}>
            {saving ? 'CANJEANDO...' : 'CONFIRMAR CANJE'}
          </Button>
          <Button className="w-full" disabled={saving} onClick={() => setStep('detail')} variant="ghost">
            CANCELAR
          </Button>
        </div>
      </Page>
    )
  }

  const missing = reward && balance !== null ? Math.max(0, reward.puntos_requeridos - balance) : 0
  const outOfStock = reward ? reward.cantidad_disponible <= 0 : false

  return (
    <Page>
      <ScreenHeader onBack={goBack} title={reward?.nombre ?? 'RECOMPENSA'} />

      <div className="flex flex-1 flex-col gap-5 px-5 pb-8">
        {error && <Notice tone="error">{error}</Notice>}
        {!reward && !error && (
          // Misma forma que el detalle: imagen, nombre y negocio, cuadro de puntos, descripcion y boton.
          <SkeletonGroup className="flex flex-1 flex-col gap-5" label="Cargando recompensa...">
            <Skeleton className="w-full rounded-3xl" style={{ height: 180 }} />
            <div className="flex flex-col gap-2">
              <Skeleton className="h-7 w-3/5" />
              <Skeleton className="h-3.5 w-2/5" />
            </div>
            <div className="pb-card flex flex-col gap-4 rounded-2xl p-4">
              {Array.from({ length: 3 }, (_, index) => (
                <div className="flex justify-between gap-4" key={index}>
                  <Skeleton className="h-3.5 w-1/3" />
                  <Skeleton className="h-3.5 w-12" />
                </div>
              ))}
            </div>
            <div className="flex flex-col gap-2">
              <Skeleton className="h-3.5 w-full" />
              <Skeleton className="h-3.5 w-4/5" />
            </div>
            <Skeleton className="mt-auto h-14 w-full rounded-xl" />
          </SkeletonGroup>
        )}

        {reward && (
          <>
            {reward.foto_url ? (
              // Foto del articulo, a lo ancho.
              <div className="overflow-hidden rounded-3xl" style={{ background: 'var(--pb-navy-2)', border: '1px solid var(--pb-veil-6)' }}>
                <img alt={`Foto de ${reward.nombre}`} className="max-h-80 w-full object-cover" src={reward.foto_url} style={{ aspectRatio: '4 / 3' }} />
              </div>
            ) : (
              <div className="flex items-center justify-center rounded-3xl" style={{ height: 180, background: 'linear-gradient(135deg, var(--pb-card-1), var(--pb-navy-2))', border: '1px solid var(--pb-veil-6)' }}>
                <Icon className="text-8xl" name="reward" style={{ filter: 'drop-shadow(0 0 24px rgba(168,85,247,0.35))' }} />
              </div>
            )}

            <div>
              <h2 className="font-display text-2xl font-bold text-ink">{reward.nombre}</h2>
              <p className="mt-0.5 text-sm font-semibold text-yellow"><Icon className="mr-1" color="currentColor" name="business" />
                {reward.negocio_nombre ?? `Negocio #${reward.negocio_id}`}</p>
            </div>

            <div className="pb-card flex flex-col gap-3 rounded-2xl p-4">
              <div className="flex justify-between">
                <span className="text-sm text-ink-60">Puntos necesarios</span>
                <span className="font-mono-game font-bold text-yellow"><Icon className="mr-1" name="pointsSolid" />
                  {formatPoints(reward.puntos_requeridos)}
                </span>
              </div>
              {divider}
              <div className="flex justify-between">
                <span className="text-sm text-ink-60">Disponibles</span>
                <span className="font-mono-game font-bold text-ink">{reward.cantidad_disponible}</span>
              </div>
              {divider}
              <div className="flex justify-between">
                <span className="text-sm text-ink-60">Tus puntos</span>
                <span className="font-mono-game font-bold text-green-hi">{balance === null ? '-' : formatPoints(balance)}</span>
              </div>
            </div>

            <p className="text-sm leading-relaxed text-ink-60">{reward.descripcion ?? 'Sin descripción.'}</p>

            <div className="mt-auto">
              {outOfStock ? (
                <div className="w-full rounded-xl py-4 text-center font-display font-bold tracking-widest text-red-hi" style={{ background: 'rgba(239,68,68,0.06)', border: '1px solid rgba(239,68,68,0.2)' }}>
                  AGOTADO
                </div>
              ) : missing > 0 ? (
                <div className="pb-soft w-full rounded-xl py-4 text-center font-display font-bold tracking-widest text-ink-30">
                  PUNTOS INSUFICIENTES · FALTAN {formatPoints(missing)}
                </div>
              ) : !emailVerified ? (
                // Ya le alcanza, pero su correo sigue sin verificar: es lo unico que le falta para canjear.
                <div className="flex flex-col gap-3">
                  <Notice tone="info">Verifica tu correo para poder canjear recompensas. Solo toma un minuto.</Notice>
                  <Button className="w-full tracking-widest" onClick={() => navigate('/verify-email', { state: { volver: location.pathname } satisfies VerifyEmailState })} size="lg">
                    VERIFICAR CORREO
                  </Button>
                </div>
              ) : (
                <Button className="w-full tracking-widest" onClick={() => setStep('confirm')} size="lg">
                  CANJEAR POR {formatPoints(reward.puntos_requeridos)} PUNTOS <Icon className="ml-1" color="currentColor" name="pointsSolid" />
                </Button>
              )}
            </div>
          </>
        )}
      </div>
    </Page>
  )
}
