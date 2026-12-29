<style>
#replacementPicker .modal-header { justify-content:space-between; }
#replacementPickerTitle { font-size:22px; margin:0; }
#replacementPicker input { background:#fff; color:#20242a; border:1px solid #bfc9d5; }
#replacementPicker [data-offers] { display:grid; gap:8px; max-height:50vh; overflow:auto; margin-top:12px; }
#replacementPicker .replacement-offer { display:grid; grid-template-columns:56px minmax(0,1fr) auto; gap:8px; align-items:center; padding:8px; border:1px solid #dfe3e8; border-radius:6px; }
#replacementPicker .replacement-offer img { width:56px; height:68px; object-fit:contain; }
#replacementPicker .replacement-offer small { display:block; }
[data-picked-product] img { width:40px; height:48px; object-fit:contain; vertical-align:middle; margin-right:5px; }
</style>
<div class="modal fade" id="replacementPicker" tabindex="-1" aria-labelledby="replacementPickerTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="replacementPickerTitle">Change product</h2>
                <button type="button" class="icon-btn" data-bs-dismiss="modal" aria-label="Close"><i data-lucide="x"></i></button>
            </div>
            <div class="modal-body">
                <label>Search products<input type="search" placeholder="Name or SKU"></label>
                <div data-offers aria-live="polite"></div>
            </div>
        </div>
    </div>
</div>
@push('scripts')
<script>
(() => {
    const modal = document.querySelector('#replacementPicker');
    const list = modal.querySelector('[data-offers]');
    const search = modal.querySelector('input');
    let activeRow;
    let catalog;
    let loading = false;

    function photo(offer) {
        if (!offer.image) return document.createElement('span');
        const image = document.createElement('img');
        image.src = offer.image;
        image.alt = '';
        image.loading = 'lazy';
        return image;
    }

    function render() {
        if (!catalog) return;
        const term = search.value.trim().toLowerCase();
        const matches = catalog.filter(offer => `${offer.name} ${offer.sku}`.toLowerCase().includes(term));
        list.replaceChildren();
        if (!matches.length) list.textContent = 'No products found.';
        for (const offer of matches) {
            const card = document.createElement('div');
            card.className = 'replacement-offer';
            const details = document.createElement('div');
            const name = document.createElement('strong');
            name.textContent = offer.name;
            const sku = document.createElement('small');
            sku.textContent = offer.sku;
            details.append(name, sku);
            const choose = document.createElement('button');
            choose.type = 'button';
            choose.className = 'btn-small';
            choose.textContent = 'Select';
            choose.onclick = () => {
                activeRow.querySelector('input').value = `${offer.product_id}:${offer.variant_id ?? ''}`;
                activeRow.querySelector('[data-picked-product]').replaceChildren(photo(offer), offer.name);
                activeRow.querySelector('[data-reset-picker]').hidden = false;
                bootstrap.Modal.getOrCreateInstance(modal).hide();
            };
            card.append(photo(offer), details, choose);
            list.append(card);
        }
    }

    async function load() {
        if (catalog) return render();
        if (loading) return;
        loading = true;
        list.textContent = 'Loading products...';
        try {
            const response = await fetch({{ Illuminate\Support\Js::from(route('admin.orders.catalog')) }}, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Catalog request failed');
            catalog = await response.json();
            render();
        } catch {
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.textContent = 'Retry loading products';
            retry.onclick = load;
            list.replaceChildren(retry);
        } finally {
            loading = false;
        }
    }

    search.addEventListener('input', render);
    modal.addEventListener('shown.bs.modal', () => search.focus());
    document.querySelectorAll('[data-replacement-row]').forEach(row => {
        row.querySelector('[data-open-picker]').onclick = () => {
            activeRow = row;
            search.value = '';
            bootstrap.Modal.getOrCreateInstance(modal).show();
            load();
        };
        const undo = row.querySelector('[data-reset-picker]');
        undo.onclick = () => {
            row.querySelector('input').value = '';
            row.querySelector('[data-picked-product]').replaceChildren();
            undo.hidden = true;
        };
    });
})();
</script>
@endpush
