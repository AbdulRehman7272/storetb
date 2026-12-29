<style>
#manualOrder .manual-order-header { justify-content:space-between; }
#manualOrderTitle { font-size:22px; margin:0; }
#manualOrder .manual-order-layout { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr); gap:20px; }
#manualOrder .manual-order-fields,#manualOrder .manual-order-line { display:grid; gap:10px; align-content:start; }
#manualOrder input,#manualOrder select,#manualOrder textarea { background:#fff; color:#20242a; border:1px solid #bfc9d5; color-scheme:light; }
#manualOrder .manual-catalog-list { max-height:340px; overflow-y:auto; display:grid; gap:8px; padding:4px; }
#manualOrder .manual-catalog-card { display:grid; grid-template-columns:64px minmax(0,1fr); gap:10px; padding:8px; border:1px solid #dfe3e8; border-radius:6px; }
#manualOrder .manual-catalog-card img { width:64px; height:80px; object-fit:contain; }
#manualOrder .manual-catalog-card small { display:block; margin-bottom:6px; }
#manualOrder .manual-catalog-card input,#manualOrder .manual-selected-row input { width:64px; margin-right:6px; }
#manualOrder .manual-selected-row { display:flex; align-items:center; gap:6px; padding:5px 0; }
#manualOrder .manual-selected-row span { flex:1; overflow-wrap:anywhere; }
#manualOrder .manual-items-heading { font-size:16px; margin:12px 0 4px; }
#manualOrder .manual-order-line { padding-bottom:12px; margin-bottom:12px; border-bottom:1px solid #dfe3e8; }
#manualOrder .manual-order-item-controls { display:flex; gap:10px; align-items:end; }
#manualOrder .manual-order-item-controls img { object-fit:contain; border:1px solid #dfe3e8; border-radius:5px; }
#manualOrder .manual-order-item-controls label { width:92px; }
@media(max-width:700px) { #manualOrder .manual-order-layout { grid-template-columns:minmax(0,1fr); } }
</style>
<div class="modal fade" id="manualOrder" tabindex="-1" aria-labelledby="manualOrderTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable modal-lg">
        <form method="post" action="{{ route('admin.orders.store') }}" class="modal-content" id="manualOrderForm">
            @csrf
            <div class="modal-header manual-order-header">
                <h2 class="modal-title" id="manualOrderTitle">Add order</h2>
                <button type="button" class="icon-btn" data-bs-dismiss="modal" aria-label="Close"><i data-lucide="x"></i></button>
            </div>
            <div class="modal-body">
                @if(old('items') && $errors->any())
                    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
                @endif
                <div class="manual-order-layout">
                <div class="manual-order-fields">
                    <label>Full name<input name="full_name" value="{{ old('full_name') }}" required maxlength="255"></label>
                    <label>Mobile number<input name="mobile" type="tel" value="{{ old('mobile') }}" required></label>
                    <label>City<input name="city" value="{{ old('city') }}" required maxlength="100"></label>
                    <label>Order total (PKR, optional)<input name="grand_total" type="number" min="0" max="9999999999.99" step="0.01" value="{{ old('grand_total') }}" placeholder="Calculate automatically"></label>
                    <label>Complete address<textarea name="address" required maxlength="1000">{{ old('address') }}</textarea></label>
                    <label>Payment method<select name="payment_method"><option value="cod">Cash on Delivery</option><option value="manual" @selected(old('payment_method') === 'manual')>Bank / Wallet Transfer</option></select></label>
                    <label>Payment account<select name="payment_account_id"><option value="">Select account</option>@foreach($paymentAccounts as $account)<option value="{{ $account->id }}" @selected(old('payment_account_id') == $account->id)>{{ $account->name }}</option>@endforeach</select></label>
                </div>
                <section class="manual-order-products" aria-label="Order items">
                    <label>Search products<input type="search" data-product-search placeholder="Name or SKU"></label>
                    <div data-catalog-list class="manual-catalog-list" aria-live="polite"></div>
                    <h3 class="manual-items-heading">Selected items</h3>
                    <div data-order-lines></div>
                </section>
                </div>
            </div>
            <div class="modal-footer"><button class="btn" type="submit">Save order</button></div>
        </form>
    </div>
</div>
@push('scripts')
<script>
(() => {
    const form = document.querySelector('#manualOrderForm');
    const lines = form.querySelector('[data-order-lines]');
    const modal = document.querySelector('#manualOrder');
    const catalogList = form.querySelector('[data-catalog-list]');
    const search = form.querySelector('[data-product-search]');
    const save = form.querySelector('[type="submit"]');
    const selected = new Map();
    let catalog;
    let loading = false;
    const keyFor = item => `${item.product_id}:${item.variant_id || ''}`;
    const previous = {{ Illuminate\Support\Js::from(array_values((array) old('items', []))) }};
    previous.forEach(item => selected.set(keyFor(item), item));

    function element(tag, text) {
        const node = document.createElement(tag);
        if (text) node.textContent = text;
        return node;
    }

    function renderSelected() {
        lines.replaceChildren();
        save.disabled = selected.size === 0 || !catalog;
        let index = 0;
        selected.forEach((item, key) => {
            const row = element('div');
            row.className = 'manual-selected-row';
            row.append(element('span', item.name || 'Previously selected item'));
            for (const field of ['product_id', 'variant_id', 'quantity']) {
                const input = element('input');
                input.name = `items[${index}][${field}]`;
                input.type = field === 'quantity' ? 'number' : 'hidden';
                input.value = item[field] ?? '';
                if (field === 'quantity') {
                    input.min = 1;
                    input.max = 99;
                    input.required = true;
                    input.setAttribute('aria-label', 'Selected item quantity');
                    input.addEventListener('input', () => { item.quantity = input.value; });
                }
                row.append(input);
            }
            const remove = element('button', '×');
            remove.type = 'button';
            remove.className = 'icon-btn';
            remove.setAttribute('aria-label', 'Remove item');
            remove.onclick = () => { selected.delete(key); renderSelected(); };
            row.append(remove);
            lines.append(row);
            index++;
        });
    }

    function renderCatalog() {
        if (!catalog) return;
        const term = search.value.trim().toLowerCase();
        const matches = catalog.filter(item => `${item.name} ${item.sku}`.toLowerCase().includes(term));
        catalogList.replaceChildren();
        if (!matches.length) catalogList.append(element('p', 'No products found.'));
        for (const item of matches) {
            const card = element('div');
            card.className = 'manual-catalog-card';
            const photo = element('div');
            if (item.image) {
                const image = element('img');
                image.src = item.image;
                image.alt = '';
                image.loading = 'lazy';
                photo.append(image);
            }
            const details = element('div');
            details.append(element('strong', item.name), element('small', item.sku));
            const quantity = element('input');
            quantity.type = 'number';
            quantity.min = 1;
            quantity.max = 99;
            quantity.value = 1;
            quantity.setAttribute('aria-label', 'Quantity to add');
            const add = element('button', 'Add');
            add.type = 'button';
            add.className = 'btn-small';
            add.onclick = () => {
                if (!quantity.value || !quantity.reportValidity()) return;
                const key = keyFor(item);
                const current = selected.get(key);
                selected.set(key, { ...item, quantity: Math.min(99, Number(current?.quantity || 0) + Number(quantity.value)) });
                renderSelected();
            };
            details.append(quantity, add);
            card.append(photo, details);
            catalogList.append(card);
        }
    }

    async function loadCatalog() {
        if (catalog || loading) return;
        loading = true;
        catalogList.textContent = 'Loading products...';
        try {
            const response = await fetch({{ Illuminate\Support\Js::from(route('admin.orders.catalog')) }}, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Catalog request failed');
            catalog = await response.json();
            const offers = new Map(catalog.map(item => [keyFor(item), item]));
            selected.forEach((item, key) => {
                const offer = offers.get(key);
                if (offer) selected.set(key, { ...offer, quantity: item.quantity });
            });
            renderCatalog();
            renderSelected();
        } catch {
            const retry = element('button', 'Could not load products. Retry');
            retry.type = 'button';
            retry.onclick = loadCatalog;
            catalogList.replaceChildren(retry);
        } finally {
            loading = false;
        }
    }
    modal.addEventListener('show.bs.modal', loadCatalog);
    search.addEventListener('input', renderCatalog);
    renderSelected();
    if (previous.length) bootstrap.Modal.getOrCreateInstance(modal).show();
    const payment = form.elements.payment_method;
    const account = form.elements.payment_account_id;
    const syncPayment = () => {
        account.required = payment.value === 'manual';
        account.disabled = !account.required;
        account.closest('label').hidden = account.disabled;
    };
    payment.addEventListener('change', syncPayment);
    syncPayment();
    form.addEventListener('submit', () => { form.querySelector('[type="submit"]').disabled = true; });
    const copyToast = document.querySelector('#delivery-copy-toast');
    let copyTimer;
    document.querySelectorAll('[data-copy-delivery]').forEach(button => {
        button.addEventListener('click', async () => {
            const details = button.previousElementSibling.innerText;
            try {
                await navigator.clipboard.writeText(details);
                copyToast.textContent = 'Copied';
                copyToast.hidden = false;
                clearTimeout(copyTimer);
                copyTimer = setTimeout(() => { copyToast.hidden = true; }, 2000);
            } catch {
                const range = document.createRange();
                range.selectNodeContents(button.previousElementSibling);
                window.getSelection().removeAllRanges();
                window.getSelection().addRange(range);
            }
        });
    });
})();
</script>
@endpush
