import { Route } from 'react-router-dom';
import { lazyWithRetry } from '../../lib/lazyWithRetry';

// The staff screens: each its own chunk, downloaded when its route is first visited, so a customer never downloads
// them. They exist in the Telegram build only: the installed app is the customer's (staff have the partner and courier
// apps), and its build never names these files.
const Profile = lazyWithRetry(() => import('../../pages/Profile'));
const CourierDashboard = lazyWithRetry(() => import('../../pages/CourierDashboard'));
const ManagerDashboard = lazyWithRetry(() => import('../../pages/ManagerDashboard'));
const StaffOrderDetail = lazyWithRetry(() => import('../../pages/StaffOrderDetail'));
const CourierCash = lazyWithRetry(() => import('../../pages/CourierCash'));
const AdminAnalytics = lazyWithRetry(() => import('../../pages/AdminAnalytics'));
const AdminReports = lazyWithRetry(() => import('../../pages/AdminReports'));
const StopListBatches = lazyWithRetry(() => import('../../pages/StopListBatches'));
const OwnerBranches = lazyWithRetry(() => import('../../pages/OwnerBranches'));
const OwnerMenuManagement = lazyWithRetry(() => import('../../pages/OwnerMenuManagement'));
const OwnerProductForm = lazyWithRetry(() => import('../../pages/OwnerProductForm'));
const OwnerEmployees = lazyWithRetry(() => import('../../pages/OwnerEmployees'));
const OwnerPayments = lazyWithRetry(() => import('../../pages/OwnerPayments'));
const OwnerSettings = lazyWithRetry(() => import('../../pages/OwnerSettings'));
const ShiftSummary = lazyWithRetry(() => import('../../pages/ShiftSummary'));
const Debtors = lazyWithRetry(() => import('../../pages/Debtors'));

// PlatformShell.routes for Telegram
export const routes = () => (
  <>
    <Route path="/courier" element={<CourierDashboard />} />
    <Route path="/manager" element={<ManagerDashboard />} />
    <Route path="/manager/orders/:uuid" element={<StaffOrderDetail />} />
    <Route path="/manager/cash" element={<CourierCash />} />
    <Route path="/admin/analytics" element={<AdminAnalytics />} />
    <Route path="/admin/reports" element={<AdminReports />} />
    <Route path="/admin/stoplist" element={<StopListBatches />} />
    <Route path="/admin/branches" element={<OwnerBranches />} />
    <Route path="/admin/catalog" element={<OwnerMenuManagement />} />
    <Route path="/admin/catalog/create" element={<OwnerProductForm />} />
    <Route path="/admin/catalog/edit/:id" element={<OwnerProductForm />} />
    <Route path="/admin/employees" element={<OwnerEmployees />} />
    <Route path="/admin/payments" element={<OwnerPayments />} />
    <Route path="/admin/shift" element={<ShiftSummary />} />
    <Route path="/admin/debtors" element={<Debtors />} />
    <Route path="/admin/settings" element={<OwnerSettings />} />
  </>
);

// PlatformShell.staffProfile for Telegram
export const staffProfile = () => <Profile />;
