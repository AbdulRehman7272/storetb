export function trackJourney(event, productId) {
    try {
        const { baseUrl, csrfToken } = window.TBRAND || {};
        if (!csrfToken) return;
        fetch(`${(baseUrl || '').replace(/\/$/, '')}/journey/events`, {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
            body: JSON.stringify({ event, event_id: crypto.randomUUID(), product_id: productId }),
        }).catch(() => {});
    } catch {
        // Tracking must never interfere with shopping.
    }
}
