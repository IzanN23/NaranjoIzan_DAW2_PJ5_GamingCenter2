DROP DATABASE IF EXISTS db_pj2_ampliem_gamingcenter;
CREATE DATABASE db_pj2_ampliem_gamingcenter CHARACTER SET utf8mb4;
USE db_pj2_ampliem_gamingcenter;

-- Personal del local. Cada usuario tiene un rol que decide qué puede hacer
CREATE TABLE usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(30) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    nom_real VARCHAR(50) NOT NULL,
    cognom_real VARCHAR(80) NOT NULL,
    rol ENUM('admin','gerente','gamemaster','mantenimiento') NOT NULL DEFAULT 'gamemaster'
) ENGINE=InnoDB;

-- Salas del local. En "imagen" guardamos solo el nombre del fichero (está en img/salas/)
CREATE TABLE salas (
    id_sala INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) UNIQUE NOT NULL,
    tipo ENUM('pc','consola','vip') NOT NULL,
    imagen VARCHAR(100) NULL
) ENGINE=InnoDB;

-- Módulos: grupos de puestos dentro de una sala (un Squad de 5, un Dúo de 2...).
-- "capacidad" es el máximo de puestos que caben en el módulo
CREATE TABLE modulos (
    id_modulo INT AUTO_INCREMENT PRIMARY KEY,
    id_sala INT NOT NULL,
    nombre VARCHAR(50) NOT NULL,
    tipo ENUM('solo','duo','squad','party') NOT NULL,
    capacidad TINYINT NOT NULL,
    UNIQUE (id_sala, nombre),
    FOREIGN KEY (id_sala) REFERENCES salas (id_sala)
) ENGINE=InnoDB;

-- Puestos (llocs de joc): es el INVENTARIO real del local.
-- id_modulo NULL  -> el puesto está en el almacén (no está en ninguna sala)
-- estado          -> si alguien está jugando ahora mismo (lliure / ocupat)
-- operativo       -> si funciona (operatiu) o está averiado y fuera de producción (averiat)
CREATE TABLE puestos (
    id_puesto INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(20) UNIQUE NOT NULL,
    tipo_equipo ENUM('pc','consola','vr','simulador') NOT NULL,
    id_modulo INT NULL,
    estado ENUM('lliure','ocupat') NOT NULL DEFAULT 'lliure',
    operativo ENUM('operatiu','averiat') NOT NULL DEFAULT 'operatiu',
    FOREIGN KEY (id_modulo) REFERENCES modulos (id_modulo)
) ENGINE=InnoDB;

-- Ocupaciones: quién ocupa un puesto y cuándo. Si fecha_fin es NULL, siguen jugando.
-- id_usuario admite NULL: si se elimina al usuario, su historial se queda sin autor
CREATE TABLE ocupaciones (
    id_ocupacion INT AUTO_INCREMENT PRIMARY KEY,
    id_puesto INT NOT NULL,
    id_usuario INT NULL,
    fecha_inicio DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_fin DATETIME NULL,
    FOREIGN KEY (id_puesto) REFERENCES puestos (id_puesto),
    FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
) ENGINE=InnoDB;

-- Reservas anticipadas de un puesto para un día y una franja horaria
CREATE TABLE reservas (
    id_reserva INT AUTO_INCREMENT PRIMARY KEY,
    id_puesto INT NOT NULL,
    id_usuario INT NULL,
    cliente VARCHAR(80) NOT NULL,
    fecha DATE NOT NULL,
    hora_inicio TIME NOT NULL,
    hora_fin TIME NOT NULL,
    estado ENUM('activa','cancelada') NOT NULL DEFAULT 'activa',
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_puesto) REFERENCES puestos (id_puesto),
    FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
) ENGINE=InnoDB;

