# Anon Imageboard Forum — Technical Documentation

**Version:** 1.0.0  
**Author:** Rexdevai  
**Stack:** PHP 7.4+ · WordPress 6.0+ · Vanilla JS (jQuery via wp_enqueue) · CSS custom properties

This document is the internal reference for development and maintenance. It covers architecture decisions, known gotchas, data schema, and integration points.

---

## Architecture overview

The plugin uses WordPress's own infrastructure throughout — no framework, no Composer, no build tools. Key design choices:

- **Custom Post Types** instead of custom tables (easier backup, media library integration, native admin)
- **wp_options** for configuration (not a separate settings table)
- **AJAX via `admin-ajax.php`** for all mutations except the REST API
- **REST API** (`/wp-json/aif/v1/*`) exclusively for bot/external integrations
- **Server-side rendered templates** for board and thread views (no SPA, no React)
- **PHP GET params** for filtering (not AJAX), to preserve URL state and avoid WP homepage query conflicts

---

## File map

```
anon-imageboard-forum/
├── anon-imageboard-forum.php     Constants, include loader, wp_enqueue_scripts
├── includes/
│   ├── post-types.php            CPT and taxonomy registration (init hook)
│   ├── submission.php            AJAX handlers: submit thread/reply, file upload
│   ├── moderation.php            AJAX: approve/reject/rating/media · admin list columns · admin bar · country meta box
│   ├── helpers.php               Utility functions + aif_board_search AJAX + countries array
│   ├── shortcodes.php            [aif_forum] [aif_thread] shortcodes + query_vars registration
│   ├── admin.php                 Settings page + CSS variable injection (wp_head prio 99)
│   ├── agegate.php               +18 popup and NSFW blur toggle (wp_footer)
│   ├── security.php              IP logging, ban/unban, admin IP page
│   ├── seo.php                   meta tags, OG, Schema.org JSON-LD, sitemap, SEO meta box
│   └── search.php                aif_live_search AJAX (reserved, not wired to UI yet)
├── templates/
│   ├── board.php                 Thread grid + filters + new thread form
│   ├── card.php                  Thread card partial (included inside board.php loop)
│   ├── thread.php                Full thread view with nested replies
│   └── reply-form.php            Reply form partial (included multiple times in thread.php)
└── assets/
    ├── css/forum.css             All frontend CSS (dark theme, CSS custom properties)
    ├── js/forum.js               Frontend: AJAX filters, thread form, lightbox, rating stars, NSFW
    └── js/admin.js               Admin: approve (reload) / reject (fadeOut) with AJAX
```

---

## Custom post types and taxonomies

Registered in `post-types.php` on `init`.

### CPT: `aif_thread`

- Public, with `title`, `editor`, `thumbnail`, `custom-fields` support
- Slug derived from the page set in `aif_forum_page_id`; falls back to `hilo` if the forum page is the homepage
- Taxonomies: `aif_category`, `aif_tag`

### CPT: `aif_reply`

- `public => false` — never has its own URL
- Appears in admin under the thread menu: `show_in_menu => 'edit.php?post_type=aif_thread'`
- `post_parent` = thread ID

### Taxonomy: `aif_category`

- Hierarchical (like WP categories)
- `public => false`, `query_var => false`, `rewrite => false`

### Taxonomy: `aif_tag`

- Flat (like WP tags)
- `public => false`, `query_var => false`, `rewrite => false`

**CRITICAL:** Taxonomies are `public=false` intentionally. Changing to `true` or `query_var=true` causes WordPress to intercept `?aif_tag=x` as a taxonomy URL and triggers redirect loops. Do not change this.

---

## Post meta schema

### On `aif_thread`

