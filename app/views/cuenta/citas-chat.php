<section class="owner-tab-panel" data-owner-tab-panel="citas">
    <div class="visits-intro"><div><h2>Conversaciones</h2></div><p>Coordina tu visita y acuerda el horario por chat.</p></div>
    <?php if(empty($appointments)): ?>
    <div class="visits-empty"><span aria-hidden="true">↗</span><h3>Tu próxima visita empieza aquí</h3><p>Al solicitar una cita, tendrás una conversación con el propietario para resolver dudas y acordar el horario.</p><a class="btn-primary" href="<?= BASE_URL ?>explorar">Explorar propiedades</a></div>
    <?php else: ?>
    <div class="visits-shell" id="visitsChat">
        <aside class="visits-inbox" aria-label="Tus conversaciones"><div class="visits-inbox-title"><h3>Mis conversaciones</h3><span><?= count($appointments) ?></span></div>
            <div class="visits-thread-list">
            <?php $chatBoot=[];foreach($appointments as $a):
                $id=(int)$a['id_cita'];$client=(int)$owner['id']===(int)$a['id_usuario'];
                $name=$client?$a['propietario']:$a['solicitante'];$phone=$client?$a['telefono_propietario']:$a['telefono_cliente'];
                if(!$phone&&!$client&&preg_match('/Tel: ([0-9]{10})/',(string)$a['observaciones'],$match))$phone=$match[1];
                $chatBoot[$id]=['id'=>$id,'title'=>$a['titulo'],'name'=>$name?:'Contacto sin asignar','email'=>$client?$a['correo_propietario']:$a['correo_cliente'],'phone'=>ContactValidation::phone((string)$phone)?$phone:null,'isClient'=>$client,'self'=>(int)$a['id_usuario']===(int)$a['id_propietario'],'date'=>$a['fecha'],'time'=>substr($a['hora'],0,5),'state'=>$a['estado'],'notes'=>$a['observaciones']]; ?>
                <button type="button" class="visits-thread" data-visit="<?= $id ?>" aria-pressed="false"><span class="visits-avatar" aria-hidden="true"><?= $esc(mb_strtoupper(mb_substr($name?:'I',0,1))) ?></span><span class="visits-thread-copy"><strong><?= $esc($name?:'Contacto sin asignar') ?></strong><span><?= $esc($a['titulo']) ?></span><small><?= $esc(date('d/m',strtotime($a['fecha']))) ?> · <?= $esc($a['estado']==='CONFIRMADA'?'Visita confirmada':'Ver cita') ?></small></span><span aria-hidden="true">›</span></button>
            <?php endforeach; ?>
            </div><p class="visits-privacy">Solo tú y la otra persona pueden abrir esta conversación.</p>
        </aside>
        <section class="visits-conversation" aria-label="Conversación de la cita">
            <header class="visits-chat-header"><div class="visits-person"><span id="visitAvatar" class="visits-avatar" aria-hidden="true"></span><div><div class="visits-name-row"><h3 id="visitName"></h3><span id="visitConfirmedTime" class="visits-confirmed-time" role="status" hidden></span></div><p id="visitProperty"></p></div></div><details class="visits-contact"><summary>Ver contacto</summary><div id="visitContact"></div></details></header>
            <div class="visits-transcript" id="visitTranscript" aria-label="Historial de la conversación" tabindex="0"><button type="button" id="visitOlder" class="visits-older" hidden>Ver mensajes anteriores</button><div id="visitMessages"></div></div>
            <div class="visits-appointment" id="visitAppointment"><div><span class="visits-label">Horario de la visita</span><strong id="visitWhen"></strong><p id="visitAgreement"></p></div><div class="visits-appointment-actions"><button type="button" id="visitAccept" class="btn-primary" hidden>Aceptar horario</button><button type="button" id="visitPropose" class="btn-outline" hidden>Proponer horario</button></div></div>
            <form id="visitProposal" class="visits-proposal" hidden><label>Fecha<input name="fecha" type="date" required min="<?= date('Y-m-d') ?>"></label><label>Hora<input name="hora" type="time" required></label><button class="btn-primary" type="submit">Enviar propuesta</button><button id="visitCancelProposal" type="button" class="btn-outline">Cancelar</button></form>
            <p id="visitStatus" class="visits-status" role="status" aria-live="polite"></p>
            <form id="visitComposer" class="visits-composer"><label class="sr-only" for="visitMessage">Mensaje para la otra persona</label><textarea id="visitMessage" name="mensaje" rows="1" maxlength="2000" required placeholder="Escribe para coordinar tu visita…"></textarea><button type="submit" class="btn-primary">Enviar <span aria-hidden="true">↗</span></button></form>
            <p class="visits-footnote" id="visitKeyboardHint">Enter para enviar · Shift + Enter para un salto de línea. Los mensajes se actualizan cada 10 segundos.</p>
        </section>
    </div>
    <script id="visitsBoot" type="application/json"><?= json_encode(['userId'=>(int)$owner['id'],'threads'=>$chatBoot],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?></script>
    <script src="<?= BASE_URL ?>js/citas-chat.js?v=7" defer></script>
    <?php endif; ?>
</section>
