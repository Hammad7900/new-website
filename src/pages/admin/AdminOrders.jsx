// src/pages/admin/AdminOrders.jsx
import React, { useEffect, useState, useCallback } from 'react';
import { AdminLayout } from '../../components/admin/AdminLayout';
import { useCart } from '../../context/CartContext';
import { placeOrderOnCJ, fetchAdminStoreProducts } from '../../services/api';
import {
  PackageCheck, CheckCircle2, Clock, Search, Eye, AlertCircle, X,
  Send, Loader2, ShoppingCart, Phone, Mail, MapPin, Trash2, RefreshCw,
  UserX, CreditCard,
} from 'lucide-react';

export const AdminOrders = () => {
  const { orders, updateOrderStatus, refreshOrders } = useCart();
  const [filter, setFilter]               = useState('ALL');
  const [search, setSearch]               = useState('');
  const [selectedOrder, setSelectedOrder] = useState(null);
  const [loadingOrderId, setLoadingOrderId] = useState(null);
  const [notification, setNotification]   = useState(null);

  // Pending Whop orders & Abandoned checkouts
  const [pendingOrders, setPendingOrders]   = useState([]);
  const [abandoned, setAbandoned]           = useState([]);
  const [activeTab, setActiveTab]           = useState('orders'); // 'orders' | 'pending' | 'abandoned'
  const [confirmingId, setConfirmingId]     = useState(null);
  const [syncingWhop, setSyncingWhop]       = useState(false);
  const [syncingMappings, setSyncingMappings] = useState(false);
  const [bulkFulfilling, setBulkFulfilling] = useState(false);
  const [syncingTracking, setSyncingTracking] = useState(false);
  const [manualTrackInput, setManualTrackInput] = useState('');
  const [manualCouponInput, setManualCouponInput] = useState('');
  const [savingCoupon, setSavingCoupon] = useState(false);
  const [storeProducts, setStoreProducts] = useState([]);
  const [selectedVidByOrder, setSelectedVidByOrder] = useState({});

  const handleSyncTracking = async (orderId = '', trackingNumber = '') => {
    setSyncingTracking(true);
    try {
      const res = await fetch('/api/sync-tracking', {
        method: 'POST',
        headers: adminPassHeaders(),
        body: JSON.stringify({ orderId, trackingNumber }),
      });
      const data = await res.json().catch(() => ({}));
      if (data.success) {
        await refreshOrders();
        if (orderId && selectedOrder?.id === orderId) {
          const updated = (data.orders || []).find((o) => o.id === orderId);
          if (updated) setSelectedOrder(updated);
        }
        setNotification({
          type: 'success',
          message: data.pushedToWhop > 0
            ? `Synced tracking from CJ and pushed ${data.pushedToWhop} shipment(s) to Whop!`
            : `Tracking synced (${data.updatedCount} order(s) updated).`,
        });
        setManualTrackInput('');
      } else {
        setNotification({ type: 'error', message: data.error || 'Failed to sync tracking.' });
      }
    } catch (err) {
      setNotification({ type: 'error', message: err.message });
    } finally {
      setSyncingTracking(false);
    }
  };

  const adminPassHeaders = () => ({
    'Content-Type': 'application/json',
    'X-Admin-Password': sessionStorage.getItem('aura_admin_password') || '',
  });

  const handleSyncMappings = async () => {
    setSyncingMappings(true);
    try {
      const res = await fetch('/api/sync-cj-mappings', { headers: adminPassHeaders() });
      const data = await res.json().catch(() => ({}));
      if (data.success) {
        setNotification({
          type: 'success',
          message: `Synced CJ Product VIDs! (${data.totalMappings} mappings saved from CJ listV2 & catalog)`,
        });
      } else {
        setNotification({ type: 'error', message: data.error || 'Failed to sync CJ mappings.' });
      }
    } catch (err) {
      setNotification({ type: 'error', message: err.message });
    } finally {
      setSyncingMappings(false);
    }
  };

  const handleBulkFulfill = async () => {
    setBulkFulfilling(true);
    try {
      const res = await fetch('/api/bulk-fulfill-cj', {
        method: 'POST',
        headers: adminPassHeaders(),
      });
      const data = await res.json().catch(() => ({}));
      console.log('[CJ BULK FULFILL] Response:', data);
      await refreshOrders();
      if (data.success) {
        setNotification({
          type: data.failed > 0 ? 'error' : 'success',
          message: `Bulk CJ Sync complete: ${data.succeeded}/${data.processed} succeeded, ${data.failed} failed.`,
        });
      } else {
        setNotification({ type: 'error', message: data.error || 'Bulk CJ sync failed.' });
      }
    } catch (err) {
      setNotification({ type: 'error', message: err.message });
    } finally {
      setBulkFulfilling(false);
    }
  };

  const handleSyncWhop = async () => {
    setSyncingWhop(true);
    try {
      const res = await fetch('/api/sync-whop-orders');
      const data = await res.json().catch(() => ({}));
      if (data.success) {
        await refreshOrders();
        await fetchPending();
        setNotification({
          type: 'success',
          message: data.syncedCount > 0 
            ? `Successfully imported ${data.syncedCount} new order(s) from Whop!`
            : `All Whop payments are synchronized (${data.totalOrders} total orders).`,
        });
      } else {
        setNotification({ type: 'error', message: data.error || 'Failed to sync with Whop.' });
      }
    } catch (err) {
      setNotification({ type: 'error', message: err.message });
    } finally {
      setSyncingWhop(false);
    }
  };

  const fetchPending = useCallback(async () => {
    try {
      const r = await fetch('/api/pending-orders');
      const d = await r.json().catch(() => ({}));
      if (d.success) setPendingOrders(d.pendingOrders || []);
    } catch (_) {}
  }, []);

  const fetchAbandoned = useCallback(async () => {
    try {
      const r = await fetch('/api/abandoned-checkouts');
      const d = await r.json().catch(() => ({}));
      if (d.success) setAbandoned(d.abandonedCheckouts || []);
    } catch (_) {}
  }, []);

  useEffect(() => {
    refreshOrders().catch(err => setNotification({ type: 'error', message: err.message }));
    fetchPending();
    fetchAbandoned();
    fetchAdminStoreProducts().then(prods => setStoreProducts(prods || [])).catch(() => {});
    // Auto-sync any payments from Whop in background
    fetch('/api/sync-whop-orders')
      .then(r => r.json())
      .then(d => {
        if (d && d.success && d.syncedCount > 0) {
          refreshOrders();
          fetchPending();
        }
      })
      .catch(() => {});
  }, []);

  // Manually confirm a pending order as PAID
  const handleConfirmPending = async (order) => {
    setConfirmingId(order.id);
    try {
      const r = await fetch('/api/pending-orders', {
        method: 'PATCH',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: order.id }),
      });
      const d = await r.json().catch(() => ({}));
      if (d.success) {
        setNotification({ type: 'success', message: `Order ${order.id} confirmed as PAID and moved to orders.` });
        fetchPending();
        refreshOrders();
      }
    } catch (err) {
      setNotification({ type: 'error', message: `Failed: ${err.message}` });
    }
    setConfirmingId(null);
  };

  // Delete abandoned checkout
  const handleDeleteAbandoned = async (id) => {
    try {
      await fetch('/api/abandoned-checkouts', {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id }),
      });
      setAbandoned(prev => prev.filter(a => a.id !== id));
    } catch (_) {}
  };

  // Filter orders and keep strictly descending (1012, 1011, 1004, ... then legacy ORD-...)
  const filteredOrders = orders
    .filter((order) => {
      if (filter === 'PAID' && !['PAID', 'CJ Error'].includes(order.status)) return false;
      if (filter === 'PAYMENT_REVIEW' && order.status !== 'PAYMENT_REVIEW') return false;
      if (filter === 'PLACED_ON_CJ' && !['PLACED_ON_CJ', 'CJ ORDER CREATED', 'DISPATCHED'].includes(order.status)) return false;
      if (search) {
        const q = search.toLowerCase();
        const matchId = String(order.id || '').toLowerCase().includes(q);
        const matchCustomer = (order.customer?.name || '').toLowerCase().includes(q);
        const matchEmail = (order.customer?.email || '').toLowerCase().includes(q);
        const matchCj = (order.cjOrderId || '').toLowerCase().includes(q);
        return matchId || matchCustomer || matchEmail || matchCj;
      }
      return true;
    })
    .sort((a, b) => {
      const idA = String(a.id || '').trim();
      const idB = String(b.id || '').trim();
      const isNumA = /^\d+$/.test(idA);
      const isNumB = /^\d+$/.test(idB);
      if (isNumA && isNumB) return Number(idB) - Number(idA);
      if (isNumA) return -1;
      if (isNumB) return 1;
      const tA = new Date(a.createdAt || 0).getTime() || 0;
      const tB = new Date(b.createdAt || 0).getTime() || 0;
      return tB - tA;
    });

  const handlePlaceOrder = async (order) => {
    setLoadingOrderId(order.id);
    setNotification(null);

    try {
      const chosenVid = selectedVidByOrder[order.id];
      const chosenProd = chosenVid
        ? storeProducts.find((p) => p.variants?.some((v) => v.vid === chosenVid) || p.id === chosenVid)
        : null;
      const chosenVariant = chosenProd?.variants?.find((v) => v.vid === chosenVid) || chosenProd?.variants?.[0];

      const payload = {
        orderId: order.id,
        customer: order.customer,
        shippingAddress: order.shippingAddress || {
          street: order.customer?.street,
          city: order.customer?.city,
          state: order.customer?.state,
          zip: order.customer?.postalCode,
          country: order.customer?.country,
          countryCode: order.customer?.countryCode || 'US',
        },
        items: (order.items || []).map((it) => ({
          id: chosenProd ? chosenProd.id : it.id,
          name: chosenProd ? chosenProd.name : it.name,
          whopProductId: it.whopProductId || it.product_id,
          sku: chosenVariant?.sku || chosenProd?.sku || it.sku,
          vid: chosenVariant?.vid || it.vid,
          quantity: it.quantity || 1,
        })),
        payType: 3,
      };

      console.log('[CJ ORDER] Outgoing request payload:', JSON.stringify(payload, null, 2));
      const result = await placeOrderOnCJ(payload);
      console.log('[CJ ORDER] Server & CJ API response:', result);
      if (result.debugPayload) {
        console.log('[CJ ORDER] Exact CJ createOrderV2 JSON payload:', JSON.stringify(result.debugPayload, null, 2));
      }

      if (result.success) {
        await updateOrderStatus(order.id, 'CJ ORDER CREATED', result.cjOrderId);
        setNotification({
          type: 'success',
          message: `Order ${order.id} status updated to CJ ORDER CREATED. Reference: ${result.cjOrderId}`,
        });
      } else {
        await refreshOrders().catch(() => {});
        setNotification({
          type: 'error',
          message: `CJ Error: ${result.error || 'Check cj-fulfillment.log & supplier connection'}`,
        });
      }
    } catch (err) {
      await refreshOrders().catch(() => {});
      setNotification({
        type: 'error',
        message: `CJ Error: ${err.message}`,
      });
    } finally {
      setLoadingOrderId(null);
    }
  };

  return (
    <AdminLayout title="Customer Orders Management">
      {/* Toast Notification */}
      {notification && (
        <div className={`mb-6 p-4 rounded-2xl border text-xs font-medium flex items-center justify-between ${
          notification.type === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800'
        }`}>
          <div className="flex items-center space-x-2">
            {notification.type === 'success' ? <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" /> : <AlertCircle className="w-4 h-4 text-rose-600 shrink-0" />}
            <span>{notification.message}</span>
          </div>
          <button onClick={() => setNotification(null)} className="text-stone-400 hover:text-stone-700 ml-4"><X className="w-4 h-4" /></button>
        </div>
      )}

      {/* Top Tabs */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-6">
        <div className="flex flex-wrap gap-2">
          {[
            { id: 'orders', label: `Confirmed Orders (${orders.length})`, icon: PackageCheck },
            { id: 'pending', label: `Pending Payment (${pendingOrders.length})`, icon: Clock },
            { id: 'abandoned', label: `Abandoned Checkouts (${abandoned.length})`, icon: UserX },
          ].map(tab => (
            <button key={tab.id} onClick={() => setActiveTab(tab.id)}
              className={`flex items-center space-x-2 px-4 py-2.5 rounded-xl text-xs font-semibold transition-all border ${
                activeTab === tab.id ? 'bg-stone-900 text-white border-stone-900' : 'bg-white text-stone-600 border-stone-200 hover:border-stone-400'
              }`}>
              <tab.icon className="w-3.5 h-3.5" />
              <span>{tab.label}</span>
            </button>
          ))}
        </div>

        <div className="flex flex-wrap gap-2 self-start sm:self-auto">
          <button
            onClick={handleSyncMappings}
            disabled={syncingMappings}
            className="flex items-center space-x-2 px-3.5 py-2.5 rounded-xl text-xs font-semibold bg-white border border-stone-200 hover:border-stone-400 text-stone-800 transition-all shadow-xs disabled:opacity-50"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${syncingMappings ? 'animate-spin' : ''}`} />
            <span>{syncingMappings ? 'Syncing VIDs...' : 'Sync CJ VIDs'}</span>
          </button>

          <button
            onClick={handleBulkFulfill}
            disabled={bulkFulfilling}
            className="flex items-center space-x-2 px-3.5 py-2.5 rounded-xl text-xs font-semibold bg-stone-900 hover:bg-black text-white transition-all shadow-xs disabled:opacity-50"
          >
            <Send className={`w-3.5 h-3.5 text-amber-400 ${bulkFulfilling ? 'animate-pulse' : ''}`} />
            <span>{bulkFulfilling ? 'Pushing Orders...' : 'Bulk Push Pending to CJ'}</span>
          </button>

          <button
            onClick={() => handleSyncTracking()}
            disabled={syncingTracking}
            className="flex items-center space-x-2 px-3.5 py-2.5 rounded-xl text-xs font-semibold bg-amber-50 border border-amber-200 hover:border-amber-400 text-amber-900 transition-all shadow-xs disabled:opacity-50"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${syncingTracking ? 'animate-spin' : ''}`} />
            <span>{syncingTracking ? 'Syncing Tracking...' : 'Sync Tracking → Whop'}</span>
          </button>

          <button
            onClick={handleSyncWhop}
            disabled={syncingWhop}
            className="flex items-center space-x-2 px-4 py-2.5 rounded-xl text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white transition-all shadow-xs disabled:opacity-50"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${syncingWhop ? 'animate-spin' : ''}`} />
            <span>{syncingWhop ? 'Syncing...' : 'Sync Whop Payments'}</span>
          </button>
        </div>
      </div>

      {/* ═══ PENDING PAYMENT ORDERS ═══ */}
      {activeTab === 'pending' && (
        <div className="space-y-4">
          <div className="bg-amber-50 border border-amber-200 rounded-2xl p-4 text-xs text-amber-800 flex items-start space-x-2">
            <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
            <div>
              <strong>Pending Payment Orders</strong> — These customers started checkout and a Whop payment link was created, but payment confirmation hasn't been received yet.
              Verify payment in <strong>Whop Dashboard → Payments</strong> and click <em>"Confirm as Paid"</em> to move them to orders.
              Or they will auto-confirm when Whop sends a webhook.
            </div>
          </div>
          {pendingOrders.length === 0 ? (
            <div className="bg-white border border-stone-200 rounded-2xl p-10 text-center text-stone-400 text-sm">
              <Clock className="w-8 h-8 mx-auto mb-3 text-stone-300" />
              No pending payment orders right now.
            </div>
          ) : pendingOrders.map(order => (
            <div key={order.id} className="bg-white border border-amber-200/60 rounded-2xl p-5 shadow-xs">
              <div className="flex items-start justify-between flex-wrap gap-3">
                <div>
                  <div className="flex items-center space-x-2 mb-1">
                    <span className="font-mono text-xs font-bold text-stone-900">{order.id}</span>
                    <span className="text-[10px] font-semibold bg-amber-100 text-amber-700 px-2 py-0.5 rounded-full">PENDING PAYMENT</span>
                  </div>
                  <div className="text-xs text-stone-500 space-y-0.5">
                    <div className="flex items-center space-x-1"><Mail className="w-3 h-3" /><span>{order.customer?.name}</span><span className="text-stone-400">·</span><span>{order.customer?.email}</span></div>
                    <div className="flex items-center space-x-1"><Phone className="w-3 h-3" /><span>{order.customer?.phone || 'N/A'}</span></div>
                    <div className="flex items-center space-x-1"><MapPin className="w-3 h-3" /><span>{order.shippingAddress?.city}, {order.shippingAddress?.country}</span></div>
                  </div>
                </div>
                <div className="text-right">
                  <div className="font-serif text-lg font-semibold text-stone-900">${order.total?.toFixed(2)}</div>
                  <div className="text-[11px] text-stone-400 mt-0.5">{order.items?.length || 0} item(s)</div>
                  <div className="text-[10px] text-stone-400">{new Date(order.createdAt).toLocaleString()}</div>
                </div>
              </div>
              {order.items?.length > 0 && (
                <div className="mt-3 pt-3 border-t border-stone-100 text-xs text-stone-600">
                  {order.items.map((it, i) => <span key={i}>{it.name} x{it.quantity}{i < order.items.length - 1 ? ', ' : ''}</span>)}
                </div>
              )}
              <div className="mt-3 pt-3 border-t border-stone-100 flex items-center justify-between">
                <span className="text-[11px] text-stone-400">Verify payment in Whop dashboard first</span>
                <button onClick={() => handleConfirmPending(order)} disabled={confirmingId === order.id}
                  className="flex items-center space-x-1.5 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-xl disabled:opacity-50 transition-colors">
                  {confirmingId === order.id ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <CheckCircle2 className="w-3.5 h-3.5" />}
                  <span>Confirm as Paid</span>
                </button>
              </div>
            </div>
          ))}
        </div>
      )}

      {/* ═══ ABANDONED CHECKOUTS ═══ */}
      {activeTab === 'abandoned' && (
        <div className="space-y-4">
          <div className="bg-blue-50 border border-blue-200 rounded-2xl p-4 text-xs text-blue-800 flex items-start space-x-2">
            <ShoppingCart className="w-4 h-4 shrink-0 mt-0.5" />
            <div>
              <strong>Abandoned Checkouts</strong> — Customers who filled the form but did not complete payment. Contact them to recover the sale.
            </div>
          </div>
          {abandoned.length === 0 ? (
            <div className="bg-white border border-stone-200 rounded-2xl p-10 text-center text-stone-400 text-sm">
              <UserX className="w-8 h-8 mx-auto mb-3 text-stone-300" />
              No abandoned checkouts yet.
            </div>
          ) : abandoned.map(ab => (
            <div key={ab.id} className="bg-white border border-blue-100 rounded-2xl p-5 shadow-xs">
              <div className="flex items-start justify-between flex-wrap gap-3">
                <div className="space-y-1">
                  <div className="flex items-center space-x-2">
                    <span className="font-semibold text-stone-900 text-sm">{ab.name || 'Anonymous'}</span>
                    <span className="text-[10px] font-semibold bg-blue-100 text-blue-700 px-2 py-0.5 rounded-full">ABANDONED</span>
                  </div>
                  <div className="flex items-center space-x-1 text-xs text-stone-600">
                    <Mail className="w-3 h-3 text-blue-500" />
                    <a href={`mailto:${ab.email}`} className="text-blue-700 hover:underline font-medium">{ab.email || 'N/A'}</a>
                  </div>
                  <div className="flex items-center space-x-1 text-xs text-stone-600">
                    <Phone className="w-3 h-3 text-blue-500" />
                    <a href={`tel:${ab.phone}`} className="text-blue-700 hover:underline font-medium">{ab.phone || 'N/A'}</a>
                  </div>
                  <div className="flex items-center space-x-1 text-xs text-stone-500">
                    <MapPin className="w-3 h-3" />
                    <span>{[ab.street, ab.city, ab.state, ab.zip, ab.country].filter(Boolean).join(', ')}</span>
                  </div>
                </div>
                <div className="text-right">
                  <div className="font-serif text-lg font-semibold text-stone-900">${ab.total?.toFixed(2)}</div>
                  <div className="text-[10px] text-stone-400 mt-0.5">{new Date(ab.savedAt).toLocaleString()}</div>
                </div>
              </div>
              {ab.cartSummary && (
                <div className="mt-3 pt-3 border-t border-stone-100 text-xs text-stone-500">
                  🛒 {ab.cartSummary}
                </div>
              )}
              <div className="mt-3 pt-3 border-t border-stone-100 flex items-center justify-between">
                <div className="flex space-x-2">
                  {ab.email && (
                    <a href={`mailto:${ab.email}?subject=Your curlygrily Order&body=Hi ${ab.name},%0D%0A%0D%0AWe noticed you left items in your cart. We'd love to help you complete your order!%0D%0A%0D%0AItems: ${ab.cartSummary}%0D%0ATotal: $${ab.total}%0D%0A%0D%0AVisit us at your convenience.%0D%0A%0D%0AAURA Luxury Team`}
                      className="flex items-center space-x-1.5 px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold rounded-lg transition-colors">
                      <Mail className="w-3 h-3" /><span>Email Customer</span>
                    </a>
                  )}
                  {ab.phone && (
                    <a href={`tel:${ab.phone}`} className="flex items-center space-x-1.5 px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg transition-colors">
                      <Phone className="w-3 h-3" /><span>Call</span>
                    </a>
                  )}
                </div>
                <button onClick={() => handleDeleteAbandoned(ab.id)}
                  className="flex items-center space-x-1 px-3 py-1.5 text-rose-600 hover:bg-rose-50 text-xs rounded-lg transition-colors">
                  <Trash2 className="w-3.5 h-3.5" /><span>Remove</span>
                </button>
              </div>
            </div>
          ))}
        </div>
      )}

      {/* ═══ CONFIRMED ORDERS (original view) ═══ */}
      {activeTab === 'orders' && (<>
      {/* Filter and Search Bar */}
      <div className="bg-white border border-stone-200/90 rounded-2xl p-5 mb-6 shadow-xs flex flex-col sm:flex-row items-center justify-between gap-4">
        {/* Status Filters */}
        <div className="flex items-center space-x-2 w-full sm:w-auto">
          <button
            type="button"
            onClick={() => setFilter('ALL')}
            className={`px-4 py-2 rounded-xl text-xs font-semibold uppercase tracking-wider transition-colors ${
              filter === 'ALL'
                ? 'bg-stone-900 text-white shadow-xs'
                : 'bg-stone-50 hover:bg-stone-100 text-stone-700'
            }`}
          >
            All Orders ({orders.length})
          </button>
          <button type="button" onClick={() => setFilter('PAYMENT_REVIEW')} className={`px-4 py-2 rounded-xl text-xs font-semibold uppercase tracking-wider ${filter === 'PAYMENT_REVIEW' ? 'bg-rose-700 text-white' : 'bg-rose-50 text-rose-800'}`}>
            Verify Payment ({orders.filter((o) => o.status === 'PAYMENT_REVIEW').length})
          </button>
          <button
            type="button"
            onClick={() => setFilter('PAID')}
            className={`px-4 py-2 rounded-xl text-xs font-semibold uppercase tracking-wider transition-colors ${
              filter === 'PAID'
                ? 'bg-amber-700 text-white shadow-xs'
                : 'bg-amber-50 hover:bg-amber-100 text-amber-800'
            }`}
          >
            Pending Dispatch ({orders.filter((o) => ['PAID', 'CJ Error'].includes(o.status)).length})
          </button>
          <button
            type="button"
            onClick={() => setFilter('PLACED_ON_CJ')}
            className={`px-4 py-2 rounded-xl text-xs font-semibold uppercase tracking-wider transition-colors ${
              filter === 'PLACED_ON_CJ'
                ? 'bg-emerald-700 text-white shadow-xs'
                : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800'
            }`}
          >
            CJ Order Created ({orders.filter((o) => ['PLACED_ON_CJ', 'CJ ORDER CREATED', 'DISPATCHED'].includes(o.status)).length})
          </button>
        </div>

        {/* Search */}
        <div className="relative w-full sm:w-64">
          <input
            type="text"
            placeholder="Search Order ID, Name, Email..."
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            className="w-full pl-9 pr-4 py-2 text-xs bg-stone-50 border border-stone-200 rounded-xl focus:outline-none focus:border-stone-900 transition-colors"
          />
          <Search className="w-3.5 h-3.5 text-stone-400 absolute left-3 top-2.5" />
        </div>
      </div>

      {/* Orders Table */}
      <div className="bg-white border border-stone-200/90 rounded-2xl shadow-xs overflow-hidden">
        {filteredOrders.length === 0 ? (
          <div className="py-16 text-center text-xs text-stone-400">
            No customer orders matching current filter criteria.
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-stone-50 text-stone-500 font-semibold uppercase tracking-wider text-[10px] border-b border-stone-100">
                <tr>
                  <th className="py-3.5 px-5">Order ID</th>
                  <th className="py-3.5 px-4">Date</th>
                  <th className="py-3.5 px-4">Customer</th>
                  <th className="py-3.5 px-4">Items / SKUs</th>
                  <th className="py-3.5 px-4">Total</th>
                  <th className="py-3.5 px-4">Status & Reference</th>
                  <th className="py-3.5 px-5 text-right">Dispatch Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-stone-100 text-stone-700">
                {filteredOrders.map((order) => {
                  const isProcessing = loadingOrderId === order.id;
                  const isPlaced = ['PLACED_ON_CJ', 'CJ ORDER CREATED', 'DISPATCHED'].includes(order.status);

                  return (
                    <tr key={order.id} className="hover:bg-stone-50/70 transition-colors">
                      <td className="py-4 px-5">
                        <button
                          type="button"
                          onClick={() => setSelectedOrder(order)}
                          className="font-mono font-bold text-stone-900 hover:underline flex items-center space-x-1"
                        >
                          <span>{order.id}</span>
                          <Eye className="w-3 h-3 text-stone-400" />
                        </button>
                        <div className="text-[10px] text-stone-400 mt-0.5">{order.paymentMethod || 'Online Payment'}</div>
                      </td>

                      <td className="py-4 px-4 text-stone-500 whitespace-nowrap">
                        {new Date(order.createdAt).toLocaleDateString()} <br />
                        <span className="text-[10px] text-stone-400">
                          {new Date(order.createdAt).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}
                        </span>
                      </td>

                      <td className="py-4 px-4">
                        <div className="font-semibold text-stone-900">{order.customer?.name}</div>
                        <div className="text-[11px] text-stone-400">{order.customer?.email}</div>
                        <div className="text-[10px] text-stone-500 truncate max-w-xs">
                          {order.shippingAddress?.city || order.customer?.city}, {order.shippingAddress?.country || order.customer?.country}
                        </div>
                      </td>

                      <td className="py-4 px-4">
                        <div className="space-y-0.5 max-w-[14rem]">
                          {(order.items || []).map((it, idx) => (
                            <div key={idx} className="text-[11px] font-medium text-stone-900 truncate" title={it.name}>
                              {it.name || 'Order Item'} <span className="text-stone-400">×{it.quantity || 1}</span>
                            </div>
                          ))}
                          {(!order.items || order.items.length === 0) && (
                            <div className="text-[11px] text-stone-400">0 items</div>
                          )}
                        </div>
                        <div className="text-[10px] text-stone-400 font-mono mt-0.5 max-w-[14rem] truncate">
                          {order.items?.map((it) => it.sku).filter(Boolean).join(', ') || 'No SKU (Whop Synced)'}
                        </div>
                        {!(order.items || []).some((it) => it.vid) && (() => {
                          const abMatch = abandoned.find(
                            (a) => a.email && order.customer?.email && a.email.toLowerCase() === order.customer.email.toLowerCase() && a.cartSummary
                          );
                          return abMatch ? (
                            <div className="text-[10px] text-amber-700 font-medium mt-0.5 max-w-[14rem] truncate" title={abMatch.cartSummary}>
                              Cart: {abMatch.cartSummary}
                            </div>
                          ) : null;
                        })()}
                      </td>

                      <td className="py-4 px-4">
                        <div className="font-semibold text-stone-900 font-serif text-sm">
                          ${order.total.toFixed(2)}
                        </div>
                        {(order.couponCode || order.discountAmount > 0) && (
                          <div className="mt-1 space-y-0.5">
                            {order.couponCode && (
                              <span className="inline-block px-2 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-[10px] font-bold font-mono">
                                Code: {order.couponCode}
                              </span>
                            )}
                            {order.discountAmount > 0 && (
                              <div className="text-[10px] text-emerald-600 font-medium">
                                Saved ${order.discountAmount.toFixed(2)}
                              </div>
                            )}
                          </div>
                        )}
                      </td>

                      <td className="py-4 px-4">
                        {isPlaced ? (
                          <div className="space-y-1">
                            <span className="inline-flex items-center text-[10px] font-bold text-emerald-800 bg-emerald-50 px-2.5 py-0.5 rounded-full">
                              <CheckCircle2 className="w-3 h-3 mr-1 text-emerald-600" />
                              {order.cjShippingStatus ? `CJ: ${order.cjShippingStatus}` : 'CJ order created'}
                            </span>
                            <div className="text-[10px] font-mono text-stone-500 font-semibold pl-1">
                              CJ ID: {order.cjOrderId}
                            </div>
                            {order.trackingNumber ? (
                              <div className="text-[10px] pl-1 space-y-0.5">
                                <div className="font-mono text-stone-700">Track: {order.trackingNumber}</div>
                                {order.whopShipmentId ? (
                                  <span className="inline-block text-[9px] font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded">
                                    Whop: {order.whopShipmentStatus || 'Synced'} ✓
                                  </span>
                                ) : (
                                  <span className="inline-block text-[9px] font-semibold text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded">
                                    Ready to push to Whop
                                  </span>
                                )}
                              </div>
                            ) : (
                              <div className="text-[9px] text-stone-400 pl-1">Awaiting CJ tracking number</div>
                            )}
                          </div>
                        ) : order.status === 'PAYMENT_REVIEW' ? (
                          <span className="inline-flex items-center text-[10px] font-bold text-rose-800 bg-rose-50 px-2.5 py-0.5 rounded-full"><Clock className="w-3 h-3 mr-1" />Payment verification needed</span>
                        ) : order.status === 'CJ Error' ? (
                          <div className="space-y-1 max-w-[14rem]">
                            <span className="inline-flex items-center text-[10px] font-bold text-rose-800 bg-rose-50 px-2.5 py-0.5 rounded-full">
                              <AlertCircle className="w-3 h-3 mr-1 text-rose-600" />
                              CJ Error
                            </span>
                            {order.cjError && (
                              <div className="text-[10px] text-rose-600 leading-tight line-clamp-2" title={order.cjError}>
                                {order.cjError}
                              </div>
                            )}
                          </div>
                        ) : (
                          <span className="inline-flex items-center text-[10px] font-bold text-amber-800 bg-amber-50 px-2.5 py-0.5 rounded-full">
                            <Clock className="w-3 h-3 mr-1 text-amber-600" />
                            Paid (Ready to Dispatch)
                          </span>
                        )}
                      </td>

                      <td className="py-4 px-5 text-right whitespace-nowrap">
                        {isPlaced ? (
                          <button
                            type="button"
                            onClick={() => setSelectedOrder(order)}
                            className="px-3 py-1.5 rounded-xl bg-stone-100 hover:bg-stone-200 text-stone-700 text-xs font-medium transition-colors"
                          >
                            Inspect Details
                          </button>
                        ) : order.status === 'PAYMENT_REVIEW' ? (
                          <button type="button" onClick={() => { updateOrderStatus(order.id, 'PAID'); setSelectedOrder({ ...order, status: 'PAID' }); }} className="px-3 py-2 rounded-xl bg-rose-700 text-white text-[10px] font-bold uppercase tracking-wide">Mark Whop payment verified</button>
                        ) : (
                          <div className="flex flex-col items-end gap-1.5">
                            {!(order.items || []).some((it) => it.vid) && storeProducts.length > 0 && (
                              <select
                                value={selectedVidByOrder[order.id] || ''}
                                onChange={(e) => setSelectedVidByOrder((prev) => ({ ...prev, [order.id]: e.target.value }))}
                                className="max-w-[11.5rem] px-2 py-1 text-[10px] bg-stone-50 border border-stone-200 rounded-lg text-stone-700 focus:outline-none focus:border-stone-900"
                              >
                                <option value="">Select CJ Product...</option>
                                {storeProducts.map((sp) => {
                                  const vid = sp.variants?.[0]?.vid || sp.id;
                                  return (
                                    <option key={sp.id} value={vid}>
                                      {sp.name} (${Number(sp.price || 0).toFixed(2)})
                                    </option>
                                  );
                                })}
                              </select>
                            )}
                            <button
                              type="button"
                              disabled={isProcessing}
                              onClick={() => handlePlaceOrder(order)}
                              className="px-4 py-2 rounded-xl bg-stone-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider transition-all shadow-sm hover:shadow flex items-center space-x-1.5 ml-auto disabled:opacity-50"
                            >
                              {isProcessing ? (
                                <>
                                  <Loader2 className="w-3.5 h-3.5 animate-spin" />
                                  <span>Dispatching...</span>
                                </>
                              ) : (
                                <>
                                  <Send className="w-3.5 h-3.5 text-amber-400" />
                                  <span>Create CJ Order</span>
                                </>
                              )}
                            </button>
                          </div>
                        )}
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Order Details Modal */}
      {selectedOrder && (
        <div className="fixed inset-0 z-50 bg-stone-950/50 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white border border-stone-200 rounded-3xl max-w-2xl w-full p-6 sm:p-8 shadow-xl max-h-[90vh] overflow-y-auto">
            <div className="flex items-center justify-between pb-4 border-b border-stone-100 mb-6">
              <div>
                <span className="text-[10px] font-semibold uppercase tracking-widest text-stone-400">Order Inspection</span>
                <h3 className="font-serif text-2xl text-stone-900 font-medium">Order {selectedOrder.id}</h3>
              </div>
              <button
                onClick={() => setSelectedOrder(null)}
                className="p-2 text-stone-400 hover:text-stone-700 rounded-xl"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="space-y-6 text-xs text-stone-700">
              {/* Status Header */}
              <div className="p-4 rounded-2xl bg-stone-50 border border-stone-200 flex items-center justify-between">
                <div>
                  <span className="text-[10px] text-stone-400 uppercase font-semibold block">Fulfillment Status</span>
                  <span className="font-semibold text-stone-900">
                    {['PLACED_ON_CJ', 'CJ ORDER CREATED', 'DISPATCHED'].includes(selectedOrder.status)
                      ? `Order created in CJ (Reference: ${selectedOrder.cjOrderId}). ${selectedOrder.cjShippingStatus ? `CJ Status: ${selectedOrder.cjShippingStatus}.` : ''}`
                      : selectedOrder.status === 'CJ Error'
                      ? `CJ Error: ${selectedOrder.cjError || 'Dispatch failed'}`
                      : selectedOrder.status === 'PAYMENT_REVIEW' ? 'Payment must be verified in Whop before dispatch.' : 'Paid and ready for dispatch.'}
                  </span>
                </div>
                {!['PLACED_ON_CJ', 'CJ ORDER CREATED', 'DISPATCHED'].includes(selectedOrder.status) && (
                  selectedOrder.status === 'PAYMENT_REVIEW' ? (
                    <button type="button" onClick={() => { updateOrderStatus(selectedOrder.id, 'PAID'); setSelectedOrder({ ...selectedOrder, status: 'PAID' }); }} className="px-4 py-2 bg-rose-700 text-white text-xs font-semibold rounded-xl">Mark payment verified</button>
                  ) : <button type="button" onClick={() => { handlePlaceOrder(selectedOrder); setSelectedOrder(null); }} className="px-4 py-2 bg-stone-900 hover:bg-black text-white text-xs font-semibold rounded-xl">Dispatch Now</button>
                )}
              </div>

              {/* Tracking & Whop Shipment Sync */}
              <div className="p-4 rounded-2xl border border-stone-200/80 bg-white space-y-2.5">
                <div className="flex items-center justify-between">
                  <h4 className="font-semibold text-stone-900 uppercase tracking-wider text-[11px]">Shipping &amp; Whop Tracking Status</h4>
                  <button
                    type="button"
                    disabled={syncingTracking}
                    onClick={() => handleSyncTracking(selectedOrder.id)}
                    className="px-3 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-900 text-[11px] font-semibold border border-amber-200"
                  >
                    {syncingTracking ? 'Checking...' : 'Refresh CJ & Push to Whop'}
                  </button>
                </div>
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-2 text-[11px]">
                  <div><span className="text-stone-400">CJ Status:</span> <strong>{selectedOrder.cjShippingStatus || 'Not Shipped Yet'}</strong></div>
                  <div><span className="text-stone-400">Tracking #:</span> <strong className="font-mono">{selectedOrder.trackingNumber || 'Pending'}</strong></div>
                  <div>
                    <span className="text-stone-400">Whop Shipment:</span>{' '}
                    <strong>{selectedOrder.whopShipmentId ? `${selectedOrder.whopShipmentStatus || 'Synced'} ✓` : 'Not in Whop yet'}</strong>
                  </div>
                </div>
                {selectedOrder.whopTrackingUrl && (
                  <a href={selectedOrder.whopTrackingUrl} target="_blank" rel="noreferrer" className="text-[11px] text-emerald-700 font-semibold underline inline-block">
                    Open Whop Tracking Link →
                  </a>
                )}
                <div className="flex items-center gap-2 pt-1">
                  <input
                    type="text"
                    placeholder="Optional: Enter tracking number manually to push to Whop..."
                    value={manualTrackInput}
                    onChange={(e) => setManualTrackInput(e.target.value)}
                    className="flex-1 px-3 py-1.5 text-xs bg-stone-50 border border-stone-200 rounded-lg focus:outline-none focus:border-stone-900"
                  />
                  <button
                    type="button"
                    disabled={!manualTrackInput.trim() || syncingTracking}
                    onClick={() => handleSyncTracking(selectedOrder.id, manualTrackInput.trim())}
                    className="px-3 py-1.5 rounded-lg bg-stone-900 text-white text-xs font-semibold disabled:opacity-40"
                  >
                    Push to Whop
                  </button>
                </div>
              </div>

              {/* Recipient Details */}
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div className="p-4 rounded-2xl border border-stone-200/80">
                  <h4 className="font-semibold text-stone-900 uppercase tracking-wider text-[11px] mb-2">Customer Profile</h4>
                  <p><strong>Name:</strong> {selectedOrder.customer?.name}</p>
                  <p><strong>Email:</strong> {selectedOrder.customer?.email}</p>
                  <p><strong>Phone:</strong> {selectedOrder.customer?.phone}</p>
                </div>

                <div className="p-4 rounded-2xl border border-stone-200/80">
                  <h4 className="font-semibold text-stone-900 uppercase tracking-wider text-[11px] mb-2">Destination Address</h4>
                  <p>{selectedOrder.shippingAddress?.street || selectedOrder.customer?.street}</p>
                  <p>{selectedOrder.shippingAddress?.city || selectedOrder.customer?.city}, {selectedOrder.shippingAddress?.state || selectedOrder.customer?.state} {selectedOrder.shippingAddress?.zip || selectedOrder.customer?.postalCode}</p>
                  <p>{selectedOrder.shippingAddress?.country || selectedOrder.customer?.country}</p>
                </div>
              </div>

              {/* Items List */}
              <div className="border border-stone-200/80 rounded-2xl p-4">
                <h4 className="font-semibold text-stone-900 uppercase tracking-wider text-[11px] mb-3">Order Items ({selectedOrder.items?.length})</h4>
                <div className="space-y-3 divide-y divide-stone-100">
                  {selectedOrder.items?.map((it, i) => (
                    <div key={i} className="pt-2 first:pt-0 flex items-center justify-between">
                      <div className="flex items-center space-x-3">
                        {it.image && (
                          <img src={it.image} alt={it.name} className="w-10 h-10 rounded-lg object-cover bg-stone-100" />
                        )}
                        <div>
                          <div className="font-medium text-stone-900">{it.name}</div>
                          <div className="text-[10px] font-mono text-stone-400">SKU: {it.sku} {it.vid ? `• VID: ${it.vid}` : ''}</div>
                        </div>
                      </div>
                      <div className="text-right">
                        <div className="font-semibold text-stone-900">${(it.price * it.quantity).toFixed(2)}</div>
                        <div className="text-[10px] text-stone-400">Qty: {it.quantity}</div>
                      </div>
                    </div>
                  ))}
                </div>
              </div>

              {/* Financial summary */}
              <div className="p-4 bg-stone-50 rounded-2xl space-y-1.5">
                <div className="flex justify-between">
                  <span>Subtotal</span>
                  <span>${selectedOrder.subtotal?.toFixed(2)}</span>
                </div>
                {(selectedOrder.couponCode || selectedOrder.discountAmount > 0) && (
                  <div className="flex justify-between text-emerald-700 font-semibold">
                    <span>Discount Code ({selectedOrder.couponCode || 'Voucher'})</span>
                    <span>-${Number(selectedOrder.discountAmount || 0).toFixed(2)}</span>
                  </div>
                )}
                <div className="flex justify-between">
                  <span>Shipping</span>
                  <span>{selectedOrder.shippingTotal === 0 || selectedOrder.shipping === 0 ? 'Free' : `$${(selectedOrder.shipping || selectedOrder.shippingTotal || 1).toFixed(2)}`}</span>
                </div>
                <div className="pt-2 border-t border-stone-200 flex justify-between font-serif font-bold text-base text-stone-950">
                  <span>Total Amount</span>
                  <span>${selectedOrder.total?.toFixed(2)} USD</span>
                </div>
                <div className="pt-3 mt-2 border-t border-stone-200/80 flex items-center gap-2">
                  <input
                    type="text"
                    value={manualCouponInput}
                    onChange={(e) => setManualCouponInput(e.target.value.toUpperCase())}
                    placeholder={selectedOrder.couponCode ? `Current: ${selectedOrder.couponCode}` : 'Assign Team / Discount Code (e.g. ALI100)'}
                    className="flex-1 px-3 py-1.5 text-[11px] bg-white border border-stone-200 rounded-xl font-mono uppercase focus:outline-none focus:border-stone-900"
                  />
                  <button
                    type="button"
                    disabled={savingCoupon}
                    onClick={async () => {
                      setSavingCoupon(true);
                      try {
                        const r = await fetch('/api/orders', {
                          method: 'PATCH',
                          headers: { 'Content-Type': 'application/json', ...adminPassHeaders() },
                          body: JSON.stringify({ id: selectedOrder.id, couponCode: manualCouponInput.trim() }),
                        });
                        const d = await r.json().catch(() => ({}));
                        if (d.success) {
                          await refreshOrders();
                          const updated = (d.orders || []).find((o) => o.id === selectedOrder.id);
                          if (updated) setSelectedOrder(updated);
                          setManualCouponInput('');
                          setNotification({ type: 'success', message: `Discount code updated on Order ${selectedOrder.id}.` });
                        }
                      } finally {
                        setSavingCoupon(false);
                      }
                    }}
                    className="px-3 py-1.5 rounded-xl bg-stone-900 hover:bg-black text-white text-[11px] font-semibold cursor-pointer disabled:opacity-50"
                  >
                    {savingCoupon ? 'Saving...' : 'Save Code'}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      )}
      </>)}
    </AdminLayout>
  );
};

export default AdminOrders;