| Meta key | Type | Description |
|----------|------|-------------|
| `_aif_anon_author` | string | Author display name |
| `_aif_image_id` | int | Attachment ID of the main image |
| `_aif_image_url` | string | Direct URL of the main image |
| `_aif_video_url` | string | External video URL (Drive, Dropbox, etc.) |
| `_aif_last_reply` | int | Unix timestamp of last approved reply (used for bump order) |
| `_aif_reply_count` | int | Count of published replies |
| `_aif_media_count` | int | Total media files across thread + all replies |
| `_aif_rating_sum` | float | Cumulative star ratings |
| `_aif_rating_count` | int | Number of votes |
| `_aif_rating_avg` | float | Computed average (sum/count) |
| `_aif_author_ip` | string | Poster's IP at submission time |
| `_aif_country` | string | ISO country code in UPPERCASE (VE, AR, MX…) |
| `_aif_seo_title` | string | Custom SEO title (overrides auto-generated) |
| `_aif_seo_desc` | string | Custom meta description |
| `_aif_noindex` | string | '1' = noindex this thread |

### On `aif_reply`

| Meta key | Type | Description |
|----------|------|-------------|
| `_aif_anon_author` | string | Author display name |
| `_aif_thread_id` | int | Parent thread ID |
| `_aif_parent_reply` | int | Parent reply ID (0 = direct reply to thread) |
| `_aif_image_id` | int | Attachment ID of optional image |
| `_aif_image_url` | string | Direct URL of optional image |
| `_aif_video_url` | string | External video URL |
| `_aif_author_ip` | string | Poster's IP at submission time |

---

## wp_options

| Option | Default | Description |
|--------|---------|-------------|
| `aif_forum_title` | `'{blogname} - Foro'` | Forum header title |
| `aif_forum_description` | `''` | Forum subtitle |
| `aif_forum_page_id` | `0` | ID of the WP page containing `[aif_forum]` |
| `aif_max_image_size` | `5` | Max image size in MB |
| `aif_font_color` | `'#d4d4d8'` | Text color (hex) |
| `aif_bg_color` | `'#1a1a1f'` | Background color (hex) |
| `aif_accent_color` | `'#7c6af7'` | Accent/buttons color (hex) |
| `aif_star_color` | `'#f1c40f'` | Active star color (hex) |
| `aif_age_gate` | `0` | 1 = enable +18 popup |
| `aif_nsfw_toggle` | `0` | 1 = show NSFW blur toggle |
| `aif_banned_ips` | `[]` | Array of banned IPs |
| `aif_seo_enabled` | `1` | 1 = output SEO meta tags |
| `aif_seo_sitemap` | `1` | 1 = serve sitemap at /aif-sitemap.xml |
| `aif_seo_og_enabled` | `1` | 1 = Open Graph + Twitter Cards |
| `aif_seo_schema` | `1` | 1 = Schema.org JSON-LD |
| `aif_seo_index_cats` | `1` | 1 = index category pages |
| `aif_seo_index_tags` | `0` | 1 = index tag pages |

---

## AJAX endpoints

| Action | File | Auth | Description |
|--------|------|------|-------------|
| `aif_submit_thread` | submission.php | nopriv + nonce | Create thread (requires image) |
| `aif_submit_reply` | submission.php | nopriv + nonce | Create reply |
| `aif_board_search` | helpers.php | nopriv (no nonce) | Filter/sort threads |
| `aif_rate_thread` | moderation.php | nopriv + nonce | Vote rating 1–5 |
| `aif_get_media` | moderation.php | nopriv | Thread media file list |
| `aif_approve_post` | moderation.php | admin + nonce | Approve pending thread/reply |
| `aif_reject_post` | moderation.php | admin + nonce | Trash thread/reply |
| `aif_ban_ip` | security.php | admin + nonce | Ban IP |
| `aif_unban_ip` | security.php | admin + nonce | Unban IP |
| `aif_get_terms` | submission.php | nopriv + nonce | Get categories and tags |
| `aif_live_search` | search.php | nopriv + nonce | Text search (reserved) |

`aif_board_search` intentionally has no nonce — it returns public data and the JS doesn't send one. Don't add nonce check without updating the frontend first.

