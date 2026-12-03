<?php

namespace App\Services\Coordinacion;

/**
 * OBS-106-015: nombres de campo y mensajes en español para los formularios administrativos de coordinación (datos personales,
 * datos de solicitud, formación, adscripción, modalidad, certificado anterior, sustitución documental y coordinadores).
 * Se registran solo durante las peticiones de coordinación (AccesoCoordinacion), por lo que no alteran los mensajes del
 * módulo de solicitantes. Cada texto identifica el campo, la regla incumplida y la acción necesaria.
 */
final class MensajesValidacion
{
    private const ATRIBUTOS = [
        'numero_certificado' => 'número de certificado', 'numero_anterior' => 'certificado registrado', 'modalidad' => 'nueva modalidad',
        'liga' => 'liga de evidencias', 'inciso' => 'inciso de los artículos 13 y 14', 'motivo' => 'motivo de la corrección',
        'token' => 'referencia del expediente', 'confirmacion' => 'confirmación', 'archivo' => 'archivo PDF', 'zona' => 'zona asignada',
        'numero_afiliacion' => 'número de afiliación', 'nombre' => 'nombre(s)', 'paterno' => 'apellido paterno', 'materno' => 'apellido materno',
        'curp' => 'CURP', 'rfc' => 'RFC', 'correo' => 'correo electrónico', 'telefono' => 'teléfono celular', 'operacion' => 'operación',
        'cedula' => 'número de cédula profesional', 'estudio' => 'título profesional', 'papel' => 'estudio que se corrige',
        'organismo' => 'organismo de certificación', 'tipo_personal' => 'tipo de personal', 'area' => 'área de conocimiento',
    ];

    private const PERSONALIZADOS = [
        'token' => 'La pantalla perdió la referencia del expediente. Actualice la página e inténtelo de nuevo.',
        'confirmacion' => 'Marque la confirmación para guardar el cambio.',
        'motivo' => 'Capture el motivo de la corrección (de 10 a 240 caracteres).',
        'archivo' => 'Adjunte un archivo PDF válido de máximo 5 MB.',
    ];

    public static function registrar(): void
    {
        $lineas = [];
        foreach (self::ATRIBUTOS as $campo => $nombre) {
            $lineas["validation.attributes.$campo"] = $nombre;
        }
        foreach (self::PERSONALIZADOS as $campo => $texto) {
            foreach (['required', 'string', 'accepted', 'regex', 'min', 'max', 'file', 'mimes', 'mimetypes', 'uploaded'] as $regla) {
                $lineas["validation.custom.$campo.$regla"] = $texto;
            }
        }
        app('translator')->addLines($lineas, 'es');
    }
}
