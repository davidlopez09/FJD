# Manual de consumo — API de Email (`email_api`)

> Documento dirigido a desarrolladores que necesitan **integrarse** con esta API.
> Describe el comportamiento **real** del servicio tal como está implementado hoy, incluyendo particularidades que no son evidentes y que causarán errores si se asume un comportamiento REST convencional.

**Antes de escribir una sola línea de integración, lee la sección [2. Reglas generales](#2-reglas-generales-de-consumo) y la sección [8. Limitaciones](#8-limitaciones-y-comportamientos-conocidos).** Esta API no sigue las convenciones REST habituales.

---

## Índice

1. [Introducción y arquitectura](#1-introducción-y-arquitectura)
2. [Reglas generales de consumo](#2-reglas-generales-de-consumo)
3. [Formato de respuesta](#3-formato-de-respuesta)
4. [`POST /email_api/email` — Enviar correo](#4-post-email_apiemail--enviar-correo)
5. [`POST /email_api/user` — Consultar email de un tercero](#5-post-email_apiuser--consultar-email-de-un-tercero)
6. [`POST /email_api/vencimientos` — Envío masivo (legado)](#6-post-email_apivencimientos--envío-masivo-legado)
7. [Autenticación y seguridad](#7-autenticación-y-seguridad)
8. [Limitaciones y comportamientos conocidos](#8-limitaciones-y-comportamientos-conocidos)
9. [Configuración del servidor](#9-configuración-del-servidor-para-quien-despliega)
10. [Anexo: cliente PHP reutilizable](#10-anexo-cliente-php-reutilizable)

---

## 1. Introducción y arquitectura

`email_api` es un servicio HTTP que envía correos electrónicos por SMTP, opcionalmente **incrustando en el cuerpo del mensaje una tabla HTML generada a partir de un procedimiento almacenado de Firebird**.

### Stack

| Componente | Detalle |
|---|---|
| Lenguaje | PHP (sin framework — micro-router propio) |
| Envío SMTP | `phpmailer/phpmailer` ^6.8 |
| Variables de entorno | `vlucas/phpdotenv` ^5.5 |
| Base de datos | Firebird / InterBase, vía extensión `ibase_*` |
| Acceso a datos | **Exclusivamente procedimientos almacenados** (no hay acceso directo a tablas) |

### Flujo de una petición

```
Cliente
  │  POST + JSON
  ▼
src/public/index.php                  ← punto de entrada (autoload + config + router)
  ▼
RouterAccess()                        ← src/router/index.php:10-32
  │   · rechaza todo método != POST
  │   · switch literal sobre la URI
  ▼
Controlador                           ← src/controller/controller.php
  ▼
Middleware de validación              ← src/middlewares/handlerFields.php
  │   · verifica presencia de campos obligatorios
  ▼
Middleware de procedimiento           ← src/middlewares/procedure.handler.php
  │   · verifica que el stored procedure exista en la BD
  ▼
Servicio                              ← src/service/Email.php · Users.php · Vencimientos.php
  │   · lee credenciales SMTP desde la BD
  │   · arma el HTML y envía
  ▼
Response                              ← src/model/Response.php
      · echo json_encode(...)  (siempre HTTP 200)
```

---

## 2. Reglas generales de consumo

### URL base

```
http(s)://<host>/email_api/
```

El segmento `email_api` está **fijo en el código** (`src/router/guardian.router.php:24`), no es configurable por variable de entorno aunque exista `RUTA_DOMINO` en el `.env` (esa línea está comentada).

### Reglas obligatorias

| Regla | Detalle |
|---|---|
| **Solo `POST`** | Cualquier otro método (`GET`, `PUT`, `OPTIONS`, `HEAD`, `DELETE`) devuelve la página **HTML** de 404 (`src/router/index.php:12-15`). |
| **Body siempre JSON** | Se lee crudo con `file_get_contents('php://input')` (`src/router/guardian.router.php:42-47`). Envía `Content-Type: application/json`. Un body `application/x-www-form-urlencoded` produce `$data = null` → error de validación. |
| **Los query strings se ignoran** | La URI se corta en `?` (`guardian.router.php:30`) y ningún endpoint lee `$_GET`. **Todo parámetro va en el body.** |
| **Rutas sensibles a mayúsculas** | `/email_api/Email` → 404. Usa exactamente `email`, `user`, `vencimientos`. |
| **Sin CORS** | No se emite ninguna cabecera `Access-Control-*` y el preflight `OPTIONS` es rechazado. **Esta API no se puede consumir desde un navegador.** Es servidor-a-servidor. |
| **Sin autenticación** | No hay tokens, API keys ni cabeceras de autorización. Ver [sección 7](#7-autenticación-y-seguridad). |

### Endpoints disponibles

| Método | Ruta | Propósito |
|---|---|---|
| `POST` | `/email_api/email` | Enviar un correo a un destinatario |
| `POST` | `/email_api/user` | Obtener el email registrado de un tercero |
| `POST` | `/email_api/vencimientos` | Envío masivo de vencimientos (**legado**, ver advertencias) |

---

## 3. Formato de respuesta

### ⚠️ Regla de oro

> **El código de estado HTTP es SIEMPRE `200`, incluso en los errores.**
> `http_response_code()` no se invoca en ninguna parte del proyecto. El "código" viaja **dentro del JSON**, en `error.code`.
>
> **Tu cliente debe evaluar el campo `status` del body, nunca el status code HTTP.**

### Envelope de éxito

Generado por `Response::success_200_OK()` (`src/model/Response.php:23-29`):

```json
{
  "status": "OK",
  "result": "Email enviado Correctamente",
  "error": { "code": "", "message": "" }
}
```

`result` puede ser un string (endpoint `/email`) o un objeto (endpoint `/user`). El bloque `error` se conserva vacío.

### Envelope de error

Generado por `Response::msg_error()` (`src/model/Response.php:39-51`):

```json
{
  "status": "failed",
  "result": [],
  "error": { "code": 404, "error_msg": "Petición Errónea verifica los datos" }
}
```

> **Ojo con la asimetría de claves:** en éxito el bloque de error usa `message`; en error usa **`error_msg`**. No son la misma clave. Lee siempre `error.error_msg` cuando `status === "failed"`.

Además, `msg_error()` ejecuta `exit` inmediatamente después de emitir el JSON. Esto tiene consecuencias en el endpoint de vencimientos (ver [sección 6](#6-post-email_apivencimientos--envío-masivo-legado)).

### Cabeceras de respuesta

**No se envía `Content-Type: application/json`.** Las respuestas llegan con el `text/html` por defecto de PHP. Los clientes que decidan cómo parsear según la cabecera fallarán; hay que parsear el texto crudo.

### Catálogo de `error.code`

| `code` | Mensaje | Origen | Significado |
|---|---|---|---|
| `404` | `Petición Errónea verifica los datos` | `handlerFields.php:10,19` | Falta al menos un campo obligatorio en el body |
| `404` | `PROCEDURE NOT FOUND: <nombre>` | `procedure.handler.php:27` | El procedimiento almacenado indicado no existe en la BD |
| `422` | `Error en la consulta: ...` | `procedure.handler.php:31` | Falló la verificación del procedimiento en la BD |
| `422` | `Error: ...` | `procedure.handler.php:38` | Excepción al verificar el procedimiento |
| `401` | `No se encontraron resultados` | `Users.php:30` | `/user`: el tercero no tiene email registrado |
| `401` | `Error al ejecutar <proc> Por favor verifica tu 'id'...` | `RequestConfigEmail.php:19` | No se pudo preparar la consulta de configuración SMTP |
| `501` | `Hubo un error al enviar el correo: <detalle>` | `Email.php:63,69` | Falló el envío SMTP (credenciales, red, destinatario inválido) |
| `501` | `¡Error!,<mensaje>` | `generateTable.php:61` | Falló la generación de la tabla del procedimiento |
| `502` | `Error executing query: ...` | `RequestConfigEmail.php:28` | Falló la ejecución de la consulta de configuración SMTP |
| *(errno PHP)* | `Error: <mensaje> en <archivo> en la línea <línea>` | `config.php:36` | Cualquier warning/notice de PHP. **Expone rutas absolutas del servidor.** |

### Respuestas que NO son JSON

Tres casos que romperán un `json_decode` ingenuo:

| Situación | Qué devuelve |
|---|---|
| Ruta inexistente o método distinto de POST | **HTML** (`src/templates/notFound.php`), con HTTP 200 |
| No existe la fila de configuración SMTP en la BD | **Body vacío** (0 bytes), HTTP 200, sin enviar el correo (`Email.php:33` — el `if` no tiene `else`) |
| Fallo de conexión a la base de datos | Texto plano `Failed to connect to the database` (`database.php:20-24`) |

Trata cualquiera de los tres como fallo. El cliente del [anexo](#10-anexo-cliente-php-reutilizable) ya lo hace.

---

## 4. `POST /email_api/email` — Enviar correo

El endpoint principal. Envía **un correo HTML a un único destinatario**, compuesto por: imagen opcional + cuerpo libre + tabla generada desde un procedimiento almacenado + pie de firma.

### Campos del body

| Campo | Tipo | Obligatorio | Descripción |
|---|---|---|---|
| `asunto` | string | **Sí** | Asunto del correo. Se usa literalmente (`Email.php:46`). |
| `to_email` | string | **Sí** | Destinatario. **Un solo correo**, no acepta arrays ni listas separadas por comas. **No se valida el formato** (`Email.php:45`). |
| `email_body` | string | **Sí** | Texto/HTML del cuerpo. Se inserta dentro de `<p>...</p>` **sin escapar** (`Email.php:132`). |
| `procedure` | string | **Sí** | Nombre del procedimiento almacenado Firebird cuyo resultado se renderiza como tabla. Puede ir `""` para no incluir tabla. |
| `fields` | objeto | **Sí** | Argumentos del procedimiento. **Mapa 1-indexado** (ver abajo). Puede ir `{}` o `[]` para no incluir tabla. |
| `adjuntos` | array | **Sí** | Adjuntos por **ruta del servidor** (ver abajo). Puede ir `[]`. |
| `image` | string | No | Imagen incrustada: data URI base64 o ruta del servidor (`Email.php:52`). |

> **Semántica de la validación** (`handlerFields.php:26-30`): se usa `isset()`, por lo que
> - un campo con valor **`null` FALLA** la validación,
> - un campo con `""` o `[]` **pasa** la validación,
> - los 6 campos deben estar **presentes** aunque su contenido esté vacío.

### `fields` — mapa 1-indexado (importante)

`fields` alimenta a `generateScript()` (`src/model/generateScript.php:5-19`), que recorre las claves con `for ($i = 1; $i <= count($fields); $i++)`.

✅ **Correcto** — claves numéricas empezando en `1`:
```json
"fields": { "1": "2024-01-01", "2": "2024-12-31", "3": "null" }
```

❌ **Incorrecto** — un array JSON queda 0-indexado en PHP; la clave `count($fields)` no existe y la consulta se corrompe:
```json
"fields": ["2024-01-01", "2024-12-31"]
```

Reglas de valores:

- El **string literal `"null"`** se traduce a `NULL` de SQL (sin comillas). Es la forma de pasar un argumento nulo.
- Cualquier otro valor se envuelve en comillas simples; las comillas internas se duplican (`'` → `''`).
- Los valores pasan por `utf8_decode()` (conversión a Latin-1). Verifica el comportamiento con acentos y `ñ` antes de ir a producción.

### `adjuntos` — rutas del servidor, no uploads

```json
"adjuntos": [
  { "uri": "C:/adjuntos/reporte.pdf" },
  { "uri": "C:/adjuntos/anexo.xlsx" }
]
```

| Aspecto | Comportamiento |
|---|---|
| Formato | Objeto con clave `uri` (`Email.php:116-126`) |
| Qué es `uri` | **Ruta del sistema de archivos del servidor donde corre la API.** No es una URL, no es base64, no es un upload multipart. |
| Archivo inexistente | **Se omite en silencio.** No hay error, no hay aviso: el correo se envía sin ese adjunto y la respuesta es `OK`. |
| Límites | No hay límite de tamaño ni de cantidad, ni validación de tipo MIME |
| Nombre en el correo | Se usa el nombre del archivo; no se puede renombrar |

> Para adjuntar un archivo, primero debe existir en el servidor de la API. Si tu aplicación lo genera, debe depositarlo en una ruta accesible por el usuario del servidor web antes de llamar al endpoint.

### `image` — imagen incrustada

Acepta dos formatos (`Email.php:84-114`):

```json
"image": "data:image/png;base64,iVBORw0KGgoAAAANSUhEUg..."
```
```json
"image": "C:/recursos/logo.png"
```

- Se incrusta como imagen embebida (CID) y se antepone **arriba del cuerpo** del correo.
- **Solo una imagen** por correo.
- Si el base64 es inválido o la ruta no existe, se omite en silencio.
- Las imágenes base64 se escriben temporalmente en `sys_get_temp_dir()/image.png` — **nombre fijo**. Peticiones concurrentes con imagen pueden pisarse entre sí. Evita el envío concurrente con `image` base64.

### Estructura del correo generado

Generado por `create_body_email()` (`Email.php:128-147`). No es configurable sin tocar el código:

```
┌───────────────────────────────────────┐
│  [imagen incrustada, si se envió]     │
│                                       │
│  <p>{email_body}</p>                  │
│                                       │
│  [tabla del procedimiento almacenado] │
│                                       │
│  Por favor no responser este mensaje  │
├───────────────────────────────────────┤
│  {CRO_USUARIO_NOMBRE}                 │  ← pie, desde la BD
│  FJD GROUP S.A.S                      │
└───────────────────────────────────────┘
```

**Columnas ocultas en la tabla.** `generateTable()` (`generateTable.php:34-37,45-48`) excluye siempre estas columnas del resultado del procedimiento, aunque vengan en la consulta:

`S_1` · `S_2` · `CANT_REG` · `CANT_PAG` · `PAG_INIC` · `PAG_FIN` · `TR_NOMBRE` · `TR_CODIGO` · `NOMBRE` · `CODIGO`

Los encabezados de la tabla se toman de los nombres de columna de la primera fila. Si el procedimiento no devuelve filas, no se genera tabla.

### Ejemplo — petición completa

```http
POST /email_api/email HTTP/1.1
Host: servidor.interno
Content-Type: application/json
```
```json
{
  "asunto": "Reporte de cartera - Enero 2026",
  "to_email": "cliente@dominio.com",
  "email_body": "Estimado cliente, adjunto el detalle de su cartera al corte solicitado.",
  "procedure": "ST_CARTERA_BUSCAR",
  "fields": { "1": "2026-01-01", "2": "2026-01-31", "3": "null" },
  "adjuntos": [ { "uri": "C:/adjuntos/cartera_enero.pdf" } ]
}
```

### Ejemplo — petición mínima (sin tabla ni adjuntos)

Recuerda: los 6 campos deben estar presentes aunque vayan vacíos.

```json
{
  "asunto": "Notificación",
  "to_email": "cliente@dominio.com",
  "email_body": "Su solicitud ha sido procesada correctamente.",
  "procedure": "",
  "fields": {},
  "adjuntos": []
}
```

### Respuestas

**Éxito:**
```json
{"status":"OK","result":"Email enviado Correctamente","error":{"code":"","message":""}}
```

**Falta un campo obligatorio:**
```json
{"status":"failed","result":[],"error":{"code":404,"error_msg":"Petición Errónea verifica los datos"}}
```

**Procedimiento inexistente:**
```json
{"status":"failed","result":[],"error":{"code":404,"error_msg":"PROCEDURE NOT FOUND: ST_NO_EXISTE"}}
```

**Fallo de envío SMTP:**
```json
{"status":"failed","result":[],"error":{"code":501,"error_msg":"Hubo un error al enviar el correo: SMTP Error: ..."}}
```

**Body vacío (0 bytes):** no existe la fila de configuración SMTP con id `1` en la base de datos. El correo **no se envió**. Trátalo como error de infraestructura y escala a quien administra el servidor.

### Ejemplo en PHP

```php
<?php

$payload = [
    'asunto'     => 'Reporte de cartera - Enero 2026',
    'to_email'   => 'cliente@dominio.com',
    'email_body' => 'Estimado cliente, adjunto el detalle solicitado.',
    'procedure'  => 'ST_CARTERA_BUSCAR',
    'fields'     => ['1' => '2026-01-01', '2' => '2026-01-31', '3' => 'null'],
    'adjuntos'   => [['uri' => 'C:/adjuntos/cartera_enero.pdf']],
];

$ch = curl_init('http://servidor.interno/email_api/email');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
    CURLOPT_TIMEOUT        => 60,
]);
$body = curl_exec($ch);
curl_close($ch);

// NO evaluamos el código HTTP: siempre es 200.
$data = json_decode($body, true);

if ($body === '' || $body === false) {
    throw new RuntimeException('Respuesta vacía: revisar configuración SMTP del servidor.');
}
if (!is_array($data)) {
    throw new RuntimeException('Respuesta no-JSON (probable 404 HTML): ' . substr($body, 0, 200));
}
if (($data['status'] ?? '') !== 'OK') {
    throw new RuntimeException(sprintf(
        'API error [%s]: %s',
        $data['error']['code']      ?? '?',
        $data['error']['error_msg'] ?? 'sin detalle'
    ));
}

echo $data['result'];   // "Email enviado Correctamente"
```

---

## 5. `POST /email_api/user` — Consultar email de un tercero

Consulta el correo registrado de un tercero mediante el procedimiento `BUSCAR_EMAIL_X_TERCERO` (configurable por la variable `SEARCH_USER`).

### Campos del body

| Campo | Tipo | Obligatorio | Descripción |
|---|---|---|---|
| `id` | string \| número | **Sí** | Identificador del tercero |

Validación (`handlerFields.php:31-34`): `isset($req['id']) && $req['id'] != ''`.

> ⚠️ Esa comparación es **laxa** (`!=` en lugar de `!==`). En PHP, tanto `0` como `"0"` se evalúan como iguales a `''`, por lo que **un `id` de `0` o `"0"` es rechazado** con el error de validación. Si tu dominio usa el id `0`, este endpoint no te servirá.

### Ejemplo

**Petición:**
```json
{ "id": "1024" }
```

**Éxito** — `result` es la fila completa que devuelva el procedimiento; siempre incluye la columna `EMAIL`:
```json
{
  "status": "OK",
  "result": { "EMAIL": "cliente@dominio.com", "NOMBRE": "..." },
  "error": { "code": "", "message": "" }
}
```

**Sin email registrado** (`EMAIL` nulo o `'0'`, `Users.php:29-31`):
```json
{"status":"failed","result":[],"error":{"code":401,"error_msg":"No se encontraron resultados"}}
```

### Notas

- Devuelve **una sola fila** (`ibase_fetch_assoc` sin bucle, `Users.php:28`). Si el procedimiento devuelve varias, solo verás la primera.
- Las columnas del `result` dependen íntegramente de la definición del procedimiento en la base de datos. No asumas un esquema fijo más allá de `EMAIL`.
- Este es el único endpoint donde el parámetro se pasa **parametrizado** correctamente (`ibase_execute($query, $id)`).

### Ejemplo en PHP

```php
<?php

$ch = curl_init('http://servidor.interno/email_api/user');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS     => json_encode(['id' => '1024']),
    CURLOPT_TIMEOUT        => 30,
]);
$data = json_decode(curl_exec($ch), true);
curl_close($ch);

if (($data['status'] ?? '') === 'OK') {
    $email = $data['result']['EMAIL'];
    // ... usarlo como to_email en POST /email_api/email
} else {
    // 401 => el tercero no tiene email registrado
}
```

---

## 6. `POST /email_api/vencimientos` — Envío masivo (legado)

> ### 🚨 Endpoint legado y no verificado
> Este endpoint tiene defectos conocidos que lo hacen poco fiable en su estado actual. **Se documenta para completitud; no se recomienda construir una integración nueva sobre él sin corregir antes el backend.** Ver las advertencias al final de esta sección.

Envía un correo a cada dirección distinta encontrada en el procedimiento `EMAIL_BUSCAR(null)`, con una tabla de los vencimientos que le corresponden a cada una.

### Campos del body

El controlador reutiliza el guard del endpoint `/email` (`controller.php:27`), por lo que **exige los mismos 6 campos obligatorios** aunque el servicio solo lea `email_body` (`Vencimientos.php:25`). Los otros cinco deben enviarse como valores de relleno.

| Campo | Obligatorio | ¿Se usa? |
|---|---|---|
| `email_body` | **Sí** | ✅ Sí — es el texto que encabeza cada correo |
| `asunto` | **Sí** | ❌ No — el asunto sale de la BD (`CORREOASUNTO`) |
| `to_email` | **Sí** | ❌ No — los destinatarios salen de la BD |
| `procedure` | **Sí** | ❌ No — el procedimiento está fijo: `EMAIL_BUSCAR(null)` |
| `fields` | **Sí** | ❌ No |
| `adjuntos` | **Sí** | ❌ No — este endpoint no soporta adjuntos |

**Body mínimo funcional:**
```json
{
  "email_body": "Estimado cliente, estos son sus vencimientos próximos.",
  "asunto": "-",
  "to_email": "-",
  "procedure": "",
  "fields": [],
  "adjuntos": []
}
```

### Comportamiento

1. Ejecuta `SELECT * FROM EMAIL_BUSCAR(null)` — nombre **fijo en el código** (`getVencimientos.php`), no configurable por `.env`.
2. Agrupa las filas por la columna `EMAIL`.
3. Envía un correo por dirección distinta, con `email_body` seguido de una tabla con todas sus filas.
4. La tabla omite la columna `EMAIL` (`generateTable.php:83,94`); el resto de columnas se renderiza tal cual.

### ⚠️ Advertencias críticas

| Problema | Consecuencia para el cliente |
|---|---|
| **Devuelve JSON inválido** | Se emite un envelope JSON **por cada destinatario**, concatenados sin separador: `{...}{...}{...}` (`Vencimientos.php:34`). Un `json_decode` estándar **falla**. |
| **El primer fallo aborta el lote** | `msg_error()` hace `exit` (`Response.php:48`). Si el envío al destinatario 3 de 50 falla, los 47 restantes **nunca se envían** y no hay reporte de éxito parcial. |
| **Sin idempotencia** | Reintentar tras un fallo parcial **reenvía** a quienes ya recibieron el correo. |
| **Totalmente síncrono** | No hay cola ni proceso en background. El tiempo de respuesta crece linealmente con el número de destinatarios y está sujeto a `max_execution_time` de PHP (no se llama a `set_time_limit()`). Con muchos destinatarios, la petición puede morir por timeout a mitad del lote. |
| **Configuración SMTP divergente** | El helper `configSendEmail()` (`src/model/email.php:10-19`) lee las claves `SERVER`, `PUERTO`, `USUARIO`, `USUARIOCLAVE`, `USUARIONOM`, `CORREOASUNTO`, mientras que el procedimiento de configuración devuelve `CRO_SERVIDOR`, `CRO_PUERTO`, `CRO_USUARIO`, `CRO_USUARIO_CLAVE`, `CRO_USUARIO_NOMBRE`. **Los conjuntos de claves no coinciden**, lo que genera warnings de índice indefinido que el manejador global convierte en error y aborta la petición. |

**Recomendación:** si necesitas envío masivo, itera del lado del cliente sobre `POST /email_api/email` — obtienes control de errores por destinatario, reintentos selectivos y respuestas JSON válidas.

---

## 7. Autenticación y seguridad

### No existe autenticación

**Los tres endpoints son completamente abiertos.** No hay API keys, ni JWT, ni HTTP Basic, ni sesiones, ni lista blanca de IPs. Se verificó en todo el código fuente:

- `src/service/Auth.php` — clase con **cuerpo vacío**, nunca instanciada.
- `src/middlewares/authVerification.php` — la función `VerifyUser($code, $dni)` tiene el **cuerpo vacío**, y el archivo **nunca se incluye** desde ningún punto de la aplicación. Es código muerto.
- La propiedad `public $token;` en `Email.php:19` está declarada pero nunca se usa.

El único "middleware" real es la validación de presencia de campos y la verificación de existencia del procedimiento almacenado.

### Superficie de riesgo

Cualquier persona con acceso de red a la URL puede:

1. **Enviar correo desde la cuenta corporativa configurada** hacia cualquier dirección, con el contenido HTML que quiera (`email_body` no se escapa, `Email.php:132`) — vector de phishing con remitente legítimo.
2. **Exfiltrar archivos del servidor.** `adjuntos[].uri` acepta cualquier ruta legible por el usuario del servidor web, sin restricción de directorio, y el archivo se envía adjunto a la dirección que indique el atacante.
3. **Ejecutar cualquier procedimiento almacenado de la base de datos.** El campo `procedure` se interpola directamente en la sentencia SQL sin escapar ni validar contra una lista permitida (`generateScript.php:8`).

### Recomendaciones de despliegue

- **No exponer esta API a internet.** Restringirla a la red interna mediante firewall o reglas del servidor web.
- Limitar el acceso por IP de origen a los servidores de aplicación que legítimamente la consumen.
- Ejecutar el servidor web con un usuario de mínimos privilegios, sin acceso de lectura a directorios sensibles.
- Considerar añadir una capa de autenticación (API key en cabecera) antes de cualquier ampliación de uso.

---

## 8. Limitaciones y comportamientos conocidos

Tabla de referencia rápida. Cada fila describe un comportamiento real del servicio y cómo protegerse desde el cliente.

### Protocolo y respuestas

| Comportamiento | Impacto | Manejo desde el cliente |
|---|---|---|
| **Siempre responde HTTP 200**, incluso en errores | El status code no aporta información | Evaluar siempre `body.status === "OK"`; ignorar el código HTTP |
| **No envía `Content-Type: application/json`** | Clientes que deciden el parseo por cabecera fallan | Parsear el texto crudo sin confiar en la cabecera |
| Las claves del bloque `error` difieren entre éxito (`message`) y error (**`error_msg`**) | Lecturas nulas al leer la clave equivocada | Leer `error.error_msg` cuando `status === "failed"` |
| Ruta inexistente o método ≠ POST devuelve **HTML** | `json_decode` devuelve `null` | Verificar que el parseo produzca un array antes de usarlo |
| Config SMTP ausente → **respuesta de 0 bytes** (`Email.php:33`, sin `else`) | Silencio total: ni correo ni error | Tratar respuesta vacía como fallo explícito |
| Fallo de conexión a BD → texto plano `Failed to connect to the database` | No es JSON | Mismo manejo defensivo |
| Los warnings de PHP se devuelven al cliente con **rutas absolutas del servidor** (`config.php:36`) | Fuga de información interna | No propagar el mensaje crudo a usuarios finales |
| **Sin CORS**, preflight `OPTIONS` rechazado | Inutilizable desde navegador | Consumir solo desde backend |

### Capacidades de correo

| Comportamiento | Impacto | Manejo desde el cliente |
|---|---|---|
| **Un solo destinatario** por petición (`Email.php:45`) | — | Una petición por destinatario |
| **Sin CC, BCC ni Reply-To** | No se pueden enviar copias | Enviar peticiones independientes |
| **Remitente no controlable** | Siempre la cuenta configurada en BD | — |
| **Sin versión en texto plano** (`AltBody` nunca se define) | Clientes sin HTML ven el mensaje vacío o crudo | — |
| `email_body` **se inyecta sin escapar** (`Email.php:132`) | HTML arbitrario en el correo | Sanitizar/escapar en el cliente antes de enviar |
| **Plantilla fija**, no personalizable | Estilos y pie de firma inmutables | Requiere cambio de código |
| `to_email` **no se valida** | Una dirección malformada solo se detecta al fallar el SMTP | Validar el formato en el cliente |
| **Solo una imagen incrustada**, en archivo temporal de nombre fijo | Peticiones concurrentes con `image` base64 pueden pisarse | Evitar concurrencia con `image`, o usar ruta de servidor |
| Adjunto inexistente **se omite en silencio** | El correo sale sin adjunto y responde `OK` | Verificar la existencia del archivo antes de llamar |
| `SMTPSecure` fijo en `'ssl'` (`Email.php:41`) | STARTTLS/TLS requiere cambio de código | — |

### Operación

| Comportamiento | Impacto | Manejo desde el cliente |
|---|---|---|
| **Sin rate limiting** ni throttling | Nada frena un bucle accidental | Limitar la tasa desde el cliente |
| **Sin colas ni procesamiento asíncrono** | Todo es bloqueante | Timeouts generosos (60 s o más con adjuntos grandes) |
| **Sin idempotencia ni deduplicación** | Un reintento **duplica el correo** | Registrar los envíos y controlar reintentos del lado del cliente |
| **Sin logs de auditoría** — `temp/email.log` nunca se escribe (`SMTPDebug = 0` y `Debugoutput` mal configurado) | No hay trazabilidad de qué se envió ni a quién | Registrar cada llamada y su respuesta en tu aplicación |
| Sin captura de Message-ID, ni seguimiento de rebotes | No se sabe si el correo llegó | `OK` significa "entregado al servidor SMTP", no "recibido" |
| `utf8_decode()` en los parámetros SQL (`generateScript.php:11-15`) frente a `CharSet = UTF-8` del correo | Tildes y `ñ` pueden corromperse en la tabla | **Probar con datos acentuados antes de producción** |
| `Users.php:26` y `generateTable.php:105` invocan `success_200()`, un método inexistente en `Response` | Ante ciertos fallos de BD la petición muere con error fatal (HTTP 500) en lugar de JSON | Manejar también respuestas HTTP 5xx |

---

## 9. Configuración del servidor (para quien despliega)

### Variables de entorno

Archivo: `src/database/.env` (excluido del control de versiones). **No existe un `.env.example`** en el repositorio.

| Variable | Uso | Estado |
|---|---|---|
| `DATA_BASE` | Ruta/DSN de la base Firebird (`database.php:15`) | Requerida |
| `USER_DB` | Usuario de base de datos (`database.php:16`) | Requerida |
| `PASS_DB` | Contraseña de base de datos (`database.php:17`) | Requerida |
| `SEARCH_USER` | Procedimiento del endpoint `/user` — valor en uso: `BUSCAR_EMAIL_X_TERCERO` | Requerida |
| `SEARCH_EMAIL` | Procedimiento que devuelve la configuración SMTP — valor en uso: `ST_CORREO_BUSCAR_X_ID` | Requerida |
| `IMG_MAIL` | Definida como constante pero **nunca referenciada** en el código | Inerte — debe existir o `config.php:4` falla |
| `RUTA_DOMINO` | Definida como constante, pero su uso en el router está **comentado** (`guardian.router.php:24`). Cambiarla **no** modifica la ruta base | Inerte — debe existir o `config.php:5` falla |

> Las dos últimas deben estar presentes en el `.env` aunque no cumplan función: `config.php:4-5` las lee sin comprobación previa y su ausencia dispara el manejador global de errores.

### ⚠️ Las credenciales SMTP NO están en el `.env`

Se leen **de la base de datos en cada petición**, mediante `getConfigEmail('1', "")` (`RequestConfigEmail.php:11-39`), que ejecuta:

```sql
SELECT * FROM ST_CORREO_BUSCAR_X_ID('BUSCAR', '1', '', NULL)
```

El identificador `'1'` está **fijo en el código** (`Email.php:30`). La fila devuelta debe contener estas columnas (`Email.php:36-44`):

| Columna | Se mapea a |
|---|---|
| `CRO_SERVIDOR` | Host SMTP |
| `CRO_PUERTO` | Puerto SMTP |
| `CRO_USUARIO` | Usuario SMTP **y** dirección remitente |
| `CRO_USUARIO_CLAVE` | Contraseña SMTP |
| `CRO_USUARIO_NOMBRE` | Nombre visible del remitente y texto del pie del correo |

Si esta fila no existe, `/email_api/email` responde con **body vacío** y no envía nada.

### Parámetros SMTP fijos en el código

No configurables sin editar `src/service/Email.php`:

```php
$mail->isSMTP();
$mail->SMTPAuth   = true;
$mail->SMTPSecure = 'ssl';   // línea 41 — para TLS hay que editar el archivo
$mail->SMTPDebug  = 0;
$mail->CharSet    = 'UTF-8';
$mail->isHTML(true);
```

### Checklist de despliegue

- [ ] PHP con la extensión **`interbase`/`ibase`** habilitada (no está declarada en `composer.json` pero es indispensable)
- [ ] Apache con **`mod_rewrite`** y `AllowOverride All` (el `.htaccess` de `src/public/` define `RewriteBase /email_api/`)
- [ ] DocumentRoot o Alias apuntando a **`src/public`**
- [ ] La aplicación debe quedar accesible bajo la ruta **`/email_api/`** (el segmento está fijo en el código)
- [ ] `composer install` ejecutado (existe `vendor/`)
- [ ] `src/database/.env` creado con las 7 variables de la tabla anterior
- [ ] Procedimientos almacenados presentes en Firebird: `BUSCAR_EMAIL_X_TERCERO`, `ST_CORREO_BUSCAR_X_ID`, `EMAIL_BUSCAR`, más los que se invoquen vía el campo `procedure`
- [ ] Fila de configuración SMTP con **id `1`** poblada en la base de datos
- [ ] Acceso de red restringido (ver [sección 7](#7-autenticación-y-seguridad))

> **Nota técnica:** todos los `require` internos usan rutas relativas al directorio de trabajo (`'./../model/Response.php'`), que solo resuelven porque Apache ejecuta `index.php` con el CWD en `src/public`. Levantar la aplicación con el servidor embebido de PHP desde la raíz del repositorio, o por CLI, **no funciona**.

---

## 10. Anexo: cliente PHP reutilizable

Clase lista para copiar. Encapsula todas las reglas de la [sección 8](#8-limitaciones-y-comportamientos-conocidos): POST + JSON, parseo defensivo, detección de respuesta vacía y de HTML, y evaluación de `status` en lugar del código HTTP.

### Versión con cURL nativo (sin dependencias)

```php
<?php

/**
 * Excepción de la API de email. El código corresponde al campo error.code
 * del envelope JSON, NO al código de estado HTTP (que siempre es 200).
 */
class EmailApiException extends RuntimeException
{
}

class EmailApiClient
{
    private $baseUrl;
    private $timeout;

    /**
     * @param string $baseUrl Ej: 'http://servidor.interno/email_api'
     */
    public function __construct($baseUrl, $timeout = 60)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->timeout = $timeout;
    }

    /**
     * Envía un correo.
     *
     * @param string $asunto
     * @param string $toEmail   Un único destinatario. La API no soporta CC/BCC ni listas.
     * @param string $emailBody Se inserta SIN escapar en el HTML: sanitiza antes de llamar.
     * @param string $procedure Procedimiento almacenado para la tabla ('' = sin tabla).
     * @param array  $fields    Mapa 1-INDEXADO: ['1' => 'a', '2' => 'b']. El string 'null' => NULL SQL.
     * @param array  $adjuntos  Rutas del SERVIDOR: [['uri' => 'C:/ruta/archivo.pdf']].
     * @param string|null $image Data URI base64 o ruta del servidor. Solo una imagen.
     */
    public function enviarEmail(
        $asunto,
        $toEmail,
        $emailBody,
        $procedure = '',
        array $fields = [],
        array $adjuntos = [],
        $image = null
    ) {
        // Los 6 campos son obligatorios aunque vayan vacíos. Un null explícito
        // hace fallar la validación isset() del servidor.
        $payload = [
            'asunto'     => (string) $asunto,
            'to_email'   => (string) $toEmail,
            'email_body' => (string) $emailBody,
            'procedure'  => (string) $procedure,
            'fields'     => (object) $this->normalizarFields($fields),
            'adjuntos'   => $adjuntos,
        ];

        if ($image !== null && $image !== '') {
            $payload['image'] = $image;
        }

        return $this->post('/email', $payload);
    }

    /**
     * Obtiene la fila del tercero. Devuelve al menos la clave 'EMAIL'.
     * Ojo: la API rechaza los ids 0 y "0" por una comparación laxa.
     */
    public function obtenerEmailTercero($id)
    {
        return $this->post('/user', ['id' => (string) $id]);
    }

    /**
     * Garantiza el mapa 1-indexado que espera generateScript().
     * Un array 0-indexado corrompe la consulta SQL del lado del servidor.
     */
    private function normalizarFields(array $fields)
    {
        if ($fields === []) {
            return [];
        }
        // Si ya viene con claves '1','2',... se respeta; si no, se reindexa desde 1.
        if (isset($fields[1]) || isset($fields['1'])) {
            return $fields;
        }
        $normalizado = [];
        $i = 1;
        foreach (array_values($fields) as $valor) {
            $normalizado[(string) $i++] = $valor;
        }
        return $normalizado;
    }

    /**
     * @throws EmailApiException
     */
    private function post($ruta, array $payload)
    {
        $ch = curl_init($this->baseUrl . $ruta);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => $this->timeout,
        ]);

        $body     = curl_exec($ch);
        $curlErr  = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            throw new EmailApiException("Error de transporte hacia {$ruta}: {$curlErr}");
        }

        return $this->interpretarRespuesta($body, $httpCode, $ruta);
    }

    /**
     * La API responde HTTP 200 incluso en los errores, así que la única fuente
     * de verdad es el campo 'status' del cuerpo JSON.
     */
    private function interpretarRespuesta($body, $httpCode, $ruta)
    {
        // La API siempre debería devolver 200; un 5xx indica un error fatal de PHP.
        if ($httpCode >= 500) {
            throw new EmailApiException("Error interno del servidor ({$httpCode}) en {$ruta}");
        }

        // Body vacío = no existe la fila de configuración SMTP. El correo NO se envió.
        if (trim($body) === '') {
            throw new EmailApiException(
                "Respuesta vacía en {$ruta}: falta la configuración SMTP en la base de datos. El correo no se envió."
            );
        }

        // La ruta 404 devuelve HTML, no JSON.
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new EmailApiException(
                "Respuesta no-JSON en {$ruta} (¿ruta incorrecta o método no permitido?): " . substr(strip_tags($body), 0, 200)
            );
        }

        if (!isset($data['status']) || $data['status'] !== 'OK') {
            // En los errores la clave es 'error_msg', no 'message'.
            $codigo  = isset($data['error']['code']) ? $data['error']['code'] : '?';
            $mensaje = isset($data['error']['error_msg']) ? $data['error']['error_msg'] : 'sin detalle';
            throw new EmailApiException("[{$codigo}] {$mensaje}");
        }

        return $data['result'];
    }
}
```

### Uso

```php
<?php

$api = new EmailApiClient('http://servidor.interno/email_api');

try {
    // 1) Resolver el destinatario a partir del id del tercero
    $tercero = $api->obtenerEmailTercero('1024');
    $destino = $tercero['EMAIL'];

    // 2) Enviar el correo con tabla y adjunto
    $resultado = $api->enviarEmail(
        'Reporte de cartera - Enero 2026',
        $destino,
        htmlspecialchars('Estimado cliente, adjunto el detalle solicitado.', ENT_QUOTES, 'UTF-8'),
        'ST_CARTERA_BUSCAR',
        ['1' => '2026-01-01', '2' => '2026-01-31', '3' => 'null'],
        [['uri' => 'C:/adjuntos/cartera_enero.pdf']]
    );

    // Registra el envío: la API no lleva ningún log de auditoría.
    error_log("Email enviado a {$destino}: {$resultado}");

} catch (EmailApiException $e) {
    error_log('Fallo en la API de email: ' . $e->getMessage());
    // No reintentar a ciegas: la API no es idempotente y duplicaría el correo.
}
```

### Variante con Guzzle

Si el proyecto ya usa `guzzlehttp/guzzle`, sustituye el método `post()` por esta versión. El resto de la clase (incluido `interpretarRespuesta()`) no cambia:

```php
<?php

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

class EmailApiClient
{
    // ... constructor, enviarEmail(), obtenerEmailTercero(), normalizarFields()
    //     e interpretarRespuesta() se mantienen exactamente igual.

    private function post($ruta, array $payload)
    {
        $client = new Client([
            'base_uri' => $this->baseUrl . '/',
            'timeout'  => $this->timeout,
            // Imprescindible: la API devuelve 200 siempre, pero un error fatal
            // de PHP produce un 500 que queremos interpretar nosotros.
            'http_errors' => false,
        ]);

        try {
            $response = $client->post(ltrim($ruta, '/'), [
                'headers' => ['Content-Type' => 'application/json'],
                'body'    => json_encode($payload, JSON_UNESCAPED_UNICODE),
            ]);
        } catch (GuzzleException $e) {
            throw new EmailApiException("Error de transporte hacia {$ruta}: " . $e->getMessage());
        }

        return $this->interpretarRespuesta(
            (string) $response->getBody(),
            $response->getStatusCode(),
            $ruta
        );
    }
}
```

> **No uses `'json' => $payload`** si necesitas control exacto del cuerpo: Guzzle re-serializa y puede convertir un objeto `fields` vacío en `[]`. Con `'body'` controlas la serialización tú mismo.

---

## Resumen para integrar rápido

1. `POST` + `Content-Type: application/json`. Nada de GET, nada de query strings, nada desde el navegador.
2. El endpoint que necesitas casi siempre es **`/email_api/email`**. Envía los **6 campos obligatorios** aunque algunos vayan vacíos (`""`, `{}`, `[]` — nunca `null`).
3. `fields` es un **mapa 1-indexado**: `{"1": "...", "2": "..."}`.
4. `adjuntos[].uri` son **rutas del servidor**, no uploads.
5. Nunca mires el código HTTP: evalúa **`status === "OK"`**; en error lee **`error.error_msg`**.
6. Maneja los tres casos no-JSON: body vacío, HTML de 404 y texto plano de fallo de BD.
7. No reintentes a ciegas — la API no es idempotente.
8. Registra tú los envíos: la API no guarda ningún log.
