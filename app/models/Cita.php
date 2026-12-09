<?php
/**
 * Modelo Cita
 * Gestiona el registro y administración de citas sobre propiedades.
 */

class Cita extends Model {
    public function forParticipant(int $userId): array {
        if (!$this->db) return [];
        $stmt=$this->db->prepare('SELECT c.*,e.nombre estado,p.titulo,p.id_propietario,
            CONCAT(u.nombre," ",u.apellido_paterno) solicitante,u.correo correo_cliente,
            COALESCE(c.telefono_contacto,u.telefono) telefono_cliente,
            CONCAT(o.nombre," ",o.apellido_paterno) propietario,o.correo correo_propietario,o.telefono telefono_propietario
            FROM cita c JOIN propiedad p ON p.id_propiedad=c.id_propiedad
            JOIN usuario u ON u.id_usuario=c.id_usuario LEFT JOIN usuario o ON o.id_usuario=p.id_propietario
            JOIN estado_cita e ON e.id_estado_cita=c.id_estado_cita
            WHERE c.id_usuario=? OR p.id_propietario=? ORDER BY c.fecha DESC,c.hora DESC');
        $stmt->execute([$userId,$userId]);
        return $stmt->fetchAll();
    }

    public function agree(int $id, int $userId, array $input): array {
        if (!$this->db) return ['success'=>false,'code'=>503,'message'=>'Base de datos no disponible.'];
        try {
            $this->db->beginTransaction();
            $stmt=$this->db->prepare('SELECT c.*,p.id_propietario,p.fecha_retiro,e.nombre estado
                FROM cita c JOIN propiedad p ON p.id_propiedad=c.id_propiedad
                JOIN estado_cita e ON e.id_estado_cita=c.id_estado_cita WHERE c.id_cita=? FOR UPDATE');
            $stmt->execute([$id]); $c=$stmt->fetch();
            if (!$c || !in_array($userId,[(int)$c['id_usuario'],(int)$c['id_propietario']],true)) throw new RuntimeException('Cita no disponible para esta cuenta.',404);
            if ((int)$c['id_usuario']===(int)$c['id_propietario']) throw new RuntimeException('La cita debe acordarse entre un solicitante y un propietario distintos.',400);
            if (!in_array($c['estado'],['PENDIENTE','CONFIRMADA'],true) || $c['fecha_retiro']!==null) throw new RuntimeException('Esta cita ya no permite acordar horarios.',400);
            if ((int)($input['version']??0)!==(int)$c['version_horario']) throw new RuntimeException('El horario cambió. Recarga y revisa la última propuesta antes de aceptarla.',409);
            $client=$userId===(int)$c['id_usuario'];
            $date=$c['fecha']; $time=$c['hora']; $version=(int)$c['version_horario'];
            $a=(int)$c['aceptada_cliente']; $b=(int)$c['aceptada_propietario'];
            $action=$input['accion']??'';
            if($c['estado']==='CONFIRMADA' && $action==='proponer') throw new RuntimeException('El horario ya fue confirmado por ambos y no se puede modificar.',400);
            if ($action==='proponer') {
                $date=(string)($input['fecha']??''); $time=(string)($input['hora']??'');
                $when=DateTimeImmutable::createFromFormat('!Y-m-d H:i',"$date $time");
                if (!$when || $when->format('Y-m-d H:i')!=="$date $time" || $when<=new DateTimeImmutable()) throw new RuntimeException('Elige una fecha y hora futuras válidas.',400);
                $time.=':00'; $version++; $a=$client?1:0; $b=$client?0:1;
            } elseif ($action==='aceptar') {
                if (new DateTimeImmutable("$date $time")<=new DateTimeImmutable()) throw new RuntimeException('El horario ya pasó. Propongan uno nuevo.',400);
                if ($client) $a=1; else $b=1;
            } else throw new RuntimeException('Acción inválida.',400);
            $state=$a && $b?'CONFIRMADA':'PENDIENTE';
            $stateQuery=$this->db->prepare('SELECT id_estado_cita FROM estado_cita WHERE nombre=?');$stateQuery->execute([$state]);$stateId=$stateQuery->fetchColumn();
            if (!$stateId) throw new RuntimeException('Estado de cita no disponible.',500);
            $update=$this->db->prepare('UPDATE cita SET fecha=?,hora=?,version_horario=?,aceptada_cliente=?,aceptada_propietario=?,id_estado_cita=? WHERE id_cita=?');
            $update->execute([$date,$time,$version,$a,$b,$stateId,$id]);
            if($action==='proponer'||$a!==(int)$c['aceptada_cliente']||$b!==(int)$c['aceptada_propietario']) {
                (new ConversacionCita())->event($id,$userId,$action==='proponer'?'PROPUESTA':'ACEPTACION',json_encode(['fecha'=>$date,'hora'=>substr($time,0,5),'estado'=>$state],JSON_UNESCAPED_UNICODE));
            }
            (new Notificacion())->notifyAppointment($id);
            $this->db->commit();
            return ['success'=>true,'message'=>$state==='CONFIRMADA'?'Cita confirmada por ambas partes.':'Propuesta guardada. Falta la aceptación de la otra persona.'];
        } catch(Throwable $e) {
            if($this->db->inTransaction())$this->db->rollBack();
            $code=$e instanceof PDOException?409:(int)$e->getCode();
            if(!in_array($code,[400,404,409,503],true))$code=500;
            return ['success'=>false,'code'=>$code,'message'=>$e instanceof PDOException?'Ese horario no pudo reservarse. Elige otro.':($code===500?'No se pudo actualizar la cita.':$e->getMessage())];
        }
    }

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
        if (($updateUserPhone || $phone !== '') && !ContactValidation::phone($phone)) {
            return ['success' => false, 'code' => 400, 'message' => 'El teléfono debe tener exactamente 10 dígitos.'];
        }
        if ($this->db === null) {
            return ['success' => false, 'code' => 503, 'message' => 'Base de datos no disponible para agendar citas.'];
        }

        try {
            $this->db->beginTransaction();

            $propCheck = $this->db->prepare(
                "SELECT p.titulo,p.id_propietario
                 FROM propiedad p
                 INNER JOIN estado_propiedad e ON e.id_estado = p.id_estado
                 WHERE p.id_propiedad = ? AND p.fecha_retiro IS NULL AND e.nombre = 'DISPONIBLE'
                 LIMIT 1
                 FOR UPDATE"
            );
            $propCheck->execute([$propertyId]);
            $property = $propCheck->fetch();
            $propTitle = $property['titulo'] ?? null;

            if (!$propTitle) {
                $this->db->rollBack();
                return ['success' => false, 'code' => 404, 'message' => 'La propiedad seleccionada no existe o ya no está disponible.'];
            }
            if ((int)$property['id_propietario'] === $userId) {
                $this->db->rollBack();
                return ['success'=>false,'code'=>400,'message'=>'No puedes solicitar una cita para tu propia propiedad. El interesado debe utilizar su cuenta.'];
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
            if ($phone !== '') $this->db->prepare('UPDATE cita SET telefono_contacto=? WHERE id_cita=?')->execute([$phone,$citaId]);
            (new ConversacionCita())->event($citaId,$userId,'SOLICITUD',json_encode(['fecha'=>$fecha,'hora'=>substr($hora,0,5),'estado'=>'PENDIENTE'],JSON_UNESCAPED_UNICODE));

            if ($updateUserPhone && $phone !== '') {
                $this->db->prepare('UPDATE usuario SET telefono = ? WHERE id_usuario = ?')->execute([$phone, $userId]);
            }

            (new Notificacion())->notifyAppointment($citaId);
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
        if ($estado === 'CONFIRMADA') return ['success'=>false,'code'=>400,'message'=>'La fecha y hora deben aceptarlas el solicitante y el propietario desde Mis citas.'];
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

            $this->db->beginTransaction();
            $chk = $this->db->prepare('SELECT id_estado_cita FROM cita WHERE id_cita = ? FOR UPDATE');
            $chk->execute([$citaId]);
            $previousState = $chk->fetchColumn();
            if (!$previousState) {
                $this->db->rollBack();
                return ['success' => false, 'code' => 404, 'message' => 'Reserva no encontrada.'];
            }

            $update = $this->db->prepare('UPDATE cita SET id_estado_cita = ? WHERE id_cita = ?');
            $update->execute([(int) $row['id_estado_cita'], $citaId]);
            if ((int) $previousState !== (int) $row['id_estado_cita']) {
                (new Notificacion())->notifyAppointment($citaId);
            }
            $this->db->commit();

            return ['success' => true, 'code' => 200, 'id_cita' => $citaId, 'estado' => $estado];
        } catch (Exception $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Error actualizando estado de cita: ' . $e->getMessage());
            return ['success' => false, 'code' => 500, 'message' => 'No fue posible actualizar la reserva.'];
        }
    }
}
