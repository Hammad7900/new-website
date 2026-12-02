// src/App.jsx
import React, { useState, useEffect, Suspense, lazy } from 'react';
import { Routes, Route, useLocation } from 'react-router-dom';
import { Navbar } from './components/Navbar';
import { Footer } from './components/Footer';

// Eager Home for fast LCP; lazy-load secondary & admin routes to cut unused JS
import { Home } from './pages/store/Home';
const ProductPage = lazy(() => import('./pages/store/ProductPage'));
const Cart = lazy(() => import('./pages/store/Cart'));
const Checkout = lazy(() => import('./pages/store/Checkout'));
const Contact = lazy(() => import('./pages/store/Contact'));
const PrivacyPolicy = lazy(() => import('./pages/store/PrivacyPolicy'));
const CollectionPage = lazy(() => import('./pages/store/CollectionPage'));
const MaintenancePage = lazy(() => import('./pages/store/MaintenancePage'));

const AdminLogin = lazy(() => import('./pages/admin/AdminLogin'));
const AdminDashboard = lazy(() => import('./pages/admin/AdminDashboard'));
const AdminOrders = lazy(() => import('./pages/admin/AdminOrders'));
const AdminProducts = lazy(() => import('./pages/admin/AdminProducts'));
const AdminCollections = lazy(() => import('./pages/admin/AdminCollections'));
const AdminShipping = lazy(() => import('./pages/admin/AdminShipping'));
const AdminCoupons = lazy(() => import('./pages/admin/AdminCoupons'));
const AdminSecurity = lazy(() => import('./pages/admin/AdminSecurity'));
const AdminInquiries = lazy(() => import('./pages/admin/AdminInquiries'));
import { AdminRoute } from './context/AdminAuthContext';
import { fetchStoreSettings } from './services/api';

// Maintenance Guard — renders children optimistically to avoid blank screen & CLS
const MaintenanceGuard = ({ children }) => {
  const [maintenanceMode, setMaintenanceMode] = useState(false);
  const [unlocked, setUnlocked] = useState(
    () => sessionStorage.getItem('aura_maintenance_unlocked') === 'true'
  );

  useEffect(() => {
    fetchStoreSettings()
      .then((s) => {
        if (s?.maintenanceMode) setMaintenanceMode(true);
      })
      .catch(() => {});
  }, []);

  if (maintenanceMode && !unlocked) {
    return (
      <MaintenancePage
        onUnlock={() => setUnlocked(true)}
      />
    );
  }

  return children;
};

export const App = () => {
  const location = useLocation();
  const isAdminRoute = location.pathname.startsWith('/admin');

  return (
    <div className="flex flex-col min-h-screen bg-[#faf8f5]">
      {/* Hide customer Navbar and Footer in Admin Panel */}
      {!isAdminRoute && <Navbar />}

      <main className="flex-1">
        <Suspense fallback={<div className="min-h-[60vh] flex items-center justify-center text-xs text-stone-400">Loading...</div>}>
          <Routes>
          {/* Customer Facing Routes — all wrapped in MaintenanceGuard */}
          <Route path="/" element={<MaintenanceGuard><Home /></MaintenanceGuard>} />
          <Route path="/product/:id" element={<MaintenanceGuard><ProductPage /></MaintenanceGuard>} />
          <Route path="/cart" element={<MaintenanceGuard><Cart /></MaintenanceGuard>} />
          <Route path="/checkout" element={<MaintenanceGuard><Checkout /></MaintenanceGuard>} />
          <Route path="/contact" element={<MaintenanceGuard><Contact /></MaintenanceGuard>} />
          <Route path="/privacy-policy" element={<MaintenanceGuard><PrivacyPolicy /></MaintenanceGuard>} />
          <Route path="/collection/:slug" element={<MaintenanceGuard><CollectionPage /></MaintenanceGuard>} />

          {/* Admin routes are NOT behind MaintenanceGuard */}
          <Route path="/admin/login" element={<AdminLogin />} />
          <Route
            path="/admin"
            element={
              <AdminRoute>
                <AdminDashboard />
              </AdminRoute>
            }
          />
          <Route
            path="/admin/orders"
            element={
              <AdminRoute>
                <AdminOrders />
              </AdminRoute>
            }
          />
          <Route
            path="/admin/products"
            element={
              <AdminRoute>
                <AdminProducts />
              </AdminRoute>
            }
          />
          <Route
            path="/admin/collections"
            element={
              <AdminRoute>
                <AdminCollections />
              </AdminRoute>
            }
          />
          <Route
            path="/admin/shipping"
            element={
              <AdminRoute>
                <AdminShipping />
              </AdminRoute>
            }
          />
          <Route
            path="/admin/coupons"
            element={
              <AdminRoute>
                <AdminCoupons />
              </AdminRoute>
            }
          />
          <Route
            path="/admin/security"
            element={
              <AdminRoute>
                <AdminSecurity />
              </AdminRoute>
            }
          />
          <Route
            path="/admin/inquiries"
            element={
              <AdminRoute>
                <AdminInquiries />
              </AdminRoute>
            }
          />

          {/* Catch-all redirect to Home */}
          <Route path="*" element={<MaintenanceGuard><Home /></MaintenanceGuard>} />
          </Routes>
        </Suspense>
      </main>

      {!isAdminRoute && <Footer />}
    </div>
  );
};

export default App;
