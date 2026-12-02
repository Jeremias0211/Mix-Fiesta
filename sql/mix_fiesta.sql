-- =====================================================================
--  MIX FIESTA - Base de datos (MySQL / MariaDB - XAMPP)
--
--  Mix Fiesta vende packs y promos de tragos para eventos. El cliente
--  reserva su evento, elige packs y, si quiere, contrata bartenders que
--  van con los tragos de su carta.
--
--  Cómo usarlo: phpMyAdmin > pestaña "SQL" > pegar todo > Continuar
--  ATENCIÓN: borra y vuelve a crear todas las tablas (se pierden los datos)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS mix_fiesta
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE mix_fiesta;

SET FOREIGN_KEY_CHECKS = 0;
DROP VIEW  IF EXISTS vista_bartenders, vista_packs;
DROP TABLE IF EXISTS reserva_tragos, reserva_bartenders, reserva_packs, reservas,
                     pedido_detalle, pedidos, pack_productos, packs,
                     calificaciones, comentarios, carta_tragos, productos, categorias,
                     bartenders, usuarios, palabras_prohibidas, dominios_permitidos;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. USUARIOS (registrar.html / index.html)
--    rol: cliente | bartender | admin
--    password_hash: guardar con password_hash() de PHP, NUNCA en texto plano
-- ---------------------------------------------------------------------
CREATE TABLE usuarios (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username        VARCHAR(50)  NOT NULL UNIQUE,
  email           VARCHAR(120) NOT NULL UNIQUE,
  password_hash   VARCHAR(255) NOT NULL,
  telefono        VARCHAR(25)  NOT NULL,
  edad            TINYINT UNSIGNED NOT NULL,
  rol             ENUM('cliente','bartender','admin') NOT NULL DEFAULT 'cliente',
  activo          TINYINT(1)   NOT NULL DEFAULT 1,
  creado_en       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_usuarios_edad CHECK (edad BETWEEN 1 AND 120)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. BARTENDERS (bartender.html - formulario "Agregar CV")
--    usuario_id: la cuenta del bartender (con ella acepta/rechaza solicitudes)
--    estado: el admin aprueba o rechaza el CV (moderación)
-- ---------------------------------------------------------------------
CREATE TABLE bartenders (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id        INT UNSIGNED NULL UNIQUE,
  nombre            VARCHAR(60)  NOT NULL,
  apellido          VARCHAR(60)  NOT NULL,
  edad              TINYINT UNSIGNED NOT NULL,
  dni               VARCHAR(15)  NOT NULL UNIQUE,
  experiencia_anios TINYINT UNSIGNED NOT NULL DEFAULT 0,
  precio_hora       DECIMAL(10,2) NOT NULL,
  foto_url          VARCHAR(255) NULL,
  cv_url            VARCHAR(255) NULL,
  estado            ENUM('pendiente','aprobado','rechazado') NOT NULL DEFAULT 'pendiente',
  creado_en         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_bartenders_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id) ON DELETE SET NULL,
  CONSTRAINT chk_bartenders_edad   CHECK (edad >= 18),
  CONSTRAINT chk_bartenders_precio CHECK (precio_hora >= 0)
) ENGINE=InnoDB;

CREATE INDEX idx_bartenders_busqueda ON bartenders (estado, experiencia_anios, precio_hora);
CREATE INDEX idx_bartenders_nombre   ON bartenders (estado, nombre, apellido);

