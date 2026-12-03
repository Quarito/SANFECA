{{--
    Tarjeta compacta de documento: icono, nombre, estado de CARGA, resultado de REVISIÓN (fase 6.3.1,
    solo con la revisión activa) y acciones «Ver» / «Revisar». El formulario de revisión NO vive aquí:
    se abre en un diálogo modal.
--}}
@php
    $etiquetasEstado = [
        'cargado' => 'Cargado',
        'no-cargado' => 'Pendiente de carga',
        'no-localizado' => 'No disponible',
    ];
    $rev = $doc['revision'] ?? null;
    $etiquetasRevision = [
        'por_revisar' => 'Por revisar', 'validado' => 'Validado', 'con_observaciones' => 'Con observaciones',
        'no_valido' => 'Rechazado', 'no_aplica' => 'No aplica',
    ];
    $urlVer = route('coordinacion.solicitudes.documento', [$folio, $doc['campo']])
        .($rev && ($rev['version']['token'] ?? null) ? '?v='.$rev['version']['token'] : '');
@endphp
<article class="coord-documento {{ $doc['estado'] }}{{ $rev ? ' con-revision' : '' }}" data-documento="{{ $doc['campo'] }}">
    <span class="coord-documento-icono" aria-hidden="true">📄</span>
    <div class="coord-documento-texto">
        <div class="coord-documento-nombre">{{ $doc['etiqueta'] }}</div>
        <div class="coord-documento-insignias">
            <span class="coord-insignia {{ $doc['estado'] }}" title="Estado de carga">{{ $etiquetasEstado[$doc['estado']] }}</span>
            @if ($rev)
                <span class="coord-insignia rev rev-{{ $rev['estado'] }}" title="Resultado de revisión" data-resultado="{{ $rev['estado'] }}">{{ $etiquetasRevision[$rev['estado']] }}</span>
            @endif
        </div>
        @if ($doc['liga_aplica'] ?? false)
            <div style="font-size:12px; margin-top:5px; overflow-wrap:anywhere">
                <strong>Liga de evidencias:</strong>
                @if (empty($doc['liga_evidencias']))
                    <span>Pendiente o no disponible</span>
                @elseif ($solicitudEnviada ?? false)
                    <a href="{{ $doc['liga_evidencias'] }}"
                       target="_blank"
                       rel="noopener noreferrer">
                        Consultar evidencias
                    </a>
                @else
                    <span>Registrada</span>
                @endif
            </div>
        @endif
    </div>
    <div class="coord-documento-acciones">
        @if ($doc['estado'] === 'cargado' && ($solicitudEnviada ?? false))
            {{-- El visor modal intercepta el clic; el href se conserva como alternativa sin JavaScript. --}}
            <a href="{{ $urlVer }}" class="coord-boton secundario pequeno" target="_blank" rel="noopener"
               data-ver="{{ $doc['campo'] }}" data-etiqueta="{{ $doc['etiqueta'] }}"
               data-descarga="{{ $urlVer }}{{ str_contains($urlVer, '?') ? '&' : '?' }}descargar=1"
               aria-label="Ver {{ $doc['etiqueta'] }}">Ver</a>
        @else
            <span class="coord-boton secundario pequeno" aria-disabled="true"
                  title="{{ ($solicitudEnviada ?? false) ? ($doc['estado'] === 'no-localizado' ? 'El archivo registrado no puede recuperarse' : 'Sin archivo cargado') : 'Los documentos de solicitudes no enviadas no pueden consultarse' }}">Ver</span>
        @endif
        @if ($rev)
            @if ($rev['aplica'] && ($rev['editable'] ?? false) && ($solicitudEnviada ?? false))
                <button type="button" class="coord-boton pequeno" data-revisar="{{ $doc['campo'] }}" data-etiqueta="{{ $doc['etiqueta'] }}"
                        aria-label="Revisar {{ $doc['etiqueta'] }}">Revisar</button>
            @else
                <span class="coord-boton pequeno" aria-disabled="true"
                      title="Revisión disponible únicamente antes de la evaluación">Revisar</span>
            @endif
        @endif


        @if (
            ($solicitudEnviada ?? false)
            && $doc['estado'] === 'cargado'
            && filled($doc['token_academico'] ?? null)
            && \App\Services\Coordinacion\SustitucionAcademica::admite($doc['campo'])
        )
            <div class="admin008-academico">
                <button type="button"
                        class="coord-boton secundario pequeno"
                        data-academico-abrir>
                    Sustituir
                </button>

                <dialog style="width:min(460px,90vw);
                               border:1px solid #bbb;
                               border-radius:8px;
                               padding:20px;
                               font-size:13px">

                    <h3 style="color:#a51c30;margin-top:0">
                        Sustituir documento académico
                    </h3>

                    <p><strong>{{ $doc['etiqueta'] }}</strong></p>

                    <p>
                        El documento anterior se conservará.
                        Seleccione el PDF correcto e indique el motivo.
                    </p>

                    <form method="POST"
                          enctype="multipart/form-data"
                          action="{{ route('coordinacion.solicitudes.documentos.sustituir', ['solicitud' => $solicitudId, 'campo' => $doc['campo']]) }}">

                        @csrf

                        <input type="hidden"
                               name="token"
                               value="{{ $doc['token_academico'] }}">

                        <label style="display:block;margin-bottom:6px">
                            Nuevo documento PDF
                            <input type="file"
                                   name="archivo"
                                   accept=".pdf,application/pdf"
                                   required
                                   style="display:block;width:100%;margin-top:5px">
                        </label>

                        <label style="display:block;margin-top:12px">
                            Motivo de la sustitución

                            <textarea name="motivo"
                                      maxlength="240"
                                      rows="3"
                                      required
                                      style="display:block;width:100%;
                                             box-sizing:border-box;
                                             margin-top:5px"></textarea>
                        </label>

                        <label style="display:flex;gap:8px;margin:12px 0">
                            <input type="checkbox" name="confirmacion" value="1" required>
                            Confirmo que el documento corresponde
                            al solicitante y al estudio registrado.
                        </label>

                        <p data-academico-mensaje
                           role="alert"
                           style="color:#a51c30"
                           hidden></p>

                        <div style="display:flex;
                                    justify-content:flex-end;
                                    gap:8px">

                            <button type="button"
                                    class="coord-boton secundario pequeno"
                                    data-academico-cancelar>
                                Cancelar
                            </button>

                            <button type="submit"
                                    class="coord-boton pequeno">
                                Guardar sustitución
                            </button>

                        </div>
                    </form>
                </dialog>

                <script>
                (() => {
                    const raiz = document.currentScript.parentElement;
                    const dialogo = raiz.querySelector('dialog');
                    const form = dialogo.querySelector('form');
                    const abrir = raiz.querySelector('[data-academico-abrir]');
                    const cancelar = dialogo.querySelector('[data-academico-cancelar]');
                    const mensaje = form.querySelector('[data-academico-mensaje]');
                    const guardar = form.querySelector('[type="submit"]');

                    let procesando = false;

                    abrir.addEventListener('click', () => {
                        form.reset();
                        mensaje.hidden = true;
                        mensaje.textContent = '';
                        dialogo.showModal();
                    });

                    cancelar.addEventListener('click', () => {
                        if (!procesando) dialogo.close();
                    });

                    dialogo.addEventListener('cancel', e => {
                        if (procesando) e.preventDefault();
                    });

                    form.addEventListener('submit', async e => {
                        e.preventDefault();

                        if (procesando || !form.reportValidity()) return;

                        if (!form.elements.motivo.value.trim()) {
                            mensaje.hidden = false;
                            mensaje.textContent = 'Indique el motivo de la sustitución.';
                            return;
                        }

                        procesando = true;
                        guardar.disabled = true;
                        cancelar.disabled = true;
                        guardar.textContent = 'Guardando...';
                        mensaje.hidden = true;

                        let confirmado = false;

                        try {
                            const respuesta = await fetch(form.action, {
                                method: 'POST',
                                body: new FormData(form),
                                credentials: 'same-origin',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest'
                                }
                            });

                            const tipo = respuesta.headers.get('content-type') || '';

                            if (!tipo.includes('application/json')) {
                                throw new Error(
                                    'Respuesta inesperada. Actualice el expediente antes de reintentar.'
                                );
                            }

                            const datos = await respuesta.json();

                            if (!respuesta.ok) {
                                const errores = Object.values(
                                    datos.errors || {}
                                ).flat();

                                throw new Error(
                                    errores.join(' ') ||
                                    datos.message ||
                                    'No fue posible sustituir el documento.'
                                );
                            }

                            confirmado = true;
                            mensaje.hidden = false;
                            mensaje.textContent = datos.auditoria_registrada === false
                                ? 'Documento guardado, pero no se confirmó la auditoría. Informe al administrador.'
                                : 'Documento académico sustituido correctamente.';

                            guardar.textContent = 'Guardado';
                            guardar.disabled = true;

                            const actualizar = document.createElement('button');
                            actualizar.type = 'button';
                            actualizar.className = 'coord-boton secundario pequeno';
                            actualizar.textContent = 'Actualizar expediente';

                            actualizar.addEventListener('click', () => {
                                window.location.reload();
                            });

                            guardar.after(actualizar);

                        } catch (error) {
                            mensaje.hidden = false;
                            mensaje.textContent = error.message;
                        } finally {
                            procesando = false;

                            if (!confirmado) {
                                guardar.disabled = false;
                                cancelar.disabled = false;
                                guardar.textContent = 'Guardar sustitución';
                            }
                        }
                    });
                })();
                </script>
            </div>
        @endif

        @if (($edicionAdministrativa ?? false)
            && ($solicitudEnviada ?? false)
            && $doc['estado'] === 'cargado'
            && ($rev['aplica'] ?? false)
            && ($rev['editable'] ?? false)
            && in_array($doc['campo'], \App\Services\Anfeca\DocumentosPdm::PROBATORIOS, true))

            <button type="button"
                    class="coord-boton secundario pequeno admin002-sustituir"
                    data-sustituir="{{ $doc['campo'] }}"
                    data-etiqueta="{{ $doc['etiqueta'] }}"
                    data-url-revision="{{ url('/coordinacion/solicitudes/'.$solicitudId.'/documentos/'.$doc['campo'].'/revisiones') }}"
                    data-url-sustitucion="{{ route('coordinacion.solicitudes.documentos.sustituir', ['solicitud' => $solicitudId, 'campo' => $doc['campo']]) }}"
                    aria-label="Sustituir {{ $doc['etiqueta'] }}">
                Sustituir
            </button>
        @endif

    </div>
</article>
