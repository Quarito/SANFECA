<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><title>Alta administrativa independiente · QA</title></head>
<body>
<h1>Alta administrativa independiente · pruebas</h1>
<h2>Solicitar liga</h2>
<form method="post" action="{{ route('admin.alta-qa.enviar') }}" autocomplete="off">
    @csrf
    <input type="hidden" name="operacion" value="liga">
    <p><label>Correo ficticio <input type="email" name="email" required></label></p>
    <p><label>Autorización QA firmada <textarea name="documento" maxlength="8192" required></textarea></label></p>
    <button type="submit">Solicitar liga</button>
</form>
<h2>Confirmar alta</h2>
<p>Pegue los 64 caracteres que aparecen después de <code>#t=</code> en la liga recibida.</p>
<form method="post" action="{{ route('admin.alta-qa.enviar') }}" autocomplete="off">
    @csrf
    <input type="hidden" name="operacion" value="alta">
    <p><label>Correo ficticio <input type="email" name="email" required></label></p>
    <p><label>Autorización QA firmada <textarea name="documento" maxlength="8192" required></textarea></label></p>
    <p><label>Código de la liga <input type="password" name="token" minlength="64" maxlength="64" required></label></p>
    <p><label>Nombre <input name="nombre" required></label></p>
    <p><label>Apellido paterno <input name="apellido" required></label></p>
    <p><label>Apellido materno <input name="apellido_materno"></label></p>
    <p><label>CURP ficticia <input name="curp" required></label></p>
    <p><label>RFC ficticio <input name="rfc" required></label></p>
    <p><label>Contraseña <input type="password" name="password" minlength="12" autocomplete="new-password" required></label></p>
    <p><label>Confirmar contraseña <input type="password" name="password_confirmation" minlength="12" autocomplete="new-password" required></label></p>
    <button type="submit">Completar alta de pruebas</button>
</form>
</body>
</html>
