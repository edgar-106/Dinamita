<?php
/**
 * Punto de acceso JSON de la aplicación.
 * Hereda las acciones de IA y agrega catálogo, citas, contacto, favoritos y notificaciones.
 */

class ApiController extends AIController {

    /**
     * Lee payload JSON o POST estándar de formulario.
     */
    private function parseInput(): array {
        $raw = file_get_contents('php://input');
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return !empty($_POST) && is_array($_POST) ? $_POST : [];
    }

    public function properties(): void {
        $this->json((new Propiedad())->getAll());
    }

    public function property(string $id): void {
        $property = (new Propiedad())->getById((int) $id);
        $this->json($property ?: ['error' => 'Propiedad no encontrada'], $property ? 200 : 404);
    }

    /**
     * Registra una cita real en la tabla `cita`.
     */
    public function createAppointment(): void {
        $input = $this->parseInput();
        Security::requireCsrf($input);

        $propertyId = (int) ($input['id_propiedad'] ?? 0);
        $fecha = trim((string) ($input['fecha'] ?? ''));
        $hora = trim((string) ($input['hora'] ?? ''));
        $medioRaw = strtoupper(trim((string) ($input['medio_contacto'] ?? 'WHATSAPP')));
        $telefono = trim((string) ($input['telefono'] ?? ''));
        if (!ContactValidation::email(trim((string) ($input['correo'] ?? (Usuario::current()['email'] ?? ''))))) {
            $this->json(['success' => false, 'message' => 'Ingresa un correo electrónico válido.'], 400);
        }
        $observaciones = trim((string) ($input['observaciones'] ?? ''));

        if ($propertyId <= 0) {
            $this->json(['success' => false, 'message' => 'Selecciona una propiedad válida para agendar tu cita.'], 400);
        }

        $dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $fecha);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $fecha) {
            $this->json(['success' => false, 'message' => 'Ingresa una fecha válida (AAAA-MM-DD).'], 400);
        }
        if ($fecha < date('Y-m-d')) {
            $this->json(['success' => false, 'message' => 'La fecha de la cita no puede ser anterior a hoy.'], 400);
        }

        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $hora)) {
            $this->json(['success' => false, 'message' => 'Ingresa una hora válida en formato 24h (HH:MM).'], 400);
        }
        if (strlen($hora) === 5) {
            $hora .= ':00';
        }
        if (!ContactValidation::phone($telefono)) {
            $this->json(['success' => false, 'message' => 'Ingresa un teléfono de contacto válido (exactamente 10 dígitos, sin espacios ni lada internacional).'], 400);
        }

        $medioMap = [
            'WHATSAPP'                  => 'WHATSAPP',
            'LLAMADA'                   => 'TELEFONO',
            'TELEFONO'                  => 'TELEFONO',
            'CORREO'                    => 'CORREO',
            'MENSAJE DENTRO DEL SISTEMA' => 'SISTEMA',
            'SISTEMA'                   => 'SISTEMA',
        ];
        $medio = $medioMap[$medioRaw] ?? 'WHATSAPP';

        $currentUser = Usuario::current();
        $userId = (int) ($currentUser['id'] ?? 0);
        if ($userId > 0 && isset($input['correo']) && strtolower(trim((string)$input['correo'])) !== strtolower((string)$currentUser['email'])) {
            $this->json(['success'=>false,'message'=>'La cita se registra con el correo de tu sesión. Para otra persona, inicia sesión en su cuenta.'],400);
        }

        if ($userId <= 0) {
            $guestName = trim((string) ($input['nombre'] ?? ''));
            $guestEmail = strtolower(trim((string) ($input['correo'] ?? '')));
            if (mb_strlen($guestName) < 2 || !ContactValidation::email($guestEmail)) {
                $this->json([
                    'success' => false,
                    'message' => 'Para confirmar la cita ingresa tu nombre completo y correo electrónico.',
                ], 400);
            }
            $userId = (new Usuario())->findOrCreateClient($guestName, $guestEmail, $telefono);
            if ($userId <= 0) {
                $this->json(['success' => false, 'message' => 'No fue posible registrar tus datos de contacto para la cita.'], 503);
            }
        }

        $obsFull = trim('Tel: ' . $telefono . ($observaciones !== '' ? ' · ' . $observaciones : ''));
        $result = (new Cita())->create($userId, $propertyId, $fecha, $hora, $medio, '', $obsFull, false, $telefono);
        if (empty($result['success'])) {
            $this->json(['success' => false, 'message' => $result['message']], (int) ($result['code'] ?? 500));
        }

        $this->json([
            'success' => true,
            'id_cita' => $result['id_cita'],
            'message' => 'Cita solicitada para ' . $result['propiedad_titulo'] . ' el ' . $fecha . ' a las ' . substr($hora, 0, 5) . '. Está pendiente de confirmación; revisa la campana para conocer su estado.',
        ]);
    }

    /**
     * Registra una solicitud de interés, asesoría o cotización en `solicitud_contacto`.
     */
    public function createContact(): void {
        $input = $this->parseInput();
        Security::requireCsrf($input);

        $tipo = strtoupper(trim((string) ($input['tipo'] ?? 'INTERES')));
        if (!in_array($tipo, ['INTERES', 'ASESORIA', 'TOUR_SOLICITUD'], true)) {
            $tipo = 'INTERES';
        }

        $currentUser = Usuario::current();
        $userId = !empty($currentUser['id']) ? (int) $currentUser['id'] : null;

        if ($tipo === 'ASESORIA' && !$userId) {
            $this->json(['success' => false, 'message' => 'Inicia sesión para enviar una solicitud desde tu correo registrado.'], 401);
        }

        $nombre = trim((string) ($input['nombre'] ?? ($currentUser['name'] ?? '')));
        $telefono = trim((string) ($input['telefono'] ?? ($currentUser['phone'] ?? '')));
        $correo = strtolower(trim((string) ($input['correo'] ?? ($currentUser['email'] ?? ''))));
        if ($tipo === 'ASESORIA') $correo = strtolower(trim((string) ($currentUser['email'] ?? '')));
        $horario = trim((string) ($input['horario_preferido'] ?? ''));
        $mensaje = trim((string) ($input['mensaje'] ?? ''));
        $propertyId = !empty($input['id_propiedad']) ? (int) $input['id_propiedad'] : null;

        if ($tipo === 'ASESORIA' && ($mensaje === '' || mb_strlen($mensaje) > 2000)) {
            $this->json(['success' => false, 'message' => 'Escribe tu consulta (máximo 2000 caracteres).'], 400);
        }

        if (mb_strlen($nombre) < 2) {
            $this->json(['success' => false, 'message' => 'Por favor ingresa tu nombre completo.'], 400);
        }
        if (!ContactValidation::phone($telefono)) {
            $this->json(['success' => false, 'message' => 'Ingresa un número telefónico válido (exactamente 10 dígitos, sin espacios ni lada internacional).'], 400);
        }
        if ($tipo !== 'ASESORIA' && ($correo === '' || !ContactValidation::email($correo))) {
            $this->json(['success' => false, 'message' => 'Ingresa un correo electrónico válido para responderte.'], 400);
        }
        if ($correo !== '' && !ContactValidation::email($correo)) {
            $this->json(['success' => false, 'message' => 'El formato del correo electrónico no es válido.'], 400);
        }

        $result = (new SolicitudContacto())->create(
            $propertyId,
            $userId,
            $tipo,
            $nombre,
            $correo !== '' ? $correo : null,
            $telefono,
            $horario !== '' ? $horario : null,
            $mensaje !== '' ? $mensaje : null
        );
        if (empty($result['success'])) {
            $this->json(['success' => false, 'message' => $result['message']], (int) ($result['code'] ?? 500));
        }

        $emailSent = $tipo === 'ASESORIA' ? (new AdvisorMailer())->send((int) $result['id_solicitud'], [
            'nombre' => $nombre, 'correo' => $correo, 'telefono' => $telefono,
            'horario' => $horario, 'mensaje' => $mensaje,
        ]) : null;

        $this->json([
            'success'      => true,
            'id_solicitud' => $result['id_solicitud'],
            'email_sent'   => $emailSent,
            'message'      => $tipo === 'ASESORIA'
                ? ($emailSent ? 'Solicitud registrada y enviada al correo de atención.' : 'Solicitud registrada. No se pudo enviar el aviso por correo; el equipo puede consultarla en el panel. Para contacto directo, llama al 5667443270.')
                : 'Solicitud enviada correctamente. Un asesor de INFONATEC se pondrá en contacto contigo.',
        ]);
    }

    /**
     * Lista los IDs de propiedades favoritas del usuario autenticado.
     */
    public function favorites(): void {
        $user = Usuario::current();
        if (empty($user['id'])) {
            $this->json(['authenticated' => false, 'favorites' => []]);
        }

        $favs = (new Propiedad())->getUserFavoriteIds((int) $user['id']);
        $this->json(['authenticated' => true, 'favorites' => $favs]);
    }

    /**
     * Guarda o quita una propiedad de los favoritos del usuario en BD.
     */
    public function toggleFavorite(): void {
        $input = $this->parseInput();
        Security::requireCsrf($input);

        $user = Usuario::current();
        if (empty($user['id'])) {
            $this->json(['success' => false, 'authenticated' => false, 'message' => 'Sesión no iniciada.'], 401);
        }

        $propertyId = (int) ($input['id_propiedad'] ?? 0);
        if ($propertyId <= 0) {
            $this->json(['success' => false, 'message' => 'Propiedad inválida.'], 400);
        }

        $result = (new Propiedad())->toggleFavorite((int) $user['id'], $propertyId);
        $this->json($result, !empty($result['success']) ? 200 : 400);
    }

    /**
     * Sincroniza favoritos del navegador hacia la cuenta autenticada.
     */
    public function syncFavorites(): void {
        $input = $this->parseInput();
        Security::requireCsrf($input);

        $user = Usuario::current();
        if (empty($user['id'])) {
            $this->json(['success' => false, 'authenticated' => false], 401);
        }

        $ids = is_array($input['favorites'] ?? null) ? $input['favorites'] : [];
        $merged = (new Propiedad())->syncFavorites((int) $user['id'], $ids);
        $this->json(['success' => true, 'favorites' => $merged]);
    }

    /**
     * Lista las notificaciones (cambios en propiedades favoritas) del usuario autenticado.
     */
    public function notifications(): void {
        $user = Usuario::current();
        if (empty($user['id'])) {
            $this->json(['authenticated' => false, 'unread' => 0, 'notifications' => []]);
            return;
        }

        $notifModel = new Notificacion();
        $notificaciones = $notifModel->forUser((int) $user['id']);
        $this->json([
            'authenticated' => true,
            'unread'        => (int) $notifModel->unreadCount((int) $user['id']),
            'notifications' => array_map(static function (array $n): array {
                return array_merge([
                    'id'               => (int) ($n['id_notificacion'] ?? 0),
                    'id_propiedad'     => (int) ($n['id_propiedad'] ?? 0),
                    'tipo'             => (string) ($n['tipo'] ?? ''),
                    'mensaje'          => (string) ($n['mensaje'] ?? ''),
                    'leida'            => !empty($n['leida']),
                    'fecha_creacion'   => (string) ($n['fecha_creacion'] ?? ''),
                    'propiedad_titulo' => (string) ($n['propiedad_titulo'] ?? ''),
                ],Notificacion::presentation($n));
            }, $notificaciones),
        ]);
    }

    /**
     * Marca como leída una notificación específica o todas las del usuario.
     */
    public function markNotificationsRead(): void {
        $input = $this->parseInput();
        Security::requireCsrf($input);

        $user = Usuario::current();
        if (empty($user['id'])) {
            $this->json(['success' => false, 'authenticated' => false, 'message' => 'Sesión no iniciada.'], 401);
        }

        $notificacionId = (int) ($input['id_notificacion'] ?? 0);
        if (isset($input['id_notificacion']) && $notificacionId <= 0) {
            $this->json(['success' => false, 'message' => 'Notificación inválida.'], 400);
        }

        $notifModel = new Notificacion();
        if ($notificacionId > 0) {
            if (!$notifModel->markRead((int) $user['id'], $notificacionId)) {
                $this->json(['success' => false, 'message' => 'Notificación no disponible.'], 404);
            }
        } elseif (!$notifModel->markAllRead((int) $user['id'])) {
            $this->json(['success' => false, 'message' => 'No fue posible marcar las notificaciones.'], 503);
        }

        $this->json(['success' => true]);
    }
}
