# Developer guide

This guide is for developers who extend MadaCommerce, integrate it with another system, or build a client for its REST API. To work on the plugin itself, start with [CONTRIBUTING.md](../CONTRIBUTING.md), which covers the development environment, the tests and the conventions. For themes, see the [theme integration guide](theme-integration.md).

## Architecture

MadaCommerce turns WooCommerce into a catalogue engine and adds what a shop run through conversations needs:

- **WooCommerce stores the catalogue.** Products, variations, categories, attributes and images are ordinary WooCommerce and WordPress content. MadaCommerce never queries WooCommerce tables directly: it goes through the WooCommerce functions and objects, behind an adapter (`MadaCommerce\WooCommerce\WooCommerce_Adapter`).
- **The purchase flow is closed on the server**, not only hidden: purchasability, add to cart, checkout (classic and Store API), payment gateways, and the Cart and Checkout pages. Stock management, customer registration and the "Coming soon" mode are turned off by overriding the values WooCommerce reads, never by rewriting its settings.
- **One REST API** (`madacommerce/v1`) serves both clients: the WordPress Admin screens (React) and the mobile app. Both apply the same business rules and permissions, which live in the services, not in the clients.
- **The public site** stays with the active theme. MadaCommerce adds three blocks and their shortcodes, and a small script without a framework. The buyer's selection lives in the browser: there is no public API and nothing is sent to the server.

### Code layout

| Folder | Contents |
|---|---|
| `includes/core` | Activation, data migrations, deactivation, uninstallation, options |
| `includes/catalog` | Business rules of the catalogue: products, prices, categories, attributes, media |
| `includes/woocommerce` | Adapter to WooCommerce, and the changes to its behaviour |
| `includes/permissions` | MadaCommerce roles and capabilities |
| `includes/users` | Members, Owners, invitations |
| `includes/auth` | Mobile sessions, Bearer tokens, rate limiting |
| `includes/settings`, `includes/system` | Shop settings, configuration checks |
| `includes/api` | REST controllers and schemas |
| `includes/contact-cart` | "My selection" page |
| `admin` | Setup screen, WordPress Admin application (`admin/js/src`, React) |
| `public` | Public blocks, shortcodes and script (`public/js/src`) |

