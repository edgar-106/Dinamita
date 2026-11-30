"""Prueba HTTP con dos cuentas desechables. Requiere XAMPP local y Python 3.
Ejecutar desde la raíz: python scripts/test_notificaciones.py
Limpia automáticamente las cuentas y publicaciones desechables.
"""
import http.cookiejar
import json
import pathlib
import re
import secrets
import subprocess
import sys
import tempfile
import urllib.error
import urllib.parse
import urllib.request

ROOT = pathlib.Path(__file__).resolve().parents[1]
STATE = pathlib.Path(tempfile.gettempdir()) / 'infonatec-notifications-qa.json'
MYSQL = r'C:\xampp\mysql\bin\mysql.exe'
BASE = 'http://localhost/infonatec/public/'
checks = []

def sql(statement):
    return subprocess.check_output([MYSQL, '-u', 'root', 'sistema_inmobiliario', '-N', '-e', statement], text=True, encoding='utf-8').strip()

def cleanup(state):
    ids = [int(value) for value in state.get('users', [])]
    if not ids:
        return
    joined = ','.join(map(str, ids))
    paths = sql(f'SELECT i.url_imagen FROM sistema_inmobiliario.imagen_propiedad i JOIN sistema_inmobiliario.propiedad p ON p.id_propiedad=i.id_propiedad WHERE p.id_propietario IN ({joined})').splitlines()
    sql(f'DELETE t FROM sistema_inmobiliario.transaccion t JOIN sistema_inmobiliario.propiedad p ON p.id_propiedad=t.id_propiedad WHERE p.id_propietario IN ({joined}); DELETE FROM sistema_inmobiliario.propiedad WHERE id_propietario IN ({joined}); DELETE FROM sistema_inmobiliario.usuario WHERE id_usuario IN ({joined});')
    for path in paths:
        image = (ROOT / 'public' / path).resolve()
        if image.is_relative_to((ROOT / 'public/uploads/propiedades').resolve()):
            image.unlink(missing_ok=True)
    STATE.unlink(missing_ok=True)

class Client:
    def __init__(self):
        self.http = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.token = ''
        self.refresh()

    def request(self, route, data=None, csrf=True, photo=False, json_accept=False):
        headers = {}
        if data is not None:
            if csrf:
                headers['X-CSRF-Token'] = self.token
            if json_accept:
                headers['Accept'] = 'application/json'
            if photo:
                file_field = 'foto' if route.endswith('/foto') else 'photos[]'
                boundary = 'qa' + secrets.token_hex(12)
                parts = []
                for key, value in data.items():
                    parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode())
                image = pathlib.Path(sys.argv[sys.argv.index('--photo')+1]) if '--photo' in sys.argv else ROOT / 'public/tour/panoramas/industrial/lote.jpg'
                parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{file_field}"; filename="prueba.jpg"\r\nContent-Type: image/jpeg\r\n\r\n'.encode() + image.read_bytes() + b'\r\n')
                parts.append(f'--{boundary}--\r\n'.encode())
                body = b''.join(parts)
                headers['Content-Type'] = 'multipart/form-data; boundary=' + boundary
            else:
                body = urllib.parse.urlencode(data).encode()
                headers['Content-Type'] = 'application/x-www-form-urlencoded'
        else:
            body = None
        try:
            response = self.http.open(urllib.request.Request(BASE + route, data=body, headers=headers), timeout=20)
        except urllib.error.HTTPError as error:
            response = error
        content = response.read().decode('utf-8')
        try:
            result = json.loads(content)
        except ValueError:
            result = content
        return response.code, result

    def refresh(self):
        _, page = self.request('mis-propiedades')
        self.token = re.search(r'name="csrf-token" content="([^"]+)"', page).group(1)

def check(name, condition):
    if not condition:
        raise AssertionError(name)
    checks.append(name)
    print('OK', name)

state={'users':[]}
try:
    guest,a,b=Client(),Client(),Client()
    for client in [a,b]:
        email=f'qa-notificaciones-{secrets.token_hex(5)}@example.invalid'
        code,result=client.request('auth/register',dict(name='Prueba',last='Avisos',email=email,password=secrets.token_urlsafe(16),phone='9511234567'))
        check('Registro de cuenta desechable',code==200)
        state['users'].append(result['user']['id']); client.token=result['csrf_token']
    publication=dict(title='QA avisos y favoritos',type='CASA',operation='VENTA',price='250000',location='Centro Oaxaca',description='Propiedad temporal para verificar las notificaciones y favoritos.',area='120',bedrooms='2',bathrooms='1',owner_phone='9511234567')
    code,result=a.request('vender/publicar',publication,photo=True)
    check('Publicación de prueba',code==200 and result['success']); pid=int(result['id'])
    check('Agregar favorito',b.request('api/favoritos/toggle',dict(id_propiedad=pid))[1]['success'])
    changes=dict(titulo='QA aviso actualizado',descripcion=publication['description'],ubicacion=publication['location'],precio='260000',superficie='120',operacion='VENTA',habitaciones='2',banos='1')
    check('Editar genera aviso',a.request(f'mis-propiedades/{pid}/editar',changes,json_accept=True)[1]['success'])
    code,data=b.request('api/notificaciones'); nid=data['notifications'][0]['id']
    check('Favorito recibe un aviso de edición',code==200 and data['unread']==1 and data['notifications'][0]['tipo']=='PROPIEDAD_ACTUALIZADA')
    check('Otra cuenta no recibe avisos ajenos',a.request('api/notificaciones')[1]['notifications']==[])
    check('No puede marcar aviso de otra cuenta',a.request('api/notificaciones/leer',dict(id_notificacion=nid))[0]==404)
    check('Marcar exige CSRF',b.request('api/notificaciones/leer',dict(id_notificacion=nid),csrf=False)[0]==403)
    check('Id inválido no marca todos',b.request('api/notificaciones/leer',dict(id_notificacion=-1))[0]==400)
    check('Destinatario puede marcar leído',b.request('api/notificaciones/leer',dict(id_notificacion=nid))[1]['success'])
    check('Marcar leído es idempotente',b.request('api/notificaciones/leer',dict(id_notificacion=nid))[1]['success'])
    check('Conteo actualizado',b.request('api/notificaciones')[1]['unread']==0)
    check('Retirar genera aviso',a.request(f'mis-propiedades/{pid}/retirar',{},json_accept=True)[1]['success'])
    code,data=b.request('api/notificaciones')
    check('Aviso de retiro correcto',data['unread']==1 and data['notifications'][0]['tipo']=='PROPIEDAD_RETIRADA')
    page=b.request('mis-propiedades?tab=favoritos')[1]
    article=page.split(f'id="favorito-{pid}"')[1].split('</article>')[0]
    check('Favorito retirado muestra RETIRADA','RETIRADA' in article and 'DISPONIBLE' not in article)
    check('Favorito retirado no ofrece catálogo','Ver propiedad' not in article and 'ya no está disponible' in article)
    check('Ficha retirada responde 404',b.request(f'api/propiedades/{pid}')[0]==404)
    check('Marcar todos funciona',b.request('api/notificaciones/leer',{})[1]['success'])
    check('Marcar todos sin pendientes funciona',b.request('api/notificaciones/leer',{})[1]['success'])
    check('Invitado no recibe avisos',not guest.request('api/notificaciones')[1]['authenticated'])
    check('Invitado no puede marcar',guest.request('api/notificaciones/leer',{})[0]==401)
    print(f'{len(checks)} comprobaciones satisfactorias.')
finally:
    cleanup(state)
