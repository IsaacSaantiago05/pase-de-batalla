import { Link } from 'react-router-dom'
import { PRIVACIDAD, TERMINOS, TextoLegal } from '@shared/legal'
import type { DocumentoLegal } from '@shared/legal'
import { ScreenHeader } from '../components/Encabezado'
import { Page, useGoBack } from '../components/AppLayout'
import { getSession } from '../lib/auth'

// Terminos y Condiciones y Aviso de Privacidad. Son publicas: se pueden leer sin iniciar sesion.
// Los textos estan en packages/shared/src/legal.tsx (los mismos del panel).
function LegalPage({ documento, encabezado, otro }: { documento: DocumentoLegal; encabezado: string; otro: { to: string; texto: string } }) {
  const goBack = useGoBack(getSession() ? '/profile' : '/register')

  return (
    <Page>
      <ScreenHeader onBack={goBack} title={encabezado} />
      <div className="flex flex-col gap-5 px-5 pb-8">
        <p className="font-display text-lg font-bold leading-snug text-ink">{documento.titulo} de Pase de Batalla</p>
        <TextoLegal documento={documento} />
        <Link className="inline-flex min-h-11 items-center text-sm font-semibold underline" style={{ color: 'var(--pb-gold-ink)' }} to={otro.to}>
          {otro.texto}
        </Link>
      </div>
    </Page>
  )
}

export function TermsPage() {
  return <LegalPage documento={TERMINOS} encabezado="TÉRMINOS" otro={{ to: '/privacy', texto: 'Ver el Aviso de Privacidad' }} />
}

export function PrivacyPage() {
  return <LegalPage documento={PRIVACIDAD} encabezado="PRIVACIDAD" otro={{ to: '/terms', texto: 'Ver los Términos y Condiciones' }} />
}
