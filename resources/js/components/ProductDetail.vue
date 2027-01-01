<template>
    <article class="product-detail" itemscope itemtype="https://schema.org/Product">
        <nav class="breadcrumbs" aria-label="Breadcrumb">
            <a :href="$toUrl('/')">Home</a>
            <span>›</span>
            <a :href="$toUrl('/category/' + category?.slug)">{{ category?.name }}</a>
            <span>›</span>
            <span>{{ product.name }}</span>
        </nav>
        <div class="product-detail__grid">
            <section class="gallery" aria-label="Product gallery">
                <button class="gallery__main" type="button" @click="viewer = true" aria-label="Open full-screen image viewer">
                    <img :src="selectedImage" :alt="`${product.name} in ${selectedColor}`" width="1200" height="1500" fetchpriority="high" decoding="async" itemprop="image">
                    <span class="icon-button gallery__zoom" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3M11 8v6m-3-3h6"/></svg></span>
                </button>
                <div class="gallery__controls">
                <div class="cylinder-slider" aria-label="Product image cylinder slider">
                    <button class="icon-button" type="button" aria-label="Previous product image" @click="moveImage(-1)">‹</button>
                    <div class="cylinder-slider__stage">
                        <button
                            v-for="(image, index) in images"
                            :key="`${image}-${index}`"
                            class="cylinder-slide"
                            :class="{ active: index === imageIndex }"
                            :aria-pressed="index === imageIndex"
                            type="button"
                            @click="imageIndex = index"
                        >
                            <img :src="image" :alt="`${product.name} image ${index + 1}`" width="180" height="225" loading="lazy" decoding="async">
                        </button>
                    </div>
                    <button class="icon-button" type="button" aria-label="Next product image" @click="moveImage(1)">›</button>
                </div>
            <div v-if="product.colors?.length" class="gallery-color-picker" aria-label="Choose product colour">
                <div class="gallery-color-picker__options">
                    <button v-for="color in product.colors" :key="color" class="swatch-button" :class="{ active: color === selectedColor }" :aria-pressed="color === selectedColor" :aria-label="color" :title="color" :style="{ '--swatch': swatch(color) }" type="button" @click="selectedColor = color">
                    </button>
                </div>
            </div>
                </div>
            </section>

            <section class="product-panel">
                <p class="eyebrow">{{ category?.name || product.subcategory }}</p>
                <h1 itemprop="name">{{ product.name }}</h1>
                <p v-if="unstitchedLabel" class="product-type-label">{{ unstitchedLabel }}</p>
                <ul class="product-benefits" aria-label="Order benefits">
                    <li><span aria-hidden="true">🚚</span><div>Free Delivery<small v-if="Number(data.store.shipping_fee) > 0 && Number(data.store.free_shipping_threshold) > 0">On orders of {{ formatPrice(data.store.free_shipping_threshold) }} or more</small><small v-else-if="Number(data.store.shipping_fee) > 0">On eligible orders</small></div></li>
                    <li><span aria-hidden="true">💵</span> Cash on Delivery</li>
                    <li><span aria-hidden="true">📦</span> Allow to Open</li>
                    <li><span aria-hidden="true">🛡</span> 100% Fabric Guarantee</li>
                </ul>
                <div v-if="availableSizes.length" class="option-group">
                    <div class="option-group__head">
                        <strong>Size</strong>
                    </div>
                    <button v-for="size in availableSizes" :key="size" class="size-button" :class="{ active: size === selectedSize }" type="button" @click="selectedSize = size">{{ size }}</button>
                </div>

                <div class="product-purchase">
                <div class="price-row price-row--large product-price">
                    <strong>{{ formatPrice(price) }}</strong>
                    <s v-if="product.original_price">{{ formatPrice(product.original_price) }}</s>
                    <span v-if="discountPercent(product)" class="discount-chip">-{{ discountPercent(product) }}%</span>
                </div>
                <div class="buy-box">
                    <div class="quantity">
                        <button type="button" aria-label="Decrease quantity" @click="quantity = Math.max(1, quantity - 1)">−</button>
                        <input v-model.number="quantity" type="number" min="1" aria-label="Quantity">
                        <button type="button" aria-label="Increase quantity" @click="quantity += 1">+</button>
                    </div>
                    <button class="button button--gold" type="button" :disabled="buying" @click="buyNow">Buy now</button>
                </div>

                <div class="product-secondary-actions">
                    <button class="button button--ghost" type="button" @click="add">Add to cart</button>
                    <a class="button button--ghost product-whatsapp" :href="whatsappUrl" target="_blank" rel="noreferrer">Order on WhatsApp</a>
                    <button class="button button--ghost" type="button" @click="toggleWishlist(product.slug)">♡ Wishlist</button>
                </div>

                </div>
            </section>
                <section class="product-description-section" aria-labelledby="product-description-title">
                    <h2 id="product-description-title">Description</h2>
                    <div class="rich-content" itemprop="description" v-html="product.description"></div>
                </section>
        </div>

        <div class="product-content-grid">
            <section class="product-reviews-section" aria-labelledby="product-reviews-title">
                <p class="eyebrow">Customer Feedback</p>
                <h2 id="product-reviews-title">Reviews</h2>
                <div class="empty-state"><strong>No reviews yet</strong></div>
            </section>
        </div>

        <ProductGrid :products="related" title="Related Products" eyebrow="You May Also Like" />

        <div v-if="viewer" class="modal-backdrop" role="dialog" aria-modal="true" aria-label="Full-screen product image viewer">
            <div class="viewer">
                <button class="icon-button modal__close" type="button" aria-label="Close viewer" @click="viewer = false">×</button>
                <img :src="selectedImage" :alt="product.name" width="1200" height="1500">
            </div>
        </div>
        <Teleport to="body">
            <div v-if="!viewer" class="mobile-purchase-bar">
                <div><strong>{{ formatPrice(price) }}</strong><small v-if="freeDelivery">Free Delivery</small></div>
                <button class="button button--gold" type="button" :disabled="buying" @click="buyNow">Buy now</button>
            </div>
        </Teleport>
    </article>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import ProductGrid from './ProductGrid.vue';
