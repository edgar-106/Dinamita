<?php

/**
 * Modelo de Notificaciones In-App.
 * Guarda los avisos de cambios (edición, retiro, compra) en las propiedades
 * que los usuarios guardaron como favoritos.
 */
class Notificacion extends Model {
    /** Presentación breve, común al HTML inicial y a la actualización de la campana. */
    public static function presentation(array $n): array {
        $type=(string)($n['tipo']??'');
        $styles=[
            'CITA_MENSAJE'=>['Mensaje nuevo','Abre la conversación para responder.','message','✉'],
            'CITA_PENDIENTE'=>['Horario por acordar','Revisa la propuesta de tu visita.','appointment','◷'],
            'CITA_CONFIRMADA'=>['Visita confirmada','Ambos aceptaron el horario.','confirmed','✓'],
            'CITA_CANCELADA'=>['Cita cancelada','Consulta los detalles de la cita.','cancelled','×'],
            'CITA_REALIZADA'=>['Visita realizada','Tu cita se marcó como realizada.','confirmed','✓'],
            'PROPIEDAD_ACTUALIZADA'=>['Anuncio actualizado','Una propiedad favorita tiene cambios.','property','↻'],
            'PROPIEDAD_RETIRADA'=>['Anuncio retirado','La propiedad ya no está en el catálogo.','cancelled','−'],
            'PROPIEDAD_COMPRAR'=>['Disponibilidad actualizada','Revisa el estado de tu propiedad favorita.','property','⌂'],
        ];
        [$title,$detail,$tone,$icon]=$styles[$type]??['Nueva actualización','Consulta los detalles de esta propiedad.','property','•'];
        $isAppointment=str_starts_with($type,'CITA_');
        $route='explorar?prop='.(int)($n['id_propiedad']??0);
        if($isAppointment){
            $route='mis-propiedades?tab=citas';
            if(preg_match('/cita #([0-9]+)/iu',(string)($n['mensaje']??''),$match))$route.='#cita-'.$match[1];
            if($type!=='CITA_MENSAJE'&&preg_match('/el ([0-9]{2}\/[0-9]{2}\/[0-9]{4}) a las ([0-9]{2}):([0-9]{2})/u',(string)($n['mensaje']??''),$date)){
                $h=(int)$date[2];$detail=$date[1].' · '.($h%12?:12).':'.$date[3].($h<12?' a. m.':' p. m.');
            }
        }
        return ['title'=>$title,'detail'=>$detail,'tone'=>$tone,'icon'=>$icon,'url'=>$route,'action'=>$isAppointment?'Ver conversación':'Ver propiedad'];
    }
    /** Avisos de cita para el solicitante y el propietario, sin duplicarlos. */
    public function notifyAppointment(int $appointmentId): int {
        if ($this->db === null) return 0;
        $stmt = $this->db->prepare('SELECT c.id_usuario, c.id_propiedad, c.fecha, c.hora,c.version_horario,
            c.aceptada_cliente,c.aceptada_propietario,u.nombre solicitante,
            e.nombre AS estado, p.titulo, p.id_propietario
            FROM cita c JOIN estado_cita e ON e.id_estado_cita=c.id_estado_cita
            JOIN usuario u ON u.id_usuario=c.id_usuario
            JOIN propiedad p ON p.id_propiedad=c.id_propiedad WHERE c.id_cita=?');
        $stmt->execute([$appointmentId]);
        $cita = $stmt->fetch();
        if (!$cita) return 0;
        $title = mb_substr($cita['titulo'], 0, 80);
        $when = date('d/m/Y', strtotime($cita['fecha'])) . ' a las ' . substr($cita['hora'], 0, 5);
        $messages = [(int) $cita['id_usuario'] => "Tu cita #$appointmentId para $title el $when está {$cita['estado']}."];
        $owner = (int) ($cita['id_propietario'] ?? 0);
        if ($owner > 0 && $owner !== (int) $cita['id_usuario']) {
            $messages[$owner] = mb_substr($cita['solicitante'],0,35) . " solicitó cita #$appointmentId para $title el $when. Estado: {$cita['estado']}.";
        }
        $insert = $this->db->prepare('INSERT INTO notificacion (id_usuario,id_propiedad,tipo,mensaje,leida)
            SELECT ?,?,?,?,0 WHERE NOT EXISTS (SELECT 1 FROM notificacion WHERE id_usuario=? AND tipo=? AND mensaje=?)');
        $count = 0;
        $type = 'CITA_' . $cita['estado'];
        foreach ($messages as $userId => $message) {
            $message .= " Revisa la propuesta {$cita['version_horario']} en Mis citas.";
            $insert->execute([$userId,$cita['id_propiedad'],$type,$message,$userId,$type,$message]);
            $count += $insert->rowCount();
        }
        return $count;
    }

    /**
     * Crea una notificación para cada usuario que tiene la propiedad como favorito.
     */
    public function notifyFavoriteChanges(int $propertyId, string $type, string $message): int {
        if ($this->db === null || $propertyId <= 0) {
            return 0;
        }
        try {
            $userIds = [];
            $stmt = $this->db->prepare('SELECT DISTINCT id_usuario FROM favorito WHERE id_propiedad = ? ORDER BY id_usuario');
            $stmt->execute([$propertyId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $fid) {
                $userIds[] = (int) $fid;
            }
            if (empty($userIds)) {
                return 0;
            }

            $insert = $this->db->prepare(
                'INSERT INTO notificacion (id_usuario, id_propiedad, tipo, mensaje, leida) VALUES (?, ?, ?, ?, 0)'
            );
            $creadas = 0;
            foreach ($userIds as $uid) {
                $insert->execute([$uid, $propertyId, $type, mb_substr($message, 0, 300)]);
                $creadas++;
            }
            return $creadas;
        } catch (Exception $e) {
            error_log('Error creando notificaciones: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Lista las notificaciones más recientes de un usuario autenticado,
     * uniéndolas con el título de la propiedad afectada.
     */
    public function forUser(int $userId, int $limit = 20): array {
        if ($this->db === null) {
            return [];
        }
        try {
            $stmt = $this->db->prepare(
                'SELECT n.id_notificacion, n.id_usuario, n.id_propiedad, n.tipo, n.mensaje, n.leida, n.fecha_creacion,
                        p.titulo AS propiedad_titulo
                 FROM notificacion n
                 LEFT JOIN propiedad p ON p.id_propiedad = n.id_propiedad
                 WHERE n.id_usuario = ? AND n.leida = 0
                 ORDER BY n.fecha_creacion DESC, n.id_notificacion DESC
                 LIMIT ?'
            );
            $stmt->execute([$userId, $limit]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log('Error consultando notificaciones: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Cuenta las notificaciones sin leer del usuario autenticado.
     */
    public function unreadCount(int $userId): int {
        if ($this->db === null || $userId <= 0) {
            return 0;
        }
        try {
            $stmt = $this->db->prepare('SELECT COUNT(*) FROM notificacion WHERE id_usuario = ? AND leida = 0');
            $stmt->execute([$userId]);
            return (int) $stmt->fetchColumn();
        } catch (Exception $e) {
            error_log('Error consultando conteo de notificaciones: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Marca una notificación específica como leída.
     */
    public function markRead(int $userId, int $id): bool {
        if ($this->db === null || $userId <= 0 || $id <= 0) {
            return false;
        }
        try {
            $owned = $this->db->prepare('SELECT 1 FROM notificacion WHERE id_notificacion = ? AND id_usuario = ?');
            $owned->execute([$id, $userId]);
            if (!$owned->fetchColumn()) return false;
            $stmt = $this->db->prepare('UPDATE notificacion SET leida = 1 WHERE id_notificacion = ? AND id_usuario = ?');
            return $stmt->execute([$id, $userId]);
        } catch (Exception $e) {
            error_log('Error marcando notificación como leída: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Marca todas las notificaciones del usuario como leídas.
     */
    public function markAllRead(int $userId): bool {
        if ($this->db === null || $userId <= 0) {
            return false;
        }
        try {
            $stmt = $this->db->prepare('UPDATE notificacion SET leida = 1 WHERE id_usuario = ? AND leida = 0');
            return $stmt->execute([$userId]);
        } catch (Exception $e) {
            error_log('Error marcando notificaciones como leídas: ' . $e->getMessage());
            return false;
        }
    }
}
