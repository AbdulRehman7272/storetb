<?php

namespace App\Support;

use App\Models\Order;

class MetaPixel
{
    public static function purchaseReady(Order $order): bool
    {
        return $order->payment_method === 'cod' || $order->payment_status === 'verified';
    }

    public static function purchaseData(Order $order): array
    {
        $order->loadMissing('items:id,order_id,product_id,quantity');
        $contents = $order->items
            ->filter(fn ($item) => filled($item->product_id))
            ->map(fn ($item) => ['id' => (string) $item->product_id, 'quantity' => (int) $item->quantity])
            ->values();

        return [
            'event_id' => 'purchase_'.$order->order_number,
            'value' => (float) $order->grand_total,
            'currency' => 'PKR',
            'content_ids' => $contents->pluck('id')->unique()->values(),
            'contents' => $contents,
            'num_items' => $contents->sum('quantity'),
        ];
    }
}