import { categoryBySlug, discountPercent, formatPrice, isUnstitched, useCommerce } from '../composables/useCommerce';
import { trackMeta } from '../tracking';

const props = defineProps({
    product: { type: Object, required: true },
    related: { type: Array, default: () => [] },
});

const { data, addToCart, toggleWishlist, addRecentlyViewed, createWhatsAppUrl, toUrl } = useCommerce();
const requestedSku = new URLSearchParams(window.location.search).get('sku');
const requestedVariant = props.product.variants?.find((item) => item.sku === requestedSku);
const selectedColor = ref(requestedVariant?.color || props.product.colors[0]);
const selectedSize = ref(requestedVariant?.size || props.product.sizes[0]);
const quantity = ref(1);
const buying = ref(false);
const imageIndex = ref(0);
const viewer = ref(false);

const category = computed(() => categoryBySlug(props.product.category));
const selectedVariant = computed(() => props.product.variants?.find((item) => item.color === selectedColor.value && (!item.size || item.size === selectedSize.value)) || null);
const images = computed(() => selectedVariant.value?.images?.length
    ? selectedVariant.value.images
    : (selectedVariant.value?.image ? [selectedVariant.value.image] : (props.product.images || [])));
const selectedImage = computed(() => images.value[imageIndex.value] || images.value[0]);
const availableSizes = computed(() => [...new Set((props.product.variants || []).filter((item) => item.color === selectedColor.value).map((item) => item.size).filter(Boolean))]);
const price = computed(() => selectedVariant.value?.price ?? props.product.price);
const unstitchedLabel = computed(() => {
    if (!isUnstitched(props.product)) return '';
    const text = [props.product.name, props.product.description].join(' ');
    return /\b(?:3|three)[\s-]*piece\b/i.test(text) ? 'Unstitched 3-Piece' : 'Unstitched';
});
const freeDelivery = computed(() => {
    const threshold = Number(data.store.free_shipping_threshold);
    return Number(data.store.shipping_fee) === 0 || (threshold > 0 && price.value * quantity.value >= threshold);
});
const whatsappUrl = computed(() => createWhatsAppUrl([
    `TBrand product inquiry`,
    `Product: ${props.product.name}`,
    `Color: ${selectedColor.value}`,
    `Size: ${selectedSize.value}`,
    `Quantity: ${quantity.value}`,
    `Price: ${formatPrice(price.value)}`,
    `URL: ${window.location.href}`,
].join('\n')));

watch(selectedColor, () => {
    selectedSize.value = availableSizes.value[0] || 'One Size';
    imageIndex.value = 0;
});

onMounted(() => {
    imageIndex.value = 0;
    addRecentlyViewed(props.product.slug);
    trackMeta('ViewContent', {
        value: Number(price.value || 0),
        currency: 'PKR',
        content_type: 'product',
        content_ids: [String(props.product.id)],
        contents: [{ id: String(props.product.id), quantity: 1 }],
    });
});

function add(buyNow = false) {
    return addToCart(props.product, { color: selectedColor.value, size: selectedSize.value, quantity: quantity.value, variant: selectedVariant.value }, buyNow);
}

function buyNow() {
    if (buying.value || !add(true)) return;
    buying.value = true;
    window.location.href = toUrl('/checkout');
}

function moveImage(direction) {
    const total = images.value.length || 1;
    imageIndex.value = (imageIndex.value + direction + total) % total;
}

function swatch(color) {
    return {
        Black: '#050505',
        Gold: '#d7ad3f',
        Ivory: '#f4efe1',
        Maroon: '#6c1f2f',
        Emerald: '#0d5d45',
        Beige: '#c7aa78',
        Navy: '#111d35',
        White: '#f7f7f7',
    }[color] || props.product.colorSwatches?.[color] || '#777';
}
</script>
