{{-- Recepción documental física: dos tarjetas compactas. Sin evaluación; no cambia el estado de revisión. --}}
@if (!empty($recepcion))
    <section class="coord-panel recepcion-fisica" aria-labelledby="titulo-recepcion" data-recepcion-fisica>
        <h2 id="titulo-recepcion" class="admin001-encabezado"><span>Recepción documental física</span></h2>

        @if (session('recepcion_fisica'))
            <div class="anfeca-aviso anfeca-aviso--exito" role="status">{{ session('recepcion_fisica') }}</div>
        @endif
        @if ($errors->has('fotografias') || $errors->has('pago') || $errors->has('observacion'))
            <div class="anfeca-aviso anfeca-aviso--error" role="alert">{{ $errors->first() }}</div>
        @endif

        <div class="recepcion-tarjetas">
            @foreach ($recepcion['documentos'] as $doc)
                <article class="recepcion-tarjeta {{ $doc['entregado'] ? 'entregado' : 'pendiente' }}" data-recepcion-doc>
                    <h3>{{ $doc['descripcion'] }}</h3>
                    <p>
                        <span class="coord-insignia {{ $doc['entregado'] ? 'cargado' : 'no-cargado' }}">{{ $doc['entregado'] ? 'Recibido' : 'Pendiente' }}</span>
                        @if ($doc['entregado'] && $doc['fecha']) <small>{{ $doc['fecha'] }} {{ $doc['hora'] }}</small> @endif
                    </p>
                </article>
            @endforeach
        </div>

        @if ($recepcion['completada'])
            <p class="coord-documentos-leyenda">Recepción física completada.</p>
        @elseif ($recepcion['enviada'])
            <form method="POST" action="{{ route('coordinacion.solicitudes.recepcion', $recepcion['solicitud_id']) }}" class="recepcion-formulario">
                @csrf
                <label><input type="checkbox" name="fotografias" value="1" required> Recibí las fotografías físicas</label>
                <label><input type="checkbox" name="pago" value="1" required> Recibí el comprobante de pago original</label>
                <label>Observación (opcional)
                    <input type="text" name="observacion" maxlength="200" value="{{ old('observacion') }}"></label>
                <button type="submit" class="boton">Confirmar recepción física</button>
            </form>
        @endif
    </section>
@endif
