<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\CheckoutController;
use App\Models\Product;
use App\Models\InventoryMovement;
use App\Models\PaymentAccount;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\PaymentProof;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $query = Order::query()
            ->with('customer', 'paymentAccount', 'items.variant', 'items.product.primaryMedia')
            ->withCount('items');
        $status = $request->string('status', 'new')->toString();
        if (array_key_exists($status, Order::STATUSES)) {
            $query->whereIn('status', [$status, ...array_keys(Order::LEGACY_STATUSES, $status, true)]);
        }
        foreach (['payment_status', 'payment_method', 'city', 'province'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->$filter);
            }
        }
        if ($request->filled('search')) {
            $query->where(fn ($builder) => $builder
                ->where('order_number', 'like', '%' . $request->search . '%')
                ->orWhere('customer_name', 'like', '%' . $request->search . '%')
                ->orWhere('mobile', 'like', '%' . $request->search . '%')
                ->orWhere('email', 'like', '%' . $request->search . '%'));
        }
        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->to);
        }

        return view('admin.orders.index', [
            'orders' => $query->latest()->paginate(20)->withQueryString(),
            'paymentAccounts' => PaymentAccount::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function catalog()
    {
        $products = Product::where('status', 'published')
            ->with(['primaryMedia', 'variants' => fn ($query) => $query->where('is_enabled', true)])
            ->orderBy('name')->get();

        return response()->json($products->flatMap(function (Product $product) {
            $offers = $product->product_type === 'variant' ? $product->variants : collect([null]);
            return $offers->map(function ($variant) use ($product) {
                $path = $variant?->image ?: $product->primaryMedia?->path;
                return [
                    'product_id' => $product->id,
                    'variant_id' => $variant?->id,
                    'name' => $product->name.($variant ? ' / '.$variant->name : ''),
                    'sku' => $variant?->sku ?? $product->sku,
                    'image' => $path ? asset($path) : null,
                ];
            });
        })->values())->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, CheckoutController $checkout)
    {
        $order = $checkout->createOrder($request, manualEntry: true);
        return redirect()->route('admin.orders.show', $order)->with('status', 'Order added.');
    }

    public function show(Order $order)
    {
        $order->load('items.product.media', 'items.variant.optionValues.option', 'payments', 'proofs', 'histories.user', 'paymentAccount');
        return view('admin.orders.show', compact('order'));
    }

    public function update(Request $request, Order $order)
    {
        $validated = $request->validate([
            'status' => ['required', \Illuminate\Validation\Rule::in(array_keys(Order::STATUSES))],
            'payment_status' => ['required', 'in:unpaid,verification_pending,verified,rejected,partially_paid,refunded'],
            'internal_notes' => ['nullable', 'string'],
            'courier' => ['nullable', 'string', 'max:255'],
            'tracking_number' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string'],
            'customer_name' => ['sometimes', 'required', 'string', 'max:255'],
            'mobile' => ['sometimes', 'required', 'string', 'max:30'],
            'city' => ['sometimes', 'required', 'string', 'max:100'],
            'address' => ['sometimes', 'required', 'string', 'max:1000'],
            'grand_total' => ['sometimes', 'required', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
            'item_images' => ['sometimes', 'array'],
            'item_images.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'item_products' => ['sometimes', 'array'],
            'item_products.*' => ['nullable', 'regex:/^[1-9][0-9]{0,17}:(?:[1-9][0-9]{0,17})?$/'],
        ]);

        $images = $validated['item_images'] ?? [];
        $replacements = array_filter($validated['item_products'] ?? []);
        $itemIds = array_unique(array_merge(array_keys($images), array_keys($replacements)));

        \Illuminate\Support\Facades\DB::transaction(function () use ($order, $validated, $images, $replacements, $itemIds) {
        $order = Order::lockForUpdate()->findOrFail($order->id);
        $items = $order->items()->whereKey($itemIds)->lockForUpdate()->get()->keyBy('id');
        abort_unless($items->count() === count($itemIds), 422, 'Invalid order item.');
        $previousTotal = (float) $order->grand_total;
        $order->update(\Illuminate\Support\Arr::except($validated, ['note', 'item_images', 'item_products']));
        foreach ($replacements as $id => $replacement) {
            $this->replaceItem($order, $items[$id], $replacement);
        }
        if ($replacements) {
            $order->update(['subtotal' => $order->items()->sum('line_total')]);
        }
        $payment = $order->payments()->latest()->first();
        if ($payment) {
            $fields = ['status' => $validated['payment_status']];
            if (array_key_exists('grand_total', $validated) && in_array($payment->status, ['unpaid', 'verification_pending'], true)) {
                $fields['amount'] = $order->grand_total;
            }
            $payment->update($fields);
        }
        $difference = round((float) $order->grand_total - $previousTotal, 2);
        if ($difference != 0) {
            $order->customer()->increment('total_spent', $difference);
        }
        foreach ($images as $id => $image) {
            $path = $image->store('order-images', 'public');
            if (!$path) throw new \RuntimeException('Unable to save order image.');
            $items[$id]->update(['image' => 'storage/'.$path]);
        }
        OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'user_id' => auth()->id(),
            'status' => $validated['status'],
            'payment_status' => $validated['payment_status'],
            'note' => $validated['note'] ?? 'Updated by admin.',
        ]);
        });

        return back()->with('status', 'Order updated.');
    }

    private function replaceItem(Order $order, \App\Models\OrderItem $item, string $replacement): void
    {
        [$productId, $variantId] = array_map('intval', explode(':', $replacement));
        if ($productId === (int) $item->product_id && $variantId === (int) $item->product_variant_id) {
            return;
        }

        $products = Product::with('primaryMedia')->whereIn('id', [$productId, $item->product_id])
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $product = $products->get($productId);
        $variant = $variantId ? $product?->variants()->where('is_enabled', true)->lockForUpdate()->find($variantId) : null;
        if (!$product || $product->status !== 'published' || ($variantId && !$variant)
            || ($product->product_type === 'variant' && !$variant)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['item_products' => 'Choose an available replacement product or variant.']);
        }

        $oldProduct = $products->get($item->product_id);
        $oldVariant = $item->product_variant_id ? $oldProduct?->variants()->lockForUpdate()->find($item->product_variant_id) : null;
        if ($oldProduct) {
            $this->adjustItemStock($order, $oldProduct, $oldVariant, $item->quantity);
        }
        $this->adjustItemStock($order, $product, $variant, -$item->quantity);

        $price = $variant?->price() ?? $product->price();
        $item->update([
            'product_id' => $product->id, 'product_variant_id' => $variant?->id,
            'product_name' => $product->name, 'variant_name' => $variant?->name,
            'sku' => $variant?->sku ?? $product->sku,
            'image' => $variant?->image ?: $product->primaryMedia?->path,
            'unit_price' => $price, 'line_total' => $price * $item->quantity, 'options' => null,
        ]);
    }

    private function adjustItemStock(Order $order, Product $product, ?\App\Models\ProductVariant $variant, int $change): void
    {
        $stock = $variant ?? $product;
        $previous = (int) $stock->stock;
        $stock->increment('stock', $change);
        if ($variant) {
            $product->update(['stock' => $product->variants()->sum('stock')]);
        }
        InventoryMovement::create([
            'order_id' => $order->id, 'product_id' => $product->id, 'product_variant_id' => $variant?->id,
            'user_id' => auth()->id(), 'type' => 'order_item_replacement', 'previous_quantity' => $previous,
            'change_quantity' => $change, 'new_quantity' => $previous + $change,
            'reason' => 'Order item replaced by admin', 'reference' => $order->order_number,
        ]);
    }

    public function proof(PaymentProof $proof)
    {
        abort_unless(Storage::exists($proof->path), 404);
        return Storage::download($proof->path, $proof->original_name);
    }

}
