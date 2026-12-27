<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\User;
use App\Support\Delivery\DeliveryActions;
use App\Support\Delivery\DeliveryConfig;
use App\Support\Delivery\DeliveryQuote;
use App\Support\Delivery\DeliveryTables;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DeliveryZoneService
{
    private const DRAFT = 0;

    public function __construct(private readonly PanelAccessService $access)
    {
        DeliveryTables::ensure();
    }

    /** @return list<string> */
    public function actions(User $user, int $branchId): array
    {
        if ($this->access->isSuperAdmin($user)) {
            return DeliveryActions::all();
        }
        $saved = DB::table('delivery_permissions')->where('user_id', $user->user_id)->where('branch_id', $branchId)->value('actions');

        return array_values(array_intersect(DeliveryActions::all(), json_decode((string) $saved, true) ?: []));
    }

    /** Sedes donde la persona puede hacer algo. */
    public function branchesFor(User $user): array
    {
        return Branch::query()->orderBy('name')->get(['branch_id', 'name'])
            ->filter(fn (Branch $branch) => self::seedKey($branch->name) !== null)
            ->map(fn (Branch $branch) => [
                'branch_id' => (int) $branch->branch_id,
                'name' => $branch->name,
                'actions' => $this->actions($user, (int) $branch->branch_id),
            ])
            ->filter(fn (array $branch) => $branch['actions'] !== [])
            ->values()->all();
    }

    public function draft(int $branchId): object
    {
        return $this->row($branchId, self::DRAFT);
    }

    public function published(int $branchId): object
    {
        $this->seed($branchId);

        return $this->decode(DB::table('delivery_configs')->where('branch_id', $branchId)->orderByDesc('version')->first());
    }

    public function versions(int $branchId): array
    {
        $this->seed($branchId);

        return DB::table('delivery_configs')->where('branch_id', $branchId)->where('version', '>', self::DRAFT)
            ->orderByDesc('version')->limit(50)->get(['version', 'user_name', 'created_at'])->all();
    }

    /** Guarda el borrador. Cada cambio exige su propio permiso. */
    public function save(int $branchId, array $input, int $revision, User $user, bool $import): object
    {
        $actions = $this->actions($user, $branchId);
        $this->seed($branchId);

        return DB::transaction(function () use ($branchId, $input, $revision, $user, $actions, $import) {
            $draft = $this->lockDraft($branchId, $revision);
            $config = DeliveryConfig::clean(DeliveryActions::restoreHidden($input, $draft->config, $actions), $draft->config);
            $needs = DeliveryActions::required($draft->config, $config);
            if ($needs === []) {
                return $draft;
            }
            $missing = array_diff($import ? ['import'] : $needs, $actions);
            if ($missing !== []) {
                throw new HttpException(403, 'Te falta permiso para: '.implode(', ', array_map(DeliveryActions::label(...), $missing)).'.');
            }
            $this->writeDraft($draft, $config, $user);
            $this->log($branchId, $user, $import ? 'import' : 'save', self::changes($draft->config, $config));

            return $this->draft($branchId);
        });
    }

    public function publish(int $branchId, int $revision, User $user): int
    {
        $this->seed($branchId);

        return DB::transaction(function () use ($branchId, $revision, $user) {
            $draft = $this->lockDraft($branchId, $revision);
            $current = $this->published($branchId);
            if ($draft->config == $current->config) {
                throw new HttpException(422, 'No hay cambios por publicar.');
            }
            $version = (int) $current->version + 1;
            $this->insert($branchId, $version, $draft->config, $user);
            $this->log($branchId, $user, 'publish', ['version' => $version] + self::changes($current->config, $draft->config));

            return $version;
        });
    }

    /** Trae una versión anterior al borrador. La tienda no cambia hasta publicar. */
    public function restore(int $branchId, int $version, int $revision, User $user): object
    {
        $old = $this->row($branchId, $version);

        return DB::transaction(function () use ($branchId, $version, $revision, $user, $old) {
            $draft = $this->lockDraft($branchId, $revision);
            $this->writeDraft($draft, $old->config, $user);
            $this->log($branchId, $user, 'restore', ['version' => $version]);

            return $this->draft($branchId);
        });
    }

    public function people(int $branchId): array
    {
        $saved = DB::table('delivery_permissions')->where('branch_id', $branchId)->pluck('actions', 'user_id');

        return User::with(['role', 'branch'])->orderBy('name')->get()
            ->reject(fn (User $user) => $this->access->isSuperAdmin($user))
            ->map(fn (User $user) => [
                'user_id' => (int) $user->user_id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role?->role_name,
                'branch_name' => $user->branch?->name,
                'actions' => json_decode((string) ($saved[$user->user_id] ?? '[]'), true) ?: [],
            ])->values()->all();
    }

    /** @param  list<string>  $actions */
    public function allow(int $branchId, int $userId, array $actions, User $superAdmin): void
    {
        $person = User::with('role')->find($userId);
        if (! $person || $this->access->isSuperAdmin($person)) {
            throw new HttpException(422, 'Esa cuenta no necesita permisos.');
        }
        $before = $this->actions($person, $branchId);
        $actions = array_values(array_intersect(DeliveryActions::all(), $actions));
        DB::table('delivery_permissions')->updateOrInsert(
            ['user_id' => $userId, 'branch_id' => $branchId],
            ['actions' => json_encode($actions), 'updated_at' => now()]
        );
        $this->log($branchId, $superAdmin, 'permissions', ['user_id' => $userId, 'user' => $person->name, 'before' => $before, 'after' => $actions]);
    }

    public function logs(int $branchId): array
    {
        return DB::table('delivery_logs')->where('branch_id', $branchId)->orderByDesc('id')->limit(100)->get()
            ->map(fn ($row) => ['detail' => json_decode((string) $row->detail, true)] + (array) $row)->all();
    }

    /** Precio vigente para la tienda. Sin sede, usa la más cercana, como siempre hizo el mapa. */
    public function quote(float $lat, float $lng, ?int $branchId, ?int $minutes = null): array
    {
        $branches = Branch::query()->when($branchId, fn ($query) => $query->where('branch_id', $branchId))->get(['branch_id', 'name'])
            ->filter(fn (Branch $branch) => self::seedKey($branch->name) !== null)
            ->map(function (Branch $branch) use ($lat, $lng) {
                $row = $this->published((int) $branch->branch_id);

                return [
                    'branch' => $branch,
                    'row' => $row,
                    'km' => DeliveryQuote::distanceKm($row->config['origin']['lat'], $row->config['origin']['lng'], $lat, $lng),
                ];
            })->sortBy('km');
        $nearest = $branches->first();
        if (! $nearest) {
            throw new HttpException(404, 'Esa sede no tiene delivery configurado.');
        }

        return DeliveryQuote::resolve($nearest['row']->config, $lat, $lng, $minutes ?? self::minutesNow()) + [
            'branch_id' => (int) $nearest['branch']->branch_id,
            'branch' => $nearest['branch']->name,
            'version' => (int) $nearest['row']->version,
            'origin' => $nearest['row']->config['origin'],
        ];
    }

    public static function minutesNow(): int
    {
        $now = now('America/Caracas');

        return $now->hour * 60 + $now->minute;
    }

    private static function seedKey(?string $name): ?string
    {
        $name = Str::lower(Str::ascii((string) $name));
        foreach (['maracay' => 'maracay', 'valencia' => 'valencia', 'barquisimeto' => 'barquisimeto', 'florida' => 'caracas_florida', 'catia' => 'caracas_catia'] as $word => $key) {
            if (str_contains($name, $word)) {
                return $key;
            }
        }

        return null;
    }

    /** La primera versión de cada sede es lo que ya cobraba el mapa: activar el módulo no cambia precios. */
    private function seed(int $branchId): void
    {
        if (DB::table('delivery_configs')->where('branch_id', $branchId)->where('version', 1)->exists()) {
            return;
        }
        $key = self::seedKey(Branch::query()->where('branch_id', $branchId)->value('name'));
        if ($key === null) {
            throw new HttpException(404, 'Esa sede no tiene delivery configurado.');
        }
        $config = json_decode((string) file_get_contents(database_path('data/delivery-zones.json')), true)[$key];
        foreach ([self::DRAFT, 1] as $version) {
            $this->insert($branchId, $version, $config, null);
        }
    }

    private function insert(int $branchId, int $version, array $config, ?User $user): void
    {
        DB::table('delivery_configs')->insertOrIgnore([
            'branch_id' => $branchId,
            'version' => $version,
            'config' => self::encode($config),
            'user_id' => $user?->user_id,
            'user_name' => $user?->name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function row(int $branchId, int $version): object
    {
        $this->seed($branchId);
        $row = DB::table('delivery_configs')->where('branch_id', $branchId)->where('version', $version)->first();
        if (! $row) {
            throw new HttpException(404, 'Esa versión no existe.');
        }

        return $this->decode($row);
    }

    private function lockDraft(int $branchId, int $revision): object
    {
        $row = $this->decode(DB::table('delivery_configs')->where('branch_id', $branchId)->where('version', self::DRAFT)->lockForUpdate()->first());
        if ((int) $row->revision !== $revision) {
            throw new HttpException(409, 'Otra persona guardó cambios. Recarga para verlos antes de guardar los tuyos.');
        }

        return $row;
    }

    private function writeDraft(object $draft, array $config, User $user): void
    {
        DB::table('delivery_configs')->where('id', $draft->id)->update([
            'config' => self::encode($config),
            'revision' => (int) $draft->revision + 1,
            'user_id' => $user->user_id,
            'user_name' => $user->name,
            'updated_at' => now(),
        ]);
    }

    private function decode(object $row): object
    {
        $row->config = json_decode($row->config, true);

        return $row;
    }

    /** Conserva 2.0 como decimal: si no, un precio sin tocar parecería cambiado. */
    private static function encode(array $config): string
    {
        return json_encode($config, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    public function log(int $branchId, ?User $user, string $action, array $detail): void
    {
        DB::table('delivery_logs')->insert([
            'branch_id' => $branchId,
            'user_id' => $user?->user_id,
            'user_name' => $user?->name ?? 'Cliente',
            'action' => $action,
            'detail' => json_encode($detail, JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ]);
    }

    /** Antes y después de cada cosa que cambió, sin los trazados. */
    public static function changes(array $old, array $new): array
    {
        $changes = [];
        foreach (['radii' => 'name', 'destinations' => 'id', 'zones' => 'id'] as $section => $id) {
            $before = array_column($old[$section], null, $id);
            $after = array_column($new[$section], null, $id);
            foreach ($before + $after as $key => $item) {
                $was = $before[$key] ?? null;
                $now = $after[$key] ?? null;
                if ($was == $now) {
                    continue;
                }
                $shape = $was && $now && ($was['coords'] ?? null) != ($now['coords'] ?? null);
                unset($was['coords'], $now['coords']);
                $changes[] = ['section' => $section, 'name' => $item['name'], 'before' => $was, 'after' => $now, 'shape' => $shape];
            }
        }

        return ['changes' => $changes];
    }
}
