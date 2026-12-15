import { lazy } from 'react'
import { Navigate, Route, Routes } from 'react-router-dom'
import { BotonesProvider } from '@shared/botones'
import type { BotonesApp } from '@shared/botones'
import { AppLayout } from './components/AppLayout'
import { BotonDorado, BotonOscuro } from './components/BotonesJuego'
import { ProtectedRoute } from './components/ProtectedRoute'
import { ForgotPasswordPage, LoginPage, RegisterPage, ResetPasswordPage } from './pages/AuthPages'
import { PrivacyPage, TermsPage } from './pages/LegalPages'
import { SplashPage } from './pages/SplashPage'

const IslandPage = lazy(() => import('./pages/IslandPage').then((module) => ({ default: module.IslandPage })))
const BattlePassPage = lazy(() => import('./pages/BattlePassPage').then((module) => ({ default: module.BattlePassPage })))
const PointsPage = lazy(() => import('./pages/PointsPages').then((module) => ({ default: module.PointsPage })))
const HistoryPage = lazy(() => import('./pages/PointsPages').then((module) => ({ default: module.HistoryPage })))
const QrRedeemPage = lazy(() => import('./pages/QrRedeemPage').then((module) => ({ default: module.QrRedeemPage })))
const RewardsPage = lazy(() => import('./pages/RewardsPages').then((module) => ({ default: module.RewardsPage })))
const RedemptionsPage = lazy(() => import('./pages/RewardsPages').then((module) => ({ default: module.RedemptionsPage })))
const BusinessesPage = lazy(() => import('./pages/BusinessesPage').then((module) => ({ default: module.BusinessesPage })))
const BusinessProfilePage = lazy(() => import('./pages/BusinessProfilePage').then((module) => ({ default: module.BusinessProfilePage })))
const JoinPage = lazy(() => import('./pages/JoinPage').then((module) => ({ default: module.JoinPage })))
const AboutPage = lazy(() => import('./pages/AboutPage').then((module) => ({ default: module.AboutPage })))
const ProfilePage = lazy(() => import('./pages/ProfilePage').then((module) => ({ default: module.ProfilePage })))
const HomePage = lazy(() => import('./pages/HomePage').then((module) => ({ default: module.HomePage })))
const RewardDetailPage = lazy(() => import('./pages/RewardDetailPage').then((module) => ({ default: module.RewardDetailPage })))
const NotificationsPage = lazy(() => import('./pages/NotificationsPage').then((module) => ({ default: module.NotificationsPage })))
const VerifyEmailPage = lazy(() => import('./pages/VerifyEmailPage').then((module) => ({ default: module.VerifyEmailPage })))

const PROTECTED = [
  { path: '/home', element: <HomePage /> },
  { path: '/island', element: <IslandPage /> },
  { path: '/battle-pass', element: <BattlePassPage /> },
  { path: '/points', element: <PointsPage /> },
  { path: '/scan-qr', element: <QrRedeemPage /> },
  { path: '/rewards', element: <RewardsPage /> },
  { path: '/rewards/:id', element: <RewardDetailPage /> },
  { path: '/redemptions', element: <RedemptionsPage /> },
  { path: '/notifications', element: <NotificationsPage /> },
  { path: '/history', element: <HistoryPage /> },
  { path: '/businesses', element: <BusinessesPage /> },
  { path: '/businesses/:id', element: <BusinessProfilePage /> },
  { path: '/join', element: <JoinPage /> },
  { path: '/profile', element: <ProfilePage /> },
  { path: '/verify-email', element: <VerifyEmailPage /> },
  { path: '/about', element: <AboutPage /> },
]

// Las pantallas comunes (terminos, apelacion) usan los botones de juego de esta app.
const BOTONES: BotonesApp = {
  Principal: (props) => <BotonDorado compacto {...props} />,
  Secundario: ({ className = '', ...props }) => <BotonOscuro compacto className={`w-full ${className}`} {...props} />,
}

function App() {
  return (
    <BotonesProvider botones={BOTONES}>
    <Routes>
      <Route element={<AppLayout />}>
        <Route path="/welcome" element={<SplashPage />} />
        <Route path="/login" element={<LoginPage />} />
        <Route path="/register" element={<RegisterPage />} />
        <Route path="/forgot-password" element={<ForgotPasswordPage />} />
        <Route path="/reset-password" element={<ResetPasswordPage />} />
        {/* Publicas: se enlazan desde el registro y se pueden leer sin iniciar sesion. */}
        <Route path="/terms" element={<TermsPage />} />
        <Route path="/privacy" element={<PrivacyPage />} />

        <Route element={<ProtectedRoute />}>
          {PROTECTED.map((route) => (
            <Route element={route.element} key={route.path} path={route.path} />
          ))}
        </Route>

        <Route path="*" element={<Navigate to="/home" replace />} />
      </Route>
    </Routes>
    </BotonesProvider>
  )
}

export default App
