-- Estructura de base de datos para Celutecn - Cartera de Créditos
CREATE DATABASE IF NOT EXISTS celutecn_cartera
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE celutecn_cartera;

CREATE TABLE IF NOT EXISTS clientes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cedula VARCHAR(10) NOT NULL UNIQUE,
  nombre VARCHAR(120) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS creditos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT NOT NULL,
  valor_equipo INT NOT NULL,
  cuota_inicial INT NOT NULL,
  monto_financiado INT NOT NULL,
  numero_cuotas INT NOT NULL,
  total_pagar INT NOT NULL,
  fecha_inicio DATE NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_creditos_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id)
);

CREATE TABLE IF NOT EXISTS cuotas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  credito_id INT NOT NULL,
  numero_cuota INT NOT NULL,
  fecha_vencimiento DATE NOT NULL,
  valor_cuota INT NOT NULL,
  CONSTRAINT fk_cuotas_credito FOREIGN KEY (credito_id) REFERENCES creditos(id)
);

CREATE TABLE IF NOT EXISTS pagos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  credito_id INT NOT NULL,
  monto INT NOT NULL,
  fecha_pago DATE NOT NULL,
  referencia VARCHAR(60) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pagos_credito FOREIGN KEY (credito_id) REFERENCES creditos(id)
);

CREATE TABLE IF NOT EXISTS aplicaciones_pago (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pago_id INT NOT NULL,
  cuota_id INT NOT NULL,
  monto_aplicado INT NOT NULL,
  CONSTRAINT fk_app_pago FOREIGN KEY (pago_id) REFERENCES pagos(id),
  CONSTRAINT fk_app_cuota FOREIGN KEY (cuota_id) REFERENCES cuotas(id)
);