<?php
/**
 * Modelo Transaccion
 * Gestiona transacciones y confirmación de pagos en el panel administrativo.
 */

class Transaccion extends Model {

    public function countPending(): int {
        if ($this->db === null) {
            return 0;
        }
        try {
            return (int) $this->db->query("SELECT COUNT(*) FROM transaccion WHERE estado = 'PENDIENTE'")->fetchColumn();
        } catch (Exception $e) {
            return 0;
        }
    }

    public function listPagosForAdmin(): array {
        if ($this->db === null) {
            return [];
        }
        try {
            return $this->db->query(
                "SELECT t.id_transaccion, t.monto, t.tipo, t.estado AS estado_transaccion, t.fecha,
                        p.titulo AS propiedad, p.ubicacion AS ubicacion, p.precio AS precio_propiedad,
                        u.nombre AS comprador_nombre, u.apellido_paterno AS comprador_apellido, u.correo AS comprador_correo,
                        pay.metodo_pago, pay.referencia, pay.monto AS monto_pago, pay.estado AS estado_pago
                 FROM transaccion t
                 INNER JOIN propiedad p ON p.id_propiedad = t.id_propiedad
                 INNER JOIN usuario u ON u.id_usuario = t.id_comprador
                 INNER JOIN pago pay ON pay.id_transaccion = t.id_transaccion
                 ORDER BY t.fecha DESC"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log('Error consultando pagos de administración: ' . $e->getMessage());
            return [];
        }
    }

    public function confirmPayment(int $transId): array {
        if ($this->db === null) {
            return ['success' => false, 'code' => 500, 'message' => 'Sin conexión con la base de datos.'];
        }

        try {
            $this->db->beginTransaction();

            $trans = $this->db->prepare('SELECT id_transaccion, id_propiedad, monto, tipo, estado FROM transaccion WHERE id_transaccion = ? LIMIT 1');
            $trans->execute([$transId]);
            $transaccion = $trans->fetch();

            if (!$transaccion) {
                $this->db->rollBack();
                return ['success' => false, 'code' => 404, 'message' => 'Transacción no encontrada.'];
            }

            $this->db->prepare("UPDATE transaccion SET estado = 'CONFIRMADO' WHERE id_transaccion = ?")->execute([$transId]);
            $this->db->prepare("UPDATE pago SET estado = 'CONFIRMADO' WHERE id_transaccion = ?")->execute([$transId]);

            $disponibleId = $this->db->query("SELECT id_estado FROM estado_propiedad WHERE nombre = 'DISPONIBLE' LIMIT 1")->fetchColumn();
            $liberada = false;
            $newStateName = '';
            if ($disponibleId) {
                $this->db->prepare('UPDATE propiedad SET id_estado = ? WHERE id_propiedad = ?')
                    ->execute([(int) $disponibleId, (int) $transaccion['id_propiedad']]);
                $liberada = true;

                $stateStmt = $this->db->prepare('SELECT nombre FROM estado_propiedad WHERE id_estado = ? LIMIT 1');
                $stateStmt->execute([(int) $disponibleId]);
                $newStateName = (string) ($stateStmt->fetchColumn() ?? '');
            }

            $this->db->commit();

            return [
                'success'            => true,
                'code'               => 200,
                'id_transaccion'     => $transId,
                'id_propiedad'       => (int) $transaccion['id_propiedad'],
                'monto'              => $transaccion['monto'],
                'tipo'               => $transaccion['tipo'],
                'propiedad_liberada' => $liberada,
                'nuevo_estado'       => $newStateName !== '' ? $newStateName : 'NUEVO_ESTADO',
            ];
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Error confirmando pago: ' . $e->getMessage());
            return ['success' => false, 'code' => 500, 'message' => 'No fue posible confirmar el pago.'];
        }
    }
}
