<?php

namespace App\Support;

use App\Models\Combo;
use App\Models\Extra;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Productos que aparecen en el inicio de la tienda. Cada uno se guarda como "combo-32" o "extra-45"
 * porque un combo y un extra pueden tener el mismo número.
 */
final class HomeSettings
{
    private const TABLE = 'home_settings';

    public const COVERS = ['sin-topping', 'con-toppings', 'pollo', 'extras'];

    /** La selección que trae la tienda de fábrica. */
    public static function defaults(): array
    {
        return [
            'hero' => 'combo-32',
            'plans' => [
                ['label' => 'En pareja', 'items' => ['combo-18', 'combo-15']],
                ['label' => 'Para compartir', 'items' => ['combo-14', 'combo-17']],
                ['label' => 'Antojo crispy', 'items' => ['combo-22', 'combo-21']],
            ],
            // La tienda busca el 45 primero entre los combos y luego entre los extras.
            'news' => ['combo-32', Combo::query()->whereKey(45)->exists() ? 'combo-45' : 'extra-45'],
            'covers' => ['sin-topping' => 'combo-12', 'con-toppings' => 'combo-17', 'pollo' => 'combo-20', 'extras' => 'extra-15'],
        ];
    }

    /** Lo que guardó el superadmin, o null si nunca ha cambiado nada. */
    public static function saved(): ?array
    {
        if (! Schema::hasTable(self::TABLE)) {
            return null;
        }
        $config = json_decode((string) DB::table(self::TABLE)->where('id', 1)->value('config'), true);

        return is_array($config) ? $config : null;
    }

    public static function save(array $config, User $user): void
    {
        // El despliegue no corre migraciones: la tabla se crea la primera vez que se guarda.
        if (! Schema::hasTable(self::TABLE)) {
            Schema::create(self::TABLE, function (Blueprint $table) {
                $table->unsignedTinyInteger('id')->primary();
                $table->text('config');
                $table->string('user_name', 150)->nullable();
                $table->dateTime('updated_at');
            });
        }
        DB::table(self::TABLE)->updateOrInsert(['id' => 1], [
            'config' => json_encode($config, JSON_UNESCAPED_UNICODE),
            'user_name' => $user->name,
            'updated_at' => now(),
        ]);
    }

    /** Todos los productos elegidos, sin repetir. */
    public static function refs(array $config): array
    {
        return array_values(array_unique([
            $config['hero'],
            ...array_merge(...array_column($config['plans'], 'items')),
            ...$config['news'],
            ...array_values($config['covers']),
        ]));
    }

    /** Nombre y foto de un producto, o null si ya no existe. */
    public static function product(string $ref): ?array
    {
        [$kind, $id] = explode('-', $ref);
        $item = $kind === 'combo' ? Combo::query()->find((int) $id) : Extra::query()->find((int) $id);

        return $item ? [
            'ref' => $ref,
            'name' => $kind === 'combo' ? $item->name : $item->title,
            'image_url' => PublicStorageUrl::normalize($item->image_url),
            'is_active' => (bool) $item->is_active,
        ] : null;
    }
}
