<!doctype html>
<html lang="es">
<meta charset="utf-8">
<title>Diagnóstico de activación administrativa</title>
<h1>Diagnóstico de activación administrativa</h1>
<form method="post" action="{{ route('admin.activacion.conciliar') }}" autocomplete="off">
    @csrf
    <p><label>Correo autorizado <input type="email" name="email" required maxlength="150"></label></p>
    <p><label>Código institucional de diagnóstico <input type="password" name="codigo" required minlength="64" maxlength="64"></label></p>
    <p><label>Directiva firmada, si ya fue emitida <textarea name="directiva" maxlength="16384"></textarea></label></p>
    <button type="submit">Consultar referencia o registrar directiva</button>
</form>
<p><a href="{{ route('admin.activacion') }}">Solicitar enlace de activación</a></p>
</html>
