<?php
class CitasController extends Controller {
    private function chatUser(): int {
        $user=(int)(Usuario::current()['id']??0);
        if(!$user)$this->json(['success'=>false,'message'=>'Inicia sesión para abrir tus conversaciones.'],401);
        return $user;
    }
    public function messages(string $id): void {
        $user=$this->chatUser();
        try{$this->json(['success'=>true]+(new ConversacionCita())->messages((int)$id,$user,max(0,(int)($_GET['before']??0))));}
        catch(Throwable $e){$this->chatError($e);}
    }
    public function send(string $id): void {
        $user=$this->chatUser();$input=json_decode(file_get_contents('php://input'),true);
        if(!is_array($input))$this->json(['success'=>false,'message'=>'Solicitud inválida.'],400);
        Security::requireCsrf($input);
        try{(new ConversacionCita())->send((int)$id,$user,(string)($input['mensaje']??''));$this->json(['success'=>true]);}
        catch(Throwable $e){$this->chatError($e);}
    }
    private function chatError(Throwable $e): void {
        $code=(int)$e->getCode();if(!in_array($code,[400,404,503],true))$code=500;
        $this->json(['success'=>false,'message'=>$code===500?'No se pudo abrir o guardar la conversación.':$e->getMessage()],$code);
    }
    public function agree(string $id): void {
        $user = Usuario::current();
        if (empty($user['id'])) $this->json(['success'=>false,'message'=>'Inicia sesión.'],401);
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $this->json(['success'=>false,'message'=>'Solicitud inválida.'],400);
        Security::requireCsrf($input);
        $result = (new Cita())->agree((int)$id,(int)$user['id'],$input);
        $this->json($result, $result['code'] ?? 200);
    }
}
