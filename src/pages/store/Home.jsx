// src/pages/store/Home.jsx
import React, { useState, useEffect } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { HeroBanner } from '../../components/HeroBanner';
import { CategoryPills } from '../../components/CategoryPills'; // kept for collection counts
import { ProductCard } from '../../components/ProductCard';
import { fetchStoreProducts, fetchCollections } from '../../services/api';
import {
  Sparkles,
  Search,
  ArrowRight,
  Star,
  Quote,
  ShieldCheck,
  Truck,
  CheckCircle2,
  X,
} from 'lucide-react';

const HAIR_FALLBACK_POOL = [
  '/images/collections/human-hair.jpg',
  '/images/collections/straight-hair.jpg',
  '/images/collections/curly-hair.jpg',
  '/images/collections/hair-bundles.jpg',
  '/images/collections/short-hair.jpg',
];

// Smart collection image matcher:
// 1. Custom uploaded collection image
// 2. Product image inside this collection (inspired by its own products, avoiding duplicates)
// 3. Dedicated luxury studio hair/fashion photo matched to collection name/slug (never repeating)
export function getCollectionImage(col, products = [], idx = 0, usedImages = null) {
  if (col?.image && col.image.trim() !== '') return col.image;
  if (col?.bannerImage && col.bannerImage.trim() !== '') return col.bannerImage;

  const pickUnique = (url) => {
    if (!usedImages) return url;
    if (!usedImages.has(url)) {
      usedImages.add(url);
      return url;
    }
    const alt = HAIR_FALLBACK_POOL.find((u) => !usedImages.has(u));
    if (alt) {
      usedImages.add(alt);
      return alt;
    }
    return url;
  };

  // Match from products inside this collection so the card reflects its actual products
  if (Array.isArray(products) && products.length > 0) {
    const cSlug = (col?.slug || '').trim().toLowerCase();
    const cId = (col?.id || '').trim().toLowerCase();
    const cName = (col?.name || '').trim().toLowerCase();
    const matchingProds = products.filter((p) => {
      const pCol = (p.collectionSlug || '').trim().toLowerCase();
      if (!pCol) return false;
      return (pCol === cSlug || pCol === cId || pCol === cName) && Array.isArray(p.images) && p.images[0];
    });
    const unusedProd = matchingProds.find((p) => !usedImages || !usedImages.has(p.images[0]));
    if (unusedProd) {
      if (usedImages) usedImages.add(unusedProd.images[0]);
      return unusedProd.images[0];
    }
    if (matchingProds[0]) {
      return matchingProds[0].images[0];
    }
  }

  const key = `${col?.slug || ''} ${col?.name || ''}`.toLowerCase();

  // Specific hair types — each mapped to its own distinct luxury studio photo
  if (key.includes('straight')) {
    return pickUnique('/images/collections/straight-hair.jpg');
  }
  if (key.includes('curly') || key.includes('curl') || key.includes('wave') || key.includes('wavy')) {
    return pickUnique('/images/collections/curly-hair.jpg');
  }
  if (key.includes('bundle') || key.includes('extension') || key.includes('weave') || key.includes('weft')) {
    return pickUnique('/images/collections/hair-bundles.jpg');
  }
  if (key.includes('bobo') || key.includes('bob') || key.includes('short') || key.includes('shot') || key.includes('pixie')) {
    return pickUnique('/images/collections/short-hair.jpg');
  }
  if (key.includes('frontal') || key.includes('closure') || key.includes('hd lace') || key.includes('13x') || key.includes('lace') || key.includes('human') || key.includes('virgin') || key.includes('raw') || key.includes('remy') || key.includes('long') || key.includes('bang')) {
    return pickUnique('/images/collections/human-hair.jpg');
  }
  if (key.includes('jewel') || key.includes('ring') || key.includes('chain') || key.includes('neck') || key.includes('diamond')) {
    return pickUnique('https://images.unsplash.com/photo-1599643478518-a784e5dc4c8f?auto=format&fit=crop&w=800&q=80');
  }
  if (key.includes('watch') || key.includes('horology') || key.includes('time')) {
    return pickUnique('https://images.unsplash.com/photo-1524805444758-089113d48a6d?auto=format&fit=crop&w=800&q=80');
  }
  if (key.includes('dress') || key.includes('couture') || key.includes('gown')) {
    return pickUnique('https://images.unsplash.com/photo-1515372039744-b8f02a3ae446?auto=format&fit=crop&w=800&q=80');
  }
  if (key.includes('leather') || key.includes('bag') || key.includes('handbag') || key.includes('tote') || key.includes('accessor')) {
    return pickUnique('https://images.unsplash.com/photo-1584917865442-de89df76afd3?auto=format&fit=crop&w=800&q=80');
  }
  if (key.includes('winter') || key.includes('coat') || key.includes('jacket') || key.includes('cashmere')) {
    return pickUnique('https://images.unsplash.com/photo-1539571696357-5a69c17a67c6?auto=format&fit=crop&w=800&q=80');
  }
  if (key.includes('gym') || key.includes('active') || key.includes('fitness') || key.includes('sport')) {
    return pickUnique('https://images.unsplash.com/photo-1518611012118-696072aa579a?auto=format&fit=crop&w=800&q=80');
  }
  return pickUnique(HAIR_FALLBACK_POOL[idx % HAIR_FALLBACK_POOL.length]);
}

