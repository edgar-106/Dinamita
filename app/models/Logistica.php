<?php
/**
 * Modelo Logistica
 * Gestiona vehículos y asignaciones de transporte en el panel administrativo.
 */

class Logistica extends Model {

    public function getKpis(): array {
        $kpis = [
            'vehiculos_totales'     => 0,
            'vehiculos_disponibles' => 0,
            'vehiculos_en_uso'      => 0,
            'asignaciones_activas'  => 0,
        ];
        if ($this->db === null) {
            return $kpis;
        }
        try {
            $kpis['vehiculos_totales'] = (int) $this->db->query('SELECT COUNT(*) FROM vehiculo')->fetchColumn();
            $kpis['vehiculos_disponibles'] = (int) $this->db->query("SELECT COUNT(*) FROM vehiculo WHERE estado = 'DISPONIBLE'")->fetchColumn();
            $kpis['vehiculos_en_uso'] = (int) $this->db->query("SELECT COUNT(*) FROM vehiculo WHERE estado = 'EN_USO'")->fetchColumn();
            $kpis['asignaciones_activas'] = (int) $this->db->query("SELECT COUNT(*) FROM asignacion_transporte WHERE estado = 'PROGRAMADA'")->fetchColumn();
        } catch (Exception $e) {
            error_log('Error consultando KPIs de logística: ' . $e->getMessage());
        }
        return $kpis;
    }

    public function listVehiculos(): array {
        if ($this->db === null) {
            return [];
        }
        try {
            return $this->db->query(
                'SELECT id_vehiculo, placa, tipo, marca, modelo, capacidad, estado, observaciones, fecha_registro
                 FROM vehiculo
                 ORDER BY fecha_registro DESC'
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log('Error consultando vehículos: ' . $e->getMessage());
            return [];
        }
    }

    public function listAsignaciones(): array {
        if ($this->db === null) {
            return [];
        }
        try {
            return $this->db->query(
                'SELECT a.id_asignacion, a.fecha_salida, a.fecha_llegada, a.estado,
                        v.placa AS vehiculo_placa, v.tipo AS vehiculo_tipo, p.titulo AS propiedad
                 FROM asignacion_transporte a
                 INNER JOIN vehiculo v ON v.id_vehiculo = a.id_vehiculo
                 INNER JOIN propiedad p ON p.id_propiedad = a.id_propiedad
                 ORDER BY a.fecha_salida DESC'
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log('Error consultando asignaciones de transporte: ' . $e->getMessage());
            return [];
        }
    }

    public function createVehiculo(
        string $placa,
        string $tipo,
        string $marca,
        string $modelo,
        int $capacidad,
        string $estado,
        string $obs
    ): array {
        if ($this->db === null) {
            return ['success' => false, 'code' => 500, 'message' => 'Sin conexión con la base de datos.'];
        }
        try {
            $dup = $this->db->prepare('SELECT 1 FROM vehiculo WHERE placa = ? LIMIT 1');
            $dup->execute([$placa]);
            if ($dup->fetchColumn()) {
                return ['success' => false, 'code' => 409, 'message' => 'Ya existe un vehículo registrado con esa placa.'];
            }

            $ins = $this->db->prepare(
                'INSERT INTO vehiculo (placa, tipo, marca, modelo, capacidad, estado, observaciones) VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([$placa, $tipo, $marca, $modelo, $capacidad, $estado, $obs]);

            return ['success' => true, 'code' => 200, 'id_vehiculo' => (int) $this->db->lastInsertId(), 'placa' => $placa, 'estado' => $estado];
        } catch (Exception $e) {
            error_log('Error creando vehículo: ' . $e->getMessage());
            return ['success' => false, 'code' => 500, 'message' => 'No fue posible registrar el vehículo (verifica que la placa no esté duplicada).'];
        }
    }

    public function updateVehiculoStatus(int $vehId, string $estado): array {
        if ($this->db === null) {
            return ['success' => false, 'code' => 500, 'message' => 'Sin conexión con la base de datos.'];
        }
        try {
            $chk = $this->db->prepare('SELECT 1 FROM vehiculo WHERE id_vehiculo = ? LIMIT 1');
            $chk->execute([$vehId]);
            if (!$chk->fetchColumn()) {
                return ['success' => false, 'code' => 404, 'message' => 'Vehículo no encontrado.'];
            }

            $this->db->prepare('UPDATE vehiculo SET estado = ? WHERE id_vehiculo = ?')->execute([$estado, $vehId]);
            return ['success' => true, 'code' => 200, 'id_vehiculo' => $vehId, 'estado' => $estado];
        } catch (Exception $e) {
            error_log('Error actualizando estado del vehículo: ' . $e->getMessage());
            return ['success' => false, 'code' => 500, 'message' => 'No fue posible actualizar el estado del vehículo.'];
        }
    }

    public function assignTransport(
        int $idProp,
        int $idVeh,
        ?int $idCita,
        string $fechaSalida,
        string $fechaLlegada,
        string $estado,
        string $obs
    ): array {
        if ($this->db === null) {
            return ['success' => false, 'code' => 500, 'message' => 'Sin conexión con la base de datos.'];
        }
        try {
            $salida = strtotime($fechaSalida);
            $llegada = strtotime($fechaLlegada);
            if ($salida === false || $llegada === false) {
                return ['success' => false, 'code' => 400, 'message' => 'Las fechas de salida y llegada no son válidas.'];
            }
            if ($llegada < $salida) {
                return ['success' => false, 'code' => 400, 'message' => 'La llegada no puede ser anterior a la salida.'];
            }

            $checks = [
                ['SELECT 1 FROM propiedad WHERE id_propiedad = ? LIMIT 1', $idProp, 'La propiedad no existe.'],
                ['SELECT 1 FROM vehiculo WHERE id_vehiculo = ? LIMIT 1', $idVeh, 'Vehículo no encontrado.'],
            ];
            if ($idCita !== null) {
                $checks[] = ['SELECT 1 FROM cita WHERE id_cita = ? LIMIT 1', $idCita, 'La cita indicada no existe.'];
            }
            foreach ($checks as [$sql, $value, $message]) {
                $chk = $this->db->prepare($sql);
                $chk->execute([$value]);
                if (!$chk->fetchColumn()) {
                    return ['success' => false, 'code' => 404, 'message' => $message];
                }
            }

            $ins = $this->db->prepare(
                'INSERT INTO asignacion_transporte (id_propiedad, id_vehiculo, id_cita, fecha_salida, fecha_llegada, estado, observaciones)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([$idProp, $idVeh, $idCita, $fechaSalida, $fechaLlegada, $estado, $obs]);

            return ['success' => true, 'code' => 200, 'id_asignacion' => (int) $this->db->lastInsertId(), 'estado' => $estado];
        } catch (Exception $e) {
            error_log('Error asignando transporte: ' . $e->getMessage());
            return ['success' => false, 'code' => 500, 'message' => 'No fue posible asignar el transporte.'];
        }
    }
}
