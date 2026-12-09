<?php
/**
 * Controlador del Panel de Administración
 * Ruta principal: /admin
 */

class AdminController extends Controller {

    /**
     * Valida que la petición provenga de un usuario autenticado con rol ADMIN en BD.
     */
    private function requireAdmin(): array {
        $user = Usuario::current();
        $check = (new Usuario())->verifyAdminAccess(
            (int) ($user['id'] ?? 0),
            (string) ($user['email'] ?? '')
        );
        if (!$check['ok']) {
            $this->denyAccess((int) $check['status'], (string) $check['message']);
        }
        return $user;
    }

    private function denyAccess(int $status, string $message): void {
        if (Security::isAjaxRequest()) {
            $this->json(['success' => false, 'message' => $message], $status);
        }
        $this->redirect('');
    }

    private function respondWithCode(array $result): void {
        $code = (int) ($result['code'] ?? (!empty($result['success']) ? 200 : 400));
        unset($result['code']);
        $this->json($result, $code);
    }

    /**
     * Panel principal: indicadores, reservas recientes y solicitudes de contacto.
     */
    public function index(): void {
        $admin = $this->requireAdmin();

        $citaModel = new Cita();
        $citaKpis = $citaModel->getAdminKpis();
        $reservasRecientes = $citaModel->listRecent(8);

        $solicitudModel = new SolicitudContacto();
        $kpis = [
            'reservas_totales'        => $citaKpis['reservas_totales'],
            'reservas_pendientes'     => $citaKpis['reservas_pendientes'],
            'reservas_confirmadas'    => $citaKpis['reservas_confirmadas'],
            'pagos_pendientes'        => (new Transaccion())->countPending(),
            'propiedades_disponibles' => (new Propiedad())->countAvailable(),
            'solicitudes_nuevas'      => $solicitudModel->countNew(),
        ];

        $this->renderView('admin/index', [
            'pageTitle'            => 'Panel de Administración | INFONATEC',
            'activePage'           => 'admin',
            'showSplash'           => false,
            'adminUser'            => $admin,
            'kpis'                 => $kpis,
            'reservasRecientes'    => $reservasRecientes,
            'reservas_recientes'   => $reservasRecientes,
            'solicitudesRecientes' => $solicitudModel->listRecent(8),
            'estados_citas'        => $citaModel->getEstados(),
        ]);
    }

    public function reservas(): void {
        $admin = $this->requireAdmin();
        $citaModel = new Cita();

        $this->renderView('admin/reservas', [
            'pageTitle'     => 'Gestión de Reservas | INFONATEC',
            'activePage'    => 'admin',
            'showSplash'    => false,
            'adminUser'     => $admin,
            'reservas'      => $citaModel->listAllForAdmin(),
            'solicitudes'   => (new SolicitudContacto())->listAllForAdmin(),
            'estados_citas' => $citaModel->getEstados(),
        ]);
    }

    public function cambiarEstado(string $id): void {
        Security::requireCsrf();
        $this->requireAdmin();

        $citaId = (int) $id;
        $estado = trim((string) ($_POST['estado'] ?? ''));

        if ($citaId <= 0 || $estado === '') {
            $this->json(['success' => false, 'message' => 'Datos inválidos.'], 400);
        }

        $this->respondWithCode((new Cita())->updateStatus($citaId, $estado));
    }

    public function pagos(): void {
        $admin = $this->requireAdmin();
        $transModel = new Transaccion();

        $this->renderView('admin/pagos', [
            'pageTitle'        => 'Validación de Pagos | INFONATEC',
            'activePage'       => 'admin',
            'showSplash'       => false,
            'adminUser'        => $admin,
            'pagos'            => $transModel->listPagosForAdmin(),
            'pagos_pendientes' => $transModel->countPending(),
        ]);
    }

    public function confirmarPago(string $id): void {
        Security::requireCsrf();
        $this->requireAdmin();

        $result = (new Transaccion())->confirmPayment((int) $id);
        if (empty($result['success'])) {
            $this->respondWithCode($result);
        }

        try {
            (new Notificacion())->notifyFavoriteChanges(
                (int) $result['id_propiedad'],
                'PROPIEDAD_COMPRAR',
                'La propiedad que guardaste en favoritos cambió a estado: ' . $result['nuevo_estado'] . '.'
            );
        } catch (Throwable $notifError) {
            error_log('Error creando notificaciones de favoritos: ' . $notifError->getMessage());
        }

        $this->json([
            'success'            => true,
            'id_transaccion'     => $result['id_transaccion'],
            'monto'              => $result['monto'],
            'tipo'               => $result['tipo'],
            'pago_confirmado'    => true,
            'propiedad_liberada' => $result['propiedad_liberada'],
        ]);
    }

    public function eventos(): void {
        $admin = $this->requireAdmin();
        $paseoModel = new PaseoVirtual();
        $paseoKpis = $paseoModel->getKpis();

        $this->renderView('admin/eventos', [
            'pageTitle'        => 'Eventos y Recorridos | INFONATEC',
            'activePage'       => 'admin',
            'showSplash'       => false,
            'adminUser'        => $admin,
            'kpis'             => [
                'tours_activos'        => $paseoKpis['tours_activos'],
                'propiedades_con_tour' => $paseoKpis['propiedades_con_tour'],
                'citas_programadas'    => (new Cita())->countAll(),
            ],
            'tours'            => $paseoModel->listAllForAdmin(),
            'propiedades'      => (new Propiedad())->getAll(),
            'pagos_pendientes' => (new Transaccion())->countPending(),
        ]);
    }