const DEFAULT_COLLECTIONS = [
  {
    slug: 'human-hair-wigs',
    name: 'Human Hair Wigs',
    description: 'Raw Human Hair & HD Lace Wigs — 100% unprocessed, glueless wear & go.',
    image: 'https://images.unsplash.com/photo-1595476108010-b4d1f102b1b1?auto=format&fit=crop&w=800&q=80',
  },
  {
    slug: 'curly-wigs',
    name: 'Curly Wigs',
    description: 'Couture Curly & Deep Wave Wigs — bouncy curls, invisible HD lace.',
    image: 'https://images.unsplash.com/photo-1560869713-7d0a29430803?auto=format&fit=crop&w=800&q=80',
  },
  {
    slug: 'dresses',
    name: 'Dresses',
    description: 'Atelier Dresses & Evening Couture — from casual chic to full glamour.',
    image: 'https://images.unsplash.com/photo-1515372039744-b8f02a3ae446?auto=format&fit=crop&w=800&q=80',
  },
  {
    slug: 'bags',
    name: 'Bags',
    description: 'Designer Handbags & Leather Goods — structured luxury for every occasion.',
    image: 'https://images.unsplash.com/photo-1584917865442-de89df76afd3?auto=format&fit=crop&w=800&q=80',
  },
  {
    slug: 'winter-wear',
    name: 'Winter Wear',
    description: 'Winter Cashmere & Luxury Coats — warmth wrapped in couture.',
    image: 'https://images.unsplash.com/photo-1539571696357-5a69c17a67c6?auto=format&fit=crop&w=800&q=80',
  },
  {
    slug: 'jewelry',
    name: 'Jewelry',
    description: 'Fine Jewelry, Chains & Diamonds — pure gold accents and radiant pendants.',
    image: 'https://images.unsplash.com/photo-1599643478518-a784e5dc4c8f?auto=format&fit=crop&w=800&q=80',
  },
  {
    slug: 'gym-wear',
    name: 'Gym Wear',
    description: 'Atelier Active & Luxury Gym Wear — performance meets premium fabric.',
    image: 'https://images.unsplash.com/photo-1518611012118-696072aa579a?auto=format&fit=crop&w=800&q=80',
  },
  {
    slug: 'watches',
    name: 'Watches',
    description: 'Horology & Precision Watches — timeless movements, sapphire crystal.',
    image: 'https://images.unsplash.com/photo-1524805444758-089113d48a6d?auto=format&fit=crop&w=800&q=80',
  },
];

