<?php
/**
 * Modelo SolicitudContacto
 * Gestiona solicitudes de interés, asesoría y contacto de propiedades.
 */

class SolicitudContacto extends Model {

    public function create(
        ?int $propertyId,
        ?int $userId,
        string $tipo,
        string $nombre,
        ?string $correo,
        string $telefono,
        ?string $horario,
        ?string $mensaje
    ): array {
        if (!ContactValidation::phone($telefono) || ($correo !== null && !ContactValidation::email($correo))) {
            return ['success' => false, 'code' => 400, 'message' => 'Ingresa un correo válido y un teléfono de exactamente 10 dígitos.'];
        }
        if ($this->db === null) {
            return ['success' => false, 'code' => 503, 'message' => 'Base de datos no disponible para registrar la solicitud.'];
        }

        try {
            $validPropId = null;
            if ($propertyId !== null && $propertyId > 0 && (new Propiedad())->exists($propertyId)) {
                $validPropId = $propertyId;
            }

            $ins = $this->db->prepare(
                'INSERT INTO solicitud_contacto (id_propiedad, id_usuario, tipo, nombre, correo, telefono, horario_preferido, mensaje, estado)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $validPropId,
                $userId,
                $tipo,
                mb_substr($nombre, 0, 140),
                $correo !== null && $correo !== '' ? mb_substr($correo, 0, 150) : null,
                mb_substr($telefono, 0, 30),
                $horario !== null && $horario !== '' ? mb_substr($horario, 0, 60) : null,
                $mensaje !== null && $mensaje !== '' ? $mensaje : null,
                'NUEVA',
            ]);

            return [
                'success'      => true,
                'code'         => 200,
                'id_solicitud' => (int) $this->db->lastInsertId(),
            ];
        } catch (Exception $e) {
            error_log('Error registrando solicitud_contacto: ' . $e->getMessage());
            return ['success' => false, 'code' => 500, 'message' => 'No fue posible enviar tu solicitud. Intenta nuevamente.'];
        }
    }

    public function countNew(): int {
        if ($this->db === null) {
            return 0;
        }
        try {
            return (int) $this->db->query("SELECT COUNT(*) FROM solicitud_contacto WHERE estado = 'NUEVA'")->fetchColumn();
        } catch (Exception $e) {
            return 0;
        }
    }

    public function listRecent(int $limit = 8): array {
        if ($this->db === null) {
            return [];
        }
        try {
            $stmt = $this->db->prepare(
                'SELECT s.id_solicitud, s.tipo, s.nombre, s.correo, s.telefono, s.horario_preferido,
                        s.mensaje, s.estado, s.fecha_registro, p.titulo AS propiedad
                 FROM solicitud_contacto s
                 LEFT JOIN propiedad p ON p.id_propiedad = s.id_propiedad
                 ORDER BY s.fecha_registro DESC
                 LIMIT ?'
            );
            $stmt->bindValue(1, max(1, $limit), PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log('Error consultando solicitudes recientes: ' . $e->getMessage());
            return [];
        }
    }

    public function listAllForAdmin(): array {
        if ($this->db === null) {
            return [];
        }
        try {
            return $this->db->query(
                "SELECT s.id_solicitud, s.tipo, s.nombre, s.telefono, s.correo,
                        COALESCE(p.titulo, 'Asesoría general') AS propiedad,
                        s.mensaje, COALESCE(s.horario_preferido, '') AS horario, s.fecha_registro
                 FROM solicitud_contacto s
                 LEFT JOIN propiedad p ON p.id_propiedad = s.id_propiedad
                 ORDER BY s.fecha_registro DESC"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log('Error consultando solicitudes de contacto: ' . $e->getMessage());
            return [];
        }
    }
}
