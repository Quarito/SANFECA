<section class="coord-panel"
         style="padding:16px;margin-bottom:16px;font-size:13px;">

    <h2 style="font-size:16px;margin:0 0 12px;color:#a51c30;">
        Registro y seguimiento de certificaciones
    </h2>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;">

        @foreach ([
            ['Primera vez enviadas', 'iniciales_enviadas', null],
            ['Refrendos enviados', 'refrendos_enviados', null],
            ['Total de solicitudes enviadas', 'enviadas', null],
            ['Solicitudes en borrador', 'borradores', null],
        ] as [$etiqueta, $clave, $enviadas])

            <div style="background:#f8fafc;border:1px solid #dbe4ef;border-radius:6px;padding:12px;">

                <div style="font-size:12px;color:#475569;">
                    {{ $etiqueta }}
                </div>

                <strong style="display:block;font-size:23px;color:#1e40af;">
                    {{ number_format($resumenTramites[$clave]) }}
                </strong>

                @if ($enviadas)
                    <span style="font-size:12px;">
                        Enviadas: {{ $resumenTramites[$enviadas] }}
                    </span>
                @endif

            </div>

        @endforeach

    </div>



    <form method="GET"
          action="{{ route('coordinacion.certificados') }}"
          style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:12px 0;">

        @if ($folio !== '')
            <input type="hidden" name="folio" value="{{ $folio }}">
        @endif

        @if (!empty($nombreBusqueda))
            <input type="hidden" name="nombre" value="{{ $nombreBusqueda }}">
        @endif

        <label for="filtro-modalidad-certificacion">
            Tipo de trámite:
        </label>

        <select id="filtro-modalidad-certificacion"
                name="modalidad"
                style="padding:6px 10px;font-size:13px;">

            <option value="">Todos</option>

            <option value="inicial"
                @selected($modalidadSeleccionada === 'inicial')>
                Primera vez
            </option>

            <option value="refrendo"
                @selected($modalidadSeleccionada === 'refrendo')>
                Refrendo
            </option>

        </select>

        <button class="coord-boton secundario" type="submit">
            Consultar
        </button>

    </form>

    <div style="overflow-x:auto;">

        <table style="width:100%;border-collapse:collapse;font-size:13px;">

            <thead style="background:#eff6ff;">
                <tr>
                    @foreach ([
                        'Núm.',
                        'Folio solicitud',
                        'Trámite',
                        'Área de certificación',
                        'Certificado anterior',
                        'Fecha de registro',
                        'Estado',
                        'Expediente',
                    ] as $encabezado)

                        <th style="padding:9px;text-align:left;white-space:nowrap;">
                            {{ $encabezado }}
                        </th>

                    @endforeach
                </tr>
            </thead>

            <tbody>

                @forelse ($tramitesCertificacion as $tramite)

                    <tr style="border-bottom:1px solid #e2e8f0;">

                        <td style="padding:9px;">
                            {{ $tramitesCertificacion->firstItem() + $loop->index }}
                        </td>

                        <td style="padding:9px;">
                            {{ $tramite->folio }}
                        </td>

                        <td style="padding:9px;">
                            {{ $tramite->modalidad === 'inicial'
                                ? 'Primera vez'
                                : 'Refrendo' }}
                        </td>

                        <td style="padding:9px;">
                            {{ $tramite->area }}
                        </td>

                        <td style="padding:9px;">
                            {{ $tramite->antecedente ?: 'No aplica' }}
                        </td>

                        <td style="padding:9px;white-space:nowrap;">
                            {{ $tramite->fecha }}
                        </td>

                        <td style="padding:9px;">
                            {{ $tramite->evaluada
                                ? 'Con evaluación'
                                : ($tramite->enviada
                                    ? 'Enviada'
                                    : 'Borrador') }}
                        </td>

                        <td style="padding:9px;">
                            <a href="{{ route('coordinacion.solicitudes.ver', $tramite->id) }}" class="coord-boton secundario pequeno">
                                Consultar
                            </a>
                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="8" style="padding:16px;text-align:center;">
                            No se encontraron solicitudes.
                        </td>
                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    <div style="margin-top:12px;">
        {{ $tramitesCertificacion->links() }}
    </div>

</section>
