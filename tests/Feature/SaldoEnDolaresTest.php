<?php

namespace Tests\Feature;

use App\Models\{Evento, Grado, Inscripcion, Persona};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\AuthenticatedTestCase;

class SaldoEnDolaresTest extends AuthenticatedTestCase
{
    use RefreshDatabase;

    private function crearInscripcion(bool $jefe = false): Inscripcion
    {
        $grado = Grado::firstOrCreate(['nombre' => '2do Dan']);
        $persona = Persona::create(['primer_nombre' => 'Walter', 'primer_apellido' => 'Prueba', 'sexo' => 'Masculino', 'grado_id' => $grado->id]);
        $evento = Evento::create(['nombre' => 'Seminario', 'fecha_inicio' => '2026-12-10', 'fecha_final' => '2026-12-12', 'lugar' => 'Coliseo', 'ciudad' => 'La Paz', 'tipo_cambio' => '12']);
        $evento->grados()->attach($grado, ['costo' => '600', 'costo_usd' => '50']);
        return Inscripcion::create(['persona_id' => $persona->id, 'evento_id' => $evento->id, 'cargo' => 'Participante', 'jefe_dojo' => $jefe]);
    }

    public function test_pago_historico_en_dolares_cancela_tarifa_de_jefe(): void
    {
        $inscripcion = $this->crearInscripcion(true);
        $inscripcion->pagos()->create(['moneda' => 'USD', 'monto_original' => '100', 'monto' => '1170', 'tipo_cambio' => '11.70', 'fecha' => '2026-01-01']);
        $this->get(route('inscripciones.pagos.create', $inscripcion))->assertOk()
            ->assertViewHas('saldoPendiente', '0.00')->assertSee('USD 100,00')->assertDontSee('Equivale a Bs');
        $this->get(route('inscripciones.index', ['evento_id' => $inscripcion->evento_id]))->assertOk()->assertSee('$us 100,00')->assertSee('Bs 0,00');
    }

    public function test_pagos_en_bolivianos_y_saldo_en_ambas_monedas(): void
    {
        $inscripcion = $this->crearInscripcion();
        foreach (['200', '300'] as $monto) $inscripcion->pagos()->create(['moneda' => 'BOB', 'monto' => $monto, 'fecha' => '2026-01-01']);
        $this->get(route('inscripciones.pagos.create', $inscripcion))->assertOk()->assertSee('$us 8,33 / Bs 100,00');
        $this->get(route('inscripciones.index', ['evento_id' => $inscripcion->evento_id]))->assertOk()->assertSee('$us 8,33 / Bs 100,00');
        $this->get(route('inscripciones.imprimir', ['evento_id' => $inscripcion->evento_id]))->assertOk()->assertSee('100.00')->assertSee('8.33');
    }

