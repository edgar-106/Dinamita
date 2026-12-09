<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__,2).'/app/bootstrap.php';
$db=Database::getConnection();
if(!$db)throw new RuntimeException('Base de datos no disponible.');
$db->exec("CREATE TABLE IF NOT EXISTS cita_mensaje (
 id_mensaje INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 id_cita INT UNSIGNED NOT NULL,
 id_usuario INT UNSIGNED NOT NULL,
 tipo VARCHAR(20) NOT NULL DEFAULT 'TEXTO',
 contenido TEXT NOT NULL,
 fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_cita_mensaje (id_cita,id_mensaje),
 FOREIGN KEY (id_cita) REFERENCES cita(id_cita) ON DELETE CASCADE,
 FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "Chat de citas instalado.\n";
