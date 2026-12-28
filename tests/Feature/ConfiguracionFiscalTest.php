<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ConfiguracionFiscalTest extends TestCase
{
    private const URL = '/api/v1/configuracion/fiscal';

    private const CLAVE = 'clave-ficticia-de-prueba';

    private const RUC = '20123456786';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::getDatabaseName());
        Http::preventStrayRequests();
        Storage::fake('certificados_fiscales');
        (require database_path('migrations/2026_12_05_000000_create_access_tables.php'))->up();
        DB::unprepared(<<<'SQL'
            CREATE TABLE tbl_empresa (id INTEGER PRIMARY KEY, ruc TEXT UNIQUE, razon_social TEXT,
                direccion TEXT, ubigeo TEXT, departamento TEXT, provincia TEXT, distrito TEXT, regimen TEXT, activo INTEGER);
            CREATE TABLE tbl_series (id INTEGER PRIMARY KEY, id_empresa INTEGER, tipo INTEGER, serie TEXT, contador INTEGER, activo INTEGER,
                UNIQUE(id_empresa, tipo, serie));
            CREATE TABLE tbl_comprobantes (id INTEGER PRIMARY KEY, id_serie INTEGER, correlativo INTEGER);
            CREATE TABLE tbl_auditoria (id INTEGER PRIMARY KEY, id_usuario INTEGER, entidad TEXT, id_entidad TEXT, accion TEXT,
                detalle TEXT, fecha_hora TEXT);
        SQL);
        (require database_path('migrations/2026_12_27_030000_create_fiscal_setup.php'))->up();
        DB::connection()->setDatabaseName('tienda_caja');
        config(['comprobantes.produccion_base' => 'tienda_caja', 'comprobantes.fecha_inicio_produccion' => '2027-01-01']);
        $this->travelTo(now('America/Lima')->setDate(2027, 1, 1)->setTime(9, 0));
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
    }

    public function test_acceso_restringido_y_confirmacion_de_contrasena(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $vendedor = User::create(['nombre_usuario' => 'vendedor_fiscal', 'contrasena' => self::CLAVE]);
        $this->actingAs($vendedor)->getJson(self::URL)->assertForbidden();
        $this->postJson(self::URL.'/preparar')->assertForbidden();

        $admin = $this->administrador();
        $this->actingAs($admin)->withSession(['password_hash_web' => $admin->getAuthPassword()]);
        $this->putJson(self::URL.'/emisor', ['password' => 'incorrecta'] + $this->emisor())->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        $this->assertDatabaseCount('tbl_configuracion_fiscal', 0);
        $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.15']);
        $this->putJson(self::URL.'/emisor', ['password' => self::CLAVE] + $this->emisor())->assertForbidden();
        $this->assertDatabaseCount('tbl_configuracion_fiscal', 0);
    }

    public function test_preparacion_respeta_fecha_base_y_ultimo_correlativo(): void
    {
        $this->actingAs($this->administrador());
        $this->putJson(self::URL.'/emisor', ['password' => self::CLAVE] + $this->emisor())->assertOk();
        $datos = ['ultimo_b001' => 3850, 'corte_confirmado' => true, 'password' => self::CLAVE];

        $this->travelTo(now('America/Lima')->subDay());
        $this->postJson(self::URL.'/preparar', $datos)->assertConflict();
        $this->travelTo(now('America/Lima')->addDay());
        config(['comprobantes.beta_base' => 'tienda_caja']);
        $this->postJson(self::URL.'/preparar', $datos)->assertConflict();
        $this->assertDatabaseCount('tbl_series', 0);
        config(['comprobantes.beta_base' => null]);
        $this->postJson(self::URL.'/preparar', $datos)->assertOk()
            ->assertJsonPath('siguientes.B001', 3851)->assertJsonPath('siguientes.F001', 1);
        $this->assertDatabaseHas('tbl_empresa', ['codigo_establecimiento' => '0001']);
        $b001 = DB::table('tbl_series')->where('serie', 'B001')->value('id');
        DB::table('tbl_comprobantes')->insert(['id_serie' => $b001, 'correlativo' => 3852]);
        $this->postJson(self::URL.'/preparar', $datos)->assertConflict();
        $this->assertDatabaseHas('tbl_series', ['serie' => 'B001', 'contador' => 3850]);
        $this->assertDatabaseHas('tbl_series', ['serie' => 'F001', 'contador' => 0]);
        $this->postJson(self::URL.'/activar', ['password' => self::CLAVE])->assertConflict();
        $this->getJson(self::URL)->assertJsonPath('activar_disponible', false)->assertJsonPath('siguientes.B001', 3853);
        Http::assertNothingSent();
    }

    public function test_certificado_y_sol_se_guardan_sin_devolver_los_secretos(): void
    {
        $this->actingAs($this->administrador());
        $this->putJson(self::URL.'/emisor', ['password' => self::CLAVE] + $this->emisor())->assertOk();
        $claveCertificado = '  clave-certificado-fixture  ';
        $archivo = UploadedFile::fake()->createWithContent('fixture.p12', $this->certificado($claveCertificado));
        $this->postJson(self::URL.'/certificado', [
            'password' => self::CLAVE, 'certificado' => $archivo, 'password_certificado' => $claveCertificado,
        ])->assertOk()->assertJsonPath('certificado.ruc', self::RUC)
            ->assertJsonMissingPath('certificado.ruta')->assertDontSee('clave-certificado-fixture');

        $this->putJson(self::URL.'/sol', [
            'password' => self::CLAVE, 'usuario_sol' => 'SOLFIXTURE', 'password_sol' => '  secreto-sol-fixture  ',
        ])->assertOk()->assertJsonPath('sol_configurado', true)->assertDontSee('secreto-sol-fixture')->assertDontSee('SOLFIXTURE');

        $config = DB::table('tbl_configuracion_fiscal')->find(1);
        Storage::disk('certificados_fiscales')->assertExists($config->ruta_certificado);
        $this->assertSame($claveCertificado, Crypt::decryptString($config->clave_certificado));
        $this->assertSame('  secreto-sol-fixture  ', Crypt::decryptString($config->clave_sol));
        $this->assertStringNotContainsString('secreto-sol-fixture', $config->clave_sol);
        $this->assertStringNotContainsString('secreto-sol-fixture', implode('', DB::table('tbl_auditoria')->pluck('detalle')->all()));
        $this->getJson(self::URL)->assertDontSee($config->ruta_certificado);
        Http::assertNothingSent();
    }

    public function test_precarga_un_emisor_activo_sin_confirmar_el_local_predeterminado_ni_guardar_un_borrador(): void
    {
        $this->actingAs($this->administrador());
        $emisor = array_replace($this->emisor(), ['codigo_establecimiento' => '0000']);
        DB::table('tbl_empresa')->insert($emisor + ['activo' => true]);
        DB::table('tbl_empresa')->insert(array_replace($emisor, ['ruc' => '20123456787']) + ['activo' => false]);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('emisor.ruc', self::RUC)
            ->assertJsonPath('emisor.ubigeo', '080108')->assertJsonPath('emisor.codigo_establecimiento', '')
            ->assertJsonPath('emisor_guardado', false);
        $this->assertDatabaseCount('tbl_configuracion_fiscal', 0);
        $this->putJson(self::URL.'/emisor', ['password' => self::CLAVE] + $this->emisor())->assertOk()
            ->assertJsonPath('emisor_guardado', true)->assertJsonPath('emisor.codigo_establecimiento', '0001');
        $this->assertDatabaseHas('tbl_empresa', ['ruc' => self::RUC, 'codigo_establecimiento' => '0000']);
    }

    private function administrador(): User
    {
        $admin = User::create(['nombre_usuario' => 'admin_fiscal', 'contrasena' => self::CLAVE]);
        $admin->rol = User::ADMINISTRADOR;
        $admin->save();

        return $admin;
    }

    private function emisor(): array
    {
        return [
            'ruc' => self::RUC, 'razon_social' => 'Empresa ficticia', 'direccion' => 'Dirección ficticia',
            'ubigeo' => '080108', 'departamento' => 'Cusco', 'provincia' => 'Cusco', 'distrito' => 'Wanchaq',
            'regimen' => 'Régimen Especial', 'codigo_establecimiento' => '0001',
        ];
    }

    private function certificado(string $clave): string
    {
        $privada = openssl_pkey_new(['private_key_bits' => 2048]);
        $csr = openssl_csr_new(['commonName' => 'Prueba fiscal '.self::RUC], $privada);
        $certificado = openssl_csr_sign($csr, null, $privada, 1);
        $this->assertTrue(openssl_pkcs12_export($certificado, $archivo, $privada, $clave));

        return $archivo;
    }
}