const HAIR_PROMISES = [
  {
    title: '100% Virgin Human Hair',
    subtitle: 'Unprocessed & Tangle-Free',
    description: 'Soft, full-cuticle strands that wash cleanly, hold curls, and handle heat styling effortlessly.',
  },
  {
    title: 'Invisible HD Lace',
    subtitle: 'Pre-Plucked Natural Hairline',
    description: 'Ultra-thin transparent lace designed to melt seamlessly into every skin tone with minimal effort.',
  },
  {
    title: 'Glueless Comfort Cap',
    subtitle: 'Breathable Wear & Go',
    description: 'Adjustable elastic bands and hidden drawstring fit keep your wig secure all day without adhesive.',
  },
  {
    title: 'Insured Express Dispatch',
    subtitle: 'Trackable Worldwide Delivery',
    description: 'Every order is quality-checked before dispatch with real-time tracking from our fulfillment center.',
  },
];

export const Home = () => {
  const navigate = useNavigate();
  const [allListedProducts, setAllListedProducts] = useState([]);
  const [products, setProducts] = useState([]);
  const [collections, setCollections] = useState([]);
  const [loading, setLoading] = useState(true);
  const [catalogError, setCatalogError] = useState('');
  const [activeCategory, setActiveCategory] = useState('All');
  const [searchQuery, setSearchQuery] = useState('');
  const [sortBy, setSortBy] = useState('popular');
  const [visibleCount, setVisibleCount] = useState(12);

  useEffect(() => {
    let isMounted = true;
    setLoading(true);
    setCatalogError('');
    // Product fetch runs the one-time catalog migration. Fetch saved collection
    // names after it so the initial homepage never flashes generated labels.
    Promise.allSettled([fetchStoreProducts()])
      .then(async ([productResult]) => {
        const [collectionResult] = await Promise.allSettled([fetchCollections()]);
        return { productResult, collectionResult };
      })
      .then(({ collectionResult, productResult }) => {
        if (!isMounted) return;
        setCollections(collectionResult.status === 'fulfilled' ? collectionResult.value || [] : []);
        if (productResult.status === 'fulfilled' && Array.isArray(productResult.value?.data)) {
          setAllListedProducts(productResult.value.data);
          setProducts(productResult.value.data);
        } else if (productResult.status === 'rejected') {
          console.error('Failed to load products', productResult.reason);
          setCatalogError(productResult.reason?.message || 'Could not load products from the catalog.');
        }
      })
      .finally(() => { if (isMounted) setLoading(false); });
    return () => { isMounted = false; };
  }, []);

  // Showcase products for top auto-moving belt: pick diverse featured products across collections
  const marqueeProducts = React.useMemo(() => {
    if (!Array.isArray(allListedProducts) || allListedProducts.length === 0) return [];
    const picked = [];
    const seenCols = new Set();
    // First pass: 1 product per collection for variety
    for (const p of allListedProducts) {
      const slug = (p.collectionSlug || '').trim().toLowerCase();
      if (!seenCols.has(slug) && p.images?.[0]) {
        seenCols.add(slug);
        picked.push(p);
      }
      if (picked.length >= 14) break;
    }
    // Second pass: fill up to 24 if fewer than 24 collections
    if (picked.length < 24) {
      const pickedIds = new Set(picked.map((x) => x.id));
      for (const p of allListedProducts) {
        if (!pickedIds.has(p.id) && p.images?.[0]) {
          picked.push(p);
          pickedIds.add(p.id);
        }
        if (picked.length >= 24) break;
      }
    }
    return picked;
  }, [allListedProducts]);

  const marqueeIdSet = React.useMemo(() => new Set(marqueeProducts.map((p) => p.id)), [marqueeProducts]);

  useEffect(() => {
    const cat = activeCategory.trim().toLowerCase();
    const q = searchQuery.trim().toLowerCase();
    const filtered = allListedProducts.filter((p) => {
      // Do not repeat top marquee products in the All catalog grid below collections
      if ((!cat || cat === 'all') && !q && marqueeIdSet.has(p.id)) {
        return false;
      }
      if (cat && cat !== 'all') {
        const pCol = (p.collectionSlug || '').trim().toLowerCase();
        const pCat = (p.category || '').trim().toLowerCase();
        if (pCol !== cat && pCat !== cat) return false;
      }
      if (q) {
        const hay = `${p.name || ''} ${p.category || ''} ${p.collectionSlug || ''} ${p.sku || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });
    setProducts(filtered);
    setVisibleCount(8);
  }, [activeCategory, searchQuery, allListedProducts, marqueeIdSet]);

  // Accurate counts across all collections
  const collectionCounts = React.useMemo(() => {
    const counts = { All: allListedProducts.length };
    allListedProducts.forEach((p) => {
      const slug = (p.collectionSlug || '').toLowerCase();
      if (slug) {
        counts[slug] = (counts[slug] || 0) + 1;
      }
    });
    return counts;
  }, [allListedProducts]);

  // Top marquee already defined above; keep handleSelectCollectionCard below

  const handleSelectCollectionCard = (slug) => {
    if (slug && slug !== 'All') {
      navigate(`/collection/${slug}`);
    } else {
      setActiveCategory('All');
      const catalogElement = document.getElementById('catalog');
      if (catalogElement) {
        catalogElement.scrollIntoView({ behavior: 'smooth' });
      }
    }
  };

  const sortedProducts = [...products].sort((a, b) => {
    if (sortBy === 'price-asc') return a.price - b.price;
    if (sortBy === 'price-desc') return b.price - a.price;
    return (b.reviewsCount || 0) - (a.reviewsCount || 0);
  });

  // Display ALL collections created by admin (not capped at 4!)
  const displayCollections = React.useMemo(() => {
    // Build the storefront collection cards only from saved admin collections and
    // collections actually assigned to listed products. Avoid demo categories.
    const bySlug = new Map();
    collections.forEach((collection) => {
      const slug = (collection.slug || collection.id || '').toLowerCase();
      if (slug) bySlug.set(slug, { ...bySlug.get(slug), ...collection });
    });
    allListedProducts.forEach((product) => {
      const slug = String(product.collectionSlug || '').trim().toLowerCase();
      if (!slug || bySlug.has(slug)) return;
      const name = slug.replace(/-/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
      bySlug.set(slug, { id: `col-${slug}`, slug, name, description: '', image: '' });
    });
    return [...bySlug.values()];
  }, [collections, allListedProducts]);
  const activeCollectionObj = displayCollections.find(
    (c) => (c.slug || '').toLowerCase() === activeCategory.toLowerCase()
  );

  return (
    <div className="min-h-screen bg-[#faf8f5]">
      {/* 1. 3D & Video Hero Banner */}
      <HeroBanner />

      {/* 2. Auto-Moving Signature Products Carousel (First Showcase Section) */}
      {marqueeProducts.length > 0 && (
        <section className="py-14 sm:py-18 border-b border-stone-200/80 overflow-hidden bg-white/60">
          <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mb-8 flex flex-col sm:flex-row sm:items-end justify-between gap-4">
            <div>
              <div className="flex items-center space-x-2 text-amber-700 text-xs font-semibold uppercase tracking-widest mb-1.5">
                <Sparkles className="w-3.5 h-3.5" />
                <span>Signature Arrivals</span>
              </div>
              <h2 className="font-serif text-2xl sm:text-3xl text-stone-900 tracking-tight">
                Trending Atelier Highlights
              </h2>
            </div>
            <p className="text-xs text-stone-500">
              Hover to pause · Scroll or tap any item to order directly
            </p>
          </div>

          <div className="w-full overflow-x-auto no-scrollbar py-2">
            <div className={marqueeProducts.length >= 3 ? 'animate-marquee flex gap-6 px-4' : 'max-w-7xl mx-auto px-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6'}>
              {(marqueeProducts.length >= 3 ? [...marqueeProducts, ...marqueeProducts] : marqueeProducts).map((prod, index) => {
                const img = (prod.images && prod.images[0]) || '';
                return (
                  <Link
                    key={`${prod.id}-${index}`}
                    to={`/product/${prod.id}`}
                    className="group w-64 sm:w-72 shrink-0 bg-white border border-stone-200/80 rounded-3xl overflow-hidden hover-3d-card hover:border-amber-300/80 flex flex-col"
                  >
                    <div className="relative aspect-square bg-stone-100 overflow-hidden">
                      {img && (
                        <img
                          src={img}
                          alt={prod.name}
                          className="w-full h-full object-cover transition-transform duration-700 group-hover:scale-110"
                        />
                      )}
                      <div className="absolute inset-0 bg-gradient-to-t from-stone-950/50 via-transparent to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300" />
                      <div className="absolute bottom-3 inset-x-3 opacity-0 translate-y-2 group-hover:opacity-100 group-hover:translate-y-0 transition-all duration-300">
                        <span className="block w-full py-2 bg-stone-950/95 text-white text-[10px] font-bold uppercase tracking-widest text-center rounded-xl">
                          Shop Now
                        </span>
                      </div>
                    </div>
                    <div className="p-4 flex flex-col flex-1 justify-between">
                      <div>
                        <span className="text-[9px] uppercase tracking-widest font-semibold text-amber-700">
                          {prod.collectionSlug || prod.category || 'Atelier'}
                        </span>
                        <h3 className="font-serif text-sm font-medium text-stone-900 line-clamp-1 mt-0.5 group-hover:text-amber-700 transition-colors">
                          {prod.name}
                        </h3>
                      </div>
                      <div className="mt-2.5 pt-2.5 border-t border-stone-100 flex items-center justify-between">
                        <span className="font-semibold text-stone-900 text-sm">
                          ${Number(prod.price || 0).toFixed(2)}
                        </span>
                        <span className="text-[10px] font-semibold text-stone-500 group-hover:text-stone-900 flex items-center">
                          Order <ArrowRight className="w-3 h-3 ml-1" />
                        </span>
                      </div>
                    </div>
                  </Link>
                );
              })}
            </div>
          </div>
        </section>
      )}

      {/* 3. Luvme-Style Shop By Category Strip */}
      <section className="bg-white border-b border-stone-200/80 py-12">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
          <div className="flex items-end justify-between mb-7">
            <div>
              <span className="text-[11px] font-bold uppercase tracking-widest text-amber-700">
                Shop By Style
              </span>
              <h2 className="font-serif text-2xl sm:text-3xl text-stone-900 mt-1">
                Explore Wig & Hair Collections
              </h2>
            </div>
            <a href="#catalog" className="text-xs font-semibold text-stone-600 hover:text-stone-900 flex items-center gap-1">
              <span>View All ({allListedProducts.length})</span>
              <ArrowRight className="w-3.5 h-3.5" />
            </a>
          </div>

          <div className="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 gap-4">
            {(() => {
              const usedImages = new Set();
              return displayCollections
                .filter((col) => (collectionCounts[col.slug?.toLowerCase()] ?? 0) > 0)
                .map((col, idx) => {
                  const img = getCollectionImage(col, allListedProducts, idx, usedImages);
                  const count = collectionCounts[col.slug?.toLowerCase()] ?? 0;
                  return (
                    <button
                      key={col.slug || col.id || idx}
                      type="button"
                      onClick={() => handleSelectCollectionCard(col.slug || col.name)}
                      className="group text-center flex flex-col items-center cursor-pointer"
                    >
                      <div className="w-full aspect-square rounded-2xl overflow-hidden bg-stone-100 border border-stone-200/80 group-hover:border-amber-400 transition-all shadow-xs">
                        <img
                          src={img}
                          alt={col.name}
                          loading="lazy"
                          decoding="async"
                          className="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105"
                        />
                      </div>
                      <h3 className="mt-2.5 text-xs sm:text-sm font-semibold text-stone-900 group-hover:text-amber-700 transition-colors line-clamp-1">
                        {col.name}
                      </h3>
                      <span className="text-[10px] text-stone-500">
                        {count > 0 ? `${count} styles` : 'Curated'}
                      </span>
                    </button>
                  );
                });
            })()}
          </div>
        </div>
      </section>

      {/* 4. Signature Catalog with Collection Tabs, Search & Load More */}
      <section id="catalog" className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14 sm:py-18 border-b border-stone-200">
        <div className="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-8">
          <div>
            <div className="flex items-center space-x-2 text-amber-700 text-xs font-semibold uppercase tracking-widest mb-1.5">
              <Sparkles className="w-3.5 h-3.5" />
              <span>Full Boutique Catalog</span>
            </div>
            <h2 className="font-serif text-3xl sm:text-4xl text-stone-900 tracking-tight">
              {activeCollectionObj ? activeCollectionObj.name : 'All Signature Hair & Wigs'}
            </h2>
          </div>

          <div className="flex flex-wrap items-center gap-3">
            <div className="relative flex-1 sm:w-64">
              <Search className="w-4 h-4 text-stone-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                placeholder="Search lace, length, texture..."
                className="w-full pl-9 pr-8 py-2.5 text-xs bg-white border border-stone-200 rounded-full focus:outline-none focus:border-stone-900"
              />
              {searchQuery && (
                <button
                  type="button"
                  onClick={() => setSearchQuery('')}
                  className="absolute right-3 top-1/2 -translate-y-1/2 text-stone-400 hover:text-stone-700"
                >
                  <X className="w-3.5 h-3.5" />
                </button>
              )}
            </div>

            <select
              value={sortBy}
              onChange={(e) => setSortBy(e.target.value)}
              className="px-4 py-2.5 text-xs bg-white border border-stone-200 rounded-full text-stone-700 font-medium focus:outline-none focus:border-stone-900 cursor-pointer"
            >
              <option value="popular">Sort: Featured</option>
              <option value="price-asc">Price: Low to High</option>
              <option value="price-desc">Price: High to Low</option>
            </select>
          </div>
        </div>

        {/* Collection Filter Pills */}
        <div className="flex items-center gap-2 overflow-x-auto no-scrollbar pb-4 mb-6">
          <button
            type="button"
            onClick={() => setActiveCategory('All')}
            className={`shrink-0 px-4 py-2 rounded-full text-xs font-semibold transition-all cursor-pointer ${
              activeCategory === 'All'
                ? 'bg-stone-900 text-white shadow-xs'
                : 'bg-white border border-stone-200 text-stone-600 hover:border-stone-400'
            }`}
          >
            All ({allListedProducts.length})
          </button>
          {displayCollections.map((col) => {
            const slug = col.slug || col.name;
            const count = collectionCounts[(col.slug || '').toLowerCase()] ?? 0;
            if (count === 0) return null;
            const isActive = activeCategory.toLowerCase() === slug.toLowerCase();
            return (
              <button
                key={slug}
                type="button"
                onClick={() => setActiveCategory(slug)}
                className={`shrink-0 px-4 py-2 rounded-full text-xs font-semibold transition-all cursor-pointer ${
                  isActive
                    ? 'bg-stone-900 text-white shadow-xs'
                    : 'bg-white border border-stone-200 text-stone-600 hover:border-stone-400'
                }`}
              >
                {col.name} ({count})
              </button>
            );
          })}
        </div>

        {catalogError && (
          <div className="mb-6 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs">
            {catalogError}
          </div>
        )}

        {loading ? (
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
            {[...Array(8)].map((_, i) => (
              <div key={i} className="bg-white border border-stone-200 rounded-3xl p-4 animate-pulse">
                <div className="aspect-square bg-stone-100 rounded-2xl mb-4" />
                <div className="h-4 bg-stone-100 rounded w-3/4 mb-2" />
                <div className="h-4 bg-stone-100 rounded w-1/3" />
              </div>
            ))}
          </div>
        ) : sortedProducts.length === 0 ? (
          <div className="text-center py-16 bg-white rounded-3xl border border-stone-200">
            <p className="text-sm text-stone-500 mb-4">No matching styles found for your filter.</p>
            <button
              type="button"
              onClick={() => { setActiveCategory('All'); setSearchQuery(''); }}
              className="px-6 py-2.5 rounded-full bg-stone-900 text-white text-xs font-semibold uppercase tracking-wider cursor-pointer"
            >
              Reset Filters
            </button>
          </div>
        ) : (
          <>
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
              {sortedProducts.slice(0, visibleCount).map((prod) => (
                <ProductCard key={prod.id} product={prod} />
              ))}
            </div>

            {visibleCount < sortedProducts.length && (
              <div className="mt-10 text-center">
                <button
                  type="button"
                  onClick={() => setVisibleCount((c) => c + 12)}
                  className="px-8 py-3.5 rounded-full bg-stone-900 hover:bg-black text-white text-xs font-semibold uppercase tracking-widest transition-all shadow-sm cursor-pointer"
                >
                  Load More Styles ({sortedProducts.length - visibleCount} remaining)
                </button>
              </div>
            )}
          </>
        )}
      </section>

      {/* 5. Hair Quality & Comfort Promise (No external reviews) */}
      <section className="bg-white py-16 border-b border-stone-200">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
          <div className="text-center max-w-2xl mx-auto mb-12">
            <span className="text-xs font-semibold uppercase tracking-widest text-amber-700">
              Our Quality Standard
            </span>
            <h2 className="font-serif text-3xl sm:text-4xl text-stone-900 tracking-tight mt-1.5">
              Crafted for Natural Everyday Wear
            </h2>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
            {HAIR_PROMISES.map((item, i) => (
              <div
                key={i}
                className="bg-[#faf8f5] border border-stone-200/80 rounded-3xl p-6 flex flex-col justify-between hover-3d-card"
              >
                <div className="space-y-2.5">
                  <div className="w-9 h-9 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center">
                    <CheckCircle2 className="w-4 h-4" />
                  </div>
                  <div className="text-[11px] font-bold uppercase tracking-wider text-amber-700">
                    {item.subtitle}
                  </div>
                  <h3 className="font-serif text-lg text-stone-900">{item.title}</h3>
                  <p className="text-stone-600 text-xs leading-relaxed">
                    {item.description}
                  </p>
                </div>
              </div>
            ))}
          </div>
        </div>
      </section>

      {/* 6. Brand Craftsmanship & Atelier Standards Spotlight */}
      <section className="bg-stone-900 text-white py-20 lg:py-28 overflow-hidden relative">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-12 lg:gap-16 items-center">
            <div className="space-y-6">
              <span className="text-amber-400 text-xs font-semibold uppercase tracking-widest flex items-center space-x-2">
                <Sparkles className="w-3.5 h-3.5" />
                <span>Atelier Standards</span>
              </span>
              <h2 className="font-serif text-3xl sm:text-5xl font-normal leading-tight text-white">
                Bespoke Curation. <br />
                <span className="italic text-stone-400">Direct global insured dispatch.</span>
              </h2>
              <p className="text-stone-300 text-xs sm:text-sm leading-relaxed font-light">
                Each piece in our catalog is rigorously verified for material purity, mechanical precision, and enduring elegance.
              </p>
              <div className="grid grid-cols-2 gap-6 pt-4 border-t border-stone-800 text-xs">
                <div>
                  <h4 className="font-semibold text-white uppercase tracking-wider">Direct Origin</h4>
                  <p className="text-stone-400 mt-1">Dispatched directly from origin master ateliers with trackable transit.</p>
                </div>
                <div>
                  <h4 className="font-semibold text-white uppercase tracking-wider">Secure Settlement</h4>
                  <p className="text-stone-400 mt-1">Encrypted 256-bit payment authorization with instant confirmation.</p>
                </div>
              </div>
            </div>

            <div className="rounded-3xl border border-stone-700 bg-stone-800/60 p-8 sm:p-12 space-y-4 hover-3d-card">
              <p className="text-xs uppercase tracking-widest text-amber-400 font-bold">Client Assurance</p>
              <p className="font-serif text-2xl text-white">Worldwide express courier shipping with dedicated concierge support.</p>
              <div className="pt-4 flex items-center space-x-6 text-xs text-stone-400">
                <div className="flex items-center space-x-2">
                  <Truck className="w-4 h-4 text-amber-400" />
                  <span>Doorstep Courier</span>
                </div>
                <div className="flex items-center space-x-2">
                  <ShieldCheck className="w-4 h-4 text-emerald-400" />
                  <span>Full Transit Insurance</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>
    </div>
  );
};

export default Home;
