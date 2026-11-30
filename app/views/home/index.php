<!-- =========================================================
     SECCIÓN EXPLORAR / ADQUIRIR
========================================================= -->

<section class="section" id="adquirir">
    <div class="category-chooser" id="categoryChooser">
        <div class="chooser-header">
            <div>
                <div class="chooser-kicker">Explorar</div>
                <h2>¿Qué estás buscando?</h2>
            </div>
            <p>Selecciona el tipo de inmueble que necesitas para abrir la vista completa del catálogo y filtrar por operación, ubicación, precio o favoritos.</p>
        </div>
        <div class="chooser-grid">
            <a class="chooser-card" href="<?= BASE_URL ?>explorar?tipo=casa" style="background-image:url('https://images.unsplash.com/photo-1600585154526-990dced4db0d?auto=format&fit=crop&w=1200&q=85')">
                <span><strong>Casas</strong><small>Compra o renta</small></span>
            </a>
            <a class="chooser-card" href="<?= BASE_URL ?>explorar?tipo=departamento" style="background-image:url('https://images.unsplash.com/photo-1505693416388-ac5ce068fe85?auto=format&fit=crop&w=1200&q=85')">
                <span><strong>Departamentos</strong><small>Espacios modernos</small></span>
            </a>
            <a class="chooser-card" href="<?= BASE_URL ?>explorar?tipo=terreno" style="background-image:url('https://images.unsplash.com/photo-1500382017468-9049fed747ef?auto=format&fit=crop&w=1200&q=85')">
                <span><strong>Terrenos</strong><small>Invierte en tu futuro</small></span>
            </a>
        </div>
    </div>
</section>

<!-- =========================================================
     ASESOR
========================================================= -->

<?php require __DIR__ . '/../asesor/seccion.php'; ?>

<!-- =========================================================
     INFORMACIÓN LEGAL
========================================================= -->

<section class="section legal" id="legal">
    <div class="legal-container">
        <div class="legal-header-block">
            <div class="legal-kicker">Certeza Jurídica</div>
            <h2>Términos y Legalidad</h2>
            <p>Información clara, resumida y directa para tu tranquilidad en cada operación.</p>
        </div>
        <div class="legal-accordion">
            <details class="legal-item">
                <summary class="legal-summary">Promesa de Compraventa</summary>
                <div class="legal-content"><p>Contrato preparatorio que asegura condiciones, precio y plazos antes de la escrituración formal ante notario.</p></div>
            </details>
            <details class="legal-item">
                <summary class="legal-summary">Arrendamiento Seguro</summary>
                <div class="legal-content"><p>Requisitos transparentes de contratación: depósito en garantía, fiador con propiedad libre de gravamen o póliza jurídica.</p></div>
            </details>
            <details class="legal-item">
                <summary class="legal-summary">Auditoría Registral (RPP)</summary>
                <div class="legal-content"><p>Revisión exhaustiva ante el Registro Público de la Propiedad para garantizar que cada inmueble esté libre de gravámenes.</p></div>
            </details>
            <details class="legal-item">
                <summary class="legal-summary">Protección de Datos y Sesiones</summary>
                <div class="legal-content"><p>Tu información se transmite de forma protegida y se utiliza únicamente para dar seguimiento a tus citas o solicitudes de contacto.</p></div>
            </details>
        </div>
    </div>
</section>
