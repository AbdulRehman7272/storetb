<template>
    <div><section class="checkout-page">
        <div class="checkout-form">
            <h1>Guest Checkout</h1>
            <div class="checkout-payable"><span>Total payable</span><strong>{{ formatPrice(total) }}</strong></div>
            <p class="checkout-assurances"><span v-if="cartItems.length && !shipping">Free Delivery</span><span v-if="form.payment_method === 'cod'">Cash on Delivery</span><span>Secure Checkout</span></p>
            <form id="guest-checkout-form" novalidate @submit.prevent="!submitting && placeOrder()">
                <details open><summary><span>1</span> Delivery details</summary><div class="form-grid">
                    <label><span>Full name <b class="required-mark" aria-hidden="true">*</b></span><input v-model.trim="form.full_name" type="text" autocomplete="name" required :class="{ invalid: errors.full_name }"><small>{{ errors.full_name }}</small></label>
                    <label><span>Phone number <b class="required-mark" aria-hidden="true">*</b></span><input v-model.trim="form.mobile" type="tel" autocomplete="tel" placeholder="03XXXXXXXXX" required :class="{ invalid: errors.mobile }"><small>{{ errors.mobile }}</small></label>
                    <label><span>City <b class="required-mark" aria-hidden="true">*</b></span><input v-model.trim="form.city" autocomplete="address-level2" required :class="{ invalid: errors.city }"><small>{{ errors.city }}</small></label>
                    <label class="checkout-address"><span>Complete address <b class="required-mark" aria-hidden="true">*</b></span><input v-model.trim="form.address" autocomplete="street-address" required :class="{ invalid: errors.address }"><small>{{ errors.address }}</small></label>
                </div></details>
                <details class="checkout-notes">
                    <summary>Order notes (optional)</summary>
                    <label class="form-grid"><textarea v-model.trim="form.notes" aria-label="Order notes" rows="2" placeholder="Delivery instructions"></textarea></label>
                </details>
                <details open><summary><span>2</span> Payment Method</summary>
                    <div class="payment-choice"><label class="radio-card"><input v-model="form.payment_method" type="radio" value="cod"> <span><strong>Cash on Delivery</strong><small>Pay when your order arrives</small></span></label><label class="radio-card"><input v-model="form.payment_method" type="radio" value="manual"> <span><strong>Bank / Wallet Transfer</strong><small>Send payment and upload proof</small></span></label></div>
                    <div v-if="form.payment_method === 'manual'" class="bank-payment-panel">
                        <label>Payment account *<select v-model="form.payment_account_id" required :class="{ invalid: errors.payment_account_id }"><option value="">Select account</option><option v-for="account in data.paymentAccounts" :key="account.id" :value="account.id">{{ account.name }} · {{ account.account_title }}</option></select><small>{{ errors.payment_account_id }}</small></label>
                        <article v-if="selectedAccount" class="account-details">
                            <header><span>Transfer details</span><strong>{{ selectedAccount.name }}</strong></header>
                            <dl>
                                <div><dt>Account title</dt><dd>{{ selectedAccount.account_title }}</dd></div>
                                <div v-if="selectedAccount.account_number"><dt>Account number</dt><dd>{{ selectedAccount.account_number }}</dd></div>
                                <div v-if="selectedAccount.iban"><dt>IBAN</dt><dd>{{ selectedAccount.iban }}</dd></div>
                            </dl>
                            <p v-if="selectedAccount.instructions">{{ selectedAccount.instructions }}</p>
                        </article>
                        <div class="form-grid"><label>Transaction reference<input v-model.trim="form.transaction_reference"></label><label>Payment screenshot<input type="file" accept="image/*,.pdf" @change="proof = $event.target.files[0]"></label></div>
                    </div>
                </details>
                <div v-if="submitError" class="checkout-alert" role="alert">{{ submitError }}</div>
            </form>
        </div><OrderSummary checkout />
        <div class="checkout-actions">
            <button class="button button--gold" type="submit" form="guest-checkout-form" :disabled="submitting || !cartItems.length">{{ submitting ? 'Placing order…' : 'Place order' }}</button>
        </div>
    </section></div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import OrderSummary from './OrderSummary.vue';
import { useCommerce } from '../composables/useCommerce';
import { trackMeta } from '../tracking';
import { trackJourney } from '../customerJourney';
const { data, cartItems, total, shipping, state, clearCart, toast, toUrl, formatPrice } = useCommerce();
const form = reactive({ full_name:'', mobile:'', address:'', city:'', payment_method:'cod', payment_account_id:'', transaction_reference:'', notes:'' });
watch(() => form.payment_method, (method) => { state.paymentMethod = method; }, { immediate: true });
const errors = reactive({}); const proof = ref(null); const submitting = ref(false); const submitError = ref('');
const selectedAccount = computed(()=>data.paymentAccounts?.find(a=>String(a.id)===String(form.payment_account_id)));
onMounted(() => {
    if (!cartItems.value.length) return;
    trackJourney('checkout_cart_opened');
    trackMeta('InitiateCheckout', {
    value: Number(total.value || 0),
    currency: 'PKR',
    content_type: 'product',
    content_ids: [...new Set(cartItems.value.map(item => String(item.product.id)))],
    contents: cartItems.value.map(item => ({ id: String(item.product.id), quantity: Number(item.quantity) })),
    num_items: cartItems.value.reduce((sum, item) => sum + Number(item.quantity), 0),
    });
});
function validate() {
    Object.keys(errors).forEach(key => delete errors[key]);
    if (!form.full_name) errors.full_name = 'Full name is required.';
    if (!/^(\+92|0)?3\d{9}$/.test(form.mobile.replace(/\s/g, ''))) errors.mobile = 'Enter a valid Pakistani mobile number.';
    if (!form.address) errors.address = 'Complete address is required.';
    if (!form.city) errors.city = 'City is required.';
    if (form.payment_method === 'manual' && !form.payment_account_id) errors.payment_account_id = 'Choose the account you paid.';
    const valid = !Object.keys(errors).length;
    if (!valid) trackJourney('checkout_validation_failed');
    return valid;
}
async function placeOrder(){submitError.value='';if(!validate()){submitError.value='Please correct the highlighted fields above.';document.querySelector('.invalid')?.scrollIntoView({behavior:'smooth',block:'center'});return}if(!cartItems.value.length){submitError.value='Your cart is empty.';return}submitting.value=true;const body=new FormData();Object.entries(form).forEach(([k,v])=>body.append(k,v??''));cartItems.value.forEach((item,i)=>{body.append(`items[${i}][product_id]`,item.product.id);if(item.variant_id)body.append(`items[${i}][variant_id]`,item.variant_id);body.append(`items[${i}][quantity]`,item.quantity)});if(proof.value)body.append('payment_screenshot',proof.value);try{const response=await fetch(toUrl('/checkout/order'),{method:'POST',headers:{'X-CSRF-TOKEN':data.csrfToken,'Accept':'application/json'},body});const result=await response.json();if(!response.ok){const first=result.errors?Object.values(result.errors)[0]?.[0]:result.message;throw new Error(first||'Order could not be placed.')}state.order={number:result.order_number,customer:{...form},items:cartItems.value,total:result.total ?? total.value};clearCart();window.location.href=result.confirmation_url||toUrl('/order-confirmation')}catch(error){submitError.value=error.message;toast(error.message,'error')}finally{submitting.value=false}}
</script>
