import { lazy, Suspense } from 'react';
import { Navigate, Route, Routes, useLocation } from 'react-router-dom';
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
const AdminDashboard = lazy(() => import('./pages/AdminDashboard'));
const AdminAccounts = lazy(() => import('./pages/AdminAccounts'));
const AdminDocuments = lazy(() => import('./pages/AdminDocuments'));
const AdminDocumentFormats = lazy(() => import('./pages/AdminDocumentFormats'));
const AdminActivity = lazy(() => import('./pages/AdminActivity'));
const AdminAudit = lazy(() => import('./pages/AdminAudit'));
const AdminScims = lazy(() => import('./pages/AdminScims'));
const ChangePassword = lazy(() => import('./pages/ChangePassword'));

function Protected({ children }) {
  const { user, loading } = useAuth();
  const { pathname } = useLocation();
  if (loading) return <ShellSkeleton />;
  if (!user) return <Navigate to="/login" replace />;
  // a temporary password (set by the administrator) must be replaced before anything else
  if (user.must_change_password && pathname !== '/account/password') return <Navigate to="/account/password" replace />;
  return <Shell><Suspense fallback={<PageSkeleton />}>{children}</Suspense></Shell>;
}

/** Pages only the administrator can open: staff are sent back to the dashboard. */
function AdminOnly({ children }) {
  const { isAdmin } = useAuth();
  return isAdmin ? children : <Navigate to="/" replace />;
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
      <Route path="/personnel" element={<Protected><AdminOnly><Personnel /></AdminOnly></Protected>} />
      <Route path="/admin" element={<Protected><AdminOnly><AdminDashboard /></AdminOnly></Protected>} />
      <Route path="/admin/accounts" element={<Protected><AdminOnly><AdminAccounts /></AdminOnly></Protected>} />
      <Route path="/admin/documents" element={<Protected><AdminOnly><AdminDocuments /></AdminOnly></Protected>} />
      <Route path="/account/password" element={<Protected><ChangePassword /></Protected>} />
      <Route path="/admin/scims" element={<Protected><AdminOnly><AdminScims /></AdminOnly></Protected>} />
      <Route path="/admin/audit" element={<Protected><AdminOnly><AdminAudit /></AdminOnly></Protected>} />
      <Route path="/admin/activity" element={<Protected><AdminOnly><AdminActivity /></AdminOnly></Protected>} />
      <Route path="/admin/formats" element={<Protected><AdminOnly><AdminDocumentFormats /></AdminOnly></Protected>} />
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}
