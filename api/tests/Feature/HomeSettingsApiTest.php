<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PanelActor;
use App\Support\Delivery\DeliveryTables;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HomeSettingsApiTest extends TestCase
{
    private const URL = '/api/v1/home-settings';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DeliveryTables::forget();

        Schema::create('user_roles', function (Blueprint $t) { $t->increments('role_id'); $t->string('role_name'); $t->text('permissions')->nullable(); $t->timestamps(); });
        Schema::create('users', function (Blueprint $t) { $t->increments('user_id'); $t->string('name'); $t->string('email'); $t->string('user_type')->nullable(); $t->integer('role_id')->nullable(); $t->integer('branch_id')->nullable(); $t->timestamps(); });
        Schema::create('panel_access_requests', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('status'); $t->string('session_token')->nullable(); $t->timestamps(); });
        Schema::create('panel_active_sessions', function (Blueprint $t) { $t->integer('user_id')->primary(); $t->integer('request_id'); $t->string('device_id')->nullable(); $t->string('session_token'); $t->timestamp('updated_at')->nullable(); });
        Schema::create('combos', function (Blueprint $t) { $t->increments('combo_id'); $t->string('name'); $t->string('image_url')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps(); });
        Schema::create('extras', function (Blueprint $t) { $t->increments('extra_id'); $t->string('title'); $t->string('image_url')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps(); });

        foreach ([12, 14, 15, 17, 18, 20, 21, 22, 32] as $id) {
            DB::table('combos')->insert(['combo_id' => $id, 'name' => 'Combo '.$id, 'image_url' => '/storage/combos/'.$id.'.png']);
        }
        DB::table('extras')->insert([
            ['extra_id' => 15, 'title' => 'Brownie', 'image_url' => '/storage/extras/15.png'],
            ['extra_id' => 45, 'title' => 'Ensalada', 'image_url' => null],
        ]);
        DB::table('user_roles')->insert([['role_name' => 'superadmin'], ['role_name' => 'admin']]);
        DB::table('users')->insert([['name' => 'Jefe', 'email' => 'a@x.test', 'role_id' => 1], ['name' => 'Ana', 'email' => 'b@x.test', 'role_id' => 2]]);
        PanelActor::remember(User::find(1), 'jefe');
        $request = DB::table('panel_access_requests')->insertGetId(['user_id' => 2, 'status' => 'approved', 'session_token' => 'ana']);
        DB::table('panel_active_sessions')->insert(['user_id' => 2, 'request_id' => $request, 'session_token' => 'ana']);
    }

    protected function tearDown(): void
    {
        DeliveryTables::forget();
        parent::tearDown();
    }

    public function test_the_store_keeps_its_selection_until_someone_changes_it(): void
    {
        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.config.hero', 'combo-32')
            ->assertJsonPath('data.config.news', ['combo-32', 'extra-45'])
            ->assertJsonPath('data.hero.name', 'Combo 32');
        $this->assertFalse(Schema::hasTable('home_settings'));
    }

    public function test_only_the_superadmin_can_change_it(): void
    {
        $config = $this->config();
        $this->putJson(self::URL, $config)->assertStatus(401);
        $this->putJson(self::URL, $config, ['X-User-Id' => 1, 'X-Actor-Role' => 'superadmin'])->assertStatus(401);
        $this->put_('ana', $config)->assertStatus(403);
        $this->assertFalse(Schema::hasTable('home_settings'));
    }

    public function test_the_change_is_saved_and_public(): void
    {
        $config = $this->config();
        $config['hero'] = 'extra-15';
        $config['plans'][0] = ['label' => 'Para ti', 'items' => ['combo-15', 'extra-15']];
        $this->put_('jefe', $config)->assertOk();
        // Guardar otra vez actualiza la misma fila.
        $config['covers']['pollo'] = 'combo-21';
        $this->put_('jefe', $config)->assertOk();

        $response = $this->flushHeaders()->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.hero.name', 'Brownie')
            ->assertJsonPath('data.defaults.hero', 'combo-32');
        $this->assertEquals($config, $response->json('data.config'));
        $this->assertSame(1, DB::table('home_settings')->count());

        DB::table('extras')->where('extra_id', 15)->delete();
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.hero', null);
    }

    public function test_wrong_selections_are_rejected(): void
    {
        $cases = [
            ['hero', 'combo-999', 'ya no existe'],
            ['hero', 'extra-45', 'necesita una foto'],
            ['hero', '32', 'no es válida'],
            ['hero', null, 'Falta elegir'],
            ['news', ['combo-32', 'combo-32'], 'repetido'],
            ['news', ['combo-32'], 'no es válida'],
            ['plans.0.label', '', 'Falta elegir'],
            ['plans.0.label', str_repeat('a', 31), '30 letras'],
            ['covers.otra', 'combo-12', 'no es válida'],
        ];
        foreach ($cases as [$path, $value, $message]) {
            $config = $this->config();
            data_set($config, $path, $value);
            $response = $this->put_('jefe', $config)->assertStatus(422);
            $this->assertStringContainsString($message, $response->json('message'), $path);
        }
    }

    private function config(): array
    {
        return $this->getJson(self::URL)->json('data.config');
    }

    private function put_(string $token, array $config)
    {
        return $this->putJson(self::URL, $config, ['Authorization' => 'Bearer '.$token]);
    }
}
