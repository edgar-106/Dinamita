<?php $advisorUser = Usuario::current(); $advisorMailReady = env('SMTP_HOST') && env('SMTP_FROM_EMAIL') && (!env('SMTP_USER') || env('SMTP_PASS')); ?>
<section class="section advisor-section" id="asesor">
    <div class="advisor-wrap">
        <div class="advisor-profile">
            <img
                class="advisor-photo"
                src="https://images.unsplash.com/photo-1551836022-d5d88e9218df?auto=format&fit=crop&w=300&q=80"
                alt="Atención y orientación inmobiliaria"
                loading="lazy"
            >
            <div class="advisor-kicker">ATENCIÓN INMOBILIARIA</div>
            <h2 class="advisor-name">Equipo INFONATEC</h2>
            <div class="advisor-role">Solicitudes de orientación y contacto</div>
            <p class="advisor-quote">Envía tu consulta para que el equipo revise tu solicitud y pueda contactarte.</p>
            <p><a href="tel:+525667443270">Llamar al 5667443270</a></p>

        </div>
        <div class="advisor-form">
            <h3>Solicita orientación inmobiliaria</h3>
            <div class="small">Puedes guardar tu consulta para el equipo o enviarla por WhatsApp al 5667443270. En WhatsApp se abrirá el mensaje preparado y tú confirmarás el envío.</div>
            <?php if (!$advisorUser): ?>
            <p>Inicia sesión para enviar una consulta desde tu correo registrado.</p>
            <button type="button" class="advisor-submit" onclick="openModal('loginModal')">Iniciar sesión</button>
            <?php else: ?>
            <p>Te responderemos a este correo: <strong><?= htmlspecialchars((string) $advisorUser['email'], ENT_QUOTES, 'UTF-8') ?></strong></p>
            <form onsubmit="requestAdvisor(event)" data-advisor-email="<?= htmlspecialchars((string) $advisorUser['email'], ENT_QUOTES, 'UTF-8') ?>">
                <div class="advisor-form-grid">
                    <div>
                        <label for="advisorName" class="sr-only">Nombre completo</label>
                        <input id="advisorName" name="nombre" required placeholder="Nombre completo">
                    </div>
                    <div>
                        <label for="advisorPhone" class="sr-only">Teléfono o WhatsApp</label>
                        <input id="advisorPhone" name="telefono" type="tel" inputmode="numeric" pattern="[0-9]{10}" minlength="10" maxlength="10" title="Escribe exactamente 10 dígitos, sin espacios ni lada internacional." required placeholder="Teléfono / WhatsApp">
                    </div>
                    <div>
                        <label for="advisorTime" class="sr-only">Horario preferido</label>
                        <select id="advisorTime" name="horario_preferido">
                            <option>Durante el horario de atención</option>
                            <option>Por la mañana</option>
                            <option>Por la tarde</option>
                        </select>
                    </div>
                </div>
                <label for="advisorMessage">¿En qué podemos ayudarte?</label>
                <textarea id="advisorMessage" name="mensaje" required maxlength="2000" rows="3" style="width:100%;margin:8px 0;padding:12px;border:1px solid #dedede;border-radius:8px;" placeholder="Escribe tu consulta sobre propiedades, requisitos o el proceso inmobiliario."></textarea>
                <div class="advisor-security">🔒 Tus datos se utilizarán para comunicación, seguimiento y citas relacionadas con el servicio.</div>
                <div class="advisor-actions">
                    <button class="advisor-submit" type="submit"><?= $advisorMailReady ? 'Guardar y enviar por correo' : 'Guardar solicitud' ?></button>
                    <button class="advisor-submit" type="button" onclick="sendAdvisorWhatsApp(this.form)">Enviar consulta por WhatsApp ↗</button>
                </div>
                <p class="small"><?= $advisorMailReady ? 'El aviso por correo se enviará a monicocruz72@gmail.com.' : 'El correo automático todavía no está configurado. Guardar registra la consulta en el panel; para enviar un mensaje ahora, utiliza WhatsApp.' ?></p>
            </form>
            <?php endif; ?>
        </div>
    </div>
</section>
