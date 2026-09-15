# Anon Imageboard Forum

> Plugin de WordPress — Foro estilo imageboard anónimo con moderación completa, SEO integrado e integración opcional con bot de Telegram.

**Autor:** Rexdevai  
**Versión:** 1.0.0  
**Requiere:** WordPress 6.0+ · PHP 7.4+  
**Licencia:** Privada / Todos los derechos reservados

---

## ¿Qué hace?

Anon Imageboard Forum convierte cualquier sitio WordPress en un foro estilo tablero inspirado en imageboards (estética híbrida entre 4chan y Reddit). Los usuarios publican de forma anónima, sin necesidad de cuenta. Cada hilo requiere una imagen. Las respuestas soportan anidamiento, citas y adjuntos multimedia opcionales.

El plugin es autónomo: sin dependencias externas, sin page builders, sin frameworks REST más allá del núcleo de WordPress.

---

## Características principales

**Foro**
- Publicación anónima — sin login ni registro
- Hilos con imagen obligatoria (JPG, PNG, GIF, WebP · soporte para video MP4)
- Respuestas anidadas con citas en línea (`>>ID`)
- Ordenamiento automático por actividad — los hilos suben al aprobarse respuestas
- Bandera de país por publicación (códigos ISO de 2 letras)
- Sistema de valoración con estrellas (1–5, deduplicación por cookie)

**Moderación**
- Todo el contenido entra como `pendiente` — nada es público hasta ser aprobado
- Aprobar / rechazar con un clic en el admin de WordPress (AJAX, sin recargar)
- Registro de IP en cada publicación
- Gestor de bloqueo de IPs con log en tiempo real
- Notificaciones por email en nuevos hilos y respuestas

**SEO**
- Meta título y descripción automáticos por hilo
- Etiquetas Open Graph + Twitter Card
- JSON-LD con Schema.org `DiscussionForumPosting`
- Sitemap XML dedicado en `/aif-sitemap.xml`
- URLs canónicas, `noindex` para estados no publicados
- Overrides SEO por hilo (título, descripción, noindex personalizados)

**Personalización**
- Control total del tema de color desde el admin (fondo, texto, acento, estrellas)
- Popup de verificación de edad (+18 con blur overlay)
- Toggle NSFW con widget flotante (cookie por sesión)
- Categorías y etiquetas con botones de filtro en el tablero

**Integración con bot de Telegram** *(opcional, archivo separado)*
- Crear hilos y respuestas desde Telegram sin abrir el navegador
- Asistente conversacional multi-paso (título → contenido → autor → país → categorías → tags → imagen → confirmar)
- Navegar hilos existentes y responder desde el bot
- Conexión a los endpoints REST del plugin mediante autenticación por API key

---

## Instalación

1. Sube la carpeta `anon-imageboard-forum/` a `/wp-content/plugins/`.
2. Activa el plugin desde **WordPress → Plugins**.
3. Crea una Página de WordPress (ej: "Foro") y agrega el shortcode `[aif_forum]` en el contenido.
4. Publica la página.
5. Ve a **Hilos → Configuración** para configurar el título del foro y apuntarlo a tu página.

**Opcional — wp-config.php:**
```php
// Requerido solo si usas el bot de Telegram
define( 'AIF_BOT_API_KEY', 'tu-clave-secreta-larga-aqui' );
```

---

## Shortcodes

| Shortcode | Descripción |
|-----------|-------------|
| `[aif_forum]` | Tablero principal con todos los hilos, filtros y formulario de nuevo hilo |
| `[aif_forum per_page="30"]` | Tablero con hilos por página personalizado |
| `[aif_thread id="123"]` | Hilo específico embebido en cualquier página |

---

## Endpoints REST API

El plugin expone una REST API utilizada por el bot de Telegram (y cualquier integración externa).

| Método | Endpoint | Auth | Descripción |
|--------|----------|------|-------------|
| GET | `/wp-json/aif/v1/terms` | Público | Categorías y etiquetas |
| GET | `/wp-json/aif/v1/threads` | Público | Lista paginada de hilos |
| GET | `/wp-json/aif/v1/threads/{id}` | Público | Hilo con respuestas |
| POST | `/wp-json/aif/v1/submit-thread` | API Key | Crear hilo |
| POST | `/wp-json/aif/v1/threads/{id}/reply` | API Key | Responder a un hilo |

La autenticación usa el header `X-AIF-API-Key` verificado contra `AIF_BOT_API_KEY` en `wp-config.php`.

---

## Estructura de archivos

```
anon-imageboard-forum/
├── anon-imageboard-forum.php     Archivo principal (constantes, carga, enqueue)
├── includes/
│   ├── post-types.php            CPTs: aif_thread, aif_reply + taxonomías
│   ├── submission.php            AJAX: crear hilo/respuesta, upload de archivos
│   ├── moderation.php            AJAX: aprobar/rechazar/rating/media · columnas admin
│   ├── helpers.php               Funciones utilitarias, lista de países, búsqueda
│   ├── shortcodes.php            Shortcodes [aif_forum] y [aif_thread]
│   ├── admin.php                 Página de configuración + inyección de variables CSS
│   ├── agegate.php               Popup +18 y toggle NSFW
│   ├── security.php              Registro de IPs, ban/unban, página admin
│   ├── seo.php                   Meta tags, OG, Schema.org, sitemap, meta box SEO
│   └── search.php                Endpoint AJAX de búsqueda en vivo (reservado)
├── templates/
│   ├── board.php                 Tablero principal: grid, filtros, formulario
│   ├── card.php                  Partial: tarjeta de hilo (en el loop)
│   ├── thread.php                Vista de hilo con respuestas anidadas
│   └── reply-form.php            Partial: formulario de respuesta
└── assets/
    ├── css/forum.css             Estilos frontend (estética dark imageboard)
    ├── js/forum.js               JS frontend: filtros AJAX, forms, lightbox, estrellas
    └── js/admin.js               JS admin: aprobar/rechazar con feedback visual
```

---

## Notas de seguridad

- Toda entrada de usuario es saneada con funciones nativas de WordPress
- Los endpoints AJAX que modifican datos verifican nonce
- Los endpoints de escritura requieren API key almacenada en `wp-config.php` (nunca en el plugin)
- Las IPs se registran y pueden bloquearse desde el panel de administración
- Los archivos subidos se validan por tipo MIME y tamaño antes de procesarse
- El listado de directorio está deshabilitado en la carpeta de uploads via `.htaccess`

---

## Compatibilidad

- WordPress 6.0+
- PHP 7.4+
- Compatible con cualquier tema
- No requiere Gutenberg ni page builders
- Probado sin conflictos de caché

---

## Créditos

Desarrollado por **Rexdevai** usando buenas prácticas de WordPress y flujos de trabajo de desarrollo asistido por IA. Todas las decisiones de producto, arquitectura, funcionalidades y requerimientos fueron definidos por el autor.

---

*[EN] English version available at [README.md](./README.md)*
