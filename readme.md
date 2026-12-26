# Celutecn — Mini Cartera de Créditos

Aplicación web para la gestión de créditos de celulares con cuota inicial, plan de cuotas mensuales (interés simple del 2% mensual), consulta por cédula y registro de pagos con distribución automática a la cuota pendiente más antigua.

## Tecnologías
- **Backend:** PHP nativo con PDO (API REST en JSON)
- **Base de datos:** MySQL / MariaDB (5 tablas relacionales)
- **Frontend:** HTML, CSS y JavaScript (`fetch`)

## Estructura del proyecto
```text
celutecn_cartera/
├── api/
│   ├── crear_credito.php
│   ├── consultar_creditos.php
│   └── registrar_pago.php
├── config/
│   └── db.php
├── database/
│   ├── schema.sql
│   ├── seed.sql
│   └── consultas.sql
├── index.html
└── README.md

## Requisitos e instalación en otro computador

1. **Entorno local:** Instalar **XAMPP** (o Laragon) con **Apache** y **MySQL / MariaDB** activos.
2. **Ubicación del proyecto:** Copiar la carpeta `celutecn_cartera` dentro de `htdocs` (en XAMPP: `C:\xampp\htdocs\celutecn_cartera`).
3. **Importar base de datos:**
   - Abrir **phpMyAdmin** (`http://localhost/phpmyadmin`).
   - Ejecutar o importar primero **`database/schema.sql`** (crea la base de datos y las 5 tablas con sus llaves foráneas e índices).
   - Luego importar **`database/seed.sql`** (carga los datos de prueba iniciales).
4. **Configurar conexión (si aplica):** Revisar `config/db.php` y ajustar usuario/contraseña de MySQL si tu entorno local no usa `root` sin contraseña.
5. **Ejecutar la aplicación:** Abrir en el navegador `http://localhost/celutecn_cartera/`.

> **Nota:** `database/consultas.sql` contiene las consultas de verificación y reporte (clientes en mora, saldos y resumen de cartera) listas para ejecutar en phpMyAdmin.

## Decisiones técnicas y de diseño

- **Identificación del crédito en pagos (`credito_id`):** Al registrar un pago se solicita el **ID del crédito** además de monto, fecha y referencia. Como un mismo cliente puede tener varios créditos activos al mismo tiempo, este campo garantiza que el abono se aplique exactamente a la deuda correcta.
- **Distribución automática de pagos (`aplicaciones_pago`):** En la tabla `pagos` se guarda un único registro por el monto total pagado. Luego, la tabla `aplicaciones_pago` registra cómo se repartió ese dinero entre las cuotas pendientes más antiguas (permitiendo pagos parciales o que cubran más de una cuota).
- **Integridad transaccional (todo o nada):** `crear_credito.php` y `registrar_pago.php` usan transacciones PDO (`beginTransaction`, `commit`, `rollBack`) para evitar registros incompletos o huérfanos si ocurre un error a mitad del proceso.
- **Cálculo dinámico de estados:** El estado de cada crédito (`al día`, `en mora`, `terminado`) no se guarda como columna fija en `creditos`, sino que se calcula dinámicamente con los pagos reales y la fecha actual (`CURDATE()`), evitando datos desincronizados.
- **Seguridad y validaciones en capas:**
  - Consultas preparadas con **PDO (`prepare` / `execute`)** para prevenir inyección SQL.
  - Restricción **`UNIQUE`** en `pagos.referencia` como garantía en base de datos contra pagos duplicados (complementando la deshabilitación del botón en `index.html`).
  - Límite de cuotas (1 a 12) validado en `api/crear_credito.php` y en el atributo `max` de `index.html`.
- **Mora y días de gracia:** En la lógica SQL se usa `DATEDIFF(CURDATE(), fecha_vencimiento) > 3` para otorgar 3 días de gracia antes de marcar una cuota pendiente como `en mora`.

## Respaldo y recuperación (Backup)

```bash
# Respaldar la base de datos
mysqldump -u root -p celutecn_cartera > respaldo_celutecn.sql

# Restaurar el respaldo
mysql -u root -p celutecn_cartera < respaldo_celutecn.sql
