import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { readable } from '@shared/colors'
import { BusinessAvatar, businessAccent } from '@shared/business-profile'
import type { BusinessProfile } from '@shared/business-profile'
import { ChevronRight, EmptyState, Icon, Notice, SectionTitle, SkeletonList } from '@shared/ui'
import { ScreenHeader } from '../components/Encabezado'
import { Page, useGoBack } from '../components/AppLayout'
import { apiGet, listData } from '../lib/api'

export function BusinessesPage() {
  const goBack = useGoBack()
  // null mientras carga, para no decir "aún no hay negocios" antes de tiempo.
  const [businesses, setBusinesses] = useState<BusinessProfile[] | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    apiGet<BusinessProfile[]>('/directory/businesses')
      .then((response) => setBusinesses(listData(response.data)))
      .catch((err) => {
        setBusinesses([])
        setError(err instanceof Error ? err.message : 'No fue posible cargar negocios')
      })
  }, [])

  return (
    <Page>
      <ScreenHeader onBack={goBack} title="NEGOCIOS" />

      <div className="px-5 pb-6">
        <SectionTitle className="mb-3 text-ink-40">{businesses ? `${businesses.length} negocios participantes` : 'Negocios participantes'}</SectionTitle>
        {error && <Notice tone="error">{error}</Notice>}
        {businesses === null && <SkeletonList grid label="Cargando negocios..." lead="avatar" lines={2} />}
        <div className="grid gap-3 md:grid-cols-2">
          {businesses?.map((business) => {
            const color = businessAccent(business.id)

            return (
              // Cada tarjeta abre el perfil del negocio (portada, foto de perfil y enlaces).
              <Link
                className="pb-card flex items-center gap-4 rounded-2xl p-4 transition-all active:scale-[0.98]"
                key={business.id}
                style={{ borderColor: 'var(--pb-veil-7)' }}
                to={`/businesses/${business.id}`}
              >
                <BusinessAvatar accent={color} logoUrl={business.logo_url} />
                <div className="min-w-0 flex-1">
                  <p className="font-display text-base font-bold text-ink">{business.nombre}</p>
                  <p className="text-xs text-ink-40">{business.descripcion ?? 'Negocio participante'}</p>
                  {business.direccion && <p className="mt-1 text-xs text-ink-40"><Icon className="mr-1" name="location" />
                      {business.direccion}</p>}
                  {business.telefono && (
                    <p className="mt-1 text-xs font-semibold" style={{ color: readable(color) }}>
                      <Icon className="mr-1" name="phone" />
                      {business.telefono}
                    </p>
                  )}
                </div>
                <ChevronRight size={16} />
              </Link>
            )
          })}
        </div>
        {businesses?.length === 0 && !error && <EmptyState icon="business" title="Aún no hay negocios participantes" />}

        {/* Invitacion para los dueños de negocios: abre la pantalla con los contactos de WhatsApp. */}
        <Link
          className="mt-6 flex items-center justify-center gap-2 py-2 text-center font-display text-sm font-bold tracking-wide text-yellow underline decoration-yellow/50 underline-offset-4 transition-colors hover:text-yellow-hi"
          to="/join"
        >
          <Icon color="currentColor" name="business" />
          ¿Te interesa unirte a Pase de Batalla?
        </Link>
      </div>
    </Page>
  )
}
