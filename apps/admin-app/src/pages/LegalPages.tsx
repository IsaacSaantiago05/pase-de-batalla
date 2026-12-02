import { Link } from 'react-router-dom'
import { PRIVACIDAD, TERMINOS, TextoLegal } from '@shared/legal'
import type { DocumentoLegal } from '@shared/legal'
import { ScreenHeader } from '@shared/ui'
import { useGoBack } from '../components/AdminLayout'
import { getAdminSession } from '../lib/auth'

// Terminos y Condiciones y Aviso de Privacidad en el panel. Son publicas: se enlazan desde el inicio de sesion.
// Los textos estan en packages/shared/src/legal.tsx (los mismos de la app del cliente).
function LegalPage({ documento, encabezado, otro }: { documento: DocumentoLegal; encabezado: string; otro: { to: string; texto: string } }) {
  const goBack = useGoBack(getAdminSession() ? '/account' : '/login')

  return (
    <div className="flex flex-1 flex-col" style={{ background: 'linear-gradient(180deg, var(--pb-bg) 0%, var(--pb-bg-deep) 100%)' }}>
      <ScreenHeader onBack={goBack} title={encabezado} />
      {/* Columna angosta: el panel es ancho en escritorio y un texto largo se lee mal a todo lo ancho. */}
      <div className="mx-auto flex w-full max-w-2xl flex-col gap-5 px-5 pb-8">
        <p className="font-display text-lg font-bold leading-snug text-ink">{documento.titulo} de Pase de Batalla</p>
        <TextoLegal documento={documento} />
        <Link className="inline-flex min-h-11 items-center text-sm font-semibold underline" style={{ color: 'var(--pb-gold-ink)' }} to={otro.to}>
          {otro.texto}
        </Link>
      </div>
    </div>
  )
}

export function TermsPage() {
  return <LegalPage documento={TERMINOS} encabezado="TÉRMINOS" otro={{ to: '/privacy', texto: 'Ver el Aviso de Privacidad' }} />
}

export function PrivacyPage() {
  return <LegalPage documento={PRIVACIDAD} encabezado="PRIVACIDAD" otro={{ to: '/terms', texto: 'Ver los Términos y Condiciones' }} />
}
