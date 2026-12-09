<?php

use PHPMailer\PHPMailer\PHPMailer;

class AdvisorMailer {
    public function send(int $requestId, array $contact): bool {
        if (!class_exists(PHPMailer::class) || !env('SMTP_HOST') || !env('SMTP_FROM_EMAIL') || (env('SMTP_USER') && !env('SMTP_PASS'))) {
            error_log('Asesoría: envío pendiente, falta configurar SMTP o instalar dependencias. Solicitud ' . $requestId);
            return false;
        }
        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = env('SMTP_HOST');
            $mail->Port = (int) env('SMTP_PORT', '587');
            $mail->SMTPAuth = (string) env('SMTP_USER', '') !== '';
            $mail->Username = env('SMTP_USER', '');
            $mail->Password = env('SMTP_PASS', '');
            $mail->SMTPSecure = env('SMTP_ENCRYPTION', 'tls');
            $mail->Timeout = 10;
            $mail->CharSet = 'UTF-8';
            $mail->setFrom(env('SMTP_FROM_EMAIL'), 'INFONATEC');
            $mail->addAddress('monicocruz72@gmail.com');
            $mail->addReplyTo($contact['correo'], $contact['nombre']);
            $mail->Subject = 'Solicitud de asesoría INFONATEC #' . $requestId;
            $mail->Body = "Nueva solicitud de asesoría #$requestId\n\n"
                . 'Nombre: ' . $contact['nombre'] . "\n"
                . 'Correo de respuesta: ' . $contact['correo'] . "\n"
                . 'Teléfono: ' . $contact['telefono'] . "\n"
                . 'Horario: ' . $contact['horario'] . "\n\n"
                . 'Consulta: ' . $contact['mensaje'];
            return $mail->send();
        } catch (Throwable $e) {
            // Conservar la solicitud en BD aunque falle el proveedor de correo.
            error_log('Asesoría: no se pudo notificar por correo. Solicitud ' . $requestId);
            return false;
        }
    }
}
