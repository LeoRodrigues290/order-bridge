<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ReceiveOrderRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return self::orderRules();
    }

    /**
     * Fields that are not in this list are ignored: they are not saved and not compared.
     *
     * Prices are integers in cents. Numbers sent as text are refused, so "10" and 10 are never two versions of an order.
     *
     * @return array<string, list<string>>
     */
    public static function orderRules(): array
    {
        return [
            'order_id' => ['required', 'string', 'max:64', 'regex:/\A[A-Za-z0-9._-]+\z/'],
            'placed_at' => ['required', 'string', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:sp'],
            'currency' => ['required', 'string', 'regex:/\A[A-Z]{3}\z/'],
            'total_cents' => ['required', 'integer:strict', 'min:0'],
            'customer' => ['required', 'array'],
            'customer.name' => ['required', 'string', 'max:255'],
            'customer.email' => ['required', 'string', 'email', 'max:255'],
            'items' => ['required', 'list', 'max:500'],
            'items.*' => ['required', 'array'],
            'items.*.sku' => ['required', 'string', 'max:64'],
            'items.*.quantity' => ['required', 'integer:strict', 'min:1'],
            'items.*.unit_price_cents' => ['required', 'integer:strict', 'min:0'],
        ];
    }
}