Classes live in the `MadaCommerce\` namespace and are loaded by Composer's autoloader.

## Roles and capabilities

A member has a **role** (`owner` or `collaborator`) and a **status** (`active` or `inactive`), stored in user meta. MadaCommerce grants its capabilities through the `user_has_cap` filter from these two values only. They are not stored in WordPress roles, and no WordPress role, `administrator` included, receives them.

| Capability | Owner | Collaborator |
|---|---|---|
| `madacommerce_access` | Yes | Yes |
| `madacommerce_manage_catalog` | Yes | Yes |
| `madacommerce_manage_media` | Yes | Yes |
| `madacommerce_manage_settings` | Yes | No |
| `madacommerce_manage_members` | Yes | No |

An inactive member has none. Check them with `current_user_can()` as usual:

```php
if ( current_user_can( 'madacommerce_manage_catalog' ) ) {
	// The current user may edit the catalogue.
}
```

MadaCommerce also refuses `delete_user` and `remove_user` on the last active Owner.

## Data storage

MadaCommerce creates no database table.

| Data | Storage |
|---|---|
| Settings | Options `madacommerce_settings`, `madacommerce_db_version`, `madacommerce_contact_cart_page_id`, `madacommerce_delete_data_on_uninstall` |
| Member role and status | User meta `_madacommerce_role`, `_madacommerce_status` |
| Mobile sessions | User meta `_madacommerce_session_{id}`, one per session. Only HMAC-SHA256 hashes of the token secrets are stored. |
| Invitations | Private post type `madacommerce_invite`, with `_madacommerce_invite_*` meta. Only a hash of the token is stored. |
| Price mode | Product and variation meta `_madacommerce_price_type` (`fixed` or `on_request`) |
| New variable product waiting for its first valid variation to be published | Product meta `_madacommerce_publish_when_ready` |
| Images uploaded through MadaCommerce | Attachment meta `_madacommerce_media_origin` |
| Login attempt counters | Transients prefixed `madacommerce_`, keyed by hashes: no email address or IP address in clear |

A daily WP-Cron task, `madacommerce_cleanup_sessions`, removes expired sessions and sessions revoked more than seven days ago.

Data migrations run on `init` when `madacommerce_db_version` is older than the plugin's schema, and fire `madacommerce_upgraded`.

## Hooks

### Filters

| Filter | Arguments | Use |
|---|---|---|
| `madacommerce_contact_cart_message` | `array $template` (`intro`, `closing`), `string $shop_name` | Changes the introduction and the closing text of the message buyers send. The product lines and the total cannot be changed. See the [theme integration guide](theme-integration.md#message-sent-to-the-shop). |
| `madacommerce_rate_limits` | `array $limits` | Changes the rate limits. See [Rate limits](#rate-limits). |
| `madacommerce_client_ip` | `string $ip` | The client address used by the rate limits. Default `REMOTE_ADDR`. Return the real visitor address behind a reverse proxy or a CDN you trust. |
| `madacommerce_media_max_size` | `int $max_size` | Largest image accepted, in bytes. Default 10 MB. The server's upload limit still applies. |

Behind a proxy, for example, only trust the forwarded address when the request comes from the proxy:

```php
add_filter(
	'madacommerce_client_ip',
	static function ( string $ip ): string {
		$proxies = array( '10.0.0.5' ); // Your reverse proxy.
		if ( in_array( $ip, $proxies, true ) && isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$forwarded = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			return trim( end( $forwarded ) );
		}
		return $ip;
	}
);
```

### Actions

| Action | Arguments | Fires |
|---|---|---|
| `madacommerce_owner_designated` | `int $user_id`, `string $context` (`setup` or `recovery`), `int $actor_id` | When a WordPress administrator designates an Owner on the setup screen. |
| `madacommerce_member_access_revoked` | `int $user_id`, `string $reason` (`deactivated` or `revoked`) | When a member is deactivated or removed. MadaCommerce closes their mobile sessions on this action. |
| `madacommerce_mobile_login` | `WP_User $user`, `string $session_id` | After a member logs in from the mobile app. |
| `madacommerce_upgraded` | `int $from`, `int $to` | After the data migrations ran. `$from` is 0 on a new installation. |

### Public script

The public script keeps the selection in `localStorage` under the `madacommerce_cart` key. Its blocks, shortcodes and CSS classes are described in the [theme integration guide](theme-integration.md).

## REST API

- **Base URL:** `https://example.com/wp-json/madacommerce/v1`
- **Format:** JSON, except image uploads (`multipart/form-data`).
- **Access:** every route requires an authenticated, active shop member, except `POST /auth/login` and `POST /auth/refresh`. There is no public route: buyers never use the API.

The fields of each resource are described by its JSON schema, which WordPress returns for an `OPTIONS` request on the route:

```bash
curl -X OPTIONS https://example.com/wp-json/madacommerce/v1/products
```

### Authentication

The API accepts two kinds of authentication. Both lead to the same permissions.

**WordPress cookie and nonce**, for scripts running in WordPress Admin. Send the logged-in cookie with the `X-WP-Nonce` header, created with `wp_create_nonce( 'wp_rest' )`. `@wordpress/api-fetch` does this on its own.

**Bearer tokens**, for the mobile app and other clients outside WordPress:

1. Log in with the member's WordPress email address and password:

   ```http
   POST /wp-json/madacommerce/v1/auth/login
   Content-Type: application/json

   {
     "email": "owner@example.com",
     "password": "…",
     "device_type": "android",
     "device_name": "Pixel 9"
   }
   ```

   `device_type` (`android`, `ios` or `other`) and `device_name` (100 characters at most) are optional and only help the member recognise their sessions.

2. The response holds a token pair and the member:

   ```json
   {
     "data": {
       "access_token": "…",
       "token_type": "Bearer",
       "expires_in": 900,
       "refresh_token": "…",
       "refresh_expires_in": 2592000,
       "user": {
         "id": 12,
         "name": "Rasoa",
         "email": "owner@example.com",
         "role": "owner",
         "locale": "fr_FR",
         "capabilities": [ "…" ]
       }
     }
   }
   ```

3. Send the access token with every request: `Authorization: Bearer <access_token>`. It is valid for **15 minutes**, and only for the `madacommerce/v1` routes: it never opens the rest of WordPress.

4. Before it expires, or when a request answers `401 authentication_failed`, exchange the refresh token for a new pair with `POST /auth/refresh` and the body `{ "refresh_token": "…" }`. Each refresh replaces **both** tokens; the refresh token is valid for **30 days** after its last use.

5. `POST /auth/logout`, with the access token, closes the session.

Rules for clients:

