import React from 'react';
import { Plus, Trash2 } from 'lucide-react';
import { sampleProducts, type StoreProduct } from './DailyNeedsMart';

const categoryNames = ['Staples', 'Dairy & Breakfast', 'Fruits & Vegetables', 'Snacks & Beverages', 'Household Supplies', 'Personal Care'];

export default function StorefrontEditor({ content, onChange }: { content: any; onChange: (value: any) => void }) {
  const storefront = content.storefront || {};
  const products: StoreProduct[] = storefront.products || sampleProducts;
  const updateStore = (patch: object) => onChange({ ...content, storefront: { ...storefront, ...patch } });
  const updateProduct = (index: number, patch: Partial<StoreProduct>) => updateStore({ products: products.map((p, i) => i === index ? { ...p, ...patch } : p) });
  return <div className="storefront-editor">
    <h3>Storefront details</h3>
    <p>Edit the demo catalog shown in the preview. Save your draft when finished.</p>
    <label>Delivery location<input value={storefront.location || 'Andheri West, Mumbai'} onChange={e => updateStore({ location: e.target.value })} maxLength={80} /></label>
    <h3>Products ({products.length})</h3>
    {products.map((product, index) => <div className="storefront-product-fields" key={product.id}>
      <div className="storefront-product-title"><strong>{index + 1}. {product.name}</strong><button title="Remove product" disabled={products.length<=1} onClick={() => updateStore({ products: products.filter((_, i) => i !== index) })}><Trash2 size={15} /></button></div>
      <label>Name<input value={product.name} onChange={e => updateProduct(index, { name: e.target.value })} maxLength={120} /></label>
      <label>Category<select value={product.category} onChange={e => updateProduct(index, { category: e.target.value })}>{categoryNames.map(name => <option key={name}>{name}</option>)}</select></label>
      <div className="storefront-field-grid"><label>Pack size<input value={product.size} onChange={e => updateProduct(index, { size: e.target.value })} maxLength={60} /></label><label>Photo<select value={product.image} onChange={e => updateProduct(index, { image: Number(e.target.value) })}>{Array.from({ length: 12 }, (_, i) => <option value={i} key={i}>Image {i + 1}</option>)}</select></label></div>
      <div className="storefront-field-grid"><label>Price ₹<input type="number" min="0" step="0.01" value={product.price} onChange={e => updateProduct(index, { price: Number(e.target.value) })} /></label><label>M.R.P. ₹<input type="number" min="0" step="0.01" value={product.mrp} onChange={e => updateProduct(index, { mrp: Number(e.target.value) })} /></label></div>
      <label>Rating<input type="number" min="0" max="5" step="0.1" value={product.rating} onChange={e => updateProduct(index, { rating: Number(e.target.value) })} /></label>
    </div>)}
    {products.length < 20 && <button className="storefront-add-product" onClick={() => updateStore({ products: [...products, { id: 'item-' + Date.now(), name: 'New product', category: 'Staples', size: '1 pack', price: 99, mrp: 119, rating: 4.0, image: 0 }] })}><Plus size={16} /> Add product</button>}
  </div>;
}
