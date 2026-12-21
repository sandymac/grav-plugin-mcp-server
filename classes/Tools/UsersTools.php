<?php

declare(strict_types=1);

namespace Grav\Plugin\McpServer\Tools;

use Grav\Plugin\McpServer\ApiBridge;

/**
 * Users domain: tools over grav-plugin-api's /users endpoints (account CRUD
 * plus per-user API key lifecycle).
 */
final class UsersTools
{
    /** @return array<string, array{descriptor: array, permission: ?string, handler: callable}> */
    public static function tools(): array
    {
        return [
            'get_users' => [
                'permission' => 'api.users.read',
                'descriptor' => [
                    'name' => 'get_users',
                    'title' => 'Get Users',
                    'description' => 'List user accounts, or get one user\'s full details (including access permissions and groups) when "username" is given. With "username" and "passkeys": true, list that account\'s passkeys instead (names and dates, never the keys; "enabled" says whether the site offers passkeys, and on your own account "proof" says what changing them in Admin takes). Your own account needs only api.access. [Requires: api.users.read]',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'username' => ['type' => 'string', 'description' => 'Username to look up; omit to list users'],
                            'passkeys' => ['type' => 'boolean', 'description' => 'With username: list the account\'s passkeys instead of its details'],
                            'search' => ['type' => 'string', 'description' => 'Matches username, email, or name'],
                            'page' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Default 1'],
                            'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Default 50'],
                        ],
                        'additionalProperties' => false,
                    ],
                    'annotations' => ['readOnlyHint' => true],
                ],
                'handler' => static function (ApiBridge $api, array $args): array {
                    if (($args['username'] ?? '') !== '') {
                        if (($args['passkeys'] ?? false) === true) {
                            return ApiBridge::fromResponse(
                                $api->request('GET', '/users/' . self::username($args) . '/passkeys')
                            );
                        }

                        return ApiBridge::fromResponse(
                            $api->request('GET', '/users/' . self::username($args)),
                            true
                        );
                    }

                    return ApiBridge::fromResponse($api->request('GET', '/users', [
                        'search' => $args['search'] ?? null,
                        'page' => $args['page'] ?? 1,
                        'per_page' => $args['per_page'] ?? 50,
                    ]));
                },
            ],

            'manage_users' => [
                'permission' => 'api.users.write',
                'descriptor' => [
                    'name' => 'manage_users',
                    'title' => 'Manage Users',
                    'description' => 'Create, update, or delete a user account. "create" needs email; password is optional, and an account created without one can\'t sign in until its owner chooses one (send them "send_password_link"). "update" changes only the fields you send. Changing your OWN password or email needs current_password unless the account has no password yet (has_password false); a wrong one counts toward the sign-in lockout (429). When the Login plugin confirms email changes, your own new email is held as "email_pending" until the link mailed to it is used. "cancel_email_change" drops that pending change; "resend_email_change" mails the link again (your own account only). "send_password_link" emails the account a link to choose a password: a password reset (valid 24 hours, the old password works until then) if it has one, otherwise an invitation (valid as long as an invitation). It also needs api.users.read and the Email plugin configured (404 otherwise), and shares the Login plugin\'s reset limit. You cannot delete your own account. Unless you are super-admin, access may only grant permissions your own account holds (403 names the permission); on update, grants the account already has are left alone, and removing permissions is always allowed. get_permissions marks which ones you can grant. [Requires: api.users.write]',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'action' => ['type' => 'string', 'enum' => ['create', 'update', 'delete', 'cancel_email_change', 'resend_email_change', 'send_password_link']],
                            'username' => ['type' => 'string', 'description' => 'Username to create (alphanumeric, no spaces), update, or delete'],
                            'password' => ['type' => 'string', 'description' => 'Password for "create" (optional), new password for "update"'],
                            'current_password' => ['type' => 'string', 'description' => 'Your current password, when an "update" changes your own password or email. Not needed when changing someone else\'s'],
                            'email' => ['type' => 'string', 'format' => 'email', 'description' => 'Email address (required for "create")'],
                            'fullname' => ['type' => 'string'],
                            'title' => ['type' => 'string'],
                            'state' => ['type' => 'string', 'enum' => ['enabled', 'disabled']],
                            'access' => ['type' => 'object', 'additionalProperties' => true, 'description' => 'Permission access map'],
                            'etag' => ['type' => 'string', 'description' => 'For conflict detection on update'],
                        ],
                        'required' => ['action', 'username'],
                        'additionalProperties' => false,
                    ],
                    'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true],
                ],
                'handler' => static function (ApiBridge $api, array $args): array {
                    if (($args['username'] ?? '') === '') {
                        return ApiBridge::toolError('username is required for every manage_users action');
                    }

                    return match ($args['action'] ?? null) {
                        'create' => ApiBridge::fromResponse($api->request(
                            'POST',
                            '/users',
                            [],
                            ApiBridge::pick($args, ['username', 'password', 'email', 'fullname', 'title', 'state', 'access'])
                        )),
                        // withEtag deliberately false — the update action doesn't round-trip ETags.
                        'update' => ApiBridge::fromResponse($api->request(
                            'PATCH',
                            '/users/' . self::username($args),
                            [],
                            ApiBridge::pick($args, ['email', 'fullname', 'title', 'state', 'password', 'current_password', 'access']),
                            isset($args['etag']) ? ['If-Match' => (string) $args['etag']] : []
                        ), transform: self::withMetaMessage(...)),
                        'delete' => ApiBridge::fromResponse(
                            $api->request('DELETE', '/users/' . self::username($args)),
                            successMessage: sprintf('User "%s" deleted.', $args['username'])
                        ),
                        'cancel_email_change' => ApiBridge::fromResponse(
                            $api->request('DELETE', '/users/' . self::username($args) . '/email-change')
                        ),
                        'resend_email_change' => ApiBridge::fromResponse(
                            $api->request('POST', '/users/' . self::username($args) . '/email-change/resend'),
                            transform: self::withMetaMessage(...)
                        ),
                        'send_password_link' => self::rowActionResult($api->request(
                            'POST',
                            '/users/' . self::username($args) . '/row-action',
                            [],
                            // Either built-in id sends whichever email fits the account.
                            ['id' => 'api-password-reset']
                        )),
                        default => ApiBridge::toolError('Invalid action. Must be one of: create, update, delete, cancel_email_change, resend_email_change, send_password_link'),
                    };
                },
            ],

            'manage_api_keys' => [
                'permission' => 'api.users.write',
                'descriptor' => [
                    'name' => 'manage_api_keys',
                    'title' => 'Manage API Keys',
                    'description' => 'List, create, or revoke API keys for a user. For "create": returns the key value once — save it immediately. For "revoke": provide the key_id. [Requires: api.users.write]',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'username' => ['type' => 'string', 'description' => 'Username whose API keys to manage'],
                            'action' => ['type' => 'string', 'enum' => ['list', 'create', 'revoke']],
                            'name' => ['type' => 'string', 'description' => 'Name for new key (required for "create")'],
                            'expiry_days' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Days until expiry (for "create")'],
                            'key_id' => ['type' => 'string', 'description' => 'Key ID to revoke (required for "revoke")'],
                        ],
                        'required' => ['username', 'action'],
                        'additionalProperties' => false,
                    ],
                    'annotations' => ['readOnlyHint' => false],
                ],
                'handler' => static function (ApiBridge $api, array $args): array {
                    $username = self::username($args);
                    $action = $args['action'] ?? null;

                    if ($action === 'list') {
                        return ApiBridge::fromResponse($api->request('GET', "/users/{$username}/api-keys"));
                    }

                    if ($action === 'create') {
                        $body = ['name' => $args['name'] ?? 'MCP-generated key'];
                        if (isset($args['expiry_days'])) {
                            $body['expiry_days'] = $args['expiry_days'];
                        }

                        return ApiBridge::fromResponse(
                            $api->request('POST', "/users/{$username}/api-keys", [], $body),
                            false,
                            static fn(array $data): array => $data + ['_warning' => 'This API key is shown only once. Save it now.']
                        );
                    }

                    if ($action === 'revoke') {
                        if (!isset($args['key_id'])) {
                            // Plain (non-isError) result, like manage_webhook's arg validation.
                            return ApiBridge::toolError('key_id is required for revoke action');
                        }

                        $keyId = (string) $args['key_id'];

                        return ApiBridge::fromResponse(
                            $api->request('DELETE', "/users/{$username}/api-keys/" . rawurlencode($keyId)),
                            successMessage: sprintf('API key "%s" revoked.', $keyId)
                        );
                    }

                    return ApiBridge::toolError('Invalid action: must be one of list, create, revoke.');
                },
            ],
            'get_groups' => [
                'permission' => 'api.users.read',
                'descriptor' => [
                    'name' => 'get_groups',
                    'title' => 'Get Groups',
                    'description' => 'List permission groups, or get one group\'s full details (including its access permission map) when "name" is given. [Requires: api.users.read]',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => ['type' => 'string', 'description' => 'Group name to look up; omit to list groups'],
                            'search' => ['type' => 'string', 'description' => 'Matches group name'],
                            'page' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Default 1'],
                            'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Default 50'],
                        ],
                        'additionalProperties' => false,
                    ],
                    'annotations' => ['readOnlyHint' => true],
                ],
                'handler' => static function (ApiBridge $api, array $args): array {
                    if (($args['name'] ?? '') !== '') {
                        return ApiBridge::fromResponse(
                            $api->request('GET', '/groups/' . rawurlencode((string) $args['name'])),
                            true
                        );
                    }

                    return ApiBridge::fromResponse($api->request('GET', '/groups', [
                        'search' => $args['search'] ?? null,
                        'page' => $args['page'] ?? 1,
                        'per_page' => $args['per_page'] ?? 50,
                    ]));
                },
            ],

            'manage_groups' => [
                // requireSuper() in the api controller = the 'admin.super' scope cap,
                // so scoped keys without that scope no longer see a tool they can't call.
                'permission' => 'admin.super',
                'descriptor' => [
                    'name' => 'manage_groups',
                    'title' => 'Manage Groups',
                    'description' => 'Create, update, or delete a permission group. "access" is stored verbatim and is REPLACED WHOLESALE on update, so send the complete map — review it carefully, since a group can grant api.super. A group cannot be renamed. Deleting a group does not check whether any account still references it. [Requires: admin.super]',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'action' => ['type' => 'string', 'enum' => ['create', 'update', 'delete']],
                            'name' => ['type' => 'string', 'pattern' => '^[a-zA-Z0-9_-]{1,200}$', 'description' => 'Group name to create, update, or delete (cannot be changed once created)'],
                            'readable_name' => ['type' => 'string', 'description' => 'Human-readable display name'],
                            'description' => ['type' => 'string', 'description' => 'Group description'],
                            'icon' => ['type' => 'string', 'description' => 'Icon identifier'],
                            'enabled' => ['type' => 'boolean', 'description' => 'Whether the group is enabled (default: true on create)'],
                            'access' => ['type' => 'object', 'additionalProperties' => true, 'description' => 'Full permission access map, e.g. {"api":{"pages":{"read":true}}} — on update this replaces the existing map wholesale, so send the complete map'],
                            'etag' => ['type' => 'string', 'description' => 'ETag for conflict detection (for "update")'],
                        ],
                        'required' => ['action', 'name'],
                        'additionalProperties' => false,
                    ],
                    'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true],
                ],
                'handler' => static function (ApiBridge $api, array $args): array {
                    if (($args['name'] ?? '') === '') {
                        return ApiBridge::toolError('name is required for the create, update, and delete actions');
                    }

                    $name = rawurlencode((string) $args['name']);

                    if (($args['action'] ?? null) === 'update') {
                        $body = self::groupFields($args);
                        if ($body === []) {
                            return ApiBridge::toolError('update needs at least one of readable_name, description, icon, enabled, access');
                        }

                        return ApiBridge::fromResponse($api->request(
                            'PATCH',
                            '/groups/' . $name,
                            [],
                            $body,
                            isset($args['etag']) ? ['If-Match' => (string) $args['etag']] : []
                        ));
                    }

                    return match ($args['action'] ?? null) {
                        'create' => ApiBridge::fromResponse($api->request(
                            'POST',
                            '/groups',
                            [],
                            ['groupname' => $args['name']] + self::groupFields($args)
                        )),
                        'delete' => ApiBridge::fromResponse(
                            $api->request('DELETE', '/groups/' . $name),
                            successMessage: sprintf('Group "%s" deleted.', $args['name'])
                        ),
                        default => ApiBridge::toolError('Invalid action. Must be one of: create, update, delete'),
                    };
                },
            ],

            'manage_invitations' => [
                'permission' => 'api.users.write',
                'descriptor' => [
                    'name' => 'manage_invitations',
                    'title' => 'Manage Invitations',
                    'description' => 'List, create, delete, or resend a user invitation. "create" needs email and returns the raw token and an accept link — hand the link to the invitee. One pending invitation per email; a new one replaces it. expiration is in seconds (default 7 days, capped at 30 days; under 300 falls back to the default). Non-super-admin callers have groups dropped and any super flag in access stripped silently; a "create" whose access grants any other permission your own account doesn\'t hold is refused with 403 (get_permissions marks which ones you can grant). "resend" 404s for an expired invitation and 422s when site email isn\'t configured. "list" also purges expired invitations. [Requires: api.users.write]',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'action' => ['type' => 'string', 'enum' => ['list', 'create', 'delete', 'resend']],
                            'email' => ['type' => 'string', 'format' => 'email', 'description' => 'Invitee email (required for "create")'],
                            'fullname' => ['type' => 'string', 'description' => 'Invitee full name'],
                            'access' => ['type' => 'object', 'additionalProperties' => true, 'description' => 'Permission access map to grant on acceptance'],
                            'groups' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Group names to assign on acceptance (super-admin callers only)'],
                            'expiration' => ['type' => 'integer', 'minimum' => 300, 'description' => 'Seconds until the invitation expires (default: 7 days)'],
                            'message' => ['type' => 'string', 'description' => 'Message included in the invitation email (or in the "resend" email)'],
                            'token' => ['type' => 'string', 'description' => 'Invitation token (required for "delete", "resend")'],
                        ],
                        'required' => ['action'],
                        'additionalProperties' => false,
                    ],
                    'annotations' => ['readOnlyHint' => false],
                ],
                'handler' => static function (ApiBridge $api, array $args): array {
                    return match ($args['action'] ?? null) {
                        'list' => ApiBridge::fromResponse($api->request('GET', '/invitations')),
                        'create' => (($args['email'] ?? '') === '')
                            ? ApiBridge::toolError('email is required for the create action')
                            : ApiBridge::fromResponse($api->request(
                                'POST',
                                '/invitations',
                                [],
                                ApiBridge::pick($args, ['email', 'fullname', 'access', 'groups', 'expiration', 'message'])
                            )),
                        'delete' => (($args['token'] ?? '') === '')
                            ? ApiBridge::toolError('token is required for the delete action')
                            : ApiBridge::fromResponse(
                                $api->request('DELETE', '/invitations/' . rawurlencode((string) $args['token'])),
                                successMessage: 'Invitation deleted.'
                            ),
                        'resend' => (($args['token'] ?? '') === '')
                            ? ApiBridge::toolError('token is required for the resend action')
                            : ApiBridge::fromResponse($api->request(
                                'POST',
                                '/invitations/' . rawurlencode((string) $args['token']) . '/resend',
                                [],
                                ApiBridge::pick($args, ['message']) ?: null
                            )),
                        default => ApiBridge::toolError('Invalid action. Must be one of: list, create, delete, resend'),
                    };
                },
            ],
        ];
    }

    /** Username arg → URL path segment, percent-encoded. */
    private static function username(array $args): string
    {
        return rawurlencode((string) ($args['username'] ?? ''));
    }

    /** Keep the api's meta.message (e.g. "We sent a confirmation link to …") that fromResponse would drop. */
    /** A row action answers 200 with {status: "error", message} when it can't run; that is a tool error. */
    private static function rowActionResult(array $resp): array
    {
        $data = $resp['json']['data'] ?? null;
        if ($resp['status'] < 400 && is_array($data) && ($data['status'] ?? null) === 'error') {
            return ApiBridge::toolError((string) ($data['message'] ?? 'The action could not be completed.'));
        }

        return ApiBridge::fromResponse($resp);
    }

    private static function withMetaMessage(mixed $data, mixed $json): mixed
    {
        if (is_array($data) && is_string($json['meta']['message'] ?? null)) {
            $data['message'] = $json['meta']['message'];
        }

        return $data;
    }

    /** Group readable_name/description/icon/enabled/access → api field names, only those present in $args. */
    private static function groupFields(array $args): array
    {
        $body = ApiBridge::pick($args, ['description', 'icon', 'enabled', 'access']);
        if (array_key_exists('readable_name', $args)) {
            $body['readableName'] = $args['readable_name']; // MCP name differs from the api field
        }

        return $body;
    }
}
