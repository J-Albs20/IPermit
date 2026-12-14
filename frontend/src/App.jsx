import { lazy, Suspense } from 'react';
import { Navigate, Route, Routes } from 'react-router-dom';
import Login from './pages/Login';
import Shell from './components/Shell';
import { PageSkeleton, ShellSkeleton } from './components/Skeletons';
import { useAuth } from './context/AuthContext';

const Dashboard = lazy(() => import('./pages/Dashboard'));
const Permits = lazy(() => import('./pages/Permits'));
const PermitForm = lazy(() => import('./pages/PermitForm'));
const EstablishmentDetails = lazy(() => import('./pages/EstablishmentDetails'));
const HealthCards = lazy(() => import('./pages/HealthCards'));
const HealthCardDetails = lazy(() => import('./pages/HealthCardDetails'));
const HealthCardForm = lazy(() => import('./pages/HealthCardForm'));
const Inspections = lazy(() => import('./pages/Inspections'));
const InspectionForm = lazy(() => import('./pages/InspectionForm'));
const SanitaryOrders = lazy(() => import('./pages/SanitaryOrders'));
const SanitaryOrderForm = lazy(() => import('./pages/SanitaryOrderForm'));
const GisMap = lazy(() => import('./pages/GisMap'));
const Reports = lazy(() => import('./pages/Reports'));
const Personnel = lazy(() => import('./pages/Personnel'));

function Protected({ children }) {
  const { user, loading } = useAuth();
  if (loading) return <ShellSkeleton />;
  if (!user) return <Navigate to="/login" replace />;
  return <Shell><Suspense fallback={<PageSkeleton />}>{children}</Suspense></Shell>;
}

export default function App() {
  return (
    <Routes>
      <Route path="/login" element={<Login />} />
      <Route path="/" element={<Protected><Dashboard /></Protected>} />
      <Route path="/permits" element={<Protected><Permits /></Protected>} />
      <Route path="/permits/new" element={<Protected><PermitForm /></Protected>} />
      <Route path="/permits/:id" element={<Protected><EstablishmentDetails /></Protected>} />
      <Route path="/health-cards" element={<Protected><HealthCards /></Protected>} />
      <Route path="/health-cards/new" element={<Protected><HealthCardForm /></Protected>} />
      <Route path="/health-cards/:id" element={<Protected><HealthCardDetails /></Protected>} />
      <Route path="/health-cards/:id/edit" element={<Protected><HealthCardForm /></Protected>} />
      <Route path="/inspections" element={<Protected><Inspections /></Protected>} />
      <Route path="/inspections/new" element={<Protected><InspectionForm /></Protected>} />
      <Route path="/inspections/:id/edit" element={<Protected><InspectionForm /></Protected>} />
      <Route path="/orders" element={<Protected><SanitaryOrders /></Protected>} />
      <Route path="/orders/new" element={<Protected><SanitaryOrderForm /></Protected>} />
      <Route path="/orders/:id/edit" element={<Protected><SanitaryOrderForm /></Protected>} />
      <Route path="/map" element={<Protected><GisMap /></Protected>} />
      <Route path="/reports" element={<Protected><Reports /></Protected>} />
      <Route path="/personnel" element={<Protected><Personnel /></Protected>} />
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}
