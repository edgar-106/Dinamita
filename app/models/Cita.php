<?php
/**
 * Modelo Cita
 * Gestiona el registro y administración de citas sobre propiedades.
 */

class Cita extends Model {

    /**
     * Registra una nueva cita verificando disponibilidad y evitando choques de horario.
     */
    public function create(
        int $userId,
        int $propertyId,
        string $fecha,
        string $hora,
        string $medio,
        string $motivo = '',
        string $observaciones = '',
        bool $updateUserPhone = false,
        string $phone = ''
    ): array {
        if ($this->db === null) {
            return ['success' => false, 'code' => 503, 'message' => 'Base de datos no disponible para agendar citas.'];
        }

        try {
            $this->db->beginTransaction();

            $propCheck = $this->db->prepare(
                "SELECT p.titulo
                 FROM propiedad p
                 INNER JOIN estado_propiedad e ON e.id_estado = p.id_estado
                 WHERE p.id_propiedad = ? AND p.fecha_retiro IS NULL AND e.nombre = 'DISPONIBLE'
                 LIMIT 1
                 FOR UPDATE"
            );
            $propCheck->execute([$propertyId]);
            $propTitle = $propCheck->fetchColumn();

            if (!$propTitle) {
                $this->db->rollBack();
                return ['success' => false, 'code' => 404, 'message' => 'La propiedad seleccionada no existe o ya no está disponible.'];
            }

            $estadoId = $this->db->query("SELECT id_estado_cita FROM estado_cita WHERE nombre = 'PENDIENTE' LIMIT 1")->fetchColumn();
            if (!$estadoId) {
                $this->db->rollBack();
                return ['success' => false, 'code' => 500, 'message' => 'Catálogo de estados de cita no inicializado.'];
            }

            $motivoFinal = $motivo !== '' ? $motivo : ('Visita / orientación sobre ' . mb_substr((string) $propTitle, 0, 180));
            $obsFinal = $observaciones !== '' ? $observaciones : null;

            $ins = $this->db->prepare(
                'INSERT INTO cita (id_usuario, id_propiedad, id_estado_cita, fecha, hora, medio_contacto, motivo, observaciones)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([$userId, $propertyId, (int) $estadoId, $fecha, $hora, $medio, $motivoFinal, $obsFinal]);
            $citaId = (int) $this->db->lastInsertId();

            if ($updateUserPhone && $phone !== '') {
                $this->db->prepare('UPDATE usuario SET telefono = ? WHERE id_usuario = ?')->execute([$phone, $userId]);
            }

            $this->db->commit();

            return [
                'success'          => true,
                'code'             => 200,
                'id_cita'          => $citaId,
                'propiedad_titulo' => (string) $propTitle,
            ];
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ((string) $e->getCode() === '23000') {
                return [
                    'success' => false,
                    'code'    => 409,
                    'message' => 'Ese horario ya está reservado para esta propiedad. Por favor elige otra fecha u hora.',
                ];
            }
            error_log('Error creando cita: ' . $e->getMessage());
            return ['success' => false, 'code' => 500, 'message' => 'No fue posible registrar la cita. Inténtalo de nuevo.'];
        }
    }

    /**
     * Obtiene contadores globales de citas para el panel administrativo.
     */
    public function getAdminKpis(): array {
        $kpis = [
            'reservas_totales'     => 0,
            'reservas_pendientes'  => 0,
            'reservas_confirmadas' => 0,
        ];
        if ($this->db === null) {
            return $kpis;
        }

        try {
            $kpis['reservas_totales'] = (int) $this->db->query('SELECT COUNT(*) FROM cita')->fetchColumn();
            $kpis['reservas_pendientes'] = (int) $this->db->query(
                "SELECT COUNT(*) FROM cita c INNER JOIN estado_cita e ON e.id_estado_cita = c.id_estado_cita WHERE e.nombre = 'PENDIENTE'"
            )->fetchColumn();
            $kpis['reservas_confirmadas'] = (int) $this->db->query(
                "SELECT COUNT(*) FROM cita c INNER JOIN estado_cita e ON e.id_estado_cita = c.id_estado_cita WHERE e.nombre = 'CONFIRMADA'"
            )->fetchColumn();
        } catch (Exception $e) {
            error_log('Error consultando KPIs de citas: ' . $e->getMessage());
        }
        return $kpis;
    }

    public function countAll(): int {
        if ($this->db === null) {
            return 0;
        }
        try {
            return (int) $this->db->query('SELECT COUNT(*) FROM cita')->fetchColumn();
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
                'SELECT c.id_cita, c.fecha, c.hora, p.titulo AS propiedad,
                        u.nombre AS cliente_nombre, u.apellido_paterno AS cliente_apellido, u.correo AS cliente_correo,
                        e.nombre AS estado
                 FROM cita c
                 INNER JOIN propiedad p ON p.id_propiedad = c.id_propiedad
                 INNER JOIN usuario u ON u.id_usuario = c.id_usuario
                 INNER JOIN estado_cita e ON e.id_estado_cita = c.id_estado_cita
                 ORDER BY c.fecha_registro DESC, c.fecha DESC, c.hora DESC
                 LIMIT ?'
            );
            $stmt->bindValue(1, max(1, $limit), PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log('Error consultando citas recientes: ' . $e->getMessage());
            return [];
        }
    }

    public function listAllForAdmin(): array {
        if ($this->db === null) {
            return [];
        }
        try {
            return $this->db->query(
                "SELECT c.id_cita, c.fecha, c.hora, c.medio_contacto, c.motivo, c.observaciones,
                        p.titulo AS propiedad, p.operacion, p.ubicacion, p.precio,
                        u.nombre AS cliente_nombre, u.apellido_paterno AS cliente_apellido,
                        u.correo AS cliente_correo, u.telefono AS cliente_telefono,
                        e.nombre AS estado
                 FROM cita c
                 INNER JOIN propiedad p ON p.id_propiedad = c.id_propiedad
                 INNER JOIN usuario u ON u.id_usuario = c.id_usuario
                 INNER JOIN estado_cita e ON e.id_estado_cita = c.id_estado_cita
                 ORDER BY c.fecha DESC, c.hora DESC"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log('Error consultando reservas de administración: ' . $e->getMessage());
            return [];
        }
    }

    public function getEstados(): array {
        if ($this->db === null) {
            return [];
        }
        try {
            return $this->db->query('SELECT id_estado_cita, nombre FROM estado_cita ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log('Error consultando estados de cita: ' . $e->getMessage());
            return [];
        }
    }

    public function updateStatus(int $citaId, string $estado): array {
        if ($this->db === null) {
            return ['success' => false, 'code' => 500, 'message' => 'Sin conexión con la base de datos.'];
        }

        try {
            $stmt = $this->db->prepare('SELECT id_estado_cita FROM estado_cita WHERE nombre = ? LIMIT 1');
            $stmt->execute([$estado]);
            $row = $stmt->fetch();
            if (!$row) {
                return ['success' => false, 'code' => 400, 'message' => 'Estado no válido.'];
            }

            $chk = $this->db->prepare('SELECT 1 FROM cita WHERE id_cita = ? LIMIT 1');
            $chk->execute([$citaId]);
            if (!$chk->fetchColumn()) {
                return ['success' => false, 'code' => 404, 'message' => 'Reserva no encontrada.'];
            }

            $update = $this->db->prepare('UPDATE cita SET id_estado_cita = ? WHERE id_cita = ?');
            $update->execute([(int) $row['id_estado_cita'], $citaId]);

            return ['success' => true, 'code' => 200, 'id_cita' => $citaId, 'estado' => $estado];
        } catch (Exception $e) {
            error_log('Error actualizando estado de cita: ' . $e->getMessage());
            return ['success' => false, 'code' => 500, 'message' => 'No fue posible actualizar la reserva.'];
        }
    }
}
