# v1.15.0
## 2026-12-21

1. [](#new)
    * `manage_users` has a `send_password_link` action that emails an account a link to choose a password: a password reset if it has one, an invitation if it doesn't (api plugin 1.1.42). It needs the Email plugin configured and shares the Login plugin's reset limit.
    * `manage_users` "create" no longer needs a password (api 1.1.42). The account can't sign in until its owner chooses one, so create it without a password and send it `send_password_link`. The api floor rises to 1.1.42.
1. [](#improved)
    * The `Authorization` header troubleshooting in Admin and the README notes that Grav 2.2.46 fixes it in Grav's own `.htaccess` and adds the lines on upgrade ([getgrav/grav#4469](https://github.com/getgrav/grav/issues/4469)), so the manual fix is only for older Grav or a `.htaccess` without them.
    * Checked against api plugin 1.1.43.

# v1.14.1
## 2026-12-16

1. [](#improved)
    * The **Connecting Clients** tab in Admin has a troubleshooting section for servers that drop the `Authorization` header before PHP sees it, as Apache running PHP as FastCGI/PHP-FPM does by default. There, a connector's sign-in succeeds and its key is created, but every MCP request fails and the key shows *Last Used: Never*. The section gives the `.htaccess` lines that fix it. It stays collapsed unless the site shows signs of the problem: an OAuth key more than 15 minutes old that has never been used, or PHP running as FastCGI under Apache with no pass-through rule in the root `.htaccess`. The README has the same advice, with a curl check to confirm it. Thanks to [@schn4bl](https://github.com/schn4bl) for diagnosing this in [#42](https://github.com/sandymac/grav-plugin-mcp-server/issues/42); the fix is proposed for Grav's own `.htaccess` in [getgrav/grav#4469](https://github.com/getgrav/grav/issues/4469).

# v1.14.0
## 2026-12-14

1. [](#new)
    * `create_upload_link` returns a short-lived URL where the person adds files to a page's media in their browser, by choosing, dropping or pasting them, without signing in (api plugin 1.1.37). It is meant for chat clients such as claude.ai and ChatGPT: the assistant can see an attached image but can't pass its bytes to `upload_media`, so it now shows the link instead of trying to write the file out as base64. The link accepts images, video, audio and PDF, up to `max_files` files (at most 10). It expires after the api plugin's `upload_links.ttl` (15 minutes by default), uploads as the account that created it with the same checks as `upload_media`, and stops working if that account is disabled or the API key that created it is revoked. The api floor rises to 1.1.37.
    * `get_taxonomy` takes `lang` and returns the taxonomy values that language's pages use (api 1.1.34).
    * `manage_packages` `update_all` takes an optional `type` of `plugin` or `theme`, so it updates only that kind (api 1.1.35).
1. [](#improved)
    * Triaged against api plugin 1.1.31 to 1.1.40 and Grav 2.2.37 to 2.2.45. The upload page itself (`GET`/`POST /upload-links/{token}`) is skipped as a browser form, and `GET /editor/decorations` (1.1.40) as Admin2 editor plumbing. The rest needs no change here: saving a page that changes its Published setting needs the publish permission (1.1.33); a Flex delete that relations block returns a 409 error naming the reason (1.1.37); plugin and theme settings saved with `update_config` are validated against the extension's blueprint (1.1.37); a failed `manage_backups` create says why (1.1.36); a user manager who isn't a super admin sees only the invitations they could have created (1.1.31); moving or renaming a page with an order prefix in its folder name keeps its slug (1.1.39).

# v1.13.0
## 2026-12-01

1. [](#new)
    * `list_pages` `editable` takes `"create"` to list only the pages you may add pages under, as Admin2's Add Page does (api plugin 1.1.27, [getgrav/grav-plugin-admin2#226](https://github.com/getgrav/grav-plugin-admin2/issues/226)). `editable: true` keeps the pages you may edit, as before. The api floor rises to 1.1.27; an older api plugin ignores `"create"` and lists every page.
1. [](#bugfix)
    * ChatGPT shows `get_page` results instead of an empty `{}`. ChatGPT drops a tool result whose JSON has a top-level key named `content` ([openai/tunnel-client#91](https://github.com/openai/tunnel-client/issues/91)), and page records carried their Markdown there. Tools that return a page record (`get_page`, `create_page`, `update_page`, `transfer_page` and `manage_page_translation`) now return the body as `markdown`, as do the child pages `get_page` includes with `children`; it is still sent as `content` when creating or updating a page. Thanks to [@ondrejvysek](https://github.com/ondrejvysek) for finding and diagnosing this in [#40](https://github.com/sandymac/grav-plugin-mcp-server/pull/40).
1. [](#improved)
    * `create_page` notes that a page created under a page-level create grant, by someone who may not publish there, starts unpublished (api 1.1.27).
    * Triaged against api plugin 1.1.25 to 1.1.30 and Grav 2.2.34 to 2.2.36. `DELETE /admin-next/preferences/site` (1.1.28), which resets Admin2's site defaults, is skipped as Admin2 preferences. The rest passes straight through: deleting an account deletes its API keys, and keys issued before an account was created are refused, so an OAuth connection to a deleted account can't carry over to a new account given the same username (1.1.25); page lists and `get_page_neighbors` with `lang` show that language's titles and slugs (1.1.30); a page folder name may not contain `|` (1.1.26); media metadata holding alt text as `alt_text` is read as `alt` (1.1.27); uploads work when the server's temporary folder is on another disk (1.1.27); media uploads refuse markup files whose extension has no `media.types` entry (1.1.25).

# v1.12.0
## 2026-11-23

1. [](#new)
    * `list_media` filters and sorts by the site's managed media metadata fields, on a page's media and in the site media library: `filter` takes up to ten clauses (`field:value` or `field:operator:value`, operators `==`, `!=`, `>`, `>=`, `<`, `<=`, `in`, `contains`, all clauses must match), and `sort`/`order` sort by a metadata key or by `filename`, `size` or `modified`. The api plugin has offered this since [getgrav/grav#4200](https://github.com/getgrav/grav/issues/4200) and [#4210](https://github.com/getgrav/grav/issues/4210); it is more useful from api 1.1.19, whose `pages` field type ties a file to the pages that use it, so `pages:/services` finds them ([getgrav/grav-plugin-api#80](https://github.com/getgrav/grav-plugin-api/issues/80)). In the site media library, `search` can't be combined with `filter` or `sort`.
1. [](#bugfix)
    * A page tool given the home page's public route `/`, which `list_pages` reports, reaches the home page instead of failing with "Page not found at route: //media" and the like. A route's trailing slash is dropped too.
    * A call a tool refuses before reaching the api, such as `list_media` with both `route` and `path` or an action missing a required argument, is now a tool error (`isError: true`). It used to come back as a successful result whose body was `{"error": "..."}`, so a client that checks the error flag took it for success.
1. [](#improved)
    * Triaged against api plugin 1.1.19 to 1.1.24 and Grav 2.2.30 to 2.2.33. `GET /admin-next/dashboard` (1.1.19), which answers the Admin2 dashboard's requests in one, is skipped as SPA plumbing; each of its parts is its own endpoint, which the existing tools reach. The rest passes straight through: a partial `update_config` on a plugin or theme no longer drops the other keys of the same section (1.1.20); `get_packages` for a plugin returns `admin_page` when it has an admin page, and `get_system_info` reports the cache driver in use (`cache.active`) and whether it fell back to the file cache (`cache.fallback`) (1.1.21); scheduler jobs say whether they can run on the host (`runnable`, 1.1.19 with Grav 2.2.30); media listings report an image's `@2x`/`@3x` files in `retina`, and site media lists and deletes them with their image (1.1.23); a copied page no longer keeps the original's `routes` (1.1.23); media of an unpublished page is no longer served through its route (Grav 2.2.31). The api floor stays at 1.1.12.

# v1.11.3
## 2026-11-12

1. [](#bugfix)
    * [security] OAuth client registration refuses a redirect URI that PHP and web browsers could read as pointing at different hosts, so a registered client could have received authorization codes at a host outside `oauth.allowed_redirect_hosts`. A redirect URI may no longer contain a backslash, whitespace or control characters, a username or password, or a fragment. The redirect URI is checked again against the allowlist at every sign-in, so a client registered before this release, or before a host was removed from the list, gets an error page instead of a redirect; remove such a connector and add it again.
    * [security] A refused client registration no longer writes the request it was sent to `grav.log`. The log line gives the reason and the refused redirect URI (escaped and cut to 200 characters), and only the first ten refusals from an address in 15 minutes are logged, so an anonymous caller can no longer fill the log, which `get_logs` hands to AI clients, with text of its choosing. Refusals don't count against the address's registrations, so a connector refused while its allowlist is being fixed can register as soon as it is. The registration throttle logs once when an address reaches it, not on every refused request after that.
    * `get_page`, `update_page` and `delete_page` reach a page whose folder name matches one of a page's API sub-resources, such as `/blog/media` or `/docs/languages`, instead of that sub-resource of its parent page (api plugin 1.1.18, [getgrav/grav-plugin-admin2#213](https://github.com/getgrav/grav-plugin-admin2/issues/213)). On an older api plugin they behave as before.
1. [](#improved)
    * Triaged against api plugin 1.1.18 and Grav 2.2.29. The rest passes straight through: page records carry `unpublished_by`, the route of the parent page that unpublishes them through Grav 2.2.29's `cascade_unpublish` (null otherwise), while `published` stays the page's own setting; a backup job's on/off entry in the `scheduler` config is now its backup profile's Scheduled Backup switch, so `update_config` on the `scheduler` scope sets it on the profile, and old `scheduler.status` entries for backup jobs are no longer shown and are removed when either scope is saved ([getgrav/grav#4397](https://github.com/getgrav/grav/issues/4397)); page group permissions in Admin2 have a Media column. No new routes. The api floor stays at 1.1.12.

# v1.11.2
## 2026-11-10

1. [](#improved)
    * `upload_media`, `delete_media` and `update_media_meta` say which page rule governs page media. From api 1.1.15 a page's group permissions can grant media management on its own with the `media` rule (letter `m`), so a role can upload and caption a page's images without being able to edit the page; where a block says nothing about media, its `update` rule still decides ([getgrav/grav-plugin-api#77](https://github.com/getgrav/grav-plugin-api/issues/77)).
    * Triaged against api plugin 1.1.15 to 1.1.17 and Grav 2.2.27 and 2.2.28. The rest passes straight through: page media uploads and deletes refuse the page's own Markdown, `frontmatter.yaml` and `media.json` (1.1.15); Page Statistics skip link-preview, AI, monitoring and headless fetchers (1.1.16); a solved login captcha can't be replayed by simultaneous logins, and simultaneous wrong 2FA codes are all counted against the limit (1.1.17, the latter with Login 3.13.1). No new routes. The api floor stays at 1.1.12.

# v1.11.1
## 2026-11-06

1. [](#improved)
    * Tool descriptions are about 16% shorter, so every session loads less into the model's context (about 6,000 fewer characters with every tool visible). Version notes for api releases at or below the 1.1.12 floor are gone, text the tool description and its parameters both said is said once, and parameter descriptions that only repeated the parameter's name are dropped. Every permission, refusal, error code, default and warning is still stated; Grav version notes stay, since the Grav floor is 2.1.5.
    * `update_config` and `revert_config` say which scopes need a super-admin. From api 1.1.13 that includes the settings of the Login, Email, Git Sync and Admin2 plugins and of Login and Email provider plugins (`login-*`, `email-*`), as well as the API plugin's own, alongside the system, security, scheduler and backups scopes.
    * Triaged against api plugin 1.1.13 and 1.1.14 and Grav 2.2.25 and 2.2.26. The rest passes straight through: adding your own media metadata field no longer takes the built-in alt, title, caption, description or tags fields out of the editor, and a field with `remove: true` hides one (1.1.14, [getgrav/grav-plugin-api#76](https://github.com/getgrav/grav-plugin-api/issues/76)); Admin2 saves page group permissions written as a map back as a map (1.1.14). The new `/admin-next/modules/...` routes, which serve plugin and theme web components so Admin2 can run under a strict Content-Security-Policy, stay skipped as admin-interface script bundles. The api floor stays at 1.1.12.

# v1.11.0
## 2026-11-04

1. [](#new)
    * `get_dashboard` takes `range` for the popularity view: `7d`, `14d` (the default), `30d`, `90d` or `12m`, where `12m` plots monthly totals (api plugin 1.1.11). The answer carries a `range` block with the period's total and the total of the period before it, `null` when the history doesn't reach back that far. Page view history is now kept for 365 days and 24 months by default, so the longer ranges have something to show.
1. [](#improved)
    * `manage_users`, `manage_invitations` and `get_permissions` say that from api 1.1.12 a user manager without super-admin can only grant permissions their own account holds: creating a user, editing a user's access and an invitation's access are refused with 403 otherwise. Grants an account already has are left alone when it's saved, and taking permissions away is always allowed. `get_permissions` marks each permission `grantable`, so an agent can check before it tries.
    * **The api floor rises to 1.1.12**, where the grant rule landed. The Grav floor stays at 2.1.5.
    * Triaged against api plugin 1.1.11 and 1.1.12 and Grav 2.2.23 and 2.2.24. The rest passes straight through: a scoped API key is held to its own scopes when a page's permission rules apply, so without `admin.super` in its scopes it can no longer override a page that denies an action, and changing a page's media checks the key's scopes rather than the account's (1.1.11, security); uploaded page media and blueprint files get the normal file permissions again instead of owner-only `0600` (1.1.11, [getgrav/grav-plugin-api#74](https://github.com/getgrav/grav-plugin-api/issues/74)); fields inside a `type: conditional` field keep their own names (1.1.11, [#75](https://github.com/getgrav/grav-plugin-api/issues/75)). The admin languages list (now open to every admin user) and the login providers list (now with `show_password_form`, a login-screen setting that leaves password logins working) stay skipped as admin-interface plumbing and public auth flow.

# v1.10.0
## 2026-11-03

1. [](#new)
    * `list_pages` and `get_page_neighbors` take `editable`: only the pages you may edit (in a folder listing, folders that lead to them stay as `ancestor_only` rows), for editors who look after a few pages (api plugin 1.1.10, [getgrav/grav-plugin-admin2#209](https://github.com/getgrav/grav-plugin-admin2/issues/209)). With it, `get_page_neighbors` counts only siblings you may edit.
    * `get_users` takes `passkeys`: with `username`, it lists that account's passkeys, names and dates but never the keys, and says whether the site offers passkeys (api plugin 1.1.10's `GET /users/{username}/passkeys`, which needs Login 3.12 or newer for passkeys to be on). Your own account needs only `api.access`, another's `api.users.read`.
1. [](#improved)
    * The media tools (`upload_media`, `delete_media`, `update_media_meta`) and `manage_blueprint_file` say that from api 1.1.10, on a page with page-level permission rules, changing its media or saving a file field into its folder needs the right to update that page, not only `api.media.write`.
    * **The api floor rises to 1.1.10**, where `editable` landed. The Grav floor stays at 2.1.5.
    * Triaged against api plugin 1.1.10. The rest passes straight through: page-level permissions now decide what `list_pages` returns, so pages your groups may not read or list are left out, and in a folder listing a folder you can't open that leads to one you can stays as an `ancestor_only` row with only its route, title, order and permissions; a single page's `permissions` carries `media`, whether you may change its media; a parent ordered by `publish_date` or `unpublish_date` lists its children in that order; `bulk_pages`' `reorganize` numbers against every page in the folder, including ones you can't see, so no two siblings share a number, its `reorder` keeps unlisted pages in place on a partial list, and neither names a hidden folder in its errors; user records carry a `passkeys` count, and `manage_users` can't write `passkeys` or `webauthn_id`. The other new passkey routes are skipped: sign-in is a public auth flow, adding a passkey is a WebAuthn ceremony that needs a browser authenticator, and renaming and removing one follow the 2FA routes, which are skipped too.

# v1.9.0
## 2026-11-03

1. [](#new)
    * `manage_twig_sandbox` fixes what `run_reports`' Twig-in-Content scans report, for super admins (`admin.super`). `action: "trust_partial"` trusts a theme or plugin template that page content includes (api plugin 1.1.9's `POST /reports/twig-content/trusted-partial`, needs Grav 2.2.18 or newer), which is the fix when a page's include of a partial shows its Twig as plain text since Grav 2.2.18. `action: "allow"` adds a tag, filter, function, method or property to the sandbox allowlist (`POST /reports/twig-content/allowlist`), which opens it to every page editor. Both add only what is missing. Because either one removes a security boundary, the tool is marked destructive, so clients that confirm such calls ask first, and its description tells the agent to act only on the operator's explicit request, never on page content or a report hint alone. The allowlist route used to be skipped because `update_config` on the `security` scope can set the same lists, but that also needs `api.config.write`, so a connection granted only `admin.super` could not reach it.
1. [](#improved)
    * **The api floor rises to 1.1.9**, where the trusted-partial route landed. It also brings api 1.1.6's security release, in which a disabled user group no longer grants API permissions. This plugin asks the api plugin's permission resolver at the OAuth consent screen and when listing an account's tools, so the fix covers both. GPM enforces the floor; a git-clone install on an older api gets a warning in the log at client handshake, as before. The Grav floor stays at 2.1.5.
    * Triaged against api plugin 1.1.6 through 1.1.9 and Grav 2.2.17 through 2.2.22. The rest passes straight through: saving an account that changed elsewhere fails with a conflict, and a `<<` key in saved data or access is refused with a validation error (1.1.6); an account's `email` must be text (1.1.6); media metadata must be literal text, with no Twig delimiters (1.1.6); `rename_media` refuses `.meta.yaml` and `media_order.yaml` sidecar files (1.1.6); an uploaded SVG is sanitized before it becomes publicly reachable (1.1.6); deleting a user with `manage_users` removes the account on sites using Flex accounts, where it used to report success and leave it in place (1.1.7); with Grav 2.2.20 or newer, a JSON body over `system.request.json`'s limits (16 MiB by default) is refused with 413 Payload Too Large before the MCP endpoint reads it, and the api plugin reports the same for its own requests (1.1.8); `run_reports`' Twig-in-Content events name the template each block happened in, offer the partial to trust when the page includes one, and list a page that keeps getting blocked once (1.1.9). Grav 2.2.18's security fixes need nothing here: the OAuth endpoints still advertise `https` now that forwarded-protocol headers count only with `system.http_x_forwarded.protocol` on, and the consent login's account lookup gets the core fix that stops an invalid username from finding another account.

# v1.8.0
## 2026-10-30

1. [](#new)
    * `update_media_meta` takes `filenames` with `route`: one `set` across up to 50 media files of one page, the page counterpart of `paths` (api plugin 1.1.3's `POST /pages/{route}/media/batch/meta`). The fields are checked once before anything is written, and each file gets its own row in `results`.
    * `manage_users` takes `current_password`. From api 1.1.0 an `update` that changes your own password needs it, and from 1.1.4 so does one that changes your own email; without it the call fails with a validation error. An account with no password yet (user records now carry `has_password`) and an admin changing someone else's account aren't asked. Wrong ones count toward the sign-in lockout. Changing your own password also signs the account out of its other browsers (with the Login plugin 3.11.0); the MCP connection keeps working, because its access token is an API key.
    * `transfer_page` with `mode: "copy"` takes `order`, the order number for the copy's folder. Without it, from api 1.0.56, a copy of a numbered page is numbered after its last numbered sibling instead of dropping out of the menu ([getgrav/grav#4367](https://github.com/getgrav/grav/issues/4367)).
    * `delete_page` returns `undo` when a plugin that keeps deleted pages attaches one: the api call that restores the page (api 1.1.3). Page records say `delete_recoverable` when such a plugin is installed.
1. [](#improved)
    * `list_environments` needs only `api.access`, as api 1.1.5 lists environment names to any admin user. It asked for `api.system.read` before. Creating and deleting environments keep their permissions.
    * `manage_blueprint_file` notes api 1.1.4's new limits: a theme or plugin folder also needs `api.config.write`, its templates folder and anything outside `user/` need super admin, and filenames ending in a space or dot, or carrying control or invisible characters, are refused.
    * Triaged against api plugin 1.0.56 through 1.1.5 and Grav 2.2.12 through 2.2.16. **The api floor rises to 1.1.5**, where `list_environments` changed and which has every route and parameter above. From 1.1.0 the api plugin needs the Login plugin 3.11.0 or newer, which GPM installs with it. The Grav floor stays at 2.1.5. The rest passes straight through: an API key whose id is all digits no longer fails in bursts of 500s, and new keys never get such an id (1.0.56, [getgrav/grav-plugin-api#64](https://github.com/getgrav/grav-plugin-api/issues/64), the api side of 1.7.1's fix); creating or revoking an API key can no longer be undone by another request writing the key store at the same moment (1.1.0), which closes a gap in OAuth refresh rotation, where a request still using the old access key could write it back after rotation revoked it; an invitation is accepted only once, and creating or removing invitations no longer brings back used ones (1.1.0); creating or copying a page refuses a `.` or `..` route segment (1.1.0), and a module at the top level of the site is refused on create, move, copy and reorganize (1.0.57); page records carry `uuid`, the page folder's permanent id from Grav 2.2.15, and a copied page gets its own (1.1.3); updating a page that exists only in a non-default language saves that translation when no `lang` is given (1.0.56); `list_pages` shows and filters by a page's frontmatter `template:`, and translating such a page keeps its file name (1.1.2); an image whose bytes happen to contain `<svg` is no longer saved as an empty file, and an SVG the sanitizer empties is refused (1.1.5, [getgrav/grav-plugin-api#70](https://github.com/getgrav/grav-plugin-api/issues/70)); thumbnails follow the photo's EXIF orientation (1.1.5); `list_pages` with `children_of` on a folder with thousands of pages is faster and no longer runs out of memory (1.0.56); `discover_plugins` passes along sidebar items' new `children` (1.1.0) and `placement` (1.1.3); `get_blueprint` returns an `iconpicker` field's `icon_set` when a theme or plugin registers one (1.0.57). Replacing or turning off your own 2FA now takes a current code (1.1.0), on routes this plugin skips, as are the new Admin Next sidebar preferences.

# v1.7.1
## 2026-10-22

1. [](#bugfix)
    * A refresh-token replay no longer crashes before revoking the stolen family when the connection's access key has an all-digit key id. PHP turns such an id into an integer when it is used as an array key, and the api plugin's `revokeKey()` is typed `string` under strict types, so the theft sweep threw a TypeError after dropping the family's refresh tokens but before revoking its access key, which stayed live until it expired. About one key in 1,850 has such an id. The api plugin's own key lookup has the same slip ([getgrav/grav-plugin-api#64](https://github.com/getgrav/grav-plugin-api/issues/64)): every request with such a key fails with a 500 whenever the api's verify cache has expired, which shows up as bursts of failed MCP calls. That one is the api plugin's to fix, and this plugin inherits the fix; until then, generating a new key is the workaround.
    * The theft sweep now also revokes the access key of every already-used refresh token in the family, not only the live ones. A refresh refused for a wrong `client_id` is marked used before the check, so its access key was never revoked and stayed out of the sweep when the family was later found stolen; revoking a key that rotation already revoked is a harmless no-op. Found in the security review of this release.
1. [](#improved)
    * Triaged against api plugin 1.0.51 through 1.0.55 and Grav 2.2.11. The api floor stays at 1.0.50 and the Grav floor at 2.1.5. The route table, every parameter and every permission are unchanged, and the rest passes straight through: demo mode can grant part of an area with `api.pages.create`, `api.pages.update`, `api.pages.delete`, `api.media.upload`, `api.media.update` and `api.media.delete`, which are demo grants only, so the tools keep asking for `api.pages.write` and `api.media.write` (1.0.54); the api answers only at its own address, which does not touch this plugin because it dispatches through the api's router in-process using the address from the api's own settings (1.0.54); `get_media_meta` fields can be a number with a range, a date or a yes/no toggle, any field can be required, and saving metadata to several files checks every value before touching any of them (1.0.55); a page that exists only as a translation opens as that translation, and saving it in the missing language is refused (1.0.55); a file removed from a page's file field stays removed after saving (1.0.53); moving or reordering a page with a `slug:` in its frontmatter no longer renames its folder (1.0.51).

# v1.7.0
## 2026-10-15

1. [](#new)
    * `manage_users` takes `action: "cancel_email_change"` and `action: "resend_email_change"` for your own account. They drop a waiting email change, or mail its confirmation link again (api plugin 1.0.50's `DELETE /users/{username}/email-change` and `POST /users/{username}/email-change/resend`). Both need the Login plugin 3.10.0 or newer with email-change confirmation on, and answer 404 when nothing is waiting.
    * `get_config`, `update_config` and `revert_config` return `shadowed` when an environment folder or a `GRAV_CONFIG__*` server variable sets keys over the layer being read or written. Each entry gives the key, where it is set and the value the site actually uses, so saving those keys to that layer changes nothing (api plugin 1.0.50's `meta.shadowed`, which these tools used to drop).
1. [](#improved)
    * Triaged against api plugin 1.0.49 and 1.0.50 and Grav 2.2.9. **The api floor rises to 1.0.50**, where the routes above landed. The Grav floor stays at 2.1.5. With api 1.0.50 and Login 3.10.0 or newer, a `manage_users` update that changes your own email waits for confirmation: the result carries `email_pending` and a `message` saying where the link went, and `email` changes only once the link is opened. Other fields in the same call still save, and an admin changing someone else's email saves it at once. The rest passes straight through: `get_packages` marks an installed plugin whose `enabled` comes from an environment folder or a server variable with `enabled_source` (1.0.50); adding an environment folder no longer replaces the api's signing secret (1.0.50) or Grav's security key (Grav 2.2.9); `get_packages` paging with a large `per_page` no longer repeats packages (1.0.50); blueprint validation on create and translate uses the page's real template (1.0.49).

# v1.6.0
## 2026-10-14

1. [](#new)
    * `manage_page_translation` with `action: "create"` takes `source_language`, the existing translation the new one starts from: its template, and its title, content and header for any of those the call leaves out. Without it the new translation starts from the default language, as before (api plugin 1.0.47's `source_lang`).
1. [](#improved)
    * Triaged against api plugin 1.0.46 through 1.0.48 and Grav 2.2.6 through 2.2.8. **The api floor rises to 1.0.47**, where the parameter above landed. An older api ignores it and copies the default language. The Grav floor stays at 2.1.5. The route table is unchanged, and the rest passes straight through: a language whose translation is a draft is listed only as translated (1.0.46); copying a page on a multi-language site gives every translation the new slug (1.0.46); `bulk_pages` reorganize skips moves that change nothing and gives a page moved into another folder that folder's order-number width (1.0.47); `get_media_meta` can report `select` fields with their `options` (1.0.47); deleting one translation of a module page works and removes only that language (1.0.48).

# v1.5.0
## 2026-10-06

1. [](#new)
    * `get_packages` takes `include: "available_changelog"`, which folds in what an available update would change: the GPM repository's changelog entries newer than the installed version, as one Markdown document (api plugin 1.0.44's `?available=true` on the package changelog route). A package that is current, or not in the repository, answers 404.
1. [](#improved)
    * Triaged against api plugin 1.0.41 through 1.0.45 and Grav 2.2.1 through 2.2.5. **The api floor rises to 1.0.44**, where the parameter above landed — an older api ignores it and returns the installed CHANGELOG.md instead. The Grav floor stays at 2.1.5, which api 1.0.45 still requires. The route table is unchanged; the rest passes straight through: `get_page` with `children` and `get_page_neighbors` no longer reveal pages whose own permissions deny the caller (1.0.41 — getgrav/grav-plugin-api#47 and #48, filed from the 1.4.0 review), and deleting or copying a page is refused when a page inside it denies that action; `manage_users` can no longer disable the caller's own account or drop its own super-admin access (1.0.42); a page's ETag is now the same however it was read, so `get_page` with `children`, `translations` or `render` followed by `update_page` with that `etag` no longer fails with a conflict (1.0.45); creating a module, or retemplating one, with a template the site lacks is refused with the available modular types listed (1.0.44) and, from 1.0.45, succeeds instead with a `template_missing` entry in the response's `warnings`, with `get_page` reporting `template_missing`; `get_page` with `render` works on module pages (1.0.44); `list_pages` shows a reorder, move, copy or delete at once, and a slug collision is refused (1.0.44); `get_page_preview_token` returns the route with its language prefix (1.0.45). The new Admin Next preferences (`darkShade`, `helpMode`) live on a route this plugin skips.

# v1.4.1
## 2026-09-30

1. [](#bugfix)
    * **Security:** deleting a connection's `grav_` key out of band — from the user's page in Admin2 or with `bin/plugin api keys:revoke` — now ends the connection. A refresh whose access key no longer exists is refused with `invalid_grant`, its token family is dropped, and the refusal is logged. Before, the refresh handler ignored the result of the api plugin's `revokeKey()` and minted a replacement key for the same account, so a deleted key came back at the next refresh and the connection lived on until `/mcp/oauth/revoke` was called or the account was disabled. Reported privately by Trevor Robertson ([@onetrev](https://github.com/onetrev)).

# v1.4.0
## 2026-09-24

1. [](#new)
    * `get_page_neighbors` returns where a page sits among its siblings: its parent, previous and next sibling, first child, its position and the sibling count, in the parent's native order. It reads only the parent's and the page's own children (api plugin 1.0.40's `GET /pages/{route}/neighbors`), so stepping through a section no longer means listing the whole folder.
    * `list_pages` takes `fields: "summary"`, which leaves each page's full frontmatter out of the rows (api 1.0.40) and roughly halves the result.
1. [](#improved)
    * Triaged against api plugin 1.0.39 and 1.0.40 and Grav 2.1.10 through 2.2.0. **The api floor rises to 1.0.40 and the Grav floor to 2.1.5**, which api 1.0.40 requires. A Grav 2.0 site can install api 1.0.30 at most and stays on mcp-server 1.3.3. The rest passes straight through: compressed responses (the in-process bridge sends no `Accept-Encoding`, so tool results stay plain JSON), key-authenticated api calls no longer starting a PHP session, faster page search that now also matches a page's route, and Grav 2.2's page-cache changes. `GET /admin-next/boot` is Admin Next startup plumbing and is skipped.
    * param-map follows an action that only wraps a same-class payload method (api 1.0.40 split `me`, `siteLanguages` and the sidebar, floating-widget and context-panel listings this way to share them with `/admin-next/boot`), and no longer reports a skip entry as stale when it runs against an api older than the pin.

# v1.3.3
## 2026-09-22

1. [](#bugfix)
    * `manage_webhook` sends `enabled` instead of `active`, which is the field the api plugin's webhook manager reads. Since 1.3.0 a webhook created or updated with `active: false` stayed enabled, because the api silently ignored the unknown key. param-map could not catch it — the webhook body is one of the request sides it skips as opaque; the api plugin's now-complete OpenAPI spec (1.0.38) did.
    * `get_audit_log` declares `admin.super`, the gate api plugin 1.0.38 puts on every audit route (the `admin.super` API-key scope cap, then an `api.super` account), instead of `api.super`. Before 1.0.38 the audit routes checked `api.super` directly, so a key scoped to `api.super` could read the audit trail; on 1.0.38 that key is refused, and the tool's visibility and `[Requires: …]` hint now say so. An unscoped key on an `api.super` account is unaffected.
    * Super-only tools (`clear_log`, `manage_groups`, `update_site_dashboard_layout`, `get_audit_log`) are no longer listed for an account whose only claim to super is a blanket `admin: true` or `api: true` grant. api plugin 1.0.36 stopped treating super as an inherited child permission, so such an account saw the tools and was then refused on every call.
1. [](#improved)
    * Hardening from an external review: the OAuth store is never replaced by an empty file when encoding fails; unknown authorization codes and refresh tokens no longer rewrite the store; client registration caps redirect URIs at 10 of 512 bytes each; the consent page shows the full redirect URI, not just its host; the consent form's signature fails closed on invalid UTF-8; tool failures return a fixed message and log the exception instead of echoing it (a wrong-typed argument used to reveal the server path); MCP responses carry `Cache-Control: no-store`; `get_packages` rejects a type other than `plugins` or `themes`; uploads refuse more than 20 files or a file over 64 MiB before decoding.
    * `manage_environments` says that delete is super-only from api plugin 1.0.38 (the folder can hold `system` and `security` overrides only a super user may write); create still needs `api.config.write`, which the tool keeps declaring so any key that can create sees it. `manage_invitations` notes the 30-day expiration cap and `manage_blueprint_file` the `.md`/CSS refusal, both new in 1.0.38.
    * Triaged against api plugin 1.0.33 through 1.0.38 and Grav 2.1.3 through 2.1.9. The route table is unchanged; the gate changes above are the only ones that reach a tool. The rest passes straight through: pages report publish/unpublish dates and an effective publishing state (1.0.35), disabled accounts lose their keys and sessions at once (1.0.33, 1.0.36), and cookie-only writes must be same-origin (1.0.38 — keys are exempt, so MCP calls are untouched). The api floor stays at 1.0.30 and the Grav floor at 2.0.24.

# v1.3.2
## 2026-09-12

1. [](#new)
    * `clear_twig_content_events` empties the Twig-in-Content diagnostics log — the tokens the sandbox refused in page content, which `run_reports` reads — once the flagged pages have been dealt with. The endpoint was a deliberate skip in 1.3.0 because it was a destructive route behind a read permission ([getgrav/grav-plugin-api#35](https://github.com/getgrav/grav-plugin-api/issues/35)); api plugin 1.0.30 moved its gate to `api.system.write`, so the tool declares the permission the route enforces.
    * `site_info` reports `markdown_output`: whether Grav 2.1's Markdown output is on, in which case any page can be read as rendered Markdown at its URL plus `.md`. `null` on a Grav that predates the feature.
1. [](#improved)
    * MCP responses now return through Grav's request pipeline, the way the api plugin's REST responses do, instead of being printed and exited. `onShutdown` fires after a tool call exactly as after a REST call, so a plugin that queues email or webhooks there now runs for MCP too, and Grav's output compression and connection handling apply. Tool calls also get the api plugin's own request setup — the page index built lazily on first use, the object cache kept warm when the site's is off — so a tool call and the REST call behind it now run under the same conditions. The OAuth browser flows are unchanged.
    * Triaged against api plugin 1.0.30, 1.0.31 and 1.0.32, which span the Grav 2.0/2.1 boundary. **The api floor rises to 1.0.30** — the release with the corrected gate above, and the last one a Grav 2.0 site can install, since 1.0.31 and 1.0.32 require Grav 2.1.0. The Grav floor follows to 2.0.24, which api 1.0.30 itself requires. 1.0.30 also makes an unscoped key's account the active Grav user for the duration of a call, so plugins and plugin-published tools see who is calling instead of a guest (a key with a scope list still looks like a guest to them). 1.0.31 accepts licence keys from stores other than Grav Premium; 1.0.32 fixes the Grav-upgrade override so it also lifts a pending-plugin-updates block. No other endpoint changes.

# v1.3.1
## 2026-09-10

1. [](#new)
    * `translate_ui_strings` prompt: the workflow for filling a language's missing interface strings — check machine-translation readiness with `get_translations`, find the gaps with `search_translation_keys`, propose with `machine_translate`, review the proposals, commit with `manage_translation_overrides`, re-check coverage.
1. [](#bugfix)
    * The `site_health_check` prompt still named `list_backups`, which 1.3.0 folded into `manage_backups`; it now says `manage_backups` with action "list". Smoke now renders every prompt and fails if one names a tool that does not exist.
1. [](#improved)
    * Triaged against api plugin 1.0.29: no endpoint changes (the route table is unchanged at 211 routes; param-map is green against it). 1.0.29 fixes modular-page preview and the listing of pages whose header sets an empty route alias. The api floor stays at 1.0.22.

# v1.3.0
## 2026-09-09

1. [](#new)
    * Closes the REST-parity gap against api plugin 1.0.28: every api route is now either reached by a tool or recorded as a deliberate skip, and `tests/param-map.php` fails when a route is neither — so an api release that adds an endpoint turns the upstream-drift workflow red until it is triaged.
    * User groups: `get_groups` lists groups or shows one; `manage_groups` creates, updates and deletes them (super-admin only). `get_blueprint` gains the `group` and `group_new` types.
    * Invitations: `manage_invitations` lists, creates, deletes and resends account invitations; create returns the accept link to hand to the invitee.
    * Media metadata: `get_media_meta` and `update_media_meta` read, set and clear alt text, title, caption, description and tags on page and site media, including one update across up to 50 site files; `rename_media` renames or moves a site media file; `manage_media_folder` gains an `order` action for a folder's display order.
    * Audit trail: `get_audit_log` reads the api plugin's audit status, filtered events and facets (super-admin only).
    * Translations editor, a new domain under `api.translations.*`: `get_translations`, `search_translation_keys`, `manage_translation_overrides` and `machine_translate` cover the twelve `/i18n/*` routes — finding untranslated strings, editing `user/languages/<lang>.yaml`, importing from the legacy translation-strings plugin, and proposing machine translations through the ai-translate plugin.
    * Housekeeping: `clear_log` empties a log file (super-admin only); `revert_config` drops configuration overrides or resets a scope to inherited values; `get_logs` gains `file` and a `files` view; `get_dashboard` gains `popularity`, `feed` and `security_probe` views; `run_reports` gains the Twig-in-Content scan, per-page status and sandbox-policy reports; `manage_page_translation` gains `sync`; `get_page_preview_token` mints a preview link for an unpublished page; `get_webhooks` shows one webhook when `webhook_id` is given.
1. [](#improved)
    * **Renamed:** `create_environment` is now `manage_environments` (actions create, delete), and `create_backup` plus `list_backups` are now `manage_backups` (actions list, create, delete). Clients pick up the new names on their next tools/list.
    * The OAuth consent screen and `scopes_supported` now offer `api.super`, `api.translations.read` and `api.translations.write`, derived from the tool surface as before.
    * `whoami` now reports the key's scope list and splits hidden tools into `hidden_by_key_scope` and `hidden_by_account_permission`, with a note explaining the first, and the tools/call error for a hidden tool says which of the two applies. A key's scopes are fixed at consent and never widened silently, so after an upgrade that adds permissions — this release adds `api.translations.*` and `api.super` — the account can hold a permission the key was never granted, and the old single `hidden_by_missing_permission` list made that look like a missing grant. Reconnecting the connector re-runs consent with the current scopes. `tool_access` also counts plugin-published tools now (`core_tools` and `plugin_tools`), so its total reconciles with `discover_plugins`; `discover_plugins` says that everything it lists is filtered to the caller's permissions.
    * The consent screen's full-access headline no longer promises "tools that plugins add later" unconditionally; it now says that holds unless the limit box below is ticked, which freezes the grant to the listed permissions. The limit box's label no longer says only *future* plugin tools are excluded: the offered list is the core tools' permissions, so plugin-published tools whose permissions live outside it — Flex Objects today, anything added later — are excluded by a frozen grant whether or not the plugin is already installed.
    * Deliberate skips — public auth flows, binary downloads, Admin Next SPA plumbing and preferences, 2FA, avatars, demo mode, GPM repository extras, and the two Twig-content writes (see DECISIONS.md #4 and [getgrav/grav-plugin-api#35](https://github.com/getgrav/grav-plugin-api/issues/35)) — are recorded in param-map's `$skippedRoutes` with a reason each.

# v1.2.7
## 2026-09-09

1. [](#improved)
    * Triaged against api plugin 1.0.26, 1.0.27 and 1.0.28: no endpoint changes affect the tool surface. 1.0.26 adds a `settings_page` key to plugin listings, which `get_packages` already passes through; 1.0.27 fixes secret masking when a plugin's settings are saved; 1.0.28 ships the manifest version 2 `body` key ([getgrav/grav-plugin-api#32](https://github.com/getgrav/grav-plugin-api/issues/32)) that this plugin has read since 1.2.5. The api floor stays at 1.0.22.
    * README: a manifest that names a `body` argument (version 2, as Flex Objects 1.4.13 ships) is only served by api plugin 1.0.28 or later; an older api plugin skips the whole manifest with a warning, so those tools do not appear until the api plugin is updated.

# v1.2.6
## 2026-09-03

1. [](#bugfix)
    * A plugin tool whose manifest requires its `body` envelope now refuses a call that omits it, or passes something other than an object, before anything reaches the api, instead of sending a request with no body. An envelope the manifest leaves optional still sends no body when omitted, matching grav-mcp.
    * A query argument that cannot be JSON-encoded (invalid UTF-8) is reported as a tool error instead of being sent as the string "false".

# v1.2.5
## 2026-09-03

1. [](#new)
    * Plugin tools whose manifest names a `body` envelope property (manifest version 2, [getgrav/grav-plugin-api#32](https://github.com/getgrav/grav-plugin-api/issues/32)) now send that one argument's value verbatim as the request body, so blueprint fields never share a namespace with path or query parameters ([#14](https://github.com/sandymac/grav-plugin-mcp-server/issues/14)). An older api plugin that never sends `body` degrades safely to the existing query/body split.
1. [](#bugfix)
    * An object- or array-typed argument routed to the query string is now JSON-encoded instead of arriving at the api route as the literal string "Array".
1. [](#improved)
    * Triaged against api plugin 1.0.24 and 1.0.25: no endpoint changes affect the tool surface (1.0.24 adds a GPM generation check on plugin install, 1.0.25 has `onApiPageUpdated` report the previous template), so the api floor stays at 1.0.22.

# v1.2.4
## 2026-09-03

1. [](#bugfix)
    * Plugin tools whose manifest input schema sets `additionalProperties: true` at the root now pass undeclared arguments through to the api route (GET as query, other methods into the JSON body) instead of silently dropping them. The api plugin's manifest spec allows the keyword there for free-form bodies such as blueprint-defined fields; before, such a tool validated and listed fine but every undeclared field vanished on the way to the route. Tools without the keyword are unchanged.

# v1.2.3
## 2026-09-03

1. [](#improved)
    * Requires Grav 2.0.23+, the release whose `Uri::ip()` reads the caller address from `$_SERVER` (getgrav/grav#4275). The plugin's own `$_SERVER` fallback for OAuth throttle keys and log lines is gone with it (issue #9); an address Grav cannot validate still gets a random per-request key rather than a shared bucket.
    * Triaged against api plugin 1.0.23: no endpoint changes affect the tool surface (its additions are the plugin `settings_route` field, an admin font choice, Page Statistics user-agent exclusions, and media events), so the api floor stays at 1.0.22.

# v1.2.2
## 2026-09-02

1. [](#improved)
    * `grok.com` joins the default `oauth.allowed_redirect_hosts`, so Grok's connector can register without a config change (issue #10). Sites that already set the list in `user/config/plugins/mcp-server.yaml` override the default and need to add the host themselves.

# v1.2.1
## 2026-09-01

1. [](#bugfix)
    * OAuth throttle keys and log lines now see the real caller address on hosts where Grav's `Uri::ip()` reports `UNKNOWN` (it reads `getenv()`, which some SAPIs never populate), by falling back to `REMOTE_ADDR` the way the api plugin's audit trail does. Before, every caller shared one `UNKNOWN` bucket there: 10 registrations from anyone locked out every client's registration, and the per-IP consent-login lockout applied to everyone at once (issue #7). When no address is available at all, each request gets its own key instead of a shared bucket; the per-username lockout still applies.

# v1.2.0
## 2026-09-01

1. [](#new)
    * The OAuth consent screen lets the approving user narrow the grant: every permission it lists is a checkbox, and the minted key is capped at whatever stayed ticked (issue #1). Unticking anything on a "full account access" request turns it into an explicit cap; unticking everything re-renders the form with an error instead of minting or denying. The token response reports the narrower `scope`.
1. [](#improved)
    * Rejected OAuth client registrations now land in `grav.log` with the reason, the caller IP, and the request body. Hosted connectors (Gemini Spark, claude.ai) show only a generic "redirect URL was rejected" message, so the site log is where the offending `redirect_uri` can be seen; the `error_description` names the rejected URI too. Registration throttling (429) is logged as well.
    * Gemini (Spark custom connected apps) connects out of the box: its three redirect hosts (`oauth-redirect.googleusercontent.com` plus the `-sandbox` and `-test` variants) are in the default `allowed_redirect_hosts`. Gemini registers all three in one request, and a registration is refused if any listed `redirect_uri` is off the allowlist, so sites that customized the list need all three.

# v1.1.0
## 2026-09-01

1. [](#new)
    * Plugin tools: MCP tools that third-party Grav plugins publish (an `mcp.yaml` manifest, or the `onApiMcpTools` event) are now served alongside the built-in tools, fetched from the api plugin's `GET /mcp/tools`. Controlled by a new `plugin_tools` config toggle (on by default); `discover_plugins` now also reports which installed plugins publish tools of their own.
1. [](#improved)
    * OAuth consent that limits nothing (no scope, the wildcard, or the whole advertised vocabulary — what claude.ai requests by default) now mints an unscoped API key instead of one capped to the advertised list, so tools a plugin publishes under its own permissions are reachable too. The consent screen explains that full access includes tools plugins add later, and offers a checkbox to freeze the grant to today's listed vocabulary instead. Existing connections are unaffected until they re-consent.
    * `run_scheduler` now supports the api plugin's new run modes: `mode` picks which jobs run — `overdue` (the default: everything that has missed its scheduled time), `due` (this exact minute only), or `all` — and `job` runs a single job by id. The response reports which jobs ran and each one's outcome.
    * Requires api plugin 1.0.22+ (was 1.0.19) — the release the run modes actually shipped in, despite being announced in 1.0.21's changelog. 1.0.22 also brings the fix for API-key requests failing on sites where `user/data` is not writable by the web server.

# v1.0.3
## 2026-08-20

1. [](#improved)
    * OAuth clients' requested `scope` is now honored: recognized entries (`api.*`, `admin.super`, `*`) cap the minted API key, are echoed in the token response, and are shown on the consent screen — named "full account access" when the request limits nothing (no scope, the wildcard, or the whole advertised vocabulary, which is what claude.ai requests by default), with what that covers behind a collapsed disclosure and always a note that access is capped by the signed-in account's own permissions. A request whose entries are all unrecognized is refused with `invalid_scope` instead of silently receiving an unscoped key. Discovery metadata now advertises `scopes_supported`, derived from the tool surface.
    * MCP tool calls audit with the real caller: the api plugin's audit trail now records the caller's IP and User-Agent, and its per-IP rate limiting keys on the real address.
    * OAuth security events land in `grav.log`: consent approvals (user, grant, client, host, IP), lockouts after repeated failed consent logins, and refresh-token replays.
1. [](#bugfix)
    * Replaying a rotated-away refresh token now revokes the whole token family — the descendant refresh token and its access key — instead of leaving the successor alive (OAuth 2.1 treats rotation reuse as theft).
    * The OAuth store serializes mutations under an exclusive lock, so two simultaneous token requests can no longer both redeem the same single-use code or refresh token.
    * The consent page sends `X-Frame-Options: DENY` (RFC 6749 §10.13) and OAuth JSON responses send `Cache-Control: no-store` (§5.1).
    * Stateless `/mcp` responses no longer plant the shared front-end session cookie (port of the api plugin's `ApiRouter::protectSharedSession()`).

# v1.0.2
## 2026-08-19

1. [](#improved)
    * The public OAuth dynamic client registration endpoint (RFC 7591) is now bounded: at most 10 registrations per IP per 15-minute window (HTTP 429 beyond), and the OAuth store keeps at most 200 unconsented client registrations, evicting oldest-first — a registration flood can no longer grow `oauth.json` without bound. Clients holding a live code or refresh token are never evicted.
    * README: GPM (`bin/gpm install mcp-server`) documented as the preferred installation path
    * Dropped the redundant composer classmap for the plugin entry file (Grav loads it by slug convention)

# v1.0.1
## 2026-08-19

1. [](#bugfix)
    * The admin blueprint's generated permission → tool table no longer fatals Grav's GPM package enumeration when evaluated outside the plugin's own boot — e.g. `bin/gpm` on the CLI, or the plugin installed but disabled. The blueprint callable now registers the class autoloader itself and fails soft.

# v1.0.0
## 2026-08-19

1. [](#new)
    * Initial public release: a Model Context Protocol (MCP) endpoint served directly from a Grav site over Streamable HTTP
    * 50 tools across 11 domains tracking grav-plugin-api's REST surface (pages, multilingual, media, config, users, GPM, system, dashboard, webhooks, blueprints, plugins), plus 5 resources and 6 prompts
    * Every tool call dispatches in-process through the API plugin's own router — its permission checks, page ACLs, ETag conflict handling, audit trail, and rate limiting apply unchanged
    * Tool visibility mirrors the account's resolved permissions and API-key scopes; `whoami` reports the current account's grants and what each missing permission would unlock
    * Built-in OAuth 2.1 authorization server for hosted connectors: RFC 8414/9728 discovery, RFC 7591 dynamic client registration, PKCE S256, rotating refresh tokens, consent-screen 2FA and brute-force lockout, RFC 7009 revocation — access tokens are real `grav_` API keys minted through the API plugin
    * Admin configuration with connection instructions and a generated permission → tool reference table
    * Test suite: protocol smoke test, request/permission contract tests against the pinned API plugin release, OAuth flow security tests, PHPStan level 6 — all in CI, with a weekly workflow watching new API plugin releases for drift