    public function test_nuevos_pagos_mixtos_usan_tipo_del_evento_y_descuento(): void
    {
        $inscripcion = $this->crearInscripcion();
        $url = route('inscripciones.pagos.store', $inscripcion);
        $this->post($url, ['moneda' => 'BOB', 'monto' => '120', 'fecha' => '2026-01-01'])->assertSessionHasNoErrors();
        $this->post($url, ['moneda' => 'USD', 'monto' => '40', 'fecha' => '2026-01-02'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pagos', ['inscripcion_id' => $inscripcion->id, 'moneda' => 'USD', 'monto' => '40', 'monto_original' => '40']);
        $inscripcion->evento->update(['tipo_cambio' => '15']);
        $this->get($url)->assertOk()->assertSee('$us 2,00 / Bs 30,00')->assertSee('TC 15,00');
        $this->get(route('inscripciones.index', ['evento_id' => $inscripcion->evento_id]))->assertOk()->assertSee('$us 2,00 / Bs 30,00');
        $inscripcion2 = $this->crearInscripcion();
        $url2 = route('inscripciones.pagos.store', $inscripcion2);
        $this->post($url2, ['moneda' => 'BOB', 'monto' => '100', 'fecha' => '2026-01-01', 'pago_total' => 1])->assertSessionHasNoErrors();
        $this->get($url2)->assertOk()->assertViewHas('saldoPendiente', fn ($saldo) => (float) $saldo === 0.0);
        $this->delete(route('inscripciones.pagos.destroy', [$inscripcion2, $inscripcion2->pagos()->first()]))->assertRedirect();
        $this->get($url2)->assertOk()->assertViewHas('saldoPendiente', '50.00');
    }

    public function test_pago_y_descuento_historico_utilizan_el_tipo_vigente_del_evento(): void
    {
        $inscripcion = $this->crearInscripcion();
        $inscripcion->pagos()->create(['moneda' => 'BOB', 'monto' => '240', 'descuento' => '120', 'tipo_cambio' => '10', 'fecha' => '2026-01-01']);
        $this->get(route('inscripciones.pagos.create', $inscripcion))->assertOk()
            ->assertSee('$us 20,00 / Bs 240,00')->assertSee('Equivale a $us 20,00')->assertSee('TC 12,00');
        $inscripcion->evento->update(['tipo_cambio' => '15']);
        $this->get(route('inscripciones.pagos.create', $inscripcion))->assertOk()
            ->assertSee('$us 26,00 / Bs 390,00')->assertSee('Equivale a $us 16,00')->assertSee('TC 15,00');
    }

    public function test_pago_en_dolares_no_necesita_tipo_de_cambio(): void
    {
        $inscripcion = $this->crearInscripcion(true);
        $inscripcion->evento->update(['tipo_cambio' => null]);
        $url = route('inscripciones.pagos.store', $inscripcion);
        $this->post($url, ['moneda' => 'USD', 'monto' => '100', 'fecha' => '2026-01-01'])->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertViewHas('saldoPendiente', '0.00');
        $this->post($url, ['moneda' => 'BOB', 'monto' => '100', 'fecha' => '2026-01-01'])->assertSessionHasErrors('moneda');
    }
    public function test_impresion_exige_saldo_cero_en_rutas_individuales_y_lote(): void
    {
        $pendiente = $this->crearInscripcion();
        $otraPersona = Persona::create(['primer_nombre' => 'Ana', 'primer_apellido' => 'Invitada', 'sexo' => 'Femenino', 'grado_id' => $pendiente->persona->grado_id]);
        $gratuita = Inscripcion::create(['persona_id' => $otraPersona->id, 'evento_id' => $pendiente->evento_id, 'cargo' => 'Invitado', 'invitado_sin_costo' => true]);
        $datos = ['evento_id' => $pendiente->evento_id, 'inscripciones' => [$pendiente->id, $gratuita->id]];
        $this->get(route('inscripciones.certificado', $pendiente))->assertRedirect()->assertSessionHas('error');
        $this->get(route('inscripciones.credencial', $pendiente))->assertRedirect()->assertSessionHas('error');
        $this->get(route('personas.credencial', [$pendiente->persona, 'inscripcion' => $pendiente->id]))->assertRedirect()->assertSessionHas('error');
        $this->post(route('inscripciones.credenciales-lote'), $datos)->assertSessionHasErrors('inscripciones');
        $this->post(route('inscripciones.credenciales-lote'), $datos + ['pdf' => 1])->assertSessionHasErrors('inscripciones');
        $this->get(route('inscripciones.index', ['evento_id' => $pendiente->evento_id]))->assertSee('Impresión bloqueada: saldo pendiente');
        $pendiente->pagos()->create(['moneda' => 'USD', 'monto' => '40', 'monto_original' => '40', 'descuento_usd' => '10', 'fecha' => '2026-01-01']);
        $this->get(route('inscripciones.certificado', $pendiente))->assertOk();
        $this->get(route('inscripciones.credencial', $pendiente))->assertOk();
        $this->get(route('personas.credencial', [$pendiente->persona, 'inscripcion' => $pendiente->id]))->assertOk();
        $this->post(route('inscripciones.credenciales-lote'), $datos)->assertOk();
        $this->post(route('inscripciones.credenciales-lote'), $datos + ['pdf' => 1])->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
    public function test_impresion_ignora_residuo_de_conversion_pero_bloquea_deuda_visible(): void
    {
        $inscripcion = $this->crearInscripcion();
        for ($i = 0; $i < 6; $i++) {
            $inscripcion->pagos()->create(['moneda' => 'BOB', 'monto' => '100', 'fecha' => '2026-01-01']);
        }
        $persona = Persona::create(['primer_nombre' => 'Ana', 'primer_apellido' => 'Invitada', 'sexo' => 'Femenino', 'grado_id' => $inscripcion->persona->grado_id]);
        $invitada = Inscripcion::create(['persona_id' => $persona->id, 'evento_id' => $inscripcion->evento_id, 'cargo' => 'Invitado', 'invitado_sin_costo' => true]);
        $lote = ['evento_id' => $inscripcion->evento_id, 'inscripciones' => [$inscripcion->id, $invitada->id]];
        $this->get(route('inscripciones.index', ['evento_id' => $inscripcion->evento_id]))
            ->assertSee('$us 0,00 / Bs 0,00')->assertDontSee('Impresión bloqueada: saldo pendiente');
        $this->get(route('inscripciones.certificado', $inscripcion))->assertOk();
        $this->get(route('inscripciones.credencial', $inscripcion))->assertOk();
        $this->post(route('inscripciones.credenciales-lote'), $lote)->assertOk();
        $inscripcion->pagos()->first()->update(['monto' => '99.99']);
        $this->get(route('inscripciones.index', ['evento_id' => $inscripcion->evento_id]))
            ->assertSee('Bs 0,01')->assertSee('Impresión bloqueada: saldo pendiente');
        $this->get(route('inscripciones.certificado', $inscripcion))->assertRedirect();
        $this->get(route('inscripciones.credencial', $inscripcion))->assertRedirect();
        $this->post(route('inscripciones.credenciales-lote'), $lote)->assertSessionHasErrors('inscripciones');
    }
    public function test_impresion_se_bloquea_con_cualquier_saldo_positivo(): void
    {
        $inscripcion = $this->crearInscripcion();
        $invitado = $this->crearInscripcion();
        $invitado->update(['invitado_sin_costo' => true]);
        $invitado->update(['evento_id' => $inscripcion->evento_id]);
        $pago = $inscripcion->pagos()->create(['moneda' => 'USD', 'monto' => '49', 'monto_original' => '49', 'fecha' => '2026-01-01']);
        $lote = ['evento_id' => $inscripcion->evento_id, 'inscripciones' => [$inscripcion->id, $invitado->id]];
        $this->get(route('inscripciones.certificado', $inscripcion))->assertRedirect();
        $this->get(route('inscripciones.credencial', $inscripcion))->assertRedirect();
        $this->post(route('inscripciones.credenciales-lote'), $lote)->assertSessionHasErrors('inscripciones');
        $pago->update(['monto' => '49.99', 'monto_original' => '49.99']);
        $this->get(route('inscripciones.certificado', $inscripcion))->assertRedirect();
        $this->get(route('inscripciones.credencial', $inscripcion))->assertRedirect();
        $this->post(route('inscripciones.credenciales-lote'), $lote)->assertSessionHasErrors('inscripciones');
        $pago->update(['monto' => '50', 'monto_original' => '50']);
        $this->get(route('inscripciones.certificado', $inscripcion))->assertOk();
        $this->get(route('inscripciones.credencial', $inscripcion))->assertOk();
        $this->post(route('inscripciones.credenciales-lote'), $lote)->assertOk();
    }
}
