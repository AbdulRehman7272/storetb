<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerJourneyController extends Controller
{
    public function __invoke(Request $request)
    {
        $productEvents = ['add_to_cart_clicked', 'cart_product_added', 'buy_now_clicked'];
        $event = $request->validate([
            'event' => ['required', 'string', Rule::in([...$productEvents, 'checkout_cart_opened', 'checkout_validation_failed'])],
            'event_id' => ['required', 'uuid'],
            'product_id' => [
                Rule::requiredIf(in_array($request->input('event'), $productEvents, true)),
                Rule::prohibitedIf(!in_array($request->input('event'), $productEvents, true)),
                'nullable', 'integer', 'min:1',
            ],
        ]);
        $request->attributes->set('customer_journey_event', $event);

        return response()->noContent();
    }
}
