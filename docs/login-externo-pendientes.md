# Login con Google y LDAP: qué falta para activarlos

El login (`/login`, `LoginView.vue`) ya tiene el código completo y probado para
login con Google y con LDAP institucional. Los dos están **inactivos** porque
no hay credenciales/servidor reales todavía: no falta programar nada, falta
completar configuración. Este documento es la lista de lo que hay que hacer
cuando se tengan esos datos.

Las pruebas automáticas están en `backend/tests/Feature/LoginExternoTest.php`.
El LDAP tiene además sus propias pruebas en `LdapLoginTest.php` y se probó
contra un servidor OpenLDAP real (ver «Cómo está probado» más abajo).

## Google OAuth

Lo hace alguien de Informática con acceso a la cuenta de Google Workspace de la UMAG:

1. Ir a [Google Cloud Console](https://console.cloud.google.com/) y crear un
   proyecto **dentro de la organización de la UMAG** (o usar uno existente).
2. **APIs & Services → OAuth consent screen**: tipo de usuario **Internal**.
   Así solo entran cuentas del Workspace y Google no exige verificar la app.
3. **APIs & Services → Credentials → Create credentials → OAuth Client ID**,
   tipo "Web application". En **Authorized redirect URIs** agregar exactamente:
   - Producción: `https://<dominio-real-del-backend>/api/auth/google/callback`
   - Desarrollo (opcional): `http://localhost:8000/api/auth/google/callback`
4. Copiar el **Client ID** y el **Client Secret**.

**Dónde van las variables.** Igual que las del LDAP: el `backend/.env` no entra a
la imagen, así que tienen que llegarle a Docker Compose.

- **Producción:** en `backend/.env.production` (o el entorno del servidor):
  ```
  GOOGLE_CLIENT_ID=<el que dio Google>
  GOOGLE_CLIENT_SECRET=<el que dio Google>
  GOOGLE_REDIRECT_URI=https://<dominio-real-del-backend>/api/auth/google/callback
  GOOGLE_DOMINIOS=umag.cl,umagallanes.cl
  ```
  y `docker compose -f docker-compose.prod.yml --env-file backend/.env.production up -d`.
- **Desarrollo:** `GOOGLE_CLIENT_ID` y `GOOGLE_CLIENT_SECRET` en el `.env` junto a
  `docker-compose.yml` (la URI y los dominios ya tienen valor por defecto), y
  `docker compose up -d backend`.

No hace falta reconstruir la imagen: basta con recrear el contenedor. Para
probarlo: `/login` → «Continuar con Google» tiene que llevar a la pantalla de
Google y volver con la sesión iniciada.

**Dominios.** Con `GOOGLE_DOMINIOS=umag.cl,umagallanes.cl` se exigen dos cosas:
que la cuenta sea del Workspace (Google lo indica con `hd`; un Gmail personal
creado con un correo `@umag.cl` no lo trae) y que el correo sea de uno de esos
dominios. Sirve tanto si `umagallanes.cl` es un Workspace propio como si es un
dominio secundario del de `umag.cl` (en ese caso Google entrega `hd=umag.cl`
aunque el correo sea `@umagallanes.cl`). Si se deja sin definir, Docker Compose
usa esos dos dominios.

**Cómo queda protegido**: la API no tiene sesión, así que el `state` de OAuth
viaja en una cookie y se compara al volver (sin eso, alguien podría dejar a otra
persona con la sesión de su cuenta). Se exige que Google marque el correo como
verificado y, con `GOOGLE_DOMINIOS`, lo descrito en «Dominios». Al volver, el frontend
no recibe el token en la URL, sino un código que sirve una sola vez y por un
minuto, y lo canjea con `POST /api/auth/google/canjear`.

**Decisión pendiente para cuando esto se active**: `GoogleAuthController`
mapea el login solo por **email** (`LoginUnificadoService::cuentaPorEmail()`):
si la cuenta de Google de alguien no coincide exactamente con el email
registrado en `Staff`/`Usuario`, el login se rechaza con "no está habilitada".
Si en la práctica los emails de Google no calzan 1:1 con los registrados acá,
habrá que decidir si se agrega una pantalla de "vincular cuenta" (no
implementada todavía porque depende de cómo se comporte en la práctica).

## LDAP institucional

El código está terminado y probado: activarlo es solo poner los datos del
directorio y reiniciar. Hay que pedirle a **Informática de la UMAG**:

| Dato | Variable | Ejemplo |
|---|---|---|
| Servidor (uno o varios, separados por coma) | `LDAP_HOST` | `ad1.umag.cl,ad2.umag.cl` |
| Cifrado | `LDAP_TLS` o `LDAP_STARTTLS` | ver abajo |
| Puerto, si no es el estándar | `LDAP_PORT` | vacío: 636 con LDAPS, 389 si no |
| Dónde buscar a las personas | `LDAP_BASE_DN` | `dc=umag,dc=cl` (preguntarlo, no adivinarlo) |
| Cuenta de servicio de solo lectura | `LDAP_BIND_USERNAME` / `LDAP_BIND_PASSWORD` | `biblioteca@umag.cl` o su DN completo |
| Sin cuenta de servicio: plantilla del DN de cada persona | `LDAP_USER_DN` | `uid={usuario},ou=personas,dc=umag,dc=cl` |
| Qué escribe la persona en el login (uno o varios, separados por coma) | `LDAP_USER_ATTRIBUTE` | `sAMAccountName` (AD), `uid` (OpenLDAP), `mail` (por defecto), `uid,employeeNumber` |
| Qué atributo tiene su correo | `LDAP_EMAIL_ATTRIBUTE` | `mail` (por defecto) o `userPrincipalName` |

Los nombres de atributo se pueden escribir con mayúsculas o sin ellas.
Con varios atributos, la persona puede escribir cualquiera de ellos. Si lo que escribe
tiene forma de RUT (`8.345.323-6`, `83453236`), también se busca como `8345323-6`, que
es como suele guardarlo el directorio.

**Sin cuenta de servicio (modo directo).** Si no hay contraseña para una cuenta de
servicio, se puede entrar directamente como la persona. Se activa cuando se cumplen dos
condiciones:

- `LDAP_BIND_USERNAME` está vacío (y `LDAP_BIND_PASSWORD` también), y
- `LDAP_USER_DN` es una plantilla que contiene `{usuario}`, por ejemplo
  `uid={usuario},ou=personas,dc=umag,dc=cl`.

El login arma el DN reemplazando `{usuario}` por lo que escribió la persona, entra con su
clave y, con esa misma conexión, lee su entrada (buscando por `LDAP_USER_ATTRIBUTE`, que
en este modo debería ser `uid`) para sacar el correo. Requiere que el directorio deje a
cada persona leer su propia entrada. Solo se aceptan nombres con letras, números, `.`,
`_`, `@` y `-`: una coma, un `=`, una barra, paréntesis o espacios se rechazan sin
consultar al servidor, para que nadie pueda alterar el DN. Una clave vacía también se
rechaza antes de conectar (sería un bind anónimo). En este modo no hay búsqueda por RUT
ni por varios atributos: se entra solo con el nombre de usuario. **Con cuenta de servicio
configurada, `LDAP_USER_DN` se ignora** y se usa el «search + bind» de siempre.

Los datos reales del directorio de la UMAG (servidor, DN, cuenta de servicio) **no van
en este repositorio, que es público**: van solo en `backend/.env.production` del servidor,
que git ignora.

**Cifrado.** `LDAP_TLS=true` es LDAPS (`ldaps://`, puerto 636).
`LDAP_STARTTLS=true` cifra una conexión normal en el 389. Se usa uno de los
dos; sin ninguno, la contraseña viaja sin cifrar, así que solo sirve en una red
de confianza. Si el certificado del servidor es de una autoridad interna de la
UMAG y no lo reconoce, la conexión falla con `certificate verify failed`. Lo
correcto es instalar ese certificado en la imagen; como último recurso,
`LDAPTLS_REQCERT=never` acepta cualquiera.

**Dónde van las variables.** El `backend/.env` no entra a la imagen (la imagen
usa `.env.example`), así que las variables tienen que llegarle a Docker Compose:

- **Producción:** en el entorno del servidor, o en `backend/.env.production`
  (copiado de `backend/.env.production.example`) pasándolo con
  `docker compose -f docker-compose.prod.yml --env-file backend/.env.production up -d`.
- **Desarrollo:** en un archivo `.env` junto a `docker-compose.yml`, y luego
  `docker compose up -d backend scheduler`.

No hace falta reconstruir la imagen: basta con recrear los contenedores.

**Comprobarlo antes de avisar a nadie** (no muestra contraseñas):

```bash
# 1. ¿Conecta con la cuenta de servicio?
docker compose -f docker-compose.prod.yml exec backend php artisan ldap:probar
# 2. ¿Encuentra a una persona, tiene correo y calza con una cuenta de BiblioUMAG?
docker compose -f docker-compose.prod.yml exec backend php artisan ldap:probar jperez
# 3. ¿Acepta su contraseña? (la pide sin mostrarla)
docker compose -f docker-compose.prod.yml exec backend php artisan ldap:probar jperez --clave
```

En modo directo no hay cuenta de servicio con la que conectar antes: `ldap:probar`
muestra la plantilla y el DN que arma, y solo con `--clave` entra como la persona y
revisa su correo y su cuenta en BiblioUMAG (si rechaza una clave correcta, revisar
`LDAP_USER_DN`).

Cada paso dice qué variable revisar si falla. Por ejemplo, si no encuentra el
atributo de correo, lista los atributos que sí tiene la entrada. Después se
prueba desde `/login` → «Cuenta institucional (LDAP)».

**Cómo responde el login.** Clave incorrecta o usuario inexistente: «las
credenciales no coinciden» (422). Servidor caído, cuenta de servicio mal
configurada o problema de certificado: «no se pudo conectar con el servidor»
(503), con el detalle del servidor en el log del backend (`LDAP: …`). Así un
error de configuración no se confunde con una clave mal escrita. El correo del
directorio tiene que coincidir con el de una cuenta ya registrada (ver más
abajo).

**Cómo está probado.** `backend/tests/Feature/LdapLoginTest.php` simula el
directorio con el `LdapFake` de LdapRecord: entrada correcta, clave rechazada,
usuario inexistente, comodín `*`, servidor caído, cuenta de servicio mala,
atributos con mayúsculas o vacíos, entrada sin correo, cuenta no registrada y
el comando `ldap:probar`. El 2026-11-30 se repitieron esos casos contra un
OpenLDAP real (`osixia/openldap`, descartable), también con LDAPS, STARTTLS y un
certificado no confiable. Falta solo probarlo contra el directorio real de la
UMAG, que puede tener reglas propias (permisos de la cuenta de servicio,
cuentas bloqueadas, etc.): para eso está `ldap:probar`.

## Acceso con correo y contraseña

`POST /api/auth/ingresar` acepta el correo real de la cuenta y su propia contraseña,
tanto en desarrollo como en producción. También admite los correos adicionales de
los usuarios registrados. La primera cuenta del personal se crea con `sistema:iniciar`.

Para el release se retiraron los correos simulados y su clave compartida. Ya no se
generan al cargar datos de prueba y una migración elimina la tabla auxiliar que los
guardaba, sin modificar los correos ni las contraseñas reales de las cuentas.

## Ambos: cuentas que no auto-provisionan

Ni Google ni LDAP crean cuentas nuevas: solo autentican identidades que
**ya existen** en `staff`/`usuarios` (buscadas por email). Si alguien tiene
una cuenta de Google o LDAP válida pero nadie la dio de alta acá antes, el
login se rechaza con un mensaje claro en vez de crearle acceso solo. Es a
propósito, no hace falta "arreglarlo". Si se quiere auto-provisionar en el
futuro, es una decisión de producto a tomar explícitamente, no un bug.
