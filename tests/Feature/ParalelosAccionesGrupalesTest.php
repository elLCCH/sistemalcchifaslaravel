<?php

namespace Tests\Feature;

use App\Http\Middleware\AuditMiddleware;
use App\Models\Planteladministrativos;
use App\Models\Usuarioslcchs;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ParalelosAccionesGrupalesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $this->withoutMiddleware(AuditMiddleware::class);
        Schema::create('planteladministrativos', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('instituciones_id')->nullable();
            $table->string('Tipo');
            $table->timestamps();
        });
        Schema::create('usuarioslcchs', function (Blueprint $table) {
            $table->increments('id');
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
        Schema::create('planteldocentes', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('instituciones_id');
        });
        Schema::create('infoestudiantesifas', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('estudiantesifas_id');
            $table->integer('instituciones_id');
            $table->string('InstrumentoMusical')->nullable();
            $table->string('InstrumentoMusicalSecundario')->nullable();
            $table->integer('planteldocadmins_id')->nullable();
            $table->timestamps();
        });
        DB::table('infoestudiantesifas')->insert([
            ['id' => 1, 'estudiantesifas_id' => 10, 'instituciones_id' => 1, 'InstrumentoMusical' => 'PIANO', 'InstrumentoMusicalSecundario' => 'VIOLIN'],
            ['id' => 2, 'estudiantesifas_id' => 11, 'instituciones_id' => 1, 'InstrumentoMusical' => 'PIANO', 'InstrumentoMusicalSecundario' => 'VIOLIN'],
            ['id' => 3, 'estudiantesifas_id' => 10, 'instituciones_id' => 2, 'InstrumentoMusical' => 'PIANO', 'InstrumentoMusicalSecundario' => 'VIOLIN'],
        ]);
        DB::table('planteldocentes')->insert(['id' => 1, 'instituciones_id' => 1]);
    }

    private function tokenAdministrativo(): string
    {
        return Planteladministrativos::create(['Tipo' => 'SECRETARIO(A)', 'instituciones_id' => 1])
            ->createToken('test', ['SECRETARIO(A)'])->plainTextToken;
    }

    public function test_actualiza_solo_inscripciones_seleccionadas_y_permite_vaciar_valor(): void
    {
        $token = $this->tokenAdministrativo();
        $this->withToken($token)->putJson('/api/infoestudiantesifas/bulk-instrumento', [
            'ids' => [1], 'instituciones_id' => 1, 'field' => 'InstrumentoMusical', 'value' => 'GUITARRA',
        ])->assertOk();
        $this->withToken($token)->putJson('/api/infoestudiantesifas/bulk-instrumento', [
            'ids' => [1, 2], 'instituciones_id' => 1, 'field' => 'InstrumentoMusicalSecundario', 'value' => '',
        ])->assertOk();
        $this->assertDatabaseHas('infoestudiantesifas', ['id' => 1, 'InstrumentoMusical' => 'GUITARRA', 'InstrumentoMusicalSecundario' => '']);
        $this->assertDatabaseHas('infoestudiantesifas', ['id' => 2, 'InstrumentoMusical' => 'PIANO', 'InstrumentoMusicalSecundario' => '']);
        $this->assertDatabaseHas('infoestudiantesifas', ['id' => 3, 'InstrumentoMusical' => 'PIANO', 'InstrumentoMusicalSecundario' => 'VIOLIN']);
    }

    public function test_rechaza_inscripciones_ajenas_o_inexistentes_sin_actualizar_ninguna(): void
    {
        $token = $this->tokenAdministrativo();
        foreach ([3, 999] as $id) {
            $this->withToken($token)->putJson('/api/infoestudiantesifas/bulk-instrumento', [
                'ids' => [1, $id], 'instituciones_id' => 1, 'field' => 'InstrumentoMusical', 'value' => 'GUITARRA',
            ])->assertUnprocessable();
            $this->withToken($token)->putJson('/api/infoestudiantesifas/bulk-docente', [
                'ids' => [1, $id], 'instituciones_id' => 1, 'field' => 'planteldocadmins_id', 'docente_id' => 1,
            ])->assertUnprocessable();
        }
        $this->assertDatabaseHas('infoestudiantesifas', ['id' => 1, 'InstrumentoMusical' => 'PIANO', 'planteldocadmins_id' => null]);
        $this->assertDatabaseHas('infoestudiantesifas', ['id' => 3, 'InstrumentoMusical' => 'PIANO', 'planteldocadmins_id' => null]);
    }

    public function test_docente_se_asigna_solo_a_las_inscripciones_de_la_institucion(): void
    {
        $token = $this->tokenAdministrativo();
        $this->withToken($token)->putJson('/api/infoestudiantesifas/bulk-docente', [
            'ids' => [1, 2], 'instituciones_id' => 1, 'field' => 'planteldocadmins_id', 'docente_id' => 1,
        ])->assertOk();
        $this->assertDatabaseHas('infoestudiantesifas', ['id' => 1, 'planteldocadmins_id' => 1]);
        $this->assertDatabaseHas('infoestudiantesifas', ['id' => 2, 'planteldocadmins_id' => 1]);
        $this->assertDatabaseHas('infoestudiantesifas', ['id' => 3, 'planteldocadmins_id' => null]);
    }

    public function test_valida_institucion_campo_y_permisos(): void
    {
        $token = $this->tokenAdministrativo();
        $payload = ['ids' => [3], 'instituciones_id' => 2, 'field' => 'InstrumentoMusical', 'value' => 'GUITARRA'];
        $this->withToken($token)->putJson('/api/infoestudiantesifas/bulk-instrumento', $payload)->assertForbidden();
        $this->withToken($token)->putJson('/api/infoestudiantesifas/bulk-instrumento', array_merge($payload, [
            'instituciones_id' => 1, 'field' => 'instituciones_id',
        ]))->assertUnprocessable();
        $this->withToken($token)->putJson('/api/infoestudiantesifas/bulk-instrumento', array_merge($payload, [
            'instituciones_id' => 1, 'value' => str_repeat('A', 101),
        ]))->assertUnprocessable();

        $sinPermiso = Planteladministrativos::create(['Tipo' => 'PRACTICANTE', 'instituciones_id' => 1])
            ->createToken('test', ['PRACTICANTE'])->plainTextToken;
        app('auth')->forgetGuards();
        $this->withToken($sinPermiso)->putJson('/api/infoestudiantesifas/bulk-instrumento', $payload)->assertForbidden();
        $this->assertDatabaseHas('infoestudiantesifas', ['id' => 3, 'InstrumentoMusical' => 'PIANO']);
    }

    public function test_creador_debe_indicar_institucion_y_no_puede_mezclar_inscripciones(): void
    {
        $token = Usuarioslcchs::create(['Tipo' => 'CREADOR'])->createToken('test', ['CREADOR'])->plainTextToken;
        $this->withToken($token)->putJson('/api/infoestudiantesifas/bulk-instrumento', [
            'ids' => [3], 'field' => 'InstrumentoMusical', 'value' => 'GUITARRA',
        ])->assertUnprocessable();
        $this->withToken($token)->putJson('/api/infoestudiantesifas/bulk-instrumento', [
            'ids' => [1, 3], 'instituciones_id' => 2, 'field' => 'InstrumentoMusical', 'value' => 'GUITARRA',
        ])->assertUnprocessable();
        $this->withToken($token)->putJson('/api/infoestudiantesifas/bulk-instrumento', [
            'ids' => [3], 'instituciones_id' => 2, 'field' => 'InstrumentoMusical', 'value' => 'GUITARRA',
        ])->assertOk();
        $this->assertDatabaseHas('infoestudiantesifas', ['id' => 1, 'InstrumentoMusical' => 'PIANO']);
        $this->assertDatabaseHas('infoestudiantesifas', ['id' => 3, 'InstrumentoMusical' => 'GUITARRA']);
    }

    public function test_administrativo_sin_institucion_no_puede_elegir_otra(): void
    {
        $token = Planteladministrativos::create(['Tipo' => 'SECRETARIO(A)', 'instituciones_id' => null])
            ->createToken('test', ['SECRETARIO(A)'])->plainTextToken;
        $this->withToken($token)->putJson('/api/infoestudiantesifas/bulk-instrumento', [
            'ids' => [3], 'instituciones_id' => 2, 'field' => 'InstrumentoMusical', 'value' => 'GUITARRA',
        ])->assertForbidden();
        $this->assertDatabaseHas('infoestudiantesifas', ['id' => 3, 'InstrumentoMusical' => 'PIANO']);
    }
}
