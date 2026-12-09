<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/app/bootstrap.php';
$db = Database::getConnection();
if (!$db) throw new RuntimeException('Base de datos no disponible.');
$columns = [
    'aceptada_cliente' => 'TINYINT(1) NOT NULL DEFAULT 1',
    'aceptada_propietario' => 'TINYINT(1) NOT NULL DEFAULT 0',
    'version_horario' => 'INT UNSIGNED NOT NULL DEFAULT 1',
    'telefono_contacto' => 'VARCHAR(10) NULL',
];
foreach ($columns as $name => $definition) {
    $stmt = $db->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    $stmt->execute(['cita', $name]);
    if (!$stmt->fetchColumn()) $db->exec("ALTER TABLE cita ADD COLUMN $name $definition");
}
echo "Migración de acuerdos de citas aplicada.\n";