    public function registrarTour(): void {
        Security::requireCsrf();
        $this->requireAdmin();

        $idProp = (int) ($_POST['id_propiedad'] ?? 0);
        $url = trim((string) ($_POST['url_3d'] ?? ''));
        $desc = trim((string) ($_POST['descripcion'] ?? ''));

        if ($idProp <= 0 || $url === '') {
            $this->json(['success' => false, 'message' => 'La propiedad y la ruta o URL del tour son requeridas.'], 400);
        }

        $isInternalTour = in_array($url, ['tour', 'tour/industrial'], true);
        $isValidHttp = preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL);
        if (!$isInternalTour && !$isValidHttp) {
            $this->json(['success' => false, 'message' => 'Ingresa "tour", "tour/industrial" o una URL http(s):// válida.'], 400);
        }

        $this->respondWithCode((new PaseoVirtual())->saveForProperty($idProp, $url, $desc));
    }

    public function eliminarTour(string $idPaseo): void {
        Security::requireCsrf();
        $this->requireAdmin();

        $this->respondWithCode((new PaseoVirtual())->deleteById((int) $idPaseo));
    }

    public function logistica(): void {
        $admin = $this->requireAdmin();
        $logisticaModel = new Logistica();

        $this->renderView('admin/logistica', [
            'pageTitle'    => 'Logística de Transporte | INFONATEC',
            'activePage'   => 'admin',
            'showSplash'   => false,
            'adminUser'    => $admin,
            'kpis'         => $logisticaModel->getKpis(),
            'vehiculos'    => $logisticaModel->listVehiculos(),
            'asignaciones' => $logisticaModel->listAsignaciones(),
            'propiedades'  => (new Propiedad())->getAll(),
        ]);
    }

    public function crearVehiculo(): void {
        Security::requireCsrf();
        $this->requireAdmin();

        $placa = strtoupper(trim((string) ($_POST['placa'] ?? '')));
        $tipo = strtoupper(trim((string) ($_POST['tipo'] ?? '')));
        $marca = trim((string) ($_POST['marca'] ?? ''));
        $modelo = trim((string) ($_POST['modelo'] ?? ''));
        $capacidad = max(1, (int) ($_POST['capacidad'] ?? 4));
        $estado = strtoupper(trim((string) ($_POST['estado'] ?? 'DISPONIBLE')));
        $obs = trim((string) ($_POST['observaciones'] ?? ''));

        if ($placa === '' || $tipo === '') {
            $this->json(['success' => false, 'message' => 'La placa y el tipo son requeridos.'], 400);
        }
        if (!in_array($estado, ['DISPONIBLE', 'EN_USO', 'MANTENIMIENTO'], true)) {
            $estado = 'DISPONIBLE';
        }

        $this->respondWithCode((new Logistica())->createVehiculo($placa, $tipo, $marca, $modelo, $capacidad, $estado, $obs));
    }

    public function cambiarEstadoVehiculo(string $id): void {
        Security::requireCsrf();
        $this->requireAdmin();

        $vehId = (int) $id;
        $estado = strtoupper(trim((string) ($_POST['estado'] ?? '')));

        if ($vehId <= 0 || !in_array($estado, ['DISPONIBLE', 'EN_USO', 'MANTENIMIENTO'], true)) {
            $this->json(['success' => false, 'message' => 'Datos inválidos. Estado no permitido.'], 400);
        }

        $this->respondWithCode((new Logistica())->updateVehiculoStatus($vehId, $estado));
    }

    public function asignarTransporte(): void {
        Security::requireCsrf();
        $this->requireAdmin();

        $idProp = (int) ($_POST['id_propiedad'] ?? 0);
        $idVeh = (int) ($_POST['id_vehiculo'] ?? 0);
        $idCita = (int) ($_POST['id_cita'] ?? 0);
        $fechaSalida = trim((string) ($_POST['fecha_salida'] ?? ''));
        $fechaLlegada = trim((string) ($_POST['fecha_llegada'] ?? ''));
        $estado = strtoupper(trim((string) ($_POST['estado'] ?? 'PROGRAMADA')));
        if (!in_array($estado, ['PROGRAMADA', 'EN_CAMINO', 'COMPLETADA', 'CANCELADA'], true)) {
            $this->json(['success' => false, 'message' => 'Estado de asignación no permitido.'], 400);
        }
        $obs = trim((string) ($_POST['observaciones'] ?? ''));

        if ($idProp <= 0 || $idVeh <= 0 || $fechaSalida === '' || $fechaLlegada === '') {
            $this->json(['success' => false, 'message' => 'Propiedad, vehículo y fechas son requeridos.'], 400);
        }

        $this->respondWithCode((new Logistica())->assignTransport(
            $idProp,
            $idVeh,
            $idCita > 0 ? $idCita : null,
            $fechaSalida,
            $fechaLlegada,
            $estado,
            $obs
        ));
    }
}
