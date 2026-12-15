# Ejemplo de JWT en PHP puro — API REST + Aplicación web

Ejemplo educativo de autenticación con **JSON Web Tokens (JWT)** implementado en
**PHP puro, sin frameworks ni librerías externas**: la creación y validación del
token (HS256) está escrita a mano para que el mecanismo quede a la vista.

El proyecto se divide en dos partes independientes:

| Carpeta | Qué es | Puerto (Docker) |
|---|---|---|
| [`api/`](api/) | API REST que emite y valida los tokens | http://localhost:8000 |
| [`webapp/`](webapp/) | Aplicación web que consume la API | http://localhost:8001 |

## Características

- **Access token** de corta vida (15 min) firmado con HMAC-SHA256, con claims
  estándar (`iss`, `aud`, `iat`, `nbf`, `exp`, `jti`) y de negocio (`sub`,
  `username`, `role`).
- **Refresh token** de larga vida (7 días) **con rotación y detección de
  reuso**: cada uso lo revoca y emite uno nuevo; si alguien reutiliza un token
  ya rotado (señal de robo), se revocan **todas** las sesiones del usuario.
  Se almacena hasheado (SHA-256) en la base de datos, junto con el motivo de
  su revocación (rotado, logout o reuso).
- **Logout real**: revoca en el servidor el refresh token de esa sesión (las
  de otros dispositivos siguen activas, aunque alguien vuelva a presentar el
  token cerrado: solo recibe un `401`). Es público: el refresh token es la
  credencial, así que salir no requiere un access token vigente.
- **Autorización por roles**: endpoint de creación de productos solo para `Admin`.
- **Datos según nivel de acceso**: el catálogo público muestra los productos
  sin precio; el precio solo se expone en el endpoint autenticado.
- **Contraseñas con bcrypt** (`password_hash` / `password_verify`) con coste
  fijo (12), y verificación contra un hash señuelo del mismo coste cuando el
  usuario no existe (el tiempo de respuesta no revela qué usuarios existen).
  Los hashes creados con otro coste se rehacen en el siguiente login.
- **Rate limiting anti fuerza bruta** en login y refresh: el login limita
  los fallos **por cuenta** (5 en 15 minutos, aunque el atacante cambie de
  IP) y **por IP** (20 en 15 minutos, contra el *password spraying*); el
  refresh, por IP. Al superarlos responde `429` con encabezado `Retry-After`
  (configurable por variables de entorno). Cada intento se reserva antes de
  verificar la contraseña, así que ni una ráfaga de peticiones simultáneas
  supera el límite.
- **Errores sin pistas**: un access token ausente o inválido recibe siempre
  el mismo `401`; el motivo exacto (firma, expiración, emisor…) solo queda en
  el log. Ninguna respuesta se guarda en caché (`Cache-Control: no-store`),
  porque las de login y refresh llevan tokens.
- **Rotación atómica**: el refresh token se comprueba y revoca en una sola
  sentencia `UPDATE`, de modo que dos peticiones simultáneas con el mismo
  token no pueden obtener dos pares válidos.
- **Sin claves versionadas**: si `JWT_SECRET` no está definida, en desarrollo
  se genera una clave aleatoria y se guarda en `api/data/` (fuera de git);
  con `APP_ENV=production` la API no arranca sin ella.
- **Renovación transparente en la web**: ante un `401`, el cliente HTTP renueva
  el token y reintenta la petición sin que el usuario lo note. Si el refresh
  token ya no sirve, la sesión se cierra y la web lleva al login; si la API
  solo falló un momento (sin respuesta, `429` o `5xx`), la sesión se conserva.
- **Webapp endurecida**: cookie de sesión `HttpOnly` + `SameSite=Lax`,
  regeneración del ID de sesión al iniciar sesión, tokens anti-CSRF en todos
  los formularios (el logout es un POST) y cabeceras de seguridad
  (`CSP`, `X-Frame-Options`, `X-Content-Type-Options`…).
