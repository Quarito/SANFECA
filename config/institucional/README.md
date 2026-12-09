# config/institucional/

Aquí la institución coloca, al empaquetar, `llave_publica_admin.pem`: la llave **pública** RSA con la que se verifican las autorizaciones técnicas firmadas (inicial y por cuenta).

- No se incluye ninguna llave en el repositorio. Sin este archivo, ninguna autorización técnica es válida (denegación por defecto).
- La llave **privada** se guarda fuera del repositorio y del paquete; nunca se sube a GitHub.
- La huella de la llave vigente se consulta en solo lectura con `php artisan anfeca:admin-estado`.
