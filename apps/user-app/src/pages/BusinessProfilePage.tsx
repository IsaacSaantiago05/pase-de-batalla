import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { BusinessContact, BusinessCover, BusinessCoverSkeleton, BusinessLinks, businessAccent } from '@shared/business-profile'
import type { BusinessProfile } from '@shared/business-profile'
import { BackButton, Notice, ScreenHeader, SectionTitle, SkeletonCard, SkeletonGroup, SkeletonList } from '@shared/ui'
import { Page, useGoBack } from '../components/AppLayout'
import { MiniaturaPieza } from '../island/Miniatura'
import { apiGet, listData } from '../lib/api'
import { RewardCard } from './RewardsPages'
import type { Reward } from './RewardsPages'

// Recompensas que se muestran en el perfil; si hay mas, "Ver todas" abre la lista filtrada por este negocio.
const PROFILE_REWARDS = 4

// Perfil de un negocio participante: portada, foto de perfil, datos de contacto, sus recompensas, la pieza que
// regala y sus enlaces.
export function BusinessProfilePage() {
  const { id } = useParams()
  const goBack = useGoBack('/businesses')
  const [business, setBusiness] = useState<BusinessProfile | null>(null)
  const [error, setError] = useState('')
  // null mientras cargan. Se pide una de mas para saber si hay que mostrar "Ver todas".
  const [rewards, setRewards] = useState<Reward[] | null>(null)
  const [balance, setBalance] = useState<number | null>(null)

  useEffect(() => {
    setBusiness(null)
    setError('')
    setRewards(null)

    apiGet<BusinessProfile>(`/directory/businesses/${id}`)
      .then((response) => setBusiness(response.data))
      .catch((err) => setError(err instanceof Error ? err.message : 'No fue posible cargar el negocio'))
    apiGet<Reward[]>(`/rewards?negocio_id=${encodeURIComponent(id ?? '')}&per_page=${PROFILE_REWARDS + 1}`)
      .then((response) => setRewards(listData(response.data)))
      .catch(() => setRewards([]))
  }, [id])

  useEffect(() => {
    apiGet<{ saldo_global: number }>('/points/balance').then((response) => setBalance(response.data.saldo_global)).catch(() => setBalance(null))
  }, [])

  // Con error se muestra el encabezado normal para poder volver.
  if (!business && error) {
    return (
      <Page>
        <ScreenHeader onBack={goBack} title="NEGOCIO" />
        <div className="px-5 pb-6">
          <Notice tone="error">{error}</Notice>
        </div>
      </Page>
    )
  }

  // Mientras carga: esqueleto con la forma del perfil y el boton de volver en su lugar.
  if (!business) {
    return (
      <Page>
        <SkeletonGroup label="Cargando negocio...">
          <BusinessCoverSkeleton
            topLeft={
              <div className="rounded-xl" data-theme="dark" style={{ background: 'rgba(8,12,24,0.7)', backdropFilter: 'blur(6px)' }}>
                <BackButton onBack={goBack} />
              </div>
            }
          />
          <div className="flex flex-col gap-3 px-5 pb-8 pt-5">
            <SkeletonCard lines={1} />
            <SkeletonCard lines={1} />
          </div>
        </SkeletonGroup>
      </Page>
    )
  }

  const accent = businessAccent(business.id)
  // Pieza de la isla que regala el negocio (o la que ya le dio a este cliente).
  const gift = business.pieza_regalo

  return (
    <Page>
      <BusinessCover
        accent={accent}
        descripcion={business.descripcion}
        logoUrl={business.logo_url}
        nombre={business.nombre}
        portadaUrl={business.portada_url}
        topLeft={
          // Fondo oscuro propio en los dos temas: el boton debe leerse sobre cualquier foto.
          <div className="rounded-xl" data-theme="dark" style={{ background: 'rgba(8,12,24,0.7)', backdropFilter: 'blur(6px)' }}>
            <BackButton onBack={goBack} />
          </div>
        }
      />

      <div className="flex flex-col gap-5 px-5 pb-8 pt-5">
        <BusinessContact accent={accent} direccion={business.direccion} telefono={business.telefono} />

        <div className="flex flex-col gap-3">
          <div className="flex items-center justify-between gap-3">
            <SectionTitle className="text-ink-40">Recompensas</SectionTitle>
            {rewards !== null && rewards.length > PROFILE_REWARDS && (
              <Link className="text-xs font-semibold text-gold-ink" to={`/rewards?negocio=${business.id}`}>
                Ver todas
              </Link>
            )}
          </div>
          {rewards === null ? (
            <SkeletonList count={2} label="Cargando recompensas..." lines={1} />
          ) : rewards.length === 0 ? (
            <p className="pb-soft rounded-xl px-4 py-3 text-sm text-ink-40">Este negocio aún no tiene recompensas disponibles.</p>
          ) : (
            <div className="grid gap-3 md:grid-cols-2">
              {rewards.slice(0, PROFILE_REWARDS).map((reward) => (
                <RewardCard balance={balance} key={reward.id} reward={reward} showBusiness={false} />
              ))}
            </div>
          )}
        </div>

        {gift && (
          <div className="flex flex-col gap-3">
            <SectionTitle className="text-ink-40">Regalo para tu isla</SectionTitle>
            <div className="pb-card flex items-center gap-3 rounded-2xl p-4">
              <MiniaturaPieza categoria={gift.categoria} recurso={gift.recurso} tam={56} />
              <div className="min-w-0">
                <p className="font-display text-base font-bold text-ink">{gift.nombre}</p>
                <p className="text-sm text-ink-60">
                  {gift.recibida ? 'Ya la tienes: es el regalo de este negocio.' : 'Gánala la primera vez que escanees un QR de este negocio.'}
                </p>
              </div>
            </div>
          </div>
        )}

        {business.enlaces.length > 0 && (
          <div className="flex flex-col gap-3">
            <SectionTitle className="text-ink-40">Enlaces</SectionTitle>
            <BusinessLinks links={business.enlaces} />
          </div>
        )}
      </div>
    </Page>
  )
}
