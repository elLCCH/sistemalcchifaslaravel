<?php

namespace Tests\Feature;

use App\Http\Middleware\AuditMiddleware;
use App\Models\Planteladministrativos;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CarrerasRegimenTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $this->withoutMiddleware(AuditMiddleware::class);
        Schema::create('carreras', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('instituciones_id');
            $table->string('NombreCarrera')->nullable();
            $table->string('Regimen', 50)->nullable();
            $table->timestamps();
        });
        Schema::create('planteladministrativos', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('instituciones_id');
            $table->string('Tipo');
            $table->timestamps();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_modifica_regimen_y_lo_recupera_al_volver_a_consultar(): void
    {
        DB::table('carreras')->insert([
            'id' => 6, 'instituciones_id' => 1, 'NombreCarrera' => 'Arte', 'Regimen' => 'ANUAL',
        ]);
        $user = Planteladministrativos::create(['Tipo' => 'SECRETARIO(A)', 'instituciones_id' => 1]);
        $token = $user->createToken('test', ['SECRETARIO(A)'])->plainTextToken;

        $this->withToken($token)->putJson('/api/carreras/6', [
            'id' => 6, 'instituciones_id' => 1, 'NombreCarrera' => 'Arte', 'Regimen' => 'SEMESTRAL',
        ])->assertOk()->assertJsonPath('data.Regimen', 'SEMESTRAL');
        $this->assertDatabaseHas('carreras', ['id' => 6, 'Regimen' => 'SEMESTRAL']);
        $this->withToken($token)->getJson('/api/carreras/6')->assertOk()->assertJsonPath('data.Regimen', 'SEMESTRAL');
        $this->withToken($token)->getJson('/api/carreras')->assertOk()->assertJsonPath('data.0.Regimen', 'SEMESTRAL');
    }
}
