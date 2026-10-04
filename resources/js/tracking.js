export function trackMeta(event, parameters = {}, options = {}) {
    try {
        if (window.tbrandMetaTrackingAllowed?.() === false || typeof window.fbq !== 'function') return false;
        window.fbq('track', event, parameters, options);
        return true;
    } catch {
        return false;
    }
}

export function trackMetaPurchase(purchase) {
    if (!purchase?.event_id || purchase?.value === null || purchase?.value === undefined || !Array.isArray(purchase.contents)) return false;

    const storageKey = `tbrand_meta_purchase_${purchase.event_id}`;
    try {
        if (localStorage.getItem(storageKey)) return true;
    } catch {
        // Tracking must continue when browser storage is unavailable.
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
        try { localStorage.setItem(storageKey, '1'); } catch {}
    }

    return tracked;
}