---

## REST API

Registered in `rest-api.php` on `rest_api_init`.

```
GET  /wp-json/aif/v1/terms
GET  /wp-json/aif/v1/threads                 ?page=N
GET  /wp-json/aif/v1/threads/{id}            ?include_replies=true|false
POST /wp-json/aif/v1/submit-thread           multipart/form-data
POST /wp-json/aif/v1/threads/{id}/reply      multipart/form-data
```

**Authentication (write endpoints):**  
Header: `X-AIF-API-Key: <value>`  
Matched against `AIF_BOT_API_KEY` in `wp-config.php` using `hash_equals()`.  

**POST /submit-thread fields:**
- `title` (required), `content` (required), `author`, `country` (ISO code), `categories` (comma-separated IDs), `tags` (comma-separated names), `image` (file, required)

**POST /threads/{id}/reply fields:**
- `content` (required), `author`, `parent_reply_id`, `image` (file, optional)

---

## Moderation flow

```
User submits → post_status = 'pending'
   ↓
Admin receives email notification
   ↓
Admin panel: Approve ──→ wp_update_post(publish)
                            ↓
                         transition_post_status hook:
                         · updates _aif_last_reply on parent thread
                         · increments _aif_reply_count
                         · recalculates _aif_media_count
             Reject  ──→ wp_trash_post()
                            ↓
                         wp_trash_post hook:
                         · recalculates _aif_last_reply from remaining replies
                         · recalculates _aif_reply_count
```

---

## Board filtering

Filtering is 100% PHP via GET params — not AJAX. This avoids WordPress homepage query conflicts.

Params read in `board.php`:
- `?aif_order=activity|rating`
- `?aif_cat=slug`
- `?aif_tag=slug`
- `?aif_country=VE` (UPPERCASE ISO code)
- `?paged=N`

Registered as WP query vars in `shortcodes.php` → `aif_register_query_vars()`.

`aif_furl($base, $key, $val, $extras)` in `board.php` builds URLs preserving active params.

---

## Color system

Colors configured in admin are injected in `wp_head` (priority 99) via `aif_inject_custom_colors()` in `admin.php` as a `<style>` block with CSS variables and `!important` rules.

**Main CSS variables:**
```css
--aif-bg, --aif-bg2, --aif-bg3
--aif-text, --aif-text-muted, --aif-text-bright
--aif-accent, --aif-accent2
--aif-star-on, --aif-star-off
--aif-border, --aif-border-light
--aif-error, --aif-success
--aif-radius
```

Category/tag pill links use `style=""` inline HTML — this overrides theme link specificity (`a:where(:not(.wp-element-button))`) that would otherwise win. Do not move to external CSS without adding sufficient specificity.

---

## JavaScript

### forum.js (frontend)

- `ajaxUrl()` / `postNonce()` — helpers
- `loadGrid(paged)` — loads filtered threads via AJAX (`aif_board_search`)
- All interactions use delegated events via `$(document).on(...)`
- Handles: order buttons, category/tag pills, country filter, pagination, new thread form, drag & drop, reply forms, quoting, rating stars, lightbox, download modal, NSFW toggle
- `aifToggleCountry(btn)` / `aifPickCountry(el)` / `aifPosDrop()` — country selector (global functions defined in `board.php` as inline script — uses `position:fixed` with `getBoundingClientRect()` to escape `overflow:hidden` containers)

### admin.js (backend)

- Approve: AJAX → green visual feedback → `window.location.reload()` after 800ms
- Reject: AJAX → `fadeOut()` on the row
- `updatePendingCounters(delta)` — decrements pending bubbles in menu and admin bar

---

## Age gate and NSFW (agegate.php)

Rendered in `wp_footer`. Activation controlled via `aif_age_gate` and `aif_nsfw_toggle` options.

