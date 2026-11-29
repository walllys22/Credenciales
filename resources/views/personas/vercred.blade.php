@extends('layouts.app')
@section('section', 'Inscripción / Credencial')
@section('title', 'Credencial')
@section('heading-icon')<i class="fa-regular fa-id-badge" aria-hidden="true"></i>@endsection
@section('actions')
    @if($inscripcion)<button type="button" class="btn btn-create btn-project" id="print-credential" data-action-style="print" aria-label="Imprimir" title="Imprimir"><i class="fa-solid fa-print" aria-hidden="true"></i><span class="button-label">Imprimir</span></button>@endif
    <a href="{{ route('inscripciones.index') }}" class="btn btn-close-page btn-project" data-action-style="close" aria-label="Cerrar" title="Cerrar"><i class="fa-solid fa-xmark" aria-hidden="true"></i><span class="button-label">Cerrar</span></a>
@endsection
@section('content')
@if(!$inscripcion)
    <div class="panel p-4"><h2>La persona no tiene inscripciones</h2><p class="mt-3">Para emitir la credencial de {{ $persona->nombre_completo }}, primero debe estar inscrita en un evento.</p><a class="btn btn-primary btn-project" href="{{ route('inscripciones.create') }}" data-action-style="save" aria-label="Registrar inscripción" title="Registrar inscripción"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><span class="button-label">Registrar inscripción</span></a></div>
@else
    @php($evento = $inscripcion->evento)
    <div class="credential-sheet" aria-label="Credencial de {{ $persona->nombre_completo }}">
        @include('inscripciones.credencial-caras')
        <section class="credential-side credential-file-section">
            <h2 class="credential-side-label">Ficha</h2>
            @include('personas.ficha', ['zoom' => true])
        </section>
    </div>
@endif
@endsection
@push('styles')
<link rel="stylesheet" href="{{ asset('css/credenciales.css') }}?v={{ hash_file('sha256', public_path('css/credenciales.css')) }}">
@endpush
@push('scripts')
<script src="{{ asset('js/credenciales.js') }}?v={{ filemtime(public_path('js/credenciales.js')) }}" defer></script>
@endpush
