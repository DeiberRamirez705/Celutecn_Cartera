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