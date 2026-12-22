<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ExtraHiddenProduct;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ComboIncludedGroupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Solo las bebidas se ocultan por sabor; el admin sigue recibiendo todas con `hidden` para no perderlas al guardar.
        $hiddenIds = $this->type === 'drink' ? ExtraHiddenProduct::allHiddenIds() : [];

        return [
            'id' => $this->id,
            'type' => $this->type,
            'name' => $this->name,
            'max_quantity' => $this->max_quantity,
            'sort_order' => $this->sort_order,
            'products' => $this->when(
                $this->relationLoaded('products'),
                fn () => $this->products->map(fn ($product) => array_merge(
                    (new ComboIncludedProductResource($product))->toArray($request),
                    ['hidden' => in_array((int) $product->xetux_product_id, $hiddenIds, true)]
                ))->values()->all()
            ),
        ];
    }
}