-- Historial de actividad: todo lo que no es una ocupación (reservas, averías,
-- movimientos de puestos, cambios en usuarios, salas y módulos...).
-- Guardamos la descripción en texto para que se pueda leer aunque luego se borre el puesto o la sala
CREATE TABLE historial (
    id_historial INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NULL,
    tipo ENUM('reserva','cancelacion','averia','reparacion','asignacion','retirada','inventario','usuario','sala','modulo','cierre') NOT NULL,
    descripcion VARCHAR(255) NOT NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    id_reserva INT NULL, -- reserva a la que se refiere el registro (para borrarlo al eliminar la reserva)
    FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- USUARIOS (ids 1 a 10). La contraseña de todos es 1234 (hash de password_hash)
-- ---------------------------------------------------------------------
INSERT INTO usuarios (username, password, nom_real, cognom_real, rol) VALUES
('admin',  '$2y$10$GEMxzSEDQlhZwZY0S0sCZuLrD7/5cGiLNyj.FwRLf.7lKe06HoScO', 'Admin', 'Global', 'admin'),
('izan',   '$2y$10$GEMxzSEDQlhZwZY0S0sCZuLrD7/5cGiLNyj.FwRLf.7lKe06HoScO', 'Izan', 'Naranjo', 'gamemaster'),
('hao',    '$2y$10$GEMxzSEDQlhZwZY0S0sCZuLrD7/5cGiLNyj.FwRLf.7lKe06HoScO', 'Hao', 'Xiang', 'gamemaster'),
('enric',  '$2y$10$GEMxzSEDQlhZwZY0S0sCZuLrD7/5cGiLNyj.FwRLf.7lKe06HoScO', 'Enric', 'Venanci', 'gamemaster'),
('dani',   '$2y$10$GEMxzSEDQlhZwZY0S0sCZuLrD7/5cGiLNyj.FwRLf.7lKe06HoScO', 'Dani', 'Mayorov', 'gamemaster'),
('laura',  '$2y$10$GEMxzSEDQlhZwZY0S0sCZuLrD7/5cGiLNyj.FwRLf.7lKe06HoScO', 'Laura', 'Puig', 'gerente'),
('marc',   '$2y$10$GEMxzSEDQlhZwZY0S0sCZuLrD7/5cGiLNyj.FwRLf.7lKe06HoScO', 'Marc', 'Ferrer', 'mantenimiento'),
('sergio', '$2y$10$GEMxzSEDQlhZwZY0S0sCZuLrD7/5cGiLNyj.FwRLf.7lKe06HoScO', 'Sergio', 'Ruiz', 'mantenimiento'),
('paula',  '$2y$10$GEMxzSEDQlhZwZY0S0sCZuLrD7/5cGiLNyj.FwRLf.7lKe06HoScO', 'Paula', 'Gómez', 'gamemaster'),
('nerea',  '$2y$10$GEMxzSEDQlhZwZY0S0sCZuLrD7/5cGiLNyj.FwRLf.7lKe06HoScO', 'Nerea', 'Castillo', 'gerente');


-- ---------------------------------------------------------------------
-- SALAS (ids 1 a 9), cada una con su imagen en img/salas/
-- ---------------------------------------------------------------------
INSERT INTO salas (nombre, tipo, imagen) VALUES
('SALA 1: PC STANDARD', 'pc', 'sala-pc-1.png'),
('SALA 2: PC STANDARD', 'pc', 'sala-pc-2.png'),
('SALA 3: PC STANDARD', 'pc', 'sala-pc-1.png'),
('SALA 4: PC STANDARD', 'pc', 'sala-pc-2.png'),
('SALA 5: CONSOLE ZONE', 'consola', 'sala-consola.png'),
('SALA 6: VR', 'consola', 'sala-vr.webp'),
('SALA 7: SIMULADORES', 'consola', 'sala-simuladores.png'),
('SALA 8: SALA VIP', 'vip', 'sala-vip.jpg'),
('SALA 9: SALA VIP', 'vip', 'sala-vip-2.png');


-- ---------------------------------------------------------------------
-- MÓDULOS (ids 1 a 34). Apuntamos los ids porque los puestos los usan
-- ---------------------------------------------------------------------
INSERT INTO modulos (id_sala, nombre, tipo, capacidad) VALUES
-- Sala 1 (ids 1 a 3)
(1, 'Arena Squad', 'squad', 5),
(1, 'Dúo A', 'duo', 2),
(1, 'Dúo B', 'duo', 2),
-- Sala 2 (ids 4 a 6). El Dúo B tiene un hueco libre porque su PC-18 se averió
(2, 'Arena Squad', 'squad', 5),
(2, 'Dúo A', 'duo', 2),
(2, 'Dúo B', 'duo', 2),
-- Sala 3 (ids 7 a 10)
(3, 'Arena Squad', 'squad', 5),
(3, 'Dúo A', 'duo', 2),
(3, 'Dúo B', 'duo', 2),
(3, 'Zona Solo', 'solo', 2),
-- Sala 4 (ids 11 a 14). La Zona Solo admite 3 puestos y solo tiene 2: se puede ampliar
(4, 'Arena Squad', 'squad', 5),
(4, 'Dúo A', 'duo', 2),
(4, 'Dúo B', 'duo', 2),
(4, 'Zona Solo', 'solo', 3),
-- Sala 5 (ids 15 a 18)
(5, 'Zona Party', 'party', 4),
(5, 'Dúo Simuladores A', 'duo', 2),
(5, 'Dúo Simuladores B', 'duo', 2),
(5, 'Zona Solo', 'solo', 2),
-- Sala 6 (ids 19 a 22). En la Zona Solo falta el VR-06, que está en reparación
(6, 'Zona Party', 'party', 4),
(6, 'Dúo VR A', 'duo', 2),
(6, 'Dúo VR B', 'duo', 2),
(6, 'Zona Solo VR', 'solo', 2),
-- Sala 7 (ids 23 a 26)
(7, 'Zona Party', 'party', 4),
(7, 'Dúo Simuladores A', 'duo', 2),
(7, 'Dúo Simuladores B', 'duo', 2),
(7, 'Zona Solo', 'solo', 2),
-- Sala 8 VIP (ids 27 a 30)
(8, 'Arena Squad VIP', 'squad', 5),
(8, 'Dúo VIP A', 'duo', 2),
(8, 'Dúo VIP B', 'duo', 2),
(8, 'Zona Solo VIP', 'solo', 2),
-- Sala 9 VIP (ids 31 a 34)
(9, 'Arena Squad VIP', 'squad', 5),
(9, 'Dúo VIP A', 'duo', 2),
(9, 'Dúo VIP B', 'duo', 2),
(9, 'Zona Solo VIP', 'solo', 2);


-- ---------------------------------------------------------------------
-- PUESTOS (inventario, ids 1 a 98)
-- Los 'ocupat' tienen una ocupación abierta más abajo.
-- Los averiados están fuera de producción: sin módulo (id_modulo NULL)
-- ---------------------------------------------------------------------

-- Sala 1 (ids 1 a 9)
INSERT INTO puestos (codigo, tipo_equipo, id_modulo, estado, operativo) VALUES
('PC-01', 'pc', 1, 'lliure', 'operatiu'),
('PC-02', 'pc', 1, 'lliure', 'operatiu'),
('PC-03', 'pc', 1, 'ocupat', 'operatiu'),
('PC-04', 'pc', 1, 'lliure', 'operatiu'),
('PC-05', 'pc', 1, 'lliure', 'operatiu'),
('PC-06', 'pc', 2, 'lliure', 'operatiu'),
('PC-07', 'pc', 2, 'lliure', 'operatiu'),
('PC-08', 'pc', 3, 'lliure', 'operatiu'),
('PC-09', 'pc', 3, 'lliure', 'operatiu');

-- Sala 2 (ids 10 a 18). El PC-18 está averiado y en el almacén
INSERT INTO puestos (codigo, tipo_equipo, id_modulo, estado, operativo) VALUES
('PC-10', 'pc', 4, 'lliure', 'operatiu'),
('PC-11', 'pc', 4, 'lliure', 'operatiu'),
('PC-12', 'pc', 4, 'lliure', 'operatiu'),
('PC-13', 'pc', 4, 'lliure', 'operatiu'),
('PC-14', 'pc', 4, 'lliure', 'operatiu'),
('PC-15', 'pc', 5, 'lliure', 'operatiu'),
('PC-16', 'pc', 5, 'lliure', 'operatiu'),
('PC-17', 'pc', 6, 'lliure', 'operatiu'),
('PC-18', 'pc', NULL, 'lliure', 'averiat');

-- Sala 3 (ids 19 a 29)
INSERT INTO puestos (codigo, tipo_equipo, id_modulo, estado, operativo) VALUES
('PC-19', 'pc', 7, 'lliure', 'operatiu'),
('PC-20', 'pc', 7, 'lliure', 'operatiu'),
('PC-21', 'pc', 7, 'lliure', 'operatiu'),
('PC-22', 'pc', 7, 'lliure', 'operatiu'),
('PC-23', 'pc', 7, 'lliure', 'operatiu'),
('PC-24', 'pc', 8, 'lliure', 'operatiu'),
('PC-25', 'pc', 8, 'lliure', 'operatiu'),
('PC-26', 'pc', 9, 'ocupat', 'operatiu'),
('PC-27', 'pc', 9, 'lliure', 'operatiu'),
('PC-28', 'pc', 10, 'lliure', 'operatiu'),
('PC-29', 'pc', 10, 'lliure', 'operatiu');

-- Sala 4 (ids 30 a 40)
INSERT INTO puestos (codigo, tipo_equipo, id_modulo, estado, operativo) VALUES
('PC-30', 'pc', 11, 'lliure', 'operatiu'),
('PC-31', 'pc', 11, 'lliure', 'operatiu'),
('PC-32', 'pc', 11, 'lliure', 'operatiu'),
('PC-33', 'pc', 11, 'lliure', 'operatiu'),
('PC-34', 'pc', 11, 'lliure', 'operatiu'),
('PC-35', 'pc', 12, 'lliure', 'operatiu'),
('PC-36', 'pc', 12, 'lliure', 'operatiu'),
('PC-37', 'pc', 13, 'lliure', 'operatiu'),
('PC-38', 'pc', 13, 'lliure', 'operatiu'),
('PC-39', 'pc', 14, 'lliure', 'operatiu'),
('PC-40', 'pc', 14, 'lliure', 'operatiu');

-- Sala 5 (ids 41 a 50)
INSERT INTO puestos (codigo, tipo_equipo, id_modulo, estado, operativo) VALUES
('MND-01', 'consola', 15, 'lliure', 'operatiu'),
('MND-02', 'consola', 15, 'ocupat', 'operatiu'),
('MND-03', 'consola', 15, 'lliure', 'operatiu'),
('MND-04', 'consola', 15, 'lliure', 'operatiu'),
('SIM-01', 'simulador', 16, 'lliure', 'operatiu'),
('SIM-02', 'simulador', 16, 'lliure', 'operatiu'),
('SIM-03', 'simulador', 17, 'lliure', 'operatiu'),
('SIM-04', 'simulador', 17, 'lliure', 'operatiu'),
('SIM-05', 'simulador', 18, 'lliure', 'operatiu'),
('SIM-06', 'simulador', 18, 'lliure', 'operatiu');

-- Sala 6 (ids 51 a 60). Las VR-06 está averiada y en el almacén
INSERT INTO puestos (codigo, tipo_equipo, id_modulo, estado, operativo) VALUES
('MND-05', 'consola', 19, 'lliure', 'operatiu'),
('MND-06', 'consola', 19, 'lliure', 'operatiu'),
('MND-07', 'consola', 19, 'lliure', 'operatiu'),
('MND-08', 'consola', 19, 'lliure', 'operatiu'),
('VR-01', 'vr', 20, 'lliure', 'operatiu'),
('VR-02', 'vr', 20, 'lliure', 'operatiu'),
('VR-03', 'vr', 21, 'lliure', 'operatiu'),
('VR-04', 'vr', 21, 'lliure', 'operatiu'),
('VR-05', 'vr', 22, 'ocupat', 'operatiu'),
('VR-06', 'vr', NULL, 'lliure', 'averiat');

-- Sala 7 (ids 61 a 70)
INSERT INTO puestos (codigo, tipo_equipo, id_modulo, estado, operativo) VALUES
('MND-09', 'consola', 23, 'lliure', 'operatiu'),
('MND-10', 'consola', 23, 'lliure', 'operatiu'),
('MND-11', 'consola', 23, 'lliure', 'operatiu'),
('MND-12', 'consola', 23, 'lliure', 'operatiu'),
('SIM-07', 'simulador', 24, 'lliure', 'operatiu'),
('SIM-08', 'simulador', 24, 'lliure', 'operatiu'),
('SIM-09', 'simulador', 25, 'lliure', 'operatiu'),
('SIM-10', 'simulador', 25, 'lliure', 'operatiu'),
('SIM-11', 'simulador', 26, 'lliure', 'operatiu'),
('SIM-12', 'simulador', 26, 'lliure', 'operatiu');

-- Sala 8 VIP (ids 71 a 81)
INSERT INTO puestos (codigo, tipo_equipo, id_modulo, estado, operativo) VALUES
('VIP-01', 'pc', 27, 'lliure', 'operatiu'),
('VIP-02', 'pc', 27, 'lliure', 'operatiu'),
('VIP-03', 'pc', 27, 'lliure', 'operatiu'),
('VIP-04', 'pc', 27, 'lliure', 'operatiu'),
('VIP-05', 'pc', 27, 'lliure', 'operatiu'),
('VIP-06', 'pc', 28, 'lliure', 'operatiu'),
('VIP-07', 'pc', 28, 'ocupat', 'operatiu'),
('VIP-08', 'pc', 29, 'lliure', 'operatiu'),
('VIP-09', 'pc', 29, 'lliure', 'operatiu'),
('VIP-10', 'pc', 30, 'lliure', 'operatiu'),
('VIP-11', 'pc', 30, 'lliure', 'operatiu');

-- Sala 9 VIP (ids 82 a 92)
INSERT INTO puestos (codigo, tipo_equipo, id_modulo, estado, operativo) VALUES
('VIP-12', 'pc', 31, 'lliure', 'operatiu'),
('VIP-13', 'pc', 31, 'lliure', 'operatiu'),
('VIP-14', 'pc', 31, 'lliure', 'operatiu'),
('VIP-15', 'pc', 31, 'lliure', 'operatiu'),
('VIP-16', 'pc', 31, 'lliure', 'operatiu'),
('VIP-17', 'pc', 32, 'lliure', 'operatiu'),
('VIP-18', 'pc', 32, 'lliure', 'operatiu'),
('VIP-19', 'pc', 33, 'lliure', 'operatiu'),
('VIP-20', 'pc', 33, 'lliure', 'operatiu'),
('VIP-21', 'pc', 34, 'lliure', 'operatiu'),
('VIP-22', 'pc', 34, 'lliure', 'operatiu');

-- Almacén (ids 93 a 98): puestos de repuesto que todavía no están en ninguna sala
INSERT INTO puestos (codigo, tipo_equipo, id_modulo, estado, operativo) VALUES
('PC-41', 'pc', NULL, 'lliure', 'operatiu'),
('PC-42', 'pc', NULL, 'lliure', 'operatiu'),
('MND-13', 'consola', NULL, 'lliure', 'operatiu'),
('VR-07', 'vr', NULL, 'lliure', 'operatiu'),
('SIM-13', 'simulador', NULL, 'lliure', 'averiat'),
('VIP-23', 'pc', NULL, 'lliure', 'operatiu');


-- ---------------------------------------------------------------------
-- OCUPACIONES: 36 terminadas y 5 en curso (las en curso empiezan hace un rato,
-- así al importar el script siempre se ven puestos ocupados "de hoy")
-- Gamemasters: 2 izan, 3 hao, 4 enric, 5 dani
-- ---------------------------------------------------------------------
INSERT INTO ocupaciones (id_puesto, id_usuario, fecha_inicio, fecha_fin) VALUES
-- Lunes 9 de noviembre
(1,  2, '2026-11-09 10:07:23', '2026-11-09 12:21:48'),
(2,  5, '2026-11-09 10:18:51', '2026-11-09 11:02:09'),
(6,  4, '2026-11-09 11:26:04', '2026-11-09 13:57:37'),
(12, 3, '2026-11-09 16:12:45', '2026-11-09 17:38:10'),
(24, 2, '2026-11-09 17:43:19', '2026-11-09 21:11:52'),
(41, 5, '2026-11-09 18:04:33', '2026-11-09 19:51:06'),
(45, 4, '2026-11-09 18:37:58', '2026-11-09 19:06:41'),
(71, 3, '2026-11-09 20:13:27', '2026-11-09 22:47:14'),
-- Martes 10
(3,  2, '2026-11-10 09:41:12', '2026-11-10 11:08:39'),
(15, 3, '2026-11-10 10:23:47', '2026-11-10 13:52:05'),
(28, 5, '2026-11-10 12:16:31', '2026-11-10 12:49:58'),
(30, 4, '2026-11-10 16:08:14', '2026-11-10 18:57:26'),
(51, 4, '2026-11-10 17:22:40', '2026-11-10 18:14:03'),
(55, 2, '2026-11-10 17:36:09', '2026-11-10 18:03:47'),
(65, 3, '2026-11-10 19:12:55', '2026-11-10 21:34:18'),
(87, 5, '2026-11-10 20:04:36', '2026-11-10 22:58:12'),
-- Miércoles 11
(5,  4, '2026-11-11 10:02:18', '2026-11-11 11:46:51'),
(9,  5, '2026-11-11 10:51:07', '2026-11-11 11:19:44'),
(19, 5, '2026-11-11 15:09:33', '2026-11-11 18:42:16'),
(35, 2, '2026-11-11 16:27:49', '2026-11-11 17:14:02'),
(43, 3, '2026-11-11 17:18:21', '2026-11-11 19:33:45'),
(60, 4, '2026-11-11 18:06:57', '2026-11-11 18:41:23'),
(69, 5, '2026-11-11 19:24:08', '2026-11-11 21:17:39'),
(80, 2, '2026-11-11 20:11:46', '2026-11-11 22:29:13'),
-- Jueves 12
(10, 2, '2026-11-12 09:13:29', '2026-11-12 10:44:52'),
(22, 3, '2026-11-12 11:37:03', '2026-11-12 12:08:31'),
(39, 5, '2026-11-12 16:19:58', '2026-11-12 20:02:44'),
(48, 4, '2026-11-12 17:06:12', '2026-11-12 18:22:37'),
(63, 3, '2026-11-12 18:44:39', '2026-11-12 20:51:08'),
(91, 2, '2026-11-12 20:03:51', '2026-11-12 22:16:27'),
-- Primera semana de diciembre
(18, 3, '2026-12-01 17:02:11', '2026-12-01 18:40:05'),
(72, 4, '2026-12-02 19:15:42', '2026-12-02 22:03:30'),
(56, 2, '2026-12-03 18:20:09', '2026-12-03 19:01:55'),
(47, 5, '2026-12-04 16:45:18', '2026-12-04 18:12:47'),
(84, 3, '2026-12-05 20:30:00', '2026-12-05 22:45:31'),
(66, 4, '2026-12-06 11:10:27', '2026-12-06 13:02:19'),
-- En curso: fecha_fin NULL y sus puestos en 'ocupat'
(3,  5, NOW() - INTERVAL 95 MINUTE, NULL),
(26, 3, NOW() - INTERVAL 70 MINUTE, NULL),
(42, 4, NOW() - INTERVAL 50 MINUTE, NULL),
(59, 2, NOW() - INTERVAL 35 MINUTE, NULL),
(77, 4, NOW() - INTERVAL 20 MINUTE, NULL);


-- ---------------------------------------------------------------------
-- RESERVAS. Las fechas van con CURDATE() para que, importes el script el día
-- que lo importes, haya reservas pasadas, de ahora mismo, de luego y de mañana.
-- MAKETIME(HOUR(NOW()), 0, 0) es "la hora en punto actual" (si son las 17:25, las 17:00)
-- ---------------------------------------------------------------------
INSERT INTO reservas (id_puesto, id_usuario, cliente, fecha, hora_inicio, hora_fin, estado, fecha_creacion) VALUES
-- Pasadas (ya terminadas)
(71, 3, 'Club eSports Badalona', '2026-12-05', '18:00:00', '20:00:00', 'activa', '2026-12-01 12:30:00'),
(72, 3, 'Club eSports Badalona', '2026-12-05', '18:00:00', '20:00:00', 'activa', '2026-12-01 12:30:00'),
(45, 6, 'Cumpleaños de Álex', '2026-12-06', '17:00:00', '19:00:00', 'activa', '2026-12-03 10:15:00'),
(46, 6, 'Cumpleaños de Álex', '2026-12-06', '17:00:00', '19:00:00', 'cancelada', '2026-12-03 10:15:00'),
-- Hoy, en la franja actual: el puesto se ve como OCUPADO aunque nadie lo haya ocupado a mano
(8,  2, 'Marta López', CURDATE(), MAKETIME(HOUR(NOW()), 0, 0), ADDTIME(MAKETIME(HOUR(NOW()), 0, 0), '02:00:00'), 'activa', NOW() - INTERVAL 2 DAY),
(55, 4, 'Grupo VR Sants', CURDATE(), MAKETIME(HOUR(NOW()), 0, 0), ADDTIME(MAKETIME(HOUR(NOW()), 0, 0), '01:00:00'), 'activa', NOW() - INTERVAL 1 DAY),
-- Hoy, más tarde: el puesto sale como RESERVADO
(82, 6, 'Team Phoenix', CURDATE(), ADDTIME(MAKETIME(HOUR(NOW()), 0, 0), '02:00:00'), ADDTIME(MAKETIME(HOUR(NOW()), 0, 0), '04:00:00'), 'activa', NOW() - INTERVAL 3 DAY),
(83, 6, 'Team Phoenix', CURDATE(), ADDTIME(MAKETIME(HOUR(NOW()), 0, 0), '02:00:00'), ADDTIME(MAKETIME(HOUR(NOW()), 0, 0), '04:00:00'), 'activa', NOW() - INTERVAL 3 DAY),
(41, 5, 'Familia Martí', CURDATE(), ADDTIME(MAKETIME(HOUR(NOW()), 0, 0), '03:00:00'), ADDTIME(MAKETIME(HOUR(NOW()), 0, 0), '04:00:00'), 'activa', NOW() - INTERVAL 5 HOUR),
-- Mañana y pasado mañana
(61, 2, 'Liga de simulación', CURDATE() + INTERVAL 1 DAY, '18:00:00', '21:00:00', 'activa', NOW() - INTERVAL 1 HOUR),
(65, 2, 'Liga de simulación', CURDATE() + INTERVAL 1 DAY, '18:00:00', '21:00:00', 'activa', NOW() - INTERVAL 1 HOUR),
(19, 3, 'Instituto Joan Miró', CURDATE() + INTERVAL 2 DAY, '10:00:00', '12:00:00', 'activa', NOW() - INTERVAL 4 HOUR),
(20, 3, 'Instituto Joan Miró', CURDATE() + INTERVAL 2 DAY, '10:00:00', '12:00:00', 'activa', NOW() - INTERVAL 4 HOUR),
(29, 4, 'Pablo Serrano', CURDATE() + INTERVAL 2 DAY, '16:00:00', '17:30:00', 'cancelada', NOW() - INTERVAL 6 HOUR);


-- ---------------------------------------------------------------------
-- HISTORIAL DE ACTIVIDAD (lo que no es ocupación)
-- ---------------------------------------------------------------------
INSERT INTO historial (id_usuario, tipo, descripcion, fecha) VALUES
(1, 'usuario',     'Alta del usuario marc (mantenimiento)', '2026-11-20 09:00:00'),
(1, 'usuario',     'Alta del usuario laura (gerente)', '2026-11-20 09:05:00'),
(1, 'inventario',  'Alta en inventario del puesto PC-41 (pc)', '2026-11-25 10:12:00'),
(1, 'inventario',  'Alta en inventario del puesto PC-42 (pc)', '2026-11-25 10:13:00'),
(1, 'sala',        'Imagen cambiada en la sala SALA 6: VR', '2026-11-26 12:40:00'),
(7, 'averia',      'PC-18 retirado de producción (Dúo B · SALA 2: PC STANDARD). Motivo: no arranca la gráfica', '2026-12-01 19:02:00'),
(7, 'retirada',    'PC-18 vuelve al almacén', '2026-12-01 19:02:00'),
(3, 'reserva',     'Reserva de VIP-01 para Club eSports Badalona el 05/12/2026 de 18:00 a 20:00', '2026-12-01 12:30:00'),
(3, 'reserva',     'Reserva de VIP-02 para Club eSports Badalona el 05/12/2026 de 18:00 a 20:00', '2026-12-01 12:30:00'),
(6, 'reserva',     'Reserva de SIM-01 para Cumpleaños de Álex el 06/12/2026 de 17:00 a 19:00', '2026-12-03 10:15:00'),
(6, 'reserva',     'Reserva de SIM-02 para Cumpleaños de Álex el 06/12/2026 de 17:00 a 19:00', '2026-12-03 10:15:00'),
(6, 'cancelacion', 'Reserva cancelada de SIM-02 para Cumpleaños de Álex (06/12/2026)', '2026-12-05 11:20:00'),
(8, 'averia',      'VR-06 retirado de producción (Zona Solo VR · SALA 6: VR). Motivo: sensor de seguimiento roto', '2026-12-06 18:41:00'),
(8, 'averia',      'SIM-13 marcado como averiado en el almacén. Motivo: volante sin respuesta', '2026-12-07 10:05:00'),
(7, 'reparacion',  'MND-13 reparado y operativo de nuevo', '2026-12-07 12:30:00'),
(1, 'modulo',      'Capacidad del módulo Zona Solo (SALA 4: PC STANDARD) cambiada a 3 puestos', '2026-12-08 09:30:00');

-- Enlazamos con su reserva los registros de las reservas de prueba (ids 1 a 4 de la tabla reservas)
UPDATE historial SET id_reserva = 1 WHERE descripcion LIKE 'Reserva de VIP-01%';
UPDATE historial SET id_reserva = 2 WHERE descripcion LIKE 'Reserva de VIP-02%';
UPDATE historial SET id_reserva = 3 WHERE descripcion LIKE 'Reserva de SIM-01%';
UPDATE historial SET id_reserva = 4 WHERE descripcion LIKE '%SIM-02%';
