<section class="section advisor-section" id="asesor">
    <div class="advisor-wrap">
        <div class="advisor-profile">
            <img
                class="advisor-photo"
                src="https://images.unsplash.com/photo-1551836022-d5d88e9218df?auto=format&fit=crop&w=300&q=80"
                alt="Foto de Lic. Sofía Valenzuela, asesora inmobiliaria"
                loading="lazy"
            >
            <div class="advisor-kicker">● ASESORA INMOBILIARIA</div>
            <h2 class="advisor-name">Lic. Sofía Valenzuela</h2>
            <div class="advisor-role">Especialista en orientación inmobiliaria</div>
            <p class="advisor-quote">"Te acompaño paso a paso en la revisión de información, validación de antecedentes y orientación del proceso inmobiliario."</p>
            <div class="advisor-actions">
                <button type="button" class="btn-advisor-dark" onclick="toggleChat()" aria-label="Abrir chat en vivo">▣ Chat en Vivo</button>
                <button type="button" class="btn-advisor-green" onclick="openInterestModal(null)" aria-label="Contactar asesor">▣ Contactar asesor</button>
            </div>
        </div>
        <div class="advisor-form">
            <h3>¿Deseas atención personalizada o agendar un recorrido guiado?</h3>
            <div class="small">Déjanos tus datos y te orientaremos sobre propiedades, requisitos y citas.</div>
            <form onsubmit="requestAdvisor(event)">
                <div class="advisor-form-grid">
                    <div>
                        <label for="advisorName" class="sr-only">Nombre completo</label>
                        <input id="advisorName" name="nombre" required placeholder="Nombre completo">
                    </div>
                    <div>
                        <label for="advisorPhone" class="sr-only">Teléfono o WhatsApp</label>
                        <input id="advisorPhone" name="telefono" type="tel" required placeholder="Teléfono / WhatsApp">
                    </div>
                    <div>
                        <label for="advisorTime" class="sr-only">Horario preferido</label>
                        <select id="advisorTime" name="horario_preferido">
                            <option>Inmediato (9:00 - 19:00)</option>
                            <option>Por la mañana</option>
                            <option>Por la tarde</option>
                        </select>
                    </div>
                </div>
                <div class="advisor-security">🔒 Tus datos se utilizarán para comunicación, seguimiento y citas relacionadas con el servicio.</div>
                <button class="advisor-submit" type="submit">SOLICITAR ASESORÍA GRATUITA</button>
            </form>
        </div>
    </div>
</section>
