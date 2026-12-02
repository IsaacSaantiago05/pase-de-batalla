import { Suspense, lazy } from 'react'
import type { ReactNode } from 'react'
import { Navigate, Route, Routes } from 'react-router-dom'
import { LoadingState } from '@shared/ui'
import { AdminLayout } from './components/AdminLayout'
import { ProtectedAdminRoute } from './components/ProtectedAdminRoute'
import { PrivacyPage, TermsPage } from './pages/LegalPages'
import { LoginPage } from './pages/LoginPage'

// Las pantallas con sesion se descargan al abrirlas (como en la app de clientes): el archivo inicial del panel
// solo lleva el inicio de sesion, las paginas legales y lo comun.
const DashboardPage = lazy(() => import('./pages/DashboardPage').then((module) => ({ default: module.DashboardPage })))
const MyBusinessPage = lazy(() => import('./pages/MyBusinessPage').then((module) => ({ default: module.MyBusinessPage })))
const ProductsAdminPage = lazy(() => import('./pages/ProductsAdminPage').then((module) => ({ default: module.ProductsAdminPage })))
const BusinessClientsPage = lazy(() => import('./pages/BusinessClientsPage').then((module) => ({ default: module.BusinessClientsPage })))
const PointAdjustmentsPage = lazy(() => import('./pages/PointAdjustmentsPage').then((module) => ({ default: module.PointAdjustmentsPage })))
const QrManagementPage = lazy(() => import('./pages/QrManagementPage').then((module) => ({ default: module.QrManagementPage })))
const BusinessPointsPage = lazy(() => import('./pages/BusinessPointsPage').then((module) => ({ default: module.BusinessPointsPage })))
const RewardsAdminPage = lazy(() => import('./pages/RewardsAdminPage').then((module) => ({ default: module.RewardsAdminPage })))
const RedemptionsAdminPage = lazy(() => import('./pages/RedemptionsAdminPage').then((module) => ({ default: module.RedemptionsAdminPage })))
const UsersPage = lazy(() => import('./pages/UsersPage').then((module) => ({ default: module.UsersPage })))
const BusinessesPage = lazy(() => import('./pages/BusinessesPage').then((module) => ({ default: module.BusinessesPage })))
const AdministratorsPage = lazy(() => import('./pages/AdministratorsPage').then((module) => ({ default: module.AdministratorsPage })))
const AppealsPage = lazy(() => import('./pages/AppealsPage').then((module) => ({ default: module.AppealsPage })))
const AccountPage = lazy(() => import('./pages/AccountPage').then((module) => ({ default: module.AccountPage })))
const NotificationsPage = lazy(() => import('./pages/NotificationsPage').then((module) => ({ default: module.NotificationsPage })))
const StatisticsPage = lazy(() => import('./pages/StatisticsPage').then((module) => ({ default: module.StatisticsPage })))

function Lazy({ children }: { children: ReactNode }) {
  return <Suspense fallback={<LoadingState text="Cargando..." />}>{children}</Suspense>
}

const PROTECTED = [
  { path: '/dashboard', element: <DashboardPage /> },
  { path: '/business', element: <MyBusinessPage /> },
  { path: '/products', element: <ProductsAdminPage /> },
  { path: '/clients', element: <BusinessClientsPage /> },
  { path: '/adjustments', element: <PointAdjustmentsPage /> },
  { path: '/qr', element: <QrManagementPage /> },
  { path: '/points', element: <BusinessPointsPage /> },
  { path: '/rewards', element: <RewardsAdminPage /> },
  { path: '/redemptions', element: <RedemptionsAdminPage /> },
  { path: '/users', element: <UsersPage /> },
  { path: '/businesses', element: <BusinessesPage /> },
  { path: '/administrators', element: <AdministratorsPage /> },
  { path: '/appeals', element: <AppealsPage /> },
  { path: '/account', element: <AccountPage /> },
  { path: '/notifications', element: <NotificationsPage /> },
  { path: '/statistics', element: <StatisticsPage /> },
]

function App() {
  return (
    <Routes>
      <Route element={<AdminLayout />}>
        <Route path="/login" element={<LoginPage />} />
        {/* Publicas: se enlazan desde el inicio de sesion y desde Mi cuenta. */}
        <Route path="/terms" element={<TermsPage />} />
        <Route path="/privacy" element={<PrivacyPage />} />

        <Route element={<ProtectedAdminRoute />}>
          {PROTECTED.map((route) => (
            <Route element={<Lazy>{route.element}</Lazy>} key={route.path} path={route.path} />
          ))}
        </Route>

        <Route path="*" element={<Navigate to="/dashboard" replace />} />
      </Route>
    </Routes>
  )
}

export default App
