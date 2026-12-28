<?php

namespace App\Http\Requests\Api\V1;

use App\Support\PaymentMethods;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCheckoutOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // El checkout envía el pedido como JSON en el campo multipart "payload".
        $payload = $this->input('payload');

        if (is_string($payload) && $payload !== '') {
            $decoded = json_decode($payload, true);
            $payload = is_array($decoded) ? $decoded : null;
        }

        if (is_array($payload)) {
            $this->merge($payload);
        }
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,branch_id'],
            'customer' => ['required', 'array'],
            'customer.name' => ['required', 'string', 'max:150'],
            'customer.email' => ['required', 'email', 'max:150'],
            'customer.phone' => ['nullable', 'string', 'max:50'],
            'customer.cedula' => ['nullable', 'string', 'max:50'],
            'invoice' => ['nullable', 'array'],
            'invoice.requested' => ['nullable', 'boolean'],
            'invoice.rif' => [Rule::requiredIf(fn () => $this->boolean('invoice.requested')), 'nullable', 'string', 'max:30'],
            'invoice.name' => [Rule::requiredIf(fn () => $this->boolean('invoice.requested')), 'nullable', 'string', 'max:150'],
            'invoice.phone' => [Rule::requiredIf(fn () => $this->boolean('invoice.requested')), 'nullable', 'string', 'max:30'],
            'delivery_type' => ['required', 'string', 'in:delivery,pickup'],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'reference_point' => ['nullable', 'string', 'max:500'],
            'delivery_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'delivery_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'total_amount' => ['required', 'numeric', 'min:0'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'delivery_request_token' => ['nullable', 'string', 'size:48'],
            'cart_lines' => ['required', 'array', 'min:1'],
            'cart_lines.*.type' => ['required', 'string', 'in:combo,extra,product'],
            'cart_lines.*.name' => ['required', 'string', 'max:200'],
            'cart_lines.*.quantity' => ['required', 'integer', 'min:1'],
            'cart_lines.*.unit_price' => ['required', 'numeric', 'min:0'],
            'cart_lines.*.combo_id' => ['nullable', 'integer', 'exists:combos,combo_id'],
            'cart_lines.*.extra_id' => ['nullable', 'integer', 'exists:extras,extra_id'],
            'cart_lines.*.xetux_product_id' => ['nullable', 'integer', 'min:1'],
            'cart_lines.*.xetux_item_id' => ['nullable', 'integer', 'min:1'],
            'cart_lines.*.product_id' => ['nullable', 'integer', 'exists:products,product_id'],
            'cart_lines.*.cart_key' => ['nullable', 'string', 'max:255'],
            'cart_lines.*.parent_combo_id' => ['nullable', 'integer'],
            'cart_lines.*.combinaciones' => ['nullable', 'array'],
            'cart_lines.*.combinaciones.*.textura' => ['nullable', 'string'],
            'cart_lines.*.combinaciones.*.roll' => ['nullable', 'string'],
            'cart_lines.*.combinaciones.*.roll_product_id' => ['nullable', 'integer'],
            'cart_lines.*.combinaciones.*.proteina' => ['nullable', 'string'],
            'cart_lines.*.combinaciones.*.complemento' => ['nullable', 'string'],
            'cart_lines.*.combinaciones.*.topping_crunch' => ['nullable', 'boolean'],
            'cart_lines.*.combinaciones.*.topping_ensalada' => ['nullable', 'boolean'],
            'cart_lines.*.rollsConSesamo' => ['nullable', 'boolean'],
            'cart_lines.*.rollsConQuesoCrema' => ['nullable', 'boolean'],
            'cart_lines.*.rollsConCebollin' => ['nullable', 'boolean'],
            'cart_lines.*.rollsConQuesoCremaCebollin' => ['nullable', 'boolean'],
            'cart_lines.*.included_sauces' => ['nullable', 'array'],
            'cart_lines.*.included_sauces.*.product_name' => ['nullable', 'string', 'max:255'],
            'cart_lines.*.included_sauces.*.quantity' => ['nullable', 'integer', 'min:0'],
            'cart_lines.*.included_sauces.*.xetux_product_id' => ['nullable', 'integer', 'min:1'],
            'cart_lines.*.included_sauces.*.xetux_item_id' => ['nullable', 'integer', 'min:1'],
            'cart_lines.*.included_drink' => ['nullable', 'array'],
            'cart_lines.*.included_drink.product_name' => ['nullable', 'string', 'max:255'],
            'cart_lines.*.included_drink.quantity' => ['nullable', 'integer', 'min:0'],
            'cart_lines.*.included_drink.xetux_product_id' => ['nullable', 'integer', 'min:1'],
            'cart_lines.*.included_drink.xetux_item_id' => ['nullable', 'integer', 'min:1'],
            'cart_lines.*.sku' => ['nullable', 'string', 'max:80'],
            'cart_lines.*.topping' => ['nullable', 'string', 'max:120'],
            'payment_method' => ['nullable', 'string', Rule::in(PaymentMethods::all())],
            'reference_number' => ['nullable', 'string', 'max:12'],
            'cash_amount' => ['nullable', 'string', 'max:40'],
            'proof_image' => ['nullable', 'image', 'max:5120'],
            'proof_image_url' => ['nullable', 'string', 'max:2048', 'url'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $branch = \App\Models\Branch::find($this->input('branch_id'));
            if ($branch && ! \App\Support\BranchAvailability::isEnabled($branch->name)) {
                $validator->errors()->add('branch_id', 'La sede '.$branch->name.' todavía no recibe pedidos. Muy pronto estará disponible.');
            }
            if ($branch && ! \App\Support\BranchSchedule::status($branch)['can_order']) {
                $validator->errors()->add('branch_id', \App\Support\BranchSchedule::status($branch)['messages']['closed_checkout']);
            }
            if ($this->input('payment_method') === PaymentMethods::POINT_OF_SALE && $this->input('delivery_type') !== 'pickup') {
                $validator->errors()->add('payment_method', 'El punto de venta solo está disponible para pedidos que se retiran en la sede.');
            }
            foreach ($this->input('cart_lines', []) as $index => $line) {
                if (! is_array($line)) {
                    continue;
                }
                $linked = ! empty($line['combo_id']) || ! empty($line['extra_id']) || ! empty($line['product_id']) || ! empty($line['xetux_product_id']);
                if (! $linked) {
                    $validator->errors()->add("cart_lines.$index.xetux_product_id", 'La línea necesita un producto del catálogo.');
                }
            }
        });
    }
}
