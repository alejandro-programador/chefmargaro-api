<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Extra Model
 * 
 * Represents an extra/add-on that can be added to products or combos
 */
class Extra extends Model
{
    use HasFactory;

    /**
     * The primary key for the model.
     *
     * @var string
     */
    protected $primaryKey = 'extra_id';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'branch_id',
        'title',
        'description',
        'image_url',
        'price_eur',
        'quantity',
        'is_active',
        'xetux_product_id',
        'xetux_item_id',
        'xetux_family_id',
        'hidden_xetux_product_ids',
    ];

    /**
     * Sabores del catálogo cuando el extra representa una familia de bebidas.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $flavorOptions = [];

    /**
     * Todos los productos de la familia, incluidos los ocultos.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $familyProductOptions = [];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_eur' => 'decimal:2',
            'quantity' => 'integer',
            'is_active' => 'boolean',
            'hidden_xetux_product_ids' => 'array',
        ];
    }

    /**
     * @return array<int, int>
     */
    public function hiddenProductIds(): array
    {
        $raw = $this->hidden_xetux_product_ids;
        if (! is_array($raw)) {
            return [];
        }

        return collect($raw)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Get the branch that owns the extra.
     */
    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id', 'branch_id');
    }

    /**
     * Get the products that have this extra.
     */
    public function products()
    {
        return $this->belongsToMany(Product::class, 'product_extra', 'extra_id', 'product_id')
            ->withPivot('sort_order')
            ->orderBy('sort_order');
    }

    /**
     * Get the combos that have this extra.
     */
    public function combos()
    {
        return $this->belongsToMany(Combo::class, 'combo_extra', 'extra_id', 'combo_id')
            ->withPivot('sort_order')
            ->orderBy('sort_order');
    }

    /**
     * Otros extras que se ofrecen junto a este.
     */
    public function childExtras(): BelongsToMany
    {
        return $this->belongsToMany(Extra::class, 'extra_extra', 'parent_extra_id', 'child_extra_id')
            ->withPivot('sort_order')
            ->orderByPivot('sort_order');
    }

    /**
     * Extra de bebida por familia: el producto Xetux se elige al pedir el sabor.
     */
    public function isDrinkFamily(): bool
    {
        if ($this->xetux_product_id) {
            return false;
        }

        return $this->resolvedDrinkFamilyId() > 0
            && array_key_exists($this->resolvedDrinkFamilyId(), config('xetux.drink_extra_families', []));
    }

    /**
     * La familia 31 del extra ya creado corresponde a Refrescos 1L (2033) en el catálogo.
     */
    public function resolvedDrinkFamilyId(): int
    {
        $familyId = (int) $this->xetux_family_id;
        $aliases = config('xetux.drink_family_aliases', []);

        return (int) ($aliases[$familyId] ?? $familyId);
    }

    /**
     * El extra se cobra igual, pero el cliente elige wasabi, jengibre o ambos.
     */
    public function isWasabiGingerPack(): bool
    {
        $name = strtoupper(trim((string) $this->title));
        $name = strtr($name, [
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N',
        ]);

        return str_contains($name, 'WASABI')
            && (str_contains($name, 'JENGIBRE') || str_contains($name, 'GENGIBRE'));
    }
}

