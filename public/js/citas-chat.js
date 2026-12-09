(() => {
    'use strict';
    const bootEl=document.getElementById('visitsBoot');if(!bootEl)return;
    const boot=JSON.parse(bootEl.textContent), el=id=>document.getElementById(id);
    const threads=boot.threads, drafts={}, messages=new Map();
    let selected=null, generation=0, current=null, busy=false, loading=false;
    const status=(text)=>{el('visitStatus').textContent=text;};
    const formatTime=time=>{
        const [hour,minute]=String(time).split(':');
        const h=Number(hour);
        return (h%12||12)+':'+minute+' '+(h<12?'a. m.':'p. m.');
    };
    const formatDate=(date,time)=>date.split('-').reverse().join('/')+' · '+formatTime(time);
    function contactLink(label,url){const a=document.createElement('a');a.textContent=label;a.href=url;el('visitContact').append(a);}
    function renderMessages(){
        const container=el('visitMessages');container.replaceChildren();
        const thread=threads[selected];
        if(!messages.size){const intro=document.createElement('p');intro.className='visits-system';intro.textContent=current?.editable?'Aún no hay mensajes. Escribe para empezar a coordinar la visita.':'No hay mensajes en el historial de esta cita.';container.append(intro);}
        if(thread.notes){const notes=document.createElement('p');notes.className='visits-system';notes.textContent='Datos de la solicitud: '+thread.notes;container.append(notes);}
        [...messages.values()].sort((a,b)=>Number(a.id_mensaje)-Number(b.id_mensaje)).forEach(m=>{
            const item=document.createElement('article'), own=Number(m.id_usuario)===boot.userId;
            item.className=m.tipo==='TEXTO'?'visits-bubble '+(own?'is-own':'is-other'):'visits-event';
            const author=document.createElement('strong');author.textContent=own?'Tú':m.nombre;item.append(author);
            const body=document.createElement('p');
            if(m.tipo==='TEXTO')body.textContent=m.contenido;
            else{try{const data=JSON.parse(m.contenido);body.textContent=(m.tipo==='ACEPTACION'?'Aceptó el horario':m.tipo==='SOLICITUD'?'Solicitó una visita':'Propuso un horario')+': '+formatDate(data.fecha,data.hora)+(data.estado==='CONFIRMADA'?' · Confirmada por ambos':'');}catch{body.textContent='Se actualizó la cita.';}}
            const time=document.createElement('time');
            const [messageDate,messageTime]=m.fecha_creacion.split(' ');
            time.textContent=formatDate(messageDate,messageTime);item.append(body,time);container.append(item);
        });
    }
    function renderAgreement(a){
        current=a;const thread=threads[selected],mine=thread.isClient?a.clientAccepted:a.ownerAccepted;
        el('visitWhen').textContent=formatDate(a.fecha,a.hora);
        el('visitAgreement').textContent=thread.self?'Esta cita se hizo desde tu propia cuenta. El interesado debe solicitarla desde su cuenta.':a.estado==='CONFIRMADA'?'✓ Ambos aceptaron. La visita está confirmada.':!a.editable?'Estado de la cita: '+a.estado:mine?'Ya aceptaste este horario. Esperando a la otra persona.':'La otra persona propuso este horario. Revísalo antes de aceptar.';
        const confirmed=a.estado==='CONFIRMADA';
        el('visitConfirmedTime').hidden=!confirmed;
        el('visitConfirmedTime').textContent=confirmed?'✓ Visita confirmada · '+formatDate(a.fecha,a.hora):'';
        el('visitAppointment').hidden=confirmed;
        el('visitAccept').hidden=!a.editable||mine||confirmed;el('visitPropose').hidden=!a.editable||confirmed;
        if(confirmed)el('visitProposal').hidden=true;
        el('visitComposer').hidden=!a.editable;if(!a.editable)el('visitProposal').hidden=true;
        el('visitsChat').classList.toggle('is-readonly',!a.editable);
        el('visitKeyboardHint').hidden=!a.editable;
        el('visitAppointment').classList.toggle('is-confirmed',a.estado==='CONFIRMADA');
    }
    async function load(older=false){
        if(!selected||loading)return;loading=true;const id=selected,gen=generation;
        const transcript=el('visitTranscript'),height=transcript.scrollHeight,top=transcript.scrollTop;
        const nearBottom=height-top-transcript.clientHeight<80;
        const before=older&&messages.size?Math.min(...messages.keys()):0;
        try{
            const res=await fetch(getApiUrl('mis-citas/'+id+'/mensajes'+(before?'?before='+before:'')),{headers:apiHeaders({})});
            const data=await res.json();if(gen!==generation)return;
            if(!res.ok||!data.success)throw new Error(data.message||'No se pudo cargar la conversación.');
            const wasEmpty=messages.size===0;
            data.messages.forEach(m=>messages.set(Number(m.id_mensaje),m));
            if(older||wasEmpty)el('visitOlder').hidden=!data.more;
            renderAgreement(data.appointment);renderMessages();
            if(older)transcript.scrollTop=top+transcript.scrollHeight-height;
            else if(nearBottom||wasEmpty)transcript.scrollTop=transcript.scrollHeight;
        }catch(e){if(gen===generation)status(e.message);}finally{if(gen===generation)loading=false;}
    }
    function select(id){
        if(busy||!threads[id])return;
        if(selected)drafts[selected]=el('visitMessage').value;
        selected=String(id);generation++;loading=false;messages.clear();current=null;
        const t=threads[id];el('visitName').textContent=t.name;el('visitAvatar').textContent=t.name.slice(0,1).toUpperCase();el('visitProperty').textContent=t.title+' · Cita #'+id;
        el('visitContact').replaceChildren();
        if(t.email)contactLink(t.email,'mailto:'+t.email);
        if(t.phone){contactLink('Llamar al '+t.phone,'tel:+52'+t.phone);contactLink('Abrir WhatsApp ↗','https://wa.me/52'+t.phone);}
        document.querySelectorAll('[data-visit]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.visit===selected)));
        el('visitMessage').value=drafts[id]||'';el('visitProposal').hidden=true;el('visitMessages').replaceChildren();el('visitOlder').hidden=true;
        el('visitWhen').textContent=formatDate(t.date,t.time);el('visitAgreement').textContent='Consultando la última propuesta…';el('visitAccept').hidden=true;el('visitPropose').hidden=true;el('visitComposer').hidden=true;
        el('visitConfirmedTime').hidden=true;el('visitConfirmedTime').textContent='';el('visitAppointment').hidden=false;
        status('');load();
    }
    async function post(path,payload){
        const res=await fetch(getApiUrl(path),{method:'POST',headers:apiHeaders({'Content-Type':'application/json'}),body:JSON.stringify(payload)});
        const data=await res.json();if(!res.ok||!data.success)throw new Error(data.message||'No se pudo guardar.');return data;
    }
    async function act(action){
        if(busy||!current||current.estado==='CONFIRMADA')return;const form=el('visitProposal');if(action==='proponer'&&!form.reportValidity())return;
        busy=true;const version=current.version;el('visitsChat').querySelectorAll('button').forEach(b=>b.disabled=true);status('Guardando propuesta…');
        try{await post('mis-citas/'+selected+'/acuerdo',{accion:action,version,fecha:form.elements.fecha.value,hora:form.elements.hora.value});el('visitProposal').hidden=true;status('');await load();}
        catch(e){status(e.message);await load();}
        finally{busy=false;el('visitsChat').querySelectorAll('button').forEach(b=>b.disabled=false);}
    }
    el('visitMessage').addEventListener('keydown',e=>{
        if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing&&e.keyCode!==229){
            e.preventDefault();
            if(!busy&&current?.editable)el('visitComposer').requestSubmit();
        }
    });
    el('visitComposer').addEventListener('submit',async e=>{
        e.preventDefault();if(busy||!current||!current.editable||!e.target.reportValidity())return;
        const text=el('visitMessage').value.trim();if(!text)return;
        busy=true;const button=e.target.querySelector('button');button.disabled=true;el('visitMessage').readOnly=true;status('Enviando…');
        try{await post('mis-citas/'+selected+'/mensajes',{mensaje:text});el('visitMessage').value='';drafts[selected]='';status('');await load();el('visitTranscript').scrollTop=el('visitTranscript').scrollHeight;}
        catch(error){status(error.message);}finally{busy=false;button.disabled=false;el('visitMessage').readOnly=false;}
    });
    document.querySelectorAll('[data-visit]').forEach(b=>b.addEventListener('click',()=>select(b.dataset.visit)));
    el('visitPropose').addEventListener('click',()=>{el('visitProposal').hidden=false;el('visitProposal').elements.fecha.value=current.fecha;el('visitProposal').elements.hora.value=current.hora;});
    el('visitCancelProposal').addEventListener('click',()=>el('visitProposal').hidden=true);
    el('visitProposal').addEventListener('submit',e=>{e.preventDefault();act('proponer');});
    el('visitAccept').addEventListener('click',()=>act('aceptar'));el('visitOlder').addEventListener('click',()=>load(true));
    const hash=location.hash.match(/^#cita-([0-9]+)$/);select(hash&&threads[hash[1]]?hash[1]:document.querySelector('[data-visit]')?.dataset.visit);
    setInterval(()=>{if(!document.hidden&&!busy&&document.querySelector('[data-owner-tab-panel="citas"]').classList.contains('is-active'))load();},10000);
})();
