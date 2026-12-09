<?php
/**
 * Modelo PaseoVirtual
 * Gestiona el registro y administración de paseos virtuales 360°.
 */

class PaseoVirtual extends Model {

    public function getKpis(): array {
        $kpis = [
            'tours_activos'        => 0,
            'propiedades_con_tour' => 0,
        ];
        if ($this->db === null) {
            return $kpis;
        }
        try {
            $kpis['tours_activos'] = (int) $this->db->query('SELECT COUNT(*) FROM paseo_virtual')->fetchColumn();
            $kpis['propiedades_con_tour'] = (int) $this->db->query('SELECT COUNT(DISTINCT id_propiedad) FROM paseo_virtual')->fetchColumn();
        } catch (Exception $e) {
            error_log('Error consultando KPIs de paseos virtuales: ' . $e->getMessage());
        }
        return $kpis;
    }

    public function listAllForAdmin(): array {
        if ($this->db === null) {
            return [];
        }
        try {
            return $this->db->query(
                'SELECT pv.id_paseo, pv.id_propiedad, pv.url_3d, pv.descripcion, pv.fecha_registro,
                        p.titulo AS propiedad, p.ubicacion AS ubicacion, p.operacion
                 FROM paseo_virtual pv
                 INNER JOIN propiedad p ON p.id_propiedad = pv.id_propiedad
                 ORDER BY pv.fecha_registro DESC'
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log('Error consultando eventos/tours: ' . $e->getMessage());
            return [];
        }
    }

    public function saveForProperty(int $propertyId, string $url, string $desc): array {
        if ($this->db === null) {
            return ['success' => false, 'code' => 500, 'message' => 'Sin conexión con la base de datos.'];
        }
        try {
            $prop = $this->db->prepare('SELECT 1 FROM propiedad WHERE id_propiedad = ? LIMIT 1');
            $prop->execute([$propertyId]);
            if (!$prop->fetchColumn()) {
                return ['success' => false, 'code' => 404, 'message' => 'La propiedad seleccionada no existe.'];
            }

            $exists = $this->db->prepare('SELECT id_paseo FROM paseo_virtual WHERE id_propiedad = ? LIMIT 1');
            $exists->execute([$propertyId]);
            if ($exists->fetchColumn()) {
                $this->db->prepare('UPDATE paseo_virtual SET url_3d = ?, descripcion = ? WHERE id_propiedad = ?')
                    ->execute([$url, $desc, $propertyId]);
            } else {
                $this->db->prepare('INSERT INTO paseo_virtual (id_propiedad, url_3d, descripcion) VALUES (?, ?, ?)')
                    ->execute([$propertyId, $url, $desc]);
            }
            return ['success' => true, 'code' => 200, 'id_propiedad' => $propertyId, 'url_3d' => $url, 'tour_registrado' => true];
        } catch (Exception $e) {
            error_log('Error registrando tour virtual: ' . $e->getMessage());
            return ['success' => false, 'code' => 500, 'message' => 'No fue posible registrar el recorrido virtual.'];
        }
    }

    public function deleteById(int $paseoId): array {
        if ($this->db === null) {
            return ['success' => false, 'code' => 500, 'message' => 'Sin conexión con la base de datos.'];
        }
        try {
            $del = $this->db->prepare('DELETE FROM paseo_virtual WHERE id_paseo = ?');
            $del->execute([$paseoId]);
            if ($del->rowCount() === 0) {
                return ['success' => false, 'code' => 404, 'message' => 'Tour no encontrado.'];
            }
            return ['success' => true, 'code' => 200, 'id_paseo' => $paseoId, 'eliminado' => true];
        } catch (Exception $e) {
            error_log('Error eliminando tour virtual: ' . $e->getMessage());
            return ['success' => false, 'code' => 500, 'message' => 'No fue posible eliminar el tour.'];
        }
    }
}
