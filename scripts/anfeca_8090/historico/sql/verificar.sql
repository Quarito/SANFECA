-- La sesión solo escribe en temporales. Una transacción de solo lectura no permite crearlas.
BEGIN ISOLATION LEVEL REPEATABLE READ;
\ir identidad.sql
\ir paquete.sql
\ir correspondencia.sql
ROLLBACK;
