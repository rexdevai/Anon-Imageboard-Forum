# Anon Imageboard Forum

> WordPress plugin — Anonymous imageboard-style forum with full moderation, integrated SEO, and optional Telegram bot integration.

**Author:** Rexdevai  
**Version:** 1.0.0  
**Requires:** WordPress 6.0+ · PHP 7.4+  
**License:** Private / All rights reserved

---

## What it does

Anon Imageboard Forum turns any WordPress site into a board-style forum inspired by imageboards (4chan/Reddit hybrid aesthetic). Users post anonymously — no account required. Every thread requires an image. Replies support nesting, quoting, and optional media attachments.

The plugin is self-contained: no external dependencies, no page builders, no REST framework beyond WordPress core.

---

## Key features

**Forum**
- Anonymous posting — no login or account required
- Image-mandatory threads (JPG, PNG, GIF, WebP · MP4 video support)
- Nested replies with inline quoting (`>>ID`)
- Automatic bump ordering — threads rise when a reply is approved
- Country flag display per post (ISO 2-letter codes)
- Star rating system (1–5, cookie-deduplication)

**Moderation**
- All content enters as `pending` — nothing is public until approved
- One-click approve / reject in WordPress admin (AJAX, no page reload)
- IP logging on every post
- IP ban manager with per-IP ban/unban and a live log view
- Email notifications on new threads and replies

**SEO**
- Auto-generated meta title and description per thread
- Open Graph + Twitter Card tags
- Schema.org `DiscussionForumPosting` JSON-LD
- Custom XML sitemap at `/aif-sitemap.xml`
- Canonical URLs, `noindex` for non-published states
- Per-thread SEO overrides (custom title, description, noindex toggle)

**Customization**
- Full color theme control from admin (bg, text, accent, stars)
- Age gate popup (+18 confirmation with blur overlay)
- NSFW blur toggle widget (floating button, per-session cookie)
- Categories and tags with filter buttons on the board

**Telegram Bot integration** *(optional, separate file)*
- Create threads and replies directly from Telegram — no browser needed
- Multi-step conversation wizard (title → content → author → country → categories → tags → image → confirm)
- Browse existing threads and reply to them from the bot
- Connects to the plugin's REST API endpoints with API key authentication

---

## Installation

1. Upload the `anon-imageboard-forum/` folder to `/wp-content/plugins/`.
2. Activate from **WordPress → Plugins**.
3. Create a WordPress Page (e.g. "Forum") and add the shortcode `[aif_forum]` to its content.
4. Publish the page.
5. Go to **Hilos → Configuración** to set the forum title and point it to your page.

**Optional — wp-config.php:**
```php
// Required only if using the Telegram bot
define( 'AIF_BOT_API_KEY', 'your-long-secret-key-here' );
```

---

## Shortcodes

| Shortcode | Description |
|-----------|-------------|
| `[aif_forum]` | Main board with all threads, filters and new thread form |
| `[aif_forum per_page="30"]` | Board with custom threads per page |
| `[aif_thread id="123"]` | Embed a specific thread anywhere |

---

## REST API endpoints

The plugin exposes a REST API used by the Telegram bot (and any external integration).

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/wp-json/aif/v1/terms` | Public | Categories and tags |
| GET | `/wp-json/aif/v1/threads` | Public | Paginated thread list |
| GET | `/wp-json/aif/v1/threads/{id}` | Public | Thread with replies |
| POST | `/wp-json/aif/v1/submit-thread` | API Key | Create thread |
| POST | `/wp-json/aif/v1/threads/{id}/reply` | API Key | Reply to thread |

Authentication uses the `X-AIF-API-Key` header matched against `AIF_BOT_API_KEY` in `wp-config.php`.

---

## File structure

```
anon-imageboard-forum/
├── anon-imageboard-forum.php     Main plugin file (constants, loader, enqueue)
├── includes/
│   ├── post-types.php            Custom post types: aif_thread, aif_reply
│   ├── submission.php            AJAX: create thread/reply, file upload handler
│   ├── moderation.php            AJAX: approve/reject/rating/media · admin columns
│   ├── helpers.php               Utility functions, country list, board search AJAX
│   ├── shortcodes.php            [aif_forum] and [aif_thread] shortcodes
│   ├── admin.php                 General settings page + CSS variable injection
│   ├── agegate.php               +18 popup and NSFW blur toggle
│   ├── security.php              IP logging, ban/unban, admin IP manager page
│   ├── seo.php                   Meta tags, OG, Schema.org, sitemap, SEO meta box
│   └── search.php                Live search AJAX endpoint (reserved)
├── templates/
│   ├── board.php                 Main board: thread grid, filters, new thread form
│   ├── card.php                  Thread card partial (used in board loop)
│   ├── thread.php                Full thread view with nested replies
│   └── reply-form.php            Reply form partial (reused in thread.php)
└── assets/
    ├── css/forum.css             All frontend styles (dark imageboard aesthetic)
    ├── js/forum.js               Frontend JS: AJAX filters, forms, lightbox, ratings
    └── js/admin.js               Admin JS: approve/reject with visual feedback
```

---

## Security notes

- All user input is sanitized with WordPress core functions (`sanitize_text_field`, `wp_kses_post`, `esc_url_raw`)
- AJAX endpoints that modify data use nonce verification
- Write endpoints require a secret API key stored in `wp-config.php` (never in the plugin)
- IP addresses are logged and can be banned directly from the admin panel
- File uploads are validated for MIME type and size before processing
- Directory listing is disabled on the upload folder via `.htaccess` on activation

---

## Compatibility

- WordPress 6.0+
- PHP 7.4+
- Works with any theme (uses `wp_enqueue_*`, no inline injection of styles/scripts in HTML body)
- No Gutenberg or page builders required
- Tested without caching conflicts (all dynamic content is server-rendered or fetched via AJAX)

---

## Créditos

Developed by **Rexdevai** using WordPress best practices and AI-assisted development workflows. All product decisions, architecture, features, and requirements were defined by the author.

---

*[ES] Versión en español disponible en [README.es.md](./README.es.md)*
