import React, { useMemo, useState } from 'react';
import { Apple, ArrowRight, Check, ChevronDown, Coffee, Heart, MapPin, Menu, Milk, Minus, Package, Plus, Search, ShieldCheck, ShoppingBasket, ShoppingCart, Sparkles, Star, Truck, UserRound, WashingMachine, X } from 'lucide-react';
import './daily-needs.css';

export type StoreProduct = {
  id: string;
  name: string;
  category: string;
  size: string;
  rating: number;
  price: number;
  mrp: number;
  image: number;
};

export const sampleProducts: StoreProduct[] = [
  { id: 'atta', name: 'Aashirvaad Atta 5kg', category: 'Staples', size: '5kg / 10kg', rating: 4.2, price: 249, mrp: 290, image: 0 },
  { id: 'tea', name: 'Tata Tea Premium 1kg', category: 'Snacks & Beverages', size: '1kg pack', rating: 4.5, price: 185, mrp: 225, image: 1 },
  { id: 'butter', name: 'Amul Butter 500g', category: 'Dairy & Breakfast', size: '500g pack', rating: 4.7, price: 260, mrp: 285, image: 2 },
  { id: 'noodles', name: 'Maggi Noodles', category: 'Snacks & Beverages', size: 'Pack of 12', rating: 4.3, price: 140, mrp: 168, image: 3 },
  { id: 'dal', name: 'Toor Dal Premium', category: 'Staples', size: '1kg pack', rating: 4.4, price: 129, mrp: 159, image: 4 },
  { id: 'rice', name: 'Basmati Rice', category: 'Staples', size: '5kg bag', rating: 4.6, price: 399, mrp: 459, image: 5 },
  { id: 'oil', name: 'Sunflower Cooking Oil', category: 'Staples', size: '2L bottle', rating: 4.3, price: 325, mrp: 365, image: 6 },
  { id: 'apples', name: 'Fresh Red Apples', category: 'Fruits & Vegetables', size: '1kg bag', rating: 4.6, price: 149, mrp: 179, image: 7 },
  { id: 'milk', name: 'Fresh Toned Milk', category: 'Dairy & Breakfast', size: '1L carton', rating: 4.4, price: 68, mrp: 72, image: 8 },
  { id: 'biscuits', name: 'Classic Tea Biscuits', category: 'Snacks & Beverages', size: '400g pack', rating: 4.1, price: 45, mrp: 55, image: 9 },
  { id: 'detergent', name: 'Liquid Detergent', category: 'Household Supplies', size: '1L bottle', rating: 4.2, price: 215, mrp: 249, image: 10 },
  { id: 'soap', name: 'Gentle Bath Soap', category: 'Personal Care', size: 'Pack of 3', rating: 4.3, price: 65, mrp: 79, image: 11 },
];

const categories = [
  { name: 'Staples', subtitle: 'Grains, Flour, Oil', icon: Package, tone: 'peach' },
  { name: 'Dairy & Breakfast', subtitle: 'Milk, Eggs, Bread', icon: Milk, tone: 'sky' },
  { name: 'Fruits & Vegetables', subtitle: 'Fresh Produce', icon: Apple, tone: 'mint' },
  { name: 'Snacks & Beverages', subtitle: 'Tea, Snacks', icon: Coffee, tone: 'apricot' },
  { name: 'Household Supplies', subtitle: 'Home Essentials', icon: WashingMachine, tone: 'blue' },
  { name: 'Personal Care', subtitle: 'Daily Care', icon: Sparkles, tone: 'pink' },
];

const rupees = (value: number) => '₹' + value.toFixed(2);