-- ---------------------------------------------------------------------
-- 3. CATEGORÍAS (de productos del inventario y de tragos de las cartas)
-- ---------------------------------------------------------------------
CREATE TABLE categorias (
  id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre  VARCHAR(60) NOT NULL UNIQUE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. PRODUCTOS = INVENTARIO (bebidas, hielo, vasos...). No se venden sueltos:
--    se usan para armar los packs. El stock lo controla el panel admin.
-- ---------------------------------------------------------------------
CREATE TABLE productos (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  categoria_id  INT UNSIGNED NULL,
  nombre        VARCHAR(100) NOT NULL,
  unidad        VARCHAR(30)  NOT NULL DEFAULT 'unidad',   -- botella, bolsa, paquete...
  stock         INT UNSIGNED NOT NULL DEFAULT 0,
  stock_minimo  INT UNSIGNED NOT NULL DEFAULT 5,
  activo        TINYINT(1) NOT NULL DEFAULT 1,
  creado_en     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_productos_categoria FOREIGN KEY (categoria_id)
    REFERENCES categorias(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. PACKS Y PROMOS (lo que se vende: botellas.html / inicio.html)
--    precio_antes: si tiene valor y es mayor que precio, el pack es una PROMO
--    personas: para cuántas personas alcanza
-- ---------------------------------------------------------------------
CREATE TABLE packs (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre        VARCHAR(100) NOT NULL,
  descripcion   VARCHAR(255) NULL,
  precio        DECIMAL(10,2) NOT NULL,
  precio_antes  DECIMAL(10,2) NULL,
  personas      SMALLINT UNSIGNED NULL,
  imagen_url    VARCHAR(255) NULL,
  activo        TINYINT(1) NOT NULL DEFAULT 1,
  creado_en     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_packs_precio CHECK (precio >= 0)
) ENGINE=InnoDB;

-- Qué productos del inventario trae cada pack
CREATE TABLE pack_productos (
  pack_id      INT UNSIGNED NOT NULL,
  producto_id  INT UNSIGNED NOT NULL,
  cantidad     SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (pack_id, producto_id),
  CONSTRAINT fk_pp_pack     FOREIGN KEY (pack_id)     REFERENCES packs(id)     ON DELETE CASCADE,
  CONSTRAINT fk_pp_producto FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE RESTRICT,
  CONSTRAINT chk_pp_cantidad CHECK (cantidad > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. CARTA DE TRAGOS DE CADA BARTENDER (precio por trago)
-- ---------------------------------------------------------------------
CREATE TABLE carta_tragos (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  bartender_id  INT UNSIGNED NOT NULL,
  categoria_id  INT UNSIGNED NULL,
  nombre        VARCHAR(100) NOT NULL,
  descripcion   VARCHAR(255) NULL,
  precio        DECIMAL(10,2) NOT NULL,
  imagen_url    VARCHAR(255) NULL,
  visible       TINYINT(1) NOT NULL DEFAULT 1,
  creado_en     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_carta_bartender FOREIGN KEY (bartender_id)
    REFERENCES bartenders(id) ON DELETE CASCADE,
  CONSTRAINT fk_carta_categoria FOREIGN KEY (categoria_id)
    REFERENCES categorias(id) ON DELETE SET NULL,
  CONSTRAINT chk_carta_precio CHECK (precio >= 0)
) ENGINE=InnoDB;

CREATE INDEX idx_carta_bartender ON carta_tragos (bartender_id, visible);
CREATE INDEX idx_carta_busqueda  ON carta_tragos (visible, categoria_id, precio);

-- ---------------------------------------------------------------------
-- 7. RESERVAS DE EVENTOS (reservas.html)
--    estado: lo maneja el admin
-- ---------------------------------------------------------------------
CREATE TABLE reservas (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id          INT UNSIGNED NULL,
  nombre_completo     VARCHAR(120) NOT NULL,
  email               VARCHAR(120) NOT NULL,
  telefono            VARCHAR(25)  NOT NULL,
  fecha               DATE NOT NULL,
  hora                TIME NOT NULL,
  direccion           VARCHAR(200) NOT NULL,
  cantidad_personas   SMALLINT UNSIGNED NOT NULL,
  tipo_evento         ENUM('cumple','aniversario','empresa','casamiento','otros') NOT NULL,
  comentarios         TEXT NULL,
  estado              ENUM('pendiente','confirmada','cancelada','finalizada') NOT NULL DEFAULT 'pendiente',
  creado_en           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_reservas_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE INDEX idx_reservas_fecha ON reservas (fecha, estado);

-- Packs elegidos en la reserva (el precio se copia por si después cambia)
CREATE TABLE reserva_packs (
  reserva_id       INT UNSIGNED NOT NULL,
  pack_id          INT UNSIGNED NOT NULL,
  cantidad         SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  precio_unitario  DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (reserva_id, pack_id),
  CONSTRAINT fk_rp_reserva FOREIGN KEY (reserva_id) REFERENCES reservas(id) ON DELETE CASCADE,
  CONSTRAINT fk_rp_pack    FOREIGN KEY (pack_id)    REFERENCES packs(id)    ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Solicitud a un bartender para que vaya al evento.
-- estado: el bartender la acepta o la rechaza
CREATE TABLE reserva_bartenders (
  reserva_id    INT UNSIGNED NOT NULL,
  bartender_id  INT UNSIGNED NOT NULL,
  horas         DECIMAL(4,1) NOT NULL DEFAULT 4,
  precio_hora   DECIMAL(10,2) NOT NULL,   -- se copia al reservar
  estado        ENUM('pendiente','aceptada','rechazada') NOT NULL DEFAULT 'pendiente',
  respondido_en DATETIME NULL,
  PRIMARY KEY (reserva_id, bartender_id),
  CONSTRAINT fk_rb_reserva   FOREIGN KEY (reserva_id)   REFERENCES reservas(id)   ON DELETE CASCADE,
  CONSTRAINT fk_rb_bartender FOREIGN KEY (bartender_id) REFERENCES bartenders(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Tragos de la carta que el cliente eligió para ese bartender.
-- Se copia nombre y precio por si el bartender después los cambia o borra.
CREATE TABLE reserva_tragos (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reserva_id       INT UNSIGNED NOT NULL,
  bartender_id     INT UNSIGNED NOT NULL,
  carta_trago_id   INT UNSIGNED NULL,
  nombre           VARCHAR(100) NOT NULL,
  cantidad         SMALLINT UNSIGNED NOT NULL,
  precio_unitario  DECIMAL(10,2) NOT NULL,
  CONSTRAINT fk_rt_solicitud FOREIGN KEY (reserva_id, bartender_id)
    REFERENCES reserva_bartenders(reserva_id, bartender_id) ON DELETE CASCADE,
  CONSTRAINT fk_rt_trago FOREIGN KEY (carta_trago_id)
    REFERENCES carta_tragos(id) ON DELETE SET NULL,
  CONSTRAINT chk_rt_cantidad CHECK (cantidad > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. CALIFICACIONES (estrellas de cada bartender) - 1 voto por usuario
-- ---------------------------------------------------------------------
CREATE TABLE calificaciones (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id    INT UNSIGNED NOT NULL,
  bartender_id  INT UNSIGNED NOT NULL,
  estrellas     TINYINT UNSIGNED NOT NULL,
  creado_en     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_calificacion (usuario_id, bartender_id),
  CONSTRAINT fk_cal_usuario   FOREIGN KEY (usuario_id)   REFERENCES usuarios(id)   ON DELETE CASCADE,
  CONSTRAINT fk_cal_bartender FOREIGN KEY (bartender_id) REFERENCES bartenders(id) ON DELETE CASCADE,
  CONSTRAINT chk_estrellas CHECK (estrellas BETWEEN 1 AND 5)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 9. COMENTARIOS sobre bartenders o packs (moderación desde el panel admin)
-- ---------------------------------------------------------------------
CREATE TABLE comentarios (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id    INT UNSIGNED NOT NULL,
  bartender_id  INT UNSIGNED NULL,
  pack_id       INT UNSIGNED NULL,
  texto         TEXT NOT NULL,
  estado        ENUM('visible','oculto','reportado') NOT NULL DEFAULT 'visible',
  creado_en     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_com_usuario   FOREIGN KEY (usuario_id)   REFERENCES usuarios(id)   ON DELETE CASCADE,
  CONSTRAINT fk_com_bartender FOREIGN KEY (bartender_id) REFERENCES bartenders(id) ON DELETE CASCADE,
  CONSTRAINT fk_com_pack      FOREIGN KEY (pack_id)      REFERENCES packs(id)      ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 10. TABLAS PARA LAS VALIDACIONES DE JUAN
--     (filtro de malas palabras y dominios de correo permitidos)
-- ---------------------------------------------------------------------
CREATE TABLE palabras_prohibidas (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  palabra  VARCHAR(60) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE dominios_permitidos (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  dominio  VARCHAR(100) NOT NULL UNIQUE    -- ej: gmail.com, escuela.edu.ar
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 11. VISTAS
-- ---------------------------------------------------------------------

-- Bartenders aprobados con su promedio de estrellas (para el buscador)
CREATE VIEW vista_bartenders AS
SELECT
  b.id,
  b.nombre,
  b.apellido,
  b.edad,
  b.experiencia_anios,
  b.precio_hora,
  b.foto_url,
  ROUND(COALESCE(AVG(c.estrellas), 0), 1) AS promedio_estrellas,
  COUNT(c.id)                             AS cantidad_votos
FROM bartenders b
LEFT JOIN calificaciones c ON c.bartender_id = b.id
WHERE b.estado = 'aprobado'
GROUP BY b.id, b.nombre, b.apellido, b.edad, b.experiencia_anios, b.precio_hora, b.foto_url;

-- Cuántos packs se pueden armar con el stock actual
-- (el producto que menos alcanza marca el límite; un producto inactivo lo deja en 0)
CREATE VIEW vista_packs AS
SELECT
  p.id,
  COALESCE(MIN(IF(pr.activo = 1, FLOOR(pr.stock / pp.cantidad), 0)), 0) AS disponibles
FROM packs p
LEFT JOIN pack_productos pp ON pp.pack_id = p.id
LEFT JOIN productos pr      ON pr.id = pp.producto_id
GROUP BY p.id;

-- =====================================================================
--  DATOS INICIALES
-- =====================================================================

INSERT INTO categorias (id, nombre) VALUES
  (1, 'Bebidas alcohólicas'), (2, 'Gaseosas y jugos'), (3, 'Hielo y descartables'),
  (4, 'Cócteles clásicos'), (5, 'Tropicales');

INSERT INTO productos (id, categoria_id, nombre, unidad, stock, stock_minimo) VALUES
  ( 1, 1, 'Fernet Branca 750 ml',     'botella',  60, 10),
  ( 2, 1, 'Vodka Smirnoff 700 ml',    'botella',  40,  8),
  ( 3, 1, 'Gin Gordon''s 700 ml',     'botella',  30,  6),
  ( 4, 1, 'Ron Bacardí 750 ml',       'botella',  25,  5),
  ( 5, 1, 'Vino Malbec 750 ml',       'botella',  48, 10),
  ( 6, 2, 'Coca-Cola 2,25 L',         'botella', 120, 24),
  ( 7, 2, 'Agua tónica 1,5 L',        'botella',  60, 12),
  ( 8, 2, 'Jugo de naranja 1 L',      'caja',     50, 10),
  ( 9, 2, 'Speed 250 ml',             'lata',     96, 24),
  (10, 3, 'Hielo 2 kg',               'bolsa',   200, 40),
  (11, 3, 'Vasos descartables x50',   'paquete',  80, 15),
  (12, 3, 'Limones',                  'kg',       30,  5);

INSERT INTO packs (id, nombre, descripcion, precio, precio_antes, personas) VALUES
  (1, 'Pack Fernet',         '3 Fernet, 6 Coca-Cola, 3 bolsas de hielo y vasos.',                   52000, NULL,  20),
  (2, 'Pack Gin Tonic',      '3 Gin, 6 tónicas, limones, hielo y vasos.',                            58000, NULL,  20),
  (3, 'Pack Vodka & Speed',  '2 Vodka, 12 Speed, hielo y vasos.',                                    41000, NULL,  15),
  (4, 'Pack Fiesta Grande',  'Fernet, Vodka, Gin, gaseosas, jugos, mucho hielo y vasos.',           189000, NULL,  50),
  (5, 'Promo Cumple',        '4 Fernet, 2 Vodka, 8 Coca-Cola, 4 jugos, hielo y vasos.',              79000, 92000, 30),
  (6, 'Promo Brindis',       '8 vinos Malbec, hielo y vasos. Ideal para aniversarios.',              39000, 46000, 25);

INSERT INTO pack_productos (pack_id, producto_id, cantidad) VALUES
  (1, 1, 3), (1, 6, 6), (1, 10, 3), (1, 11, 1),
  (2, 3, 3), (2, 7, 6), (2, 12, 1), (2, 10, 3), (2, 11, 1),
  (3, 2, 2), (3, 9, 12), (3, 10, 2), (3, 11, 1),
  (4, 1, 5), (4, 2, 3), (4, 3, 2), (4, 6, 10), (4, 7, 6), (4, 9, 12), (4, 8, 5), (4, 10, 10), (4, 11, 2),
  (5, 1, 4), (5, 2, 2), (5, 6, 8), (5, 8, 4), (5, 10, 6), (5, 11, 1),
  (6, 5, 8), (6, 10, 2), (6, 11, 1);

-- Bartenders de ejemplo (sin cuenta: sus solicitudes las responde el admin)
INSERT INTO bartenders (id, nombre, apellido, edad, dni, experiencia_anios, precio_hora, foto_url, estado) VALUES
  (1, 'Juan',   'Pérez', 28, '30123456', 6, 2500, 'https://randomuser.me/api/portraits/men/32.jpg',   'aprobado'),
  (2, 'María',  'López', 32, '27890123', 8, 2200, 'https://randomuser.me/api/portraits/women/44.jpg', 'aprobado'),
  (3, 'Carlos', 'Gómez', 25, '31234567', 3, 1800, 'https://randomuser.me/api/portraits/men/65.jpg',   'aprobado'),
  (4, 'Lucía',  'Torres',22, '33456789', 1, 1500, 'https://randomuser.me/api/portraits/women/68.jpg', 'aprobado'),
  (5, 'Pedro',  'Ruiz',  20, '34567890', 0, 1200, 'https://randomuser.me/api/portraits/men/77.jpg',   'aprobado');

INSERT INTO carta_tragos (bartender_id, categoria_id, nombre, descripcion, precio) VALUES
  (1, 4, 'Margarita',        'Tequila, limón fresco y triple sec.',    3500),
  (1, 4, 'Mojito',           'Ron, menta, lima y soda.',               3200),
  (2, 5, 'Piña Colada',      'Ron, crema de coco y ananá.',            3800),
  (2, 4, 'Daiquiri',         'Ron y limón natural.',                   3400),
  (2, 4, 'Cosmopolitan',     'Vodka, arándano y licor de naranja.',    3600),
  (3, 1, 'Fernet con Coca',  'El clásico de siempre.',                 2500),
  (3, 4, 'Gin Tonic',        'Gin, tónica, limón y pepino.',           3000),
  (4, 5, 'Caipirinha',       'Cachaça, lima y azúcar.',                3000),
  (5, 4, 'Destornillador',   'Vodka y jugo de naranja.',               2500);

INSERT INTO dominios_permitidos (dominio) VALUES
  ('gmail.com'), ('hotmail.com'), ('outlook.com'), ('yahoo.com'),
  ('icloud.com'), ('live.com'), ('protonmail.com'),
  ('escuela.edu.ar'), ('instituto.edu.ar'), ('universidad.edu.ar');

INSERT INTO palabras_prohibidas (palabra) VALUES
  ('boludo'), ('boluda'), ('pelotudo'), ('pelotuda'), ('idiota'), ('estupido'), ('estupida'),
  ('imbecil'), ('mierda'), ('puto'), ('puta'), ('forro'), ('forra'), ('tarado'), ('tarada'),
  ('mogolico'), ('mogolica'), ('gil'), ('cornudo'), ('cornuda');

-- =====================================================================
--  ADMIN: registrate normalmente desde registrar.html y después corré:
--  UPDATE usuarios SET rol = 'admin' WHERE username = 'TU_USUARIO';
-- =====================================================================
