<?php

namespace Tests\Feature;

use App\Services\DeliveryRequestService;
use App\Services\PanelActor;
use App\Models\User;
use App\Support\AdminTables;
use App\Support\Delivery\DeliveryActions;
use App\Support\Delivery\DeliveryTables;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Recorrido completo: permisos, publicar, valoración y control del costo (páginas 8, 18 a 22, 26 y 27 de la guía). */
class DeliveryZonesApiTest extends TestCase
{
    private const MORRO = [10.218810, -67.961156];

    private const GUATAPARO = [10.192940, -68.058130];

    private const RED = [10.162010, -67.928940];

    private const URL = '/api/v1/delivery/';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DeliveryTables::forget();
        (new \ReflectionProperty(AdminTables::class, 'known'))->setValue(null, []);
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 14, 0, 0, 'America/Caracas'));

        Schema::create('branches', function (Blueprint $t) { $t->increments('branch_id'); $t->string('name'); $t->timestamps(); });
        Schema::create('user_roles', function (Blueprint $t) { $t->increments('role_id'); $t->string('role_name'); $t->text('permissions')->nullable(); $t->timestamps(); });
        Schema::create('users', function (Blueprint $t) { $t->increments('user_id'); $t->string('name'); $t->string('email'); $t->string('user_type')->nullable(); $t->integer('role_id')->nullable(); $t->integer('branch_id')->nullable(); $t->timestamps(); });
        Schema::create('panel_access_requests', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('status'); $t->string('session_token')->nullable(); $t->timestamps(); });
        Schema::create('panel_active_sessions', function (Blueprint $t) { $t->integer('user_id')->primary(); $t->integer('request_id'); $t->string('device_id')->nullable(); $t->string('session_token'); $t->timestamp('updated_at')->nullable(); });

        DB::table('branches')->insert([['name' => 'Valencia'], ['name' => 'Maracay']]);
        DB::table('user_roles')->insert([['role_name' => 'superadmin'], ['role_name' => 'verificador']]);
        foreach ([['Jefe', 1], ['Ana', 2], ['Luis', 2]] as $i => [$name, $role]) {
            DB::table('users')->insert(['name' => $name, 'email' => $i.'@x.test', 'role_id' => $role]);
        }
        PanelActor::remember(User::find(1), 'jefe');
        foreach ([2 => 'ana', 3 => 'luis'] as $id => $token) {
            $request = DB::table('panel_access_requests')->insertGetId(['user_id' => $id, 'status' => 'approved', 'session_token' => $token]);
            DB::table('panel_active_sessions')->insert(['user_id' => $id, 'request_id' => $request, 'session_token' => $token]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DeliveryTables::forget();
        parent::tearDown();
    }

    public function test_only_a_real_session_gets_in(): void
    {
        $this->getJson(self::URL.'me')->assertStatus(401);
        $this->getJson(self::URL.'me', ['X-User-Id' => 1, 'X-Actor-Role' => 'superadmin'])->assertStatus(401);
        $this->as('inventado')->getJson(self::URL.'me')->assertStatus(401);
        $this->as('ana')->getJson(self::URL.'me')->assertOk()->assertJsonPath('data.branches', []);
        $this->as('ana')->getJson(self::URL.'branches/1/config')->assertStatus(403);
        DB::table('panel_access_requests')->where('user_id', 2)->update(['status' => 'paused']);
        $this->as('ana')->getJson(self::URL.'me')->assertStatus(401);
    }

    public function test_permissions_are_per_person_and_per_branch(): void
    {
        $this->allow(2, ['view_map', 'view_catalog']);
        $this->as('ana')->getJson(self::URL.'branches/1/config')->assertOk()->assertJsonMissingPath('data.config.radii');
        $this->as('ana')->getJson(self::URL.'branches/2/config')->assertStatus(403);
        $this->as('luis')->getJson(self::URL.'branches/1/config')->assertStatus(403);
        $this->as('ana')->putJson(self::URL.'branches/1/people', ['user_id' => 2, 'actions' => DeliveryActions::all()])->assertStatus(403);

        $draft = $this->draft('ana');
        $draft['config']['destinations'][0]['price'] = 9;
        $this->as('ana')->putJson(self::URL.'branches/1/config', $draft)->assertStatus(403)
            ->assertJsonPath('message', 'Te falta permiso para: Cambiar precios del tabulador.');
        $this->allow(2, []);
        $this->as('ana')->getJson(self::URL.'branches/1/config')->assertStatus(403);
    }

    public function test_the_store_only_changes_when_publishing(): void
    {
        $this->assertSame(4, $this->quote(self::MORRO)['total']);
        $draft = $this->draft('jefe');
        $this->assertFalse($draft['has_changes']);
        $draft['config']['zones'][] = $this->morroZone();
        $saved = $this->as('jefe')->putJson(self::URL.'branches/1/config', $draft)->assertOk()->json('data');
        $this->assertTrue($saved['has_changes']);
        $this->assertSame(4, $this->quote(self::MORRO)['total']);
        $point = '?latitude='.self::MORRO[0].'&longitude='.self::MORRO[1];
        $this->as('jefe')->getJson(self::URL.'branches/1/simulate'.$point)->assertJsonPath('data.draft.price', 2)->assertJsonPath('data.published.price', 4);

        $this->as('jefe')->putJson(self::URL.'branches/1/config', $draft)->assertStatus(409);
        $published = $this->as('jefe')->postJson(self::URL.'branches/1/publish', ['revision' => $saved['revision']])->assertOk()->json('data');
        $this->assertSame([2, false], [$published['version'], $published['has_changes']]);
        $this->assertSame(2, $this->quote(self::MORRO)['total']);
        $this->as('jefe')->postJson(self::URL.'branches/1/publish', ['revision' => $saved['revision']])->assertStatus(422);

        $restored = $this->as('jefe')->postJson(self::URL.'branches/1/restore', ['version' => 1, 'revision' => $saved['revision']])->assertOk()->json('data');
        $this->assertSame(2, $this->quote(self::MORRO)['total']);
        $this->as('jefe')->postJson(self::URL.'branches/1/publish', ['revision' => $restored['revision']])->assertOk();
        $this->assertSame(4, $this->quote(self::MORRO)['total']);
        $this->assertSame(['publish', 'restore', 'publish', 'save'], array_column($this->as('jefe')->getJson(self::URL.'branches/1/logs')->json('data'), 'action'));
    }

    public function test_public_quote_keeps_the_old_answer_and_hides_the_driver_pay(): void
    {
        $quote = $this->quote(self::MORRO);
        foreach (['available', 'branch', 'distance_km', 'radius', 'base_rate', 'surcharge', 'total', 'restriction'] as $key) {
            $this->assertArrayHasKey($key, $quote);
        }
        $this->assertStringNotContainsString('driver', json_encode($quote));
        $far = $this->quote(self::GUATAPARO);
        $this->assertSame([false, 'evaluate'], [$far['available'], $far['status']]);
        $this->assertSame('blocked', $this->quote(self::RED)['status']);
    }

    public function test_request_from_the_customer_to_the_order(): void
    {
        $this->allow(2, ['view_requests', 'receive_alerts', 'take_request', 'send_offer', 'refer_request']);
        $this->allow(3, ['view_requests', 'receive_alerts', 'take_request', 'send_offer']);
        $case = $this->ask('carrito-de-prueba-1');
        $this->assertSame(['VL-001', 'pending', null], [$case['code'], $case['status'], $case['price']]);
        $this->assertSame($case['token'], $this->ask('carrito-de-prueba-1')['token']);
        $this->assertNotSame($case['token'], $this->ask('carrito-de-prueba-2')['token']);

        $this->as('ana')->getJson(self::URL.'inbox')->assertJsonCount(2, 'data')->assertJsonPath('data.0.late', false);
        Carbon::setTestNow(now()->addMinutes(6));
        $this->as('ana')->getJson(self::URL.'inbox')->assertJsonPath('data.0.late', true);

        $this->attend('ana', 1, ['step' => 'offer', 'price' => 10])->assertStatus(409);
        $this->attend('ana', 1, ['step' => 'take'])->assertOk();
        $this->attend('luis', 1, ['step' => 'take'])->assertStatus(409)->assertJsonPath('message', 'La está atendiendo Ana.');
        $this->attend('luis', 1, ['step' => 'offer', 'price' => 3])->assertStatus(409);
        $this->attend('ana', 1, ['step' => 'offer', 'price' => 0])->assertStatus(403);
        $this->attend('ana', 1, ['step' => 'offer', 'price' => -1])->assertStatus(422);
        $this->attend('ana', 1, ['step' => 'no_coverage'])->assertStatus(403);
        $this->decide($case, 'accept')->assertStatus(422);
        $this->attend('ana', 1, ['step' => 'offer', 'price' => 10])->assertOk()->assertJsonPath('data.price', 10);

        $order = ['delivery_type' => 'delivery', 'branch_id' => 1, 'delivery_latitude' => self::GUATAPARO[0], 'delivery_longitude' => self::GUATAPARO[1], 'shipping_cost' => 10, 'delivery_request_token' => $case['token']];
        $this->assertOrderRejected($order);
        $this->decide($case, 'accept')->assertOk()->assertJsonPath('data.status', 'accepted');
        $this->assertOrderRejected(['shipping_cost' => 1] + $order);
        $this->assertOrderRejected(['delivery_latitude' => 10.2] + $order);
        $this->assertOrderRejected(['delivery_request_token' => null] + $order);
        $service = app(DeliveryRequestService::class);
        $row = $service->checkOrder($order);
        $service->attachOrder($row, 77);
        $this->assertOrderRejected($order);
        // La oferta no cambia el tabulador: el próximo envío a Guataparo vuelve a valoración.
        $this->assertSame('evaluate', $this->quote(self::GUATAPARO)['status']);
    }

    public function test_offers_expire_and_the_address_change_cancels(): void
    {
        $this->allow(2, ['view_requests', 'take_request', 'send_offer', 'refer_request', 'view_history']);
        $case = $this->ask('carrito-de-prueba-1');
        $this->attend('ana', 1, ['step' => 'take']);
        $this->attend('ana', 1, ['step' => 'offer', 'price' => 10]);
        Carbon::setTestNow(now()->addMinutes(14));
        $this->getJson(self::URL.'requests/'.$case['token'])->assertJsonPath('data.status', 'sent');
        Carbon::setTestNow(now()->addMinutes(2));
        $this->getJson(self::URL.'requests/'.$case['token'])->assertJsonPath('data.status', 'expired');
        $this->decide($case, 'accept')->assertStatus(422);

        $new = $this->ask('carrito-de-prueba-1');
        $this->assertNotSame($case['token'], $new['token']);
        $moved = $this->ask('carrito-de-prueba-1', [10.1930, -68.0600]);
        $this->getJson(self::URL.'requests/'.$new['token'])->assertJsonPath('data.status', 'changed');

        $this->attend('ana', 3, ['step' => 'take']);
        $this->attend('ana', 3, ['step' => 'refer'])->assertOk();
        $this->attend('ana', 3, ['step' => 'take'])->assertStatus(403);
        $this->attend('jefe', 3, ['step' => 'take'])->assertOk();
        $this->attend('jefe', 3, ['step' => 'no_coverage'])->assertOk();
        $this->getJson(self::URL.'requests/'.$moved['token'])->assertJsonPath('data.status', 'no_coverage');
        $this->as('ana')->getJson(self::URL.'branches/1/requests?scope=all')->assertOk()->assertJsonCount(3, 'data');
        $this->as('luis')->getJson(self::URL.'branches/1/requests')->assertStatus(403);
    }

    public function test_a_case_is_not_stuck_when_its_owner_loses_the_permission(): void
    {
        $actions = ['view_requests', 'take_request', 'send_offer'];
        $this->allow(2, $actions);
        $this->allow(3, $actions);
        $this->ask('carrito-de-prueba-1');
        $this->attend('ana', 1, ['step' => 'take'])->assertOk();
        $this->allow(2, []);
        $this->attend('ana', 1, ['step' => 'offer', 'price' => 10])->assertStatus(403);
        $this->attend('luis', 1, ['step' => 'take'])->assertOk()->assertJsonPath('data.assigned_name', 'Luis');
    }

    public function test_the_server_checks_the_delivery_cost_of_the_order(): void
    {
        $order = ['delivery_type' => 'delivery', 'branch_id' => 1, 'delivery_latitude' => self::MORRO[0], 'delivery_longitude' => self::MORRO[1], 'shipping_cost' => 4];
        $service = app(DeliveryRequestService::class);
        $this->assertNull($service->checkOrder($order));
        $this->assertNull($service->checkOrder(['delivery_type' => 'pickup'] + $order));
        $this->assertOrderRejected(['shipping_cost' => 0] + $order);
        $this->assertOrderRejected(['delivery_latitude' => self::RED[0], 'delivery_longitude' => self::RED[1]] + $order);
        $this->postJson(self::URL.'requests', ['cart_key' => 'carrito-de-prueba-9', 'branch_id' => 1, 'latitude' => self::RED[0], 'longitude' => self::RED[1]])->assertStatus(422);
    }

    /** Solo Valencia atiende valoraciones por ahora: las demás sedes siguen sin entregar más allá de 12 km. */
    public function test_other_branches_do_not_ask_for_a_price_yet(): void
    {
        $url = self::URL.'quote?latitude=10.39&longitude=-67.58838&branch_id=2';
        $this->getJson($url)->assertOk()->assertJsonPath('status', 'blocked')->assertJsonPath('available', false);
    }

    public function test_panel_accounts_need_a_real_session(): void
    {
        Schema::create('permissions', function (Blueprint $t) { $t->increments('permission_id'); $t->string('name'); $t->string('slug'); $t->text('description')->nullable(); $t->timestamps(); });
        Schema::create('role_permission', function (Blueprint $t) { $t->integer('role_id'); $t->integer('permission_id'); });
        $fake = ['X-User-Id' => 1, 'X-Actor-Role' => 'superadmin'];
        foreach (['users', 'users/1', 'user-roles', 'permissions', 'panel-access/requests'] as $path) {
            $this->getJson('/api/v1/'.$path, $fake)->assertStatus(401);
        }
        $this->putJson('/api/v1/users/2', ['role_id' => 1], $fake)->assertStatus(401);
        $this->postJson('/api/v1/panel-access/decision', ['id' => 1, 'status' => 'paused'], $fake)->assertStatus(401);

        // Sin la sección de usuarios solo se lee.
        $this->as('ana')->getJson('/api/v1/user-roles/2')->assertOk();
        $this->as('ana')->putJson('/api/v1/users/3', ['name' => 'Otro'])->assertStatus(403);
        $this->as('ana')->postJson('/api/v1/panel-access/decision', ['id' => 1, 'status' => 'paused'])->assertStatus(403);

        // Con ella maneja cuentas comunes, sin poder subir a nadie de rango.
        DB::table('user_roles')->where('role_id', 2)->update(['role_name' => 'recursos', 'permissions' => '["users","user_roles"]']);
        $this->as('ana')->putJson('/api/v1/users/3', ['name' => 'Otro'])->assertOk();
        $this->as('ana')->putJson('/api/v1/users/3', ['role_id' => 1])->assertStatus(403);
        $this->as('ana')->putJson('/api/v1/users/3', ['user_type' => 'Superadmin'])->assertStatus(403);
        $this->as('ana')->deleteJson('/api/v1/users/1')->assertStatus(403);
        $this->as('ana')->putJson('/api/v1/user-roles/2', ['permissions' => 'all'])->assertStatus(403);

        $this->as('jefe')->putJson('/api/v1/users/3', ['role_id' => 1])->assertOk();
        $this->as('jefe')->getJson('/api/v1/panel-access/requests')->assertOk();
    }

    private function as(string $token): static
    {
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    private function allow(int $userId, array $actions): void
    {
        $this->as('jefe')->putJson(self::URL.'branches/1/people', ['user_id' => $userId, 'actions' => $actions])->assertOk();
    }

    private function draft(string $who): array
    {
        return $this->as($who)->getJson(self::URL.'branches/1/config')->assertOk()->json('data');
    }

    private function quote(array $point): array
    {
        return $this->getJson(self::URL.'quote?latitude='.$point[0].'&longitude='.$point[1])->assertOk()->json();
    }

    private function ask(string $cart, array $point = self::GUATAPARO): array
    {
        return $this->postJson(self::URL.'requests', ['cart_key' => $cart, 'branch_id' => 1, 'latitude' => $point[0], 'longitude' => $point[1], 'subtotal' => 20])->assertStatus(201)->json('data');
    }

    private function attend(string $who, int $id, array $data): \Illuminate\Testing\TestResponse
    {
        return $this->as($who)->postJson(self::URL.'branches/1/requests/'.$id, $data);
    }

    private function decide(array $case, string $decision): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(self::URL.'requests/'.$case['token'].'/decision', ['decision' => $decision]);
    }

    private function assertOrderRejected(array $order): void
    {
        try {
            app(DeliveryRequestService::class)->checkOrder($order);
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());

            return;
        }
        $this->fail('El pedido debía rechazarse.');
    }

    private function morroZone(): array
    {
        return ['id' => 'morro', 'name' => 'El Morro I', 'rule' => 'fixed', 'price' => 2, 'active' => true, 'destination_id' => 'D20',
            'coords' => [[-67.963488, 10.2159992], [-67.956964, 10.2165553], [-67.9571353, 10.2214538], [-67.9634001, 10.2209943]]];
    }
}
