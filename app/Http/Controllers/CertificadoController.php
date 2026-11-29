<?php

namespace App\Http\Controllers;

use App\Models\Inscripcion;

class CertificadoController extends Controller
{
    public function show(Inscripcion $inscripcion)
    {
        $inscripcion->load(['persona.grado', 'evento.grados', 'pagos']);
        if (!$inscripcion->permiteImprimir()) {
            return redirect()->route('inscripciones.index', ['evento_id' => $inscripcion->evento_id])->with('error', 'No se puede imprimir el certificado: el participante tiene saldo pendiente.');
        }
        $persona = $inscripcion->persona;
        $evento = $inscripcion->evento;
        $esDan = $persona->grado->esDan();
        $nombreCertificado = ($esDan ? 'Sensei ' : '').$persona->nombre_completo;

        return response()->view('inscripciones.vercert', compact('inscripcion', 'persona', 'evento', 'nombreCertificado'))
            ->header('Cache-Control', 'private, no-store');
    }
}
