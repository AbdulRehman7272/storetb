export function trackMeta(event, parameters = {}, options = {}) {
    try {
        if (window.tbrandMetaTrackingAllowed?.() === false || typeof window.fbq !== 'function') return false;
        window.fbq('track', event, parameters, options);
        return true;
    } catch {
        return false;
    }
}

const trackedPurchases = new Set();

export function trackMetaPurchase(purchase) {
    if (!purchase?.event_id || purchase?.value === null || purchase?.value === undefined || !Array.isArray(purchase.contents)) return false;

    const storageKey = `tbrand_meta_purchase_${purchase.event_id}`;
    if (trackedPurchases.has(storageKey)) return true;
    for (const storage of ['localStorage', 'sessionStorage']) {
        try { if (window[storage].getItem(storageKey)) return true; } catch {}
    }

    const tracked = trackMeta('Purchase', {
        value: Number(purchase.value),
        currency: purchase.currency || 'PKR',
        content_type: 'product',
        content_ids: purchase.content_ids || [],
        contents: purchase.contents,
        num_items: Number(purchase.num_items || 0),
    }, { eventID: purchase.event_id });

    if (tracked) {
        trackedPurchases.add(storageKey);
        for (const storage of ['localStorage', 'sessionStorage']) {
            try { window[storage].setItem(storageKey, '1'); } catch {}
        }
    }

    return tracked;
}
