<?php
/**
 * Controlador de contacto y citas (compatibilidad con rutas públicas /contacto y /citas).
 */

class ContactController extends Controller {
    private function parseInput(): array {
        if (!empty($_POST)) {
            return $_POST;
        }
        $raw = file_get_contents('php://input');
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        return is_array($decoded) ? $decoded : [];
    }

    public function interest(): void {
        $input = $this->parseInput();
        Security::requireCsrf($input);

        $name = trim((string) ($input['name'] ?? ($input['nombre'] ?? '')));
        $phone = trim((string) ($input['phone'] ?? ($input['telefono'] ?? '')));
        $email = trim((string) ($input['email'] ?? ($input['correo'] ?? '')));
        $message = trim((string) ($input['message'] ?? ($input['mensaje'] ?? '')));
        $schedule = trim((string) ($input['schedule'] ?? ($input['horario_preferido'] ?? '')));
        $propertyId = (int) ($input['property_id'] ?? ($input['id_propiedad'] ?? 0));

        if ($name === '' || !ContactValidation::phone($phone) || ($email !== '' && !ContactValidation::email($email))) {
            $this->json(['success' => false, 'message' => 'Revisa el nombre, el formato del correo y el teléfono de exactamente 10 dígitos.'], 400);
        }

        $currentUser = Usuario::current();
        $userId = !empty($currentUser['id']) ? (int) $currentUser['id'] : null;

        $result = (new SolicitudContacto())->create(
            $propertyId > 0 ? $propertyId : null,
            $userId,
            'INTERES',
            $name,
            $email !== '' ? $email : null,
            $phone,
            $schedule !== '' ? $schedule : null,
            $message !== '' ? $message : null
        );
        if (empty($result['success'])) {
            $code = (int) ($result['code'] ?? 400);
            $this->json(['success' => false, 'message' => $result['message']], $code === 503 ? 503 : 400);
        }

        $this->json(['success' => true, 'message' => 'Solicitud registrada correctamente.']);
    }

    public function appointment(): void {
        $input = $this->parseInput();
        Security::requireCsrf($input);

        $user = Usuario::current();
        if (!$user) {
            $this->json(['success' => false, 'message' => 'Inicia sesión para solicitar una cita.'], 401);
        }

        $date = trim((string) ($input['date'] ?? ($input['fecha'] ?? '')));
        $time = trim((string) ($input['time'] ?? ($input['hora'] ?? '')));
        $phone = trim((string) ($input['phone'] ?? ($input['telefono'] ?? '')));
        $propertyId = (int) ($input['property_id'] ?? ($input['id_propiedad'] ?? 0));
        $contact = trim((string) ($input['contact'] ?? ($input['medio_contacto'] ?? 'TELÉFONO')));
        $email = trim((string) ($input['email'] ?? ($input['correo'] ?? ($user['email'] ?? ''))));
        if (!ContactValidation::email($email)) {
            $this->json(['success' => false, 'message' => 'Ingresa un correo electrónico válido.'], 400);
        }

        $when = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "$date $time");
        if (!$when || $when->format('Y-m-d H:i') !== "$date $time" || $when <= new DateTimeImmutable() || !ContactValidation::phone($phone) || $propertyId <= 0) {
            $this->json(['success' => false, 'message' => 'Selecciona una propiedad, una fecha futura y un teléfono de exactamente 10 dígitos.'], 400);
        }

        $result = (new Cita())->create(
            (int) $user['id'],
            $propertyId,
            $date,
            $time . ':00',
            $contact,
            '',
            '',
            true,
            $phone
        );
        if (empty($result['success'])) {
            $code = (int) ($result['code'] ?? 409);
            $this->json(
                ['success' => false, 'message' => $code === 503 ? $result['message'] : 'La cita no pudo registrarse. Verifica que el horario esté disponible.'],
                $code === 503 ? 503 : 409
            );
        }

        $this->json(['success' => true, 'message' => 'Cita registrada y pendiente de confirmación.']);
    }
}