- Keep the refresh token in the platform's secure storage (Android Keystore, iOS Keychain), and the access token in memory. Never put a token in a URL.
- An old refresh token used again revokes the session (`401 refresh_token_reused`): refresh once at a time. For 30 seconds after a refresh, the token it replaced returns the same new pair, so a client that lost the response can retry safely.
- `401 session_expired`, `403 account_disabled` and `403 access_revoked` mean the session is over: ask the member to log in again.
- A failed login answers `401 authentication_failed` whether the address exists or not. Valid credentials of a user who is not an active member answer `403`.

Sessions are listed with `GET /auth/sessions` (the member's own sessions only, without tokens). `DELETE /auth/sessions/{id}` closes one, and `POST /auth/sessions/revoke-others` closes all the others. A password change or reset closes all the member's sessions.

### Responses

A resource is returned under `data`:

```json
{ "data": { "id": 123, "name": "Lamba hoany", "status": "publish" } }
```

A collection adds `meta`:

```json
{
  "data": [ { "id": 123 }, { "id": 124 } ],
  "meta": { "total": 42, "total_pages": 3, "page": 1, "per_page": 20 }
}
```

- Properties are in `snake_case`; dates in ISO 8601.
- Prices are strings of whole ariary, without symbol or decimals: `"35000"`. A product on request has `"price_type": "on_request"` and `"regular_price": null`.
- A creation answers `201` with a `Location` header. A deletion answers `204` without a body.

### Lists

| Parameter | Description |
|---|---|
| `page` | Page number, from 1. |
| `per_page` | Items per page: 20 by default, 100 at most. |
| `search` | Text search, where the resource supports it. Products are searched by name, SKU and descriptions; a variation's SKU finds its product. |

Products also accept `status` (`draft`, `publish`), `type` (`simple`, `variable`), `price_type` (`fixed`, `on_request`), `category` (ID), `orderby` (`name`, `date`, `modified`, `id`) and `order` (`asc`, `desc`). Members accept `role` and `status`; invitations accept `status`; categories accept `parent`. An unknown value answers `400 invalid_request`.

### Concurrent changes

Resources are returned with an `ETag` header. Every `PATCH` and `DELETE` on products, variations, categories, attributes, attribute values, settings, the member's own profile and members must send it back:

```http
PATCH /wp-json/madacommerce/v1/products/123
If-Match: "5d41402abc4b2a76b9719d911017c592"
Content-Type: application/json

{ "name": "Lamba hoany mena" }
```

| Situation | Response |
|---|---|
| `If-Match` missing | `428 precondition_required` |
| The resource changed since it was read | `412 precondition_failed`: read it again, then retry |

Creations (`POST`) need no ETag.

### Errors

Errors follow the WordPress format, with a stable `code` and a translated `message`:

```json
{
  "code": "validation_error",
  "message": "The submitted data is invalid.",
  "data": {
    "status": 422,
    "errors": {
      "regular_price": [ "The price must be a whole number of ariary greater than zero." ]
    }
  }
}
```

Rely on `code` and the HTTP status, never on the message, which follows the member's language.

| Status | Codes |
|---|---|
| 400 | `invalid_request`: malformed body or parameter, details in `data.errors` |
| 401 | `authentication_failed`, `session_expired`, `refresh_token_reused` |
| 403 | `forbidden`, `account_disabled`, `access_revoked` |
| 404 | `product_not_found`, `variation_not_found`, `category_not_found`, `attribute_not_found`, `term_not_found`, `media_not_found`, `user_not_found`, `invitation_not_found`, `session_not_found` |
| 409 | `last_variation_protected`, `category_not_empty`, `default_category_protected`, `attribute_in_use`, `term_in_use`, `media_in_use`, `last_owner_protected`, `already_member`, `invitation_already_active`, `invitation_not_pending` |
| 412 | `precondition_failed` |
| 422 | `validation_error` (details in `data.errors`, by field), `product_incompatible` (details in `data.reasons`), `product_type_immutable`, `variation_required`, `media_type_not_allowed`, `media_too_large`, `self_role_change_forbidden`, `invitation_expired`, `invitation_cancelled`, `invitation_already_accepted`, `invitation_email_mismatch` |
| 428 | `precondition_required` |
| 429 | `rate_limited`, with a `Retry-After` header and `data.retry_after` in seconds |
| 503 | `configuration_error`: the shop's configuration checks fail, listed in `data.checks` |

### Rate limits

| Scope | Default | After the limit |
|---|---|---|
| `login_account_ip`: failed logins, per account and address | 5 in 15 minutes | Waits of 1, 2, 4… minutes, at most 30 |
| `login_account`: failed logins, per account | 20 in an hour | Waits of 5, 10, 20… minutes, at most an hour |
| `login_ip`: failed logins, per address | 60 in 15 minutes | Until the end of the window |
| `refresh_ip`: invalid refresh tokens, per address | 30 in 15 minutes | Until the end of the window |
| `media_user`: image uploads, per member | 60 in 10 minutes | Until the end of the window |

A successful login resets the account's counters, and no account is ever locked for good. The limits per address are high because many mobile users share an address. Change them with the `madacommerce_rate_limits` filter; durations are in seconds:

```php
add_filter(
	'madacommerce_rate_limits',
	static function ( array $limits ): array {
		$limits['media_user']['limit'] = 120;
		return $limits;
	}
);
```

### Endpoints

Permissions: **member** = any active Owner or Collaborator; **catalogue** = `madacommerce_manage_catalog`; **media** = `madacommerce_manage_media`; **Owner** = `madacommerce_manage_settings` or `madacommerce_manage_members`.

Catalogue and media routes also answer `503 configuration_error` while the WooCommerce configuration checks fail.

| Method | Route | Permission | Use |
|---|---|---|---|
| `POST` | `/auth/login` | none | Log in, get a token pair |
| `POST` | `/auth/refresh` | refresh token | Get a new token pair |
| `POST` | `/auth/logout` | Bearer session | Close the current session |
| `GET` | `/auth/sessions` | member | The member's sessions |
| `DELETE` | `/auth/sessions/{id}` | member | Close one of the member's sessions |
| `POST` | `/auth/sessions/revoke-others` | member | Close the member's other sessions |
| `GET`, `POST` | `/products` | catalogue | List, create. Without `status`, a simple product is published, and a variable product stays a draft until its first valid variation, then is published. |
| `GET`, `PATCH`, `DELETE` | `/products/{id}` | catalogue | Read, edit, move to the trash |
| `GET`, `POST` | `/products/{id}/variations` | catalogue | List, create |
| `GET`, `PATCH`, `DELETE` | `/products/{id}/variations/{variation_id}` | catalogue | Read, edit, delete |
| `GET`, `POST` | `/categories` | catalogue | List, create |
| `GET`, `PATCH`, `DELETE` | `/categories/{id}` | catalogue | Read, edit, delete |
| `GET`, `POST` | `/attributes` | catalogue | List, create |
| `GET`, `PATCH`, `DELETE` | `/attributes/{id}` | catalogue | Read, edit, delete |
| `GET`, `POST` | `/attributes/{id}/terms` | catalogue | List, create values |
| `GET`, `PATCH`, `DELETE` | `/attributes/{id}/terms/{term_id}` | catalogue | Read, edit, delete a value |
| `GET`, `POST` | `/media` | media | List, upload an image (`file` field) |
| `GET`, `DELETE` | `/media/{id}` | media | Read, delete |
| `GET`, `PATCH` | `/users/me` | member | Own profile |
| `GET` | `/users` | Owner | Members |
| `GET`, `DELETE` | `/users/{id}` | Owner | Read a member, revoke their access |
| `PATCH` | `/users/{id}/role` | Owner | `{ "role": "owner" }` or `"collaborator"` |
| `PATCH` | `/users/{id}/status` | Owner | `{ "status": "active" }` or `"inactive"` |
| `GET`, `POST` | `/invitations` | Owner | List, invite an address |
| `GET`, `DELETE` | `/invitations/{id}` | Owner | Read, cancel |
| `POST` | `/invitations/{id}/resend` | Owner | Send again with a new link |
| `POST` | `/invitations/{id}/accept` | logged-in user with the invited address | Accept |
| `GET`, `PATCH` | `/settings` | Owner | Shop settings |
| `GET` | `/system/status` | member | Configuration checks |

There is no bulk endpoint: each change is its own request, with its own permissions, validation and ETag.

### Example

List the published products on request with a Bearer token:

```bash
curl -H "Authorization: Bearer $ACCESS_TOKEN" \
  "https://example.com/wp-json/madacommerce/v1/products?status=publish&price_type=on_request&per_page=50"
```

## Compatibility promise

- The `madacommerce/v1` routes, fields and error codes stay compatible within `v1`. A breaking change would come with a new namespace.
- Hooks are documented in their docblocks with the version that introduced them (`@since`), and listed above.
- Classes, their methods and the meta keys listed under [Data storage](#data-storage) may change between versions: build on the API, the hooks and the capabilities rather than on them.
