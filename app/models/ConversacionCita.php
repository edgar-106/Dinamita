<?php
class ConversacionCita extends Model {
    private function participant(int $id,int $user): array {
        if(!$this->db)throw new RuntimeException('Base de datos no disponible.',503);
        $s=$this->db->prepare('SELECT c.*,p.id_propietario,e.nombre estado,p.fecha_retiro FROM cita c JOIN propiedad p ON p.id_propiedad=c.id_propiedad JOIN estado_cita e ON e.id_estado_cita=c.id_estado_cita WHERE c.id_cita=?');
        $s->execute([$id]);$c=$s->fetch();
        if(!$c||!in_array($user,[(int)$c['id_usuario'],(int)$c['id_propietario']],true))throw new RuntimeException('Conversación no disponible.',404);
        return $c;
    }
    public function messages(int $id,int $user,int $before=0): array {
        $c=$this->participant($id,$user);
        $s=$this->db->prepare('SELECT m.id_mensaje,m.id_usuario,m.tipo,m.contenido,m.fecha_creacion,u.nombre FROM cita_mensaje m JOIN usuario u ON u.id_usuario=m.id_usuario WHERE m.id_cita=? AND (?=0 OR m.id_mensaje<?) ORDER BY m.id_mensaje DESC LIMIT 51');
        $s->execute([$id,$before,$before]);$rows=$s->fetchAll();$more=count($rows)>50;
        if($more)array_pop($rows);
        return ['messages'=>array_reverse($rows),'more'=>$more,'appointment'=>[
            'fecha'=>$c['fecha'],'hora'=>substr($c['hora'],0,5),'estado'=>$c['estado'],'version'=>(int)$c['version_horario'],
            'clientAccepted'=>(bool)$c['aceptada_cliente'],'ownerAccepted'=>(bool)$c['aceptada_propietario'],
            'editable'=>in_array($c['estado'],['PENDIENTE','CONFIRMADA'],true)&&$c['fecha_retiro']===null&&(int)$c['id_usuario']!==(int)$c['id_propietario']
        ]];
    }
    public function send(int $id,int $user,string $text): void {
        $text=trim($text);
        if($text===''||mb_strlen($text)>2000)throw new RuntimeException('Escribe un mensaje de entre 1 y 2000 caracteres.',400);
        $this->db?->beginTransaction();
        try {
            // Serializar mensajes con cambios de estado de la misma cita.
            $s=$this->db->prepare('SELECT id_cita FROM cita WHERE id_cita=? FOR UPDATE');$s->execute([$id]);
            $c=$this->participant($id,$user);
            if(!in_array($c['estado'],['PENDIENTE','CONFIRMADA'],true)||$c['fecha_retiro']!==null||(int)$c['id_usuario']===(int)$c['id_propietario'])throw new RuntimeException('Esta conversación solo permite consultar el historial.',400);
            $this->event($id,$user,'TEXTO',$text);
            $recipient=$user===(int)$c['id_usuario']?(int)$c['id_propietario']:(int)$c['id_usuario'];
            $s=$this->db->prepare('INSERT INTO notificacion (id_usuario,id_propiedad,tipo,mensaje,leida) VALUES (?,?,?, ?,0)');
            $s->execute([$recipient,$c['id_propiedad'],'CITA_MENSAJE','Tienes un mensaje nuevo en la cita #'.$id.'. Abre Mis citas para responder.']);
            $this->db->commit();
        }catch(Throwable $e){if($this->db&&$this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function event(int $id,int $user,string $type,string $content): void {
        if(!$this->db)throw new RuntimeException('Base de datos no disponible.',503);
        $s=$this->db->prepare('INSERT INTO cita_mensaje (id_cita,id_usuario,tipo,contenido) VALUES (?,?,?,?)');
        $s->execute([$id,$user,$type,$content]);
    }
}