- **Age gate:** Fullscreen blur popup. Cookie `aif_age_ok=1` for 365 days. Decline → redirect to `google.com`
- **NSFW toggle:** Floating bottom-right widget. Cookie `aif_nsfw_blur=1`. Adds class `aif-nsfw-blur` to `body`. CSS: `.aif-nsfw-blur .aif-nsfw-img { filter: blur(16px) }` with hover to unblur
- Images that should respect NSFW blur must carry the class `aif-nsfw-img`

---

## SEO (seo.php)

- Meta title: `pre_get_document_title` filter (priority 20)
- Meta description, canonical, robots: `wp_head` priority 1
- Open Graph + Twitter Cards: same hook
- Schema.org JSON-LD: same hook
- Sitemap: `aif-sitemap.xml` rewrite rule + `template_redirect` handler
- Admin meta box on thread editor: custom SEO title, description, noindex checkbox
- Taxonomies with `aif_seo_index_cats=0` or `aif_seo_index_tags=0` get `noindex`

---

## Security (security.php)

- IP stored in `_aif_author_ip` on submission
- Bans stored in `aif_banned_ips` (array in `wp_options`)
- Ban check runs at priority `-10` (before submission AJAX processes)
- Banning does NOT delete existing posts
- Admin panel: **Forum > IPs** submenu

---

## Known gotchas and critical rules

**1. `aif_term_url()` in card.php has a `function_exists` guard**  
Without it: fatal error because `card.php` is included in a loop.

**2. `aif_get_board_url()` in helpers.php has a `function_exists` guard**  
Don't redeclare it elsewhere.

**3. `aif_furl()` in board.php does NOT have a guard**  
Never include `board.php` more than once — fatal error on double declaration.

**4. Taxonomy `public=false` must not be changed**  
Setting `public=true` or `query_var=true` causes WordPress to intercept `?aif_tag=x` as a taxonomy URL. Redirect loop. See taxonomy section.

**5. Country codes are always UPPERCASE**  
The countries array uses keys in UPPERCASE (VE, AR). If `sanitize_key()` is used instead of `strtoupper()`, the string goes lowercase and won't match. Always pair with `strtoupper()`.

**6. `aif_board_search` has no nonce — intentional**  
Public data. The JS doesn't send one. Don't add nonce check without updating JS first.

**7. Category/tag pills use inline `style=""`**  
WP themes use `a:where(:not(.wp-element-button))` which has higher specificity than external CSS. Moving pills to CSS requires bumping specificity accordingly.

**8. Country dropdown uses `position:fixed`**  
Calculated with `getBoundingClientRect()` because the thread form container has `overflow:hidden`. If the form layout changes, verify dropdown visibility.

**9. `thread.php` defines local functions**  
`aif_render_media`, `aif_is_gif`, `aif_is_video` are defined inside `thread.php`. If included twice (e.g. shortcode + `the_content`), fatal redeclaration error. The `aif_inject_thread_content` hook replaces `the_content` entirely to prevent this.

**10. `reply-form.php` must not declare functions**  
It's included multiple times per page. Any function declaration inside would trigger fatal errors.

---

## Bot integration points

The Telegram bot (`webhook.php` + `config.php`) connects to this plugin via the REST API:

- `GET /wp-json/aif/v1/terms` — fetch categories and tags to offer the user during thread creation
- `GET /wp-json/aif/v1/threads` — list threads for the `/hilos` command
- `GET /wp-json/aif/v1/threads/{id}` — fetch thread + replies for reading/replying in the bot
- `POST /wp-json/aif/v1/submit-thread` — submit new thread from the bot's wizard flow
- `POST /wp-json/aif/v1/threads/{id}/reply` — submit a reply from the bot

All write calls include `X-AIF-API-Key: <AIF_API_KEY>` from `config.php` (matches `AIF_BOT_API_KEY` in `wp-config.php`).

Bot state is stored in JSON files under `estados/` — one file per Telegram user ID.

---

## Version history

| Version | Notes |
|---------|-------|
| 1.0.0 | Current. Security module, age gate, REST API, bot integration |