- **Pruebas sin dependencias** de la API y de la web (ver [Pruebas](#pruebas)),
  con CI en GitHub Actions: PHPStan nivel 8, estilo PER-CS, Semgrep, validación
  del contrato OpenAPI y una prueba de humo contra el stack de Docker.
- Persistencia en **SQLite** (se crea y siembra sola en el primer arranque;
  modo WAL para tolerar peticiones concurrentes). El precio de los productos
  se valida como número finito entre 0 y 1 000 000 000.

## Cómo ejecutarlo (Docker)

Requiere Docker (Desktop en Windows/Mac). En la raíz del proyecto:

```bash
docker compose up --build
```

Esto construye las dos imágenes (`api/Dockerfile` y `webapp/Dockerfile`) y
levanta ambos contenedores. La base SQLite se crea y siembra sola en el
primer arranque:

- Aplicación web: **http://localhost:8001**
- API (para probar directo con curl/Postman): **http://localhost:8000**
- Documentación interactiva (Swagger UI): **http://localhost:8000/docs**

Comandos útiles del día a día:

```bash
docker compose up -d --build   # arrancar en segundo plano
docker compose up -d           # volver a arrancar sin reconstruir (si no cambió el código)
docker compose logs -f api     # seguir los logs de la API (avisos de rate limiting, reuso de tokens…)
docker compose down            # detener y eliminar los contenedores
docker compose down -v         # además borra el volumen de datos: la base se resiembra al arrancar
```

> La base de datos vive en el volumen `api-data`, así que sobrevive a
> `docker compose down`; usa `down -v` para empezar de cero. Si defines un
> archivo `.env` en la raíz (ver [`.env.example`](.env.example)), compose lo
> carga automáticamente.

Usuarios de prueba:

| Usuario | Contraseña | Rol |
|---|---|---|
| `admin` | `Admin123!` | Admin |
| `user` | `User123!` | User |

## Endpoints de la API

| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| POST | `/api/auth/login` | Público | Valida credenciales y devuelve el par de tokens (429 tras varios fallos) |
| POST | `/api/auth/refresh` | Público | Rota el refresh token y devuelve un nuevo par (429 tras varios fallos) |
| POST | `/api/auth/logout` | Público | Revoca el refresh token enviado (cierra esa sesión) |
| GET | `/api/auth/me` | Bearer | Devuelve los claims del token |
| GET | `/api/products/public` | Público | Catálogo público (**oculta el precio**) |
| GET | `/api/products` | Bearer | Listado completo (**incluye el precio**) |
| POST | `/api/products` | Bearer + rol Admin | Crea un producto |
| GET | `/health` | Público | Liveness (lo usa el healthcheck de Docker) |

### Documentación interactiva (Swagger)

La API describe sus endpoints en [`api/public/openapi.json`](api/public/openapi.json)
(especificación **OpenAPI 3.0**) y sirve **Swagger UI** en
[http://localhost:8000/docs](http://localhost:8000/docs). Desde ahí se puede
probar todo el flujo:

1. Ejecuta `POST /api/auth/login` con un usuario de prueba (**Try it out**).
2. Copia el `access_token` de la respuesta.
3. Pulsa **Authorize** (candado) y pega el token, sin el prefijo `Bearer`.
4. Prueba los endpoints protegidos; con `user` verás el `403` del endpoint de rol Admin.

> Los archivos de Swagger UI se copian de la imagen oficial
> `swaggerapi/swagger-ui` al construir la imagen de la API
> ([`api/Dockerfile`](api/Dockerfile)): se sirven desde la propia API, sin
> CDN, y Dependabot propone las versiones nuevas igual que con la imagen de
> PHP. Por eso `/docs` solo funciona con Docker; sin Docker, la especificación
> sigue disponible en `/openapi.json`.

### Ejemplo con curl

```bash
# Login
curl -s -X POST http://localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"username":"admin","password":"Admin123!"}'

# Respuesta:
# { "access_token":"...", "refresh_token":"...", "token_type":"Bearer", "expires_in":900 }

# Recurso protegido
curl -s http://localhost:8000/api/products \
  -H "Authorization: Bearer <access_token>"

# Renovar el par de tokens (rotación)
curl -s -X POST http://localhost:8000/api/auth/refresh \
  -H "Content-Type: application/json" \
  -d '{"refresh_token":"<refresh_token>"}'
```

## Arquitectura

### API (`api/`)

```
api/
├── public/index.php      # Front controller: dependencias
├── config/config.php     # Configuración (lee variables de entorno)
├── config/routes.php     # Rutas (las mismas que usan las pruebas)
├── tests/                # Pruebas unitarias de la API (ver «Pruebas»)
└── src/
    ├── Core/             # Lógica de autenticación (sin HTTP)
    │   ├── JwtService.php        # Crea/valida JWT HS256 a mano
    │   ├── AuthService.php       # Login, rotación + detección de reuso, logout
    │   ├── RateLimiter.php       # Límite de intentos (ventana deslizante)
    │   ├── JwtSecret.php         # Clave JWT: variable de entorno o generada en dev
    │   └── PasswordHasher.php    # bcrypt con coste fijo + hash señuelo
    ├── Data/             # Acceso a datos (SQLite vía PDO)
    │   ├── Database.php          # Conexión; esquema y datos semilla según PRAGMA user_version
    │   ├── UserRepository.php
    │   ├── RefreshTokenRepository.php
    │   ├── RateLimitRepository.php
    │   └── ProductRepository.php
    ├── Http/             # Capa HTTP
    │   ├── Router.php            # Rutas con control de acceso (Access + rol)
    │   ├── Access.php            # Enum: PublicRoute / Auth
    │   ├── Request.php
    │   └── Response.php          # Los controladores la DEVUELVEN; send() la emite
    └── Controllers/
        ├── AuthController.php
        └── ProductController.php
```

Cambiar SQLite por otra base de datos solo requiere tocar la capa `Data/`.

### Aplicación web (`webapp/`)

```
webapp/
├── public/               # Páginas (document root)
│   ├── index.php         # Catálogo público
│   ├── login.php         # Inicio de sesión
│   ├── products.php      # Listado protegido
│   ├── product-new.php   # Alta de producto (solo Admin)
│   ├── profile.php       # Claims del token (/api/auth/me)
│   ├── logout.php
│   └── css/styles.css
├── config/config.php     # URL de la API (variable API_URL)
├── src/
│   ├── bootstrap.php     # Sesión endurecida, CSRF y construcción de los clientes
│   ├── Api/              # Cliente HTTP de la API
│   │   ├── ApiHttpClient.php     # Canal común: 401 → refresh → reintento
│   │   ├── ApiResponse.php       # Código de estado + cuerpo decodificado
│   │   ├── HttpTransport.php     # Envío de la petición (interfaz)
│   │   ├── CurlTransport.php     # Implementación con cURL
│   │   ├── AuthApiClient.php
│   │   └── ProductsApiClient.php
│   ├── Auth/TokenStore.php       # Tokens en la sesión PHP (nunca en el navegador)
│   └── View/layout.php           # Encabezado, navegación y cabeceras de seguridad
└── tests/                # Pruebas de la web (con un transporte HTTP falso)
```

La web es **PHP del lado del servidor**: los tokens se guardan en la sesión y
las llamadas a la API salen del servidor con cURL, de modo que el JWT nunca
llega al navegador.

## Flujo de autenticación

1. **Login** — la web envía las credenciales a `POST /api/auth/login`; la API
   verifica la contraseña (bcrypt) y devuelve un access token y un refresh token.
2. **Peticiones protegidas** — la web envía `Authorization: Bearer <access_token>`.
3. **Expiración** — cuando la API responde `401`, la web llama a
   `POST /api/auth/refresh`; la API revoca el refresh token usado (rotación) y
   emite un par nuevo; la web reintenta la petición original.
4. **Detección de robo** — si alguien presenta un refresh token que ya fue
   rotado (solo puede pasar si el token se usó dos veces: robo), la API revoca
   **todas** las sesiones de ese usuario y lo registra en el log.
5. **Logout** — la web llama a `POST /api/auth/logout` con el refresh token
   (sin access token) y la API lo revoca: esa sesión ya no se puede renovar.

## Pruebas

Las pruebas usan un mini-runner propio (sin dependencias, fiel al espíritu
"PHP puro"): [`tests/run.php`](tests/run.php) ejecuta las clases `*Test.php`
de `api/tests/` y `webapp/tests/`. Cubren la creación/validación de JWT (firma
manipulada, `alg: none`, expiración, emisor/audiencia…), el flujo de
login/rotación/reuso/logout, el coste del hash señuelo, el rate limiter, el
router, la validación de productos, el esquema SQLite, que `openapi.json`
documente exactamente las rutas declaradas, y en la web el flujo
401 → refresh → reintento.

```bash
# Con PHP local, desde la raíz del repositorio
php tests/run.php

# O con Docker, sin instalar PHP
docker run --rm -v "$PWD:/app" -w /app php:8.6-cli php tests/run.php
```

En CI (`.github/workflows/tests.yml`) corren además el análisis estático
(PHPStan nivel 8, [`phpstan.neon`](phpstan.neon)), el estilo de código
(php-cs-fixer con PER-CS, [`.php-cs-fixer.dist.php`](.php-cs-fixer.dist.php)),
el análisis de seguridad con Semgrep y una prueba de humo contra el stack de
Docker ([`scripts/smoke.sh`](scripts/smoke.sh)).

PHPStan y php-cs-fixer son las únicas dependencias de Composer
([`composer.json`](composer.json)) y solo sirven para desarrollo: la
aplicación sigue sin dependencias. Semgrep se instala con pip desde
[`.github/semgrep/requirements.txt`](.github/semgrep/requirements.txt), y las
pruebas de la CI usan la versión de PHP del Dockerfile de la API. Dependabot
mantiene al día las tres herramientas, igual que las imágenes de Docker.

Dependabot propone cada semana las actualizaciones; las de parche y menores se
fusionan solas cuando pasan los checks que exige `master` (pruebas, Semgrep y
la prueba de humo con Docker), y un workflow diario borra sus ramas ya
fusionadas.

```bash
# Análisis estático y estilo en local
composer install
vendor/bin/phpstan analyse
vendor/bin/php-cs-fixer check --diff
```

## Configuración

El contrato de la API ([`api/public/openapi.json`](api/public/openapi.json))
es el mismo que implementan los ejemplos en Java y .NET, así que la app web
o la app Android pueden usarse contra cualquiera de las tres APIs.

Todos los valores se leen de variables de entorno (ver
[`.env.example`](.env.example)); docker compose carga automáticamente un
archivo `.env` en la raíz si existe. Destacan:

| Variable | Default | Qué controla |
|---|---|---|
| `APP_ENV` | `development` | Con `production`, `JWT_SECRET` es obligatoria |
| `JWT_SECRET` | se genera en `api/data/jwt-secret` | Firma de los JWT (≥ 32 bytes) |
| `ACCESS_TOKEN_TTL` | `900` (15 min) | Vida del access token |
| `REFRESH_TOKEN_TTL` | `604800` (7 días) | Vida del refresh token |
| `RATE_LIMIT_MAX_ATTEMPTS` | `5` | Intentos fallidos permitidos por cuenta |
| `RATE_LIMIT_IP_MAX_ATTEMPTS` | `20` | Intentos fallidos permitidos por IP |
| `RATE_LIMIT_WINDOW_SECONDS` | `900` | Ventana del rate limiting |

## Ejecución sin Docker (opcional)

Con PHP 8.3+ instalado (las imágenes usan 8.6), en dos terminales:

```bash
# Terminal 1 — API en el puerto 8000
cd api && php -S localhost:8000 -t public public/index.php

# Terminal 2 — Web en el puerto 8001
cd webapp && php -S localhost:8001 -t public
```

> Nota: este proyecto es educativo. Para producción, además de definir
> `APP_ENV=production` y una clave robusta en `JWT_SECRET`, se debe servir
> todo por HTTPS (y activar el flag `secure` que la cookie de sesión ya
> aplica automáticamente bajo HTTPS).

## Puertos de los ejemplos JWT

Los tres stacks de Docker Compose usan puertos distintos, así que se pueden levantar a la vez
(por ejemplo, para probar la app Android contra cada API):

| Ejemplo | API | Aplicación web |
|---------|-----|----------------|
| PHP | `8000` | `8001` |
| Java | `8080` | `8081` |
| .NET | `5274` | `5070` |

## Licencia

[MIT](LICENSE).
