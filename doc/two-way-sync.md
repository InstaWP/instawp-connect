# Two-Way Sync

Two-way sync enables continuous change tracking and synchronization between connected WordPress sites (production and staging).

## Overview

Activity logging captures all changes on connected sites. Events are recorded and can be synced bidirectionally between production and staging environments.

## Key Files

- `includes/sync/class-instawp-sync-*.php` - Sync handler classes (12+ classes)
- `includes/sync/class-instawp-sync-apis.php` - REST API endpoints
- `includes/sync/class-instawp-sync-ajax.php` - Frontend sync operations

## Database Tables

| Table | Description |
|-------|-------------|
| `wp_instawp_events` | Activity log entries |
| `wp_instawp_sync_history` | Sync transaction history |
| `wp_instawp_event_sites` | Connected staging sites |
| `wp_instawp_event_sync_logs` | Detailed sync operation logs |

## Sync Classes

| Class | Handles |
|-------|---------|
| `InstaWP_Sync_Post` | Posts, pages, featured images |
| `InstaWP_Sync_User` | User accounts and roles |
| `InstaWP_Sync_Term` | Taxonomy terms and categories |
| `InstaWP_Sync_Plugin_Theme` | Plugin/theme installations |
| `InstaWP_Sync_Menu` | Navigation menus |
| `InstaWP_Sync_Customizer` | Customizer changes |
| `InstaWP_Sync_WC` | WooCommerce data (products, orders) |
| `InstaWP_Sync_Option` | WordPress options |
| `InstaWP_Sync_DB` | Database operations |

## REST API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/instawp-connect/v1/sync` | Receive sync events |
| GET | `/instawp-connect/v1/sync/events` | List events |
| POST | `/instawp-connect/v1/sync/events` | Process events |
| DELETE | `/instawp-connect/v1/sync/events` | Delete events |
| GET | `/instawp-connect/v1/sync/summary` | Event summary |
| POST | `/instawp-connect/v1/sync/download-media` | Download media files |

### `sync/download-media` authorization

This endpoint streams raw attachment bytes to the paired site, so it is gated harder than the
event endpoints. `InstaWP_Sync_Apis::validate_sync_api_request()` runs both as the route's
`permission_callback` and again at the top of the callback, and denies the request unless:

1. The request carries `Authorization: Bearer <hash>` or `X-IWP-AUTH: <hash>`, where
   `<hash>` is `sha256( connect_id . '_' . connect_uuid )` of the site being called.
   The caller builds these headers with `instawp_get_migration_headers()`.
2. The site is connected — `instawp_api_options` holds both `connect_id` and `connect_uuid`.
3. The token matches the locally derived hash (`hash_equals()`).

The `instawp_is_event_syncing` toggle is deliberately **not** part of this check. The peer site
requests media while it processes events, which can happen after the toggle was switched off on
this side, so gating on it would break legitimate syncs.

Every denial returns a `WP_Error` — never a `WP_REST_Response`. A permission callback that
returns anything other than `true`, `false`, `null` or `WP_Error` is read as "authorized" by
`WP_REST_Server`, which is how CVE-class issue 86d406d23 allowed unauthenticated media
downloads when the auth header was omitted.

The callback additionally requires the requested ID to be an `attachment` post and the resolved
file to sit inside the uploads directory, and it only serves the extensions in its allowlist.

## Features

- Event filtering by type (posts, users, plugins, etc.)
- Pagination of pending sync events
- Status tracking: pending -> syncing -> completed
- Error logging and retry mechanisms
- Bearer token authentication
- Batch processing (default: 5 items per page)

## Workflow

1. Changes are detected via WordPress hooks
2. Events are recorded in `wp_instawp_events` table
3. Events can be reviewed before syncing
4. Sync processes events and pushes/pulls changes
5. Media files downloaded as needed

## Media in post content

- `InstaWP_Sync_Parser::get_media_from_content()` finds media URLs of the source site in post content (or unslashed Elementor data). The extension must be followed by a character that is not a letter or digit, or by the end of the content, so a shorter extension never matches inside a longer one (`.avif` is not captured as `.avi`). Each match is rewritten on the destination with a plain string replace, so a truncated match would leave the rest of the extension behind (`photo.aviff`).
- A content media entry carries the **full-size** attachment (`path`, `basename`), so a destination that has to create the attachment names it after the original file rather than the 150x150 thumbnail. `size` is still the size used in the content and decides which destination URL replaces it.
- The media list is built when the event is **recorded** and stored in the event's `details`, not when it is pushed. Events recorded before a parser change keep the old list, so re-save the post on the source to record a fresh event.
- The source's `sync/download-media` endpoint serves `avif` as well. Both sides still rely on WordPress knowing the type (`wp_check_filetype()`), which for AVIF means WordPress 6.5 or later.
- Upload mode records each attachment it uploaded to the relay in `iwp_sync_processed_media_ids` (per destination) and skips it on later pushes. The relay copy is deleted on its first download, so when the destination reports an event as pending with `failed_process_attachment`, the source removes all of that event's media ids from the list and the next push uploads them again (the destination reuses any it already has by reference id, so nothing is duplicated).

## What the receiver accepts

Events arrive from another connected site through the platform. The receiver applies them only within these rules:

- **New users (`user_register`)**: the event carries the stored password hash in `details.user_pass_hash`. The receiver creates the user with a random password, then writes the hash and clears the user cache. WordPress 6.8+ writes `$wp$`-prefixed bcrypt hashes that earlier core versions cannot check: on such a receiver the hash is still written (it starts working once the site is upgraded), the case is logged, and the user needs a password reset until then. A receiver on an older plugin version ignores `user_pass_hash`, so the user needs a reset there too.
- **Options**: `InstaWP_Sync_Option::is_protected_option()` is checked on capture. On receive (add, update, delete, and the customizer's option import, using the base name WordPress parses from the setting id), `InstaWP_Sync_Option::can_apply_received_option()` refuses a name that is not printable ASCII, that is protected (compared trimmed and lower-cased), or whose matching row in the options table is protected. The last check covers the database's loose name matching. Besides the core and plugin options already listed, the protected list covers `default_role`, `users_can_register`, `admin_email` and any option ending in `user_roles`.
- **Serialized values** (options, post/term/user meta, mega-menu items) go through `InstaWP_Sync_Helpers::safe_unserialize()`. Arrays, scalars and `stdClass` are allowed. A value holding any other class is skipped and logged, never written.
- **Media**: a file is written only if its extension is in WordPress's full mime list (`wp_get_mime_types()`, filterable via `mime_types`) or is SVG. The legacy fallback fetch of `path` (the source attachment URL) is used only when it is a valid http(s) URL.
- **Sync messages** from the destination are stored with `sanitize_text_field()` and escaped on output. The Sync tab inserts error messages as text, not HTML.