function ProductPhoto({ image, name }: { image: number; name: string }) {
  const extra = image >= 8;
  const col = extra ? image - 8 : image % 4;
  const row = extra ? 0 : Math.floor(image / 4);
  return <div role="img" aria-label={name} className="dnm-product-photo" style={{
    backgroundImage: `url(/images/daily-needs/${extra ? 'products-extra.png' : 'products-grid.png'})`,
    backgroundSize: extra ? '400% 100%' : '400% 200%',
    backgroundPosition: `${col * 100 / 3}% ${row * 100}%`,
  }} />;
}

export default function DailyNeedsMart({ content, mobile = false }: { content: any; mobile?: boolean }) {
  const products: StoreProduct[] = content.storefront?.products?.length ? content.storefront.products : sampleProducts;
  const brand = content.websiteName || 'Daily Needs Mart';
  const location = content.storefront?.location || 'Andheri West, Mumbai';
  const sections = content.sections || [];
  const hero = sections.find((s: any) => s.type === 'hero')?.content || {};
  const categoryHeading = sections.find((s: any) => s.type === 'features')?.content?.heading || 'Shop by Category';
  const productHeading = sections.find((s: any) => s.type === 'products')?.content?.heading || 'Deals of the Day';
  const cta = sections.find((s: any) => s.type === 'cta')?.content || {};
  const [query, setQuery] = useState('');
  const [category, setCategory] = useState('All');
  const [cart, setCart] = useState<Record<string, number>>({ tea: 1, noodles: 1, oil: 1 });
  const [wishlist, setWishlist] = useState<string[]>([]);
  const [wishlistOnly, setWishlistOnly] = useState(false);
  const [drawer, setDrawer] = useState(false);
  const [checkout, setCheckout] = useState(false);
  const [placed, setPlaced] = useState(false);
  const [menuOpen, setMenuOpen] = useState(false);
  const [accountOpen, setAccountOpen] = useState(false);
  const [locationOpen, setLocationOpen] = useState(false);
  const [deliveryLocation, setDeliveryLocation] = useState(location);
  const [locationDraft, setLocationDraft] = useState(location);
  const [customer, setCustomer] = useState({ name: '', phone: '', address: '' });

  const visible = useMemo(() => products.filter(p =>
    (category === 'All' || p.category === category) && (!wishlistOnly || wishlist.includes(p.id)) &&
    (p.name.toLowerCase().includes(query.toLowerCase()) || p.category.toLowerCase().includes(query.toLowerCase()))
  ), [products, category, query, wishlistOnly, wishlist]);
  const count = products.reduce((sum, p) => sum + (cart[p.id] || 0), 0);
  const subtotal = products.reduce((sum, p) => sum + (cart[p.id] || 0) * p.price, 0);
  const delivery = subtotal >= 499 || subtotal === 0 ? 0 : 40;
  const change = (id: string, amount: number) => setCart(previous => {
    const next = { ...previous, [id]: Math.max(0, (previous[id] || 0) + amount) };
    if (!next[id]) delete next[id];
    return next;
  });
  const showDeals = (selected = 'All') => {
    setCategory(selected);
    setWishlistOnly(false);
    document.getElementById('dnm-deals')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  };
  const toggleWish = (id: string) => setWishlist(previous => previous.includes(id) ? previous.filter(x => x !== id) : [...previous, id]);
  const closeDrawer = () => { setDrawer(false); setCheckout(false); setPlaced(false); };

  return <div className={`dnm min-h-screen bg-[#F8FAF9] text-[#1E293B] ${mobile ? 'dnm-mobile' : ''}`}>
    <div className="dnm-promo"><Truck size={15} /> Fresh essentials delivered to your door <span>·</span> Free delivery on orders over ₹499</div>
    <header className="dnm-header">
      <div className="dnm-header-inner">
        <button className="dnm-brand" onClick={() => window.scrollTo({ top: 0, behavior: 'smooth' })} aria-label={brand + ' home'}>
          <span className="dnm-brand-icon"><ShoppingBasket size={27} strokeWidth={2.4} /></span>
          <span>{brand.split(' ').slice(0, -1).join(' ').toUpperCase()}<strong>{brand.split(' ').slice(-1)[0].toUpperCase()}</strong></span>
        </button>
        <div className="dnm-location-wrap">
          <button className="dnm-location" onClick={() => setLocationOpen(!locationOpen)} aria-expanded={locationOpen}><MapPin size={19} /><span><small>Delivering to:</small><strong>{deliveryLocation}</strong></span><ChevronDown size={14} /></button>
          {locationOpen && <form className="dnm-location-pop" onSubmit={e => { e.preventDefault(); if (locationDraft.trim()) setDeliveryLocation(locationDraft.trim()); setLocationOpen(false); }}><label>Delivery area<input value={locationDraft} onChange={e => setLocationDraft(e.target.value)} maxLength={80} /></label><button type="submit">Save location</button></form>}
        </div>
        <label className="dnm-search"><Search size={21} /><input aria-label="Search products" value={query} onChange={e => setQuery(e.target.value)} onFocus={() => { if (query) showDeals(category); }} placeholder="Search for Atta, Dal, Milk, etc..." />{query && <button onClick={() => setQuery('')} aria-label="Clear search" type="button"><X size={17} /></button>}</label>
        <div className="dnm-actions">
          <div className="dnm-account-wrap"><button className="dnm-icon-action" onClick={() => setAccountOpen(!accountOpen)} aria-expanded={accountOpen}><UserRound size={23} /><span>User Account</span></button>{accountOpen && <div className="dnm-account-pop"><strong>Welcome to {brand}</strong><p>This is a demo storefront. Your cart is ready to try.</p><button onClick={() => setAccountOpen(false)}>Continue shopping</button></div>}</div>
          <button className="dnm-icon-action" onClick={() => { setWishlistOnly(!wishlistOnly); setCategory('All'); document.getElementById('dnm-deals')?.scrollIntoView({ behavior: 'smooth' }); }} title={wishlist.length ? `${wishlist.length} saved item(s)` : 'Browse products'}><Heart size={23} fill={wishlist.length ? '#16A34A' : 'none'} /><span className="dnm-wishlist-label">Wishlist{wishlist.length ? ` (${wishlist.length})` : ''}</span></button>
          <button className="dnm-cart-trigger" onClick={() => { setDrawer(true); setCheckout(false); }} aria-label={`Open cart with ${count} items`}><span className="dnm-cart-icon"><ShoppingCart size={25} /><b>{count}</b></span><span><small>Shopping Cart</small><strong>{rupees(subtotal)}</strong></span></button>
          <button className="dnm-mobile-menu" onClick={() => setMenuOpen(!menuOpen)} aria-label="Toggle menu"><Menu size={24} /></button>
        </div>
      </div>
      {menuOpen && <div className="dnm-mobile-nav"><button onClick={() => { showDeals('All'); setMenuOpen(false); }}>All Products</button>{categories.map(c => <button key={c.name} onClick={() => { showDeals(c.name); setMenuOpen(false); }}>{c.name}</button>)}</div>}
    </header>
    <main className="dnm-main">
      <nav className="dnm-nav"><button onClick={() => showDeals('All')}>All Products</button>{categories.slice(0, 5).map(c => <button key={c.name} onClick={() => showDeals(c.name)}>{c.name}</button>)}<span>Everyday essentials, closer to home</span></nav>
      <section className="dnm-hero" id="dnm-hero">
        <div className="dnm-hero-copy"><span className="dnm-eyebrow"><span /> Your neighborhood grocery store</span><h1><em>{hero.heading?.split(' | ')[0] || 'FRESH & FAST'}</em><br />{hero.heading?.split(' | ')[1] || 'DAILY ESSENTIALS'}</h1><p>{hero.description || 'Everything for every day, all in one place.'}</p><button onClick={() => showDeals('All')} className="dnm-hero-cta">SHOP NOW <ArrowRight size={19} /></button><div className="dnm-delivery-note"><Truck size={18} /> Free Delivery on orders over <strong>₹499</strong></div></div>
        <div className="dnm-hero-visual"><div className="dnm-hero-wave" /><img src="/images/daily-needs/hero-produce.png" alt="Fresh vegetables, fruit and bowls of pulses" /></div>
      </section>
      <div className="dnm-trust"><span><Truck size={20} /> Fast neighborhood delivery</span><span><ShieldCheck size={20} /> Carefully selected essentials</span><span><ShoppingBasket size={20} /> Simple everyday shopping</span></div>
      <section className="dnm-section" id="dnm-categories"><div className="dnm-section-heading"><div><span>EVERYTHING YOU NEED</span><h2>{categoryHeading}</h2></div><button onClick={() => showDeals('All')}>View all products <ArrowRight size={18} /></button></div><div className="dnm-category-grid">{categories.map(c => { const Icon = c.icon; return <button key={c.name} className={`dnm-category ${category === c.name ? 'active' : ''}`} onClick={() => showDeals(c.name)}><span className={`dnm-category-icon ${c.tone}`}><Icon size={35} strokeWidth={1.8} /></span><strong>{c.name}</strong><small>({c.subtitle})</small></button>; })}</div></section>
      <section className="dnm-section dnm-deals" id="dnm-deals"><div className="dnm-section-heading"><div><span>HANDPICKED FOR YOUR HOME</span><h2>{wishlistOnly ? 'My Wishlist' : category === 'All' ? productHeading : category}</h2></div><div className="dnm-result-tools"><span>{visible.length} products</span>{(category !== 'All' || wishlistOnly) && <button onClick={() => { setCategory('All'); setWishlistOnly(false); }}>Clear filter <X size={15} /></button>}</div></div><div className="dnm-filter-row"><button className={category === 'All' ? 'active' : ''} onClick={() => setCategory('All')}>All</button>{categories.map(c => <button className={category === c.name ? 'active' : ''} key={c.name} onClick={() => setCategory(c.name)}>{c.name}</button>)}</div>{visible.length ? <div className="dnm-product-grid">{visible.map(p => <article className="dnm-product-card" key={p.id}><div className="dnm-product-image-wrap"><ProductPhoto image={p.image} name={p.name} /><button className={`dnm-wish ${wishlist.includes(p.id) ? 'active' : ''}`} onClick={() => toggleWish(p.id)} aria-label={wishlist.includes(p.id) ? 'Remove from wishlist' : 'Add to wishlist'}><Heart size={18} fill={wishlist.includes(p.id) ? '#16A34A' : 'none'} /></button>{p.mrp > p.price && <span className="dnm-sale">SAVE {Math.round((1 - p.price / p.mrp) * 100)}%</span>}</div><div className="dnm-product-info"><small className="dnm-product-category">{p.category}</small><h3>{p.name}</h3><p className="dnm-pack">{p.size}</p><div className="dnm-rating"><Star size={15} fill="#EAB308" stroke="#EAB308" /><strong>{p.rating.toFixed(1)}</strong><span>customer favorite</span></div><div className="dnm-price"><strong>{rupees(p.price)}</strong><span>M.R.P. <s>{rupees(p.mrp)}</s></span></div>{cart[p.id] ? <div className="dnm-quantity"><button onClick={() => change(p.id, -1)} aria-label={`Remove one ${p.name}`}><Minus size={18} /></button><strong>{cart[p.id]}</strong><button onClick={() => change(p.id, 1)} aria-label={`Add one ${p.name}`}><Plus size={18} /></button></div> : <button className="dnm-add" onClick={() => change(p.id, 1)}>ADD TO CART <Plus size={18} /></button>}</div></article>)}</div> : <div className="dnm-empty"><Search size={32} /><h3>No products found</h3><p>Try a different search or category.</p><button onClick={() => { setQuery(''); setCategory('All'); }}>View all products</button></div>}</section>
      <section className="dnm-bottom-cta"><div><span>GOOD THINGS, CLOSE TO HOME</span><h2>{cta.heading || 'Daily essentials, made easy.'}</h2><p>{cta.description || 'Browse your favorites and try the cart with sample products and prices.'}</p></div><button onClick={() => showDeals('All')}>CONTINUE SHOPPING <ArrowRight size={18} /></button></section>
    </main>
    <footer className="dnm-footer"><div><ShoppingBasket size={25} /><strong>{brand}</strong><span>Everyday essentials, closer to home.</span></div><small>Demo storefront · Sample products and prices · No orders or payments are processed</small></footer>
    {drawer && <div className="dnm-drawer-backdrop" onMouseDown={e => { if (e.target === e.currentTarget) closeDrawer(); }}><aside className="dnm-drawer" role="dialog" aria-modal="true" aria-label={checkout ? 'Demo checkout' : 'Shopping cart'}><div className="dnm-drawer-head"><div><small>{checkout ? 'ONE LAST STEP' : 'YOUR BASKET'}</small><h2>{placed ? 'Order preview ready' : checkout ? 'Demo checkout' : 'Shopping Cart'} {(!checkout && !placed) && <span>({count})</span>}</h2></div><button onClick={closeDrawer} aria-label="Close cart"><X size={23} /></button></div>{placed ? <div className="dnm-order-success"><span><Check size={34} /></span><h3>Thanks, {customer.name}!</h3><p>This is a frontend demo. Your order has not been placed and no payment was taken.</p><button onClick={closeDrawer}>Continue shopping</button></div> : checkout ? <form className="dnm-checkout" onSubmit={e => { e.preventDefault(); setPlaced(true); }}><button type="button" className="dnm-back" onClick={() => setCheckout(false)}>← Back to cart</button><label>Your name<input required value={customer.name} onChange={e => setCustomer({ ...customer, name: e.target.value })} /></label><label>Mobile number<input required minLength={10} maxLength={15} inputMode="tel" value={customer.phone} onChange={e => setCustomer({ ...customer, phone: e.target.value })} /></label><label>Delivery address<textarea required value={customer.address} onChange={e => setCustomer({ ...customer, address: e.target.value })} /></label><div className="dnm-demo-note">Demo only: no order or payment will be submitted.</div><button type="submit" className="dnm-checkout-button">PREVIEW ORDER <ArrowRight size={18} /></button></form> : <><div className="dnm-drawer-items">{count ? products.filter(p => cart[p.id]).map(p => <div className="dnm-cart-item" key={p.id}><ProductPhoto image={p.image} name={p.name} /><div><strong>{p.name}</strong><small>{p.size}</small><b>{rupees(p.price * cart[p.id])}</b><div className="dnm-mini-quantity"><button onClick={() => change(p.id, -1)} aria-label={`Remove one ${p.name}`}><Minus size={15} /></button><span>{cart[p.id]}</span><button onClick={() => change(p.id, 1)} aria-label={`Add one ${p.name}`}><Plus size={15} /></button></div></div></div>) : <div className="dnm-cart-empty"><ShoppingBasket size={43} /><h3>Your cart is empty</h3><p>Find something good for today.</p><button onClick={closeDrawer}>Browse products</button></div>}</div><div className="dnm-drawer-bottom"><div><span>Subtotal</span><strong>{rupees(subtotal)}</strong></div><div><span>Delivery</span><strong>{delivery ? rupees(delivery) : 'FREE'}</strong></div><div className="dnm-drawer-total"><span>Total</span><strong>{rupees(subtotal + delivery)}</strong></div><button className="dnm-checkout-button" disabled={!count} onClick={() => setCheckout(true)}>PROCEED TO CHECKOUT <ArrowRight size={18} /></button><small>Frontend demo · No payment is taken</small></div></>}</aside></div>}
  </div>;
}
