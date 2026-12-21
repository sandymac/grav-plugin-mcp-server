<?php

declare(strict_types=1);

/**
 * Smallest check that fails if the JSON-RPC dispatch breaks.
 * Run: php tests/smoke.php   (no Grav install needed)
 */

require __DIR__ . '/../classes/ApiBridge.php';
foreach (glob(__DIR__ . '/../classes/Tools/*.php') as $domainFile) {
    require $domainFile;
}
require __DIR__ . '/../classes/PluginTools.php';
require __DIR__ . '/../classes/ToolRegistry.php';
require __DIR__ . '/../classes/Resources.php';
require __DIR__ . '/../classes/Prompts.php';
require __DIR__ . '/../classes/McpServer.php';
require __DIR__ . '/../classes/OAuth/OAuthStore.php';
require __DIR__ . '/../classes/OAuth/OAuthServer.php';
require __DIR__ . '/../classes/AuthHeaderHint.php';

use Grav\Plugin\McpServer\AuthHeaderHint;
use Grav\Plugin\McpServer\McpServer;
use Grav\Plugin\McpServer\OAuth\OAuthServer;
use Grav\Plugin\McpServer\OAuth\OAuthStore;
use Grav\Plugin\McpServer\ToolRegistry;

function check(bool $ok, string $what): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$what}\n");
        exit(1);
    }
}

$server = new McpServer();

$init = $server->dispatch(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18']]);
check($init['result']['protocolVersion'] === '2025-06-18', 'initialize echoes supported protocol version');
check($init['result']['serverInfo']['name'] === 'grav-plugin-mcp-server', 'initialize returns serverInfo');
check(str_contains((string) ($init['result']['instructions'] ?? ''), 'whoami'), 'initialize instructions point at whoami');
check($init['result']['capabilities']['resources'] === ['subscribe' => false, 'listChanged' => false], 'initialize declares resources capability');
check($init['result']['capabilities']['prompts'] === ['listChanged' => false], 'initialize declares prompts capability');

$old = $server->dispatch(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'initialize', 'params' => ['protocolVersion' => '1999-01-01']]);
check($old['result']['protocolVersion'] === '2025-06-18', 'unsupported protocol version falls back to latest');

$tools = $server->dispatch(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list']);
$descriptors = $tools['result']['tools'];
$byName = array_column($descriptors, null, 'name');
check($descriptors[0]['name'] === 'site_info', 'tools/list returns site_info first');
check(count($descriptors) === 67, 'tools/list returns all 67 tools, got ' . count($descriptors));
check(
    array_diff(
        [
            // one representative per domain, plus the full pages set
            'list_pages', 'get_page', 'create_page', 'update_page', 'delete_page', 'transfer_page', 'bulk_pages',
            'list_languages', 'list_media', 'get_config', 'get_users', 'get_packages', 'get_system_info', 'get_dashboard', 'get_webhooks', 'get_blueprint', 'discover_plugins',
        ],
        array_keys($byName)
    ) === [],
    'tools/list contains every pages tool and each domain'
);
check($byName['list_pages']['annotations']['readOnlyHint'] === true, 'list_pages is annotated read-only');
check($byName['delete_page']['annotations']['destructiveHint'] === true, 'delete_page is annotated destructive');
foreach ($descriptors as $descriptor) {
    check(
        ($descriptor['name'] ?? '') !== ''
        && ($descriptor['description'] ?? '') !== ''
        && ($descriptor['inputSchema']['type'] ?? '') === 'object',
        'every descriptor has name/description/object inputSchema'
    );
}

// Scope filtering is visibility only — the api plugin still enforces permissions.
$scoped = new ToolRegistry(null);
$scoped->configure(null, ['api.pages.read']);
$scopedNames = array_column($scoped->list(), 'name');
check(array_diff(['site_info', 'list_pages', 'get_page', 'list_languages'], $scopedNames) === [], 'a read-scoped key sees pages-read tools');
check(array_intersect(['create_page', 'update_config', 'manage_users', 'clear_cache'], $scopedNames) === [], 'a read-scoped key sees no write tools');
check(!$scoped->has('create_page'), 'a hidden tool is not callable');
$scoped->configure(null, []);
check(count($scoped->list()) === 67, 'an unscoped key sees everything');

// Hidden-vs-unknown: an existing-but-filtered tool names its missing permission.
$scoped->configure(null, ['api.pages.read']);
check($scoped->missingPermission('manage_users') === 'api.users.write', 'missingPermission names the gate of a hidden tool');
check($scoped->missingPermission('list_pages') === null, 'missingPermission is null for a visible tool');
check($scoped->missingPermission('no_such_tool') === null, 'missingPermission is null for an unknown tool');
// No account here, so the only gate that can hide a tool is the key's scope list.
check($scoped->hiddenCause('manage_users') === 'key_scope', 'hiddenCause names the key scope as the gate');
check($scoped->hiddenCause('list_pages') === null && $scoped->hiddenCause('no_such_tool') === null, 'hiddenCause is null for visible and unknown tools');
$access = $scoped->toolAccess();
check(
    $access['visible'] + $access['hidden'] === 67
    && $access['core_tools'] === 67 && $access['plugin_tools'] === 0 // no Grav here, so no manifest
    && $access['key_scopes'] === ['api.pages.read']
    && in_array('manage_users', $access['hidden_by_key_scope']['api.users.write'] ?? [], true)
    && $access['hidden_by_account_permission'] === []
    && str_contains($access['note'] ?? '', 'Reconnect'),
    'toolAccess reports the key scopes, splits hidden tools by gate, and explains the key-scope remedy'
);
$scoped->configure(null, []);
$access = $scoped->toolAccess();
check($access['hidden'] === 0 && !isset($access['note']), 'an unscoped key with no account filter hides nothing and carries no note');

$permissionMap = (new ToolRegistry(null))->permissionMap();
check(
    in_array('site_info', $permissionMap[''] ?? [], true)
    && in_array('list_pages', $permissionMap['api.pages.read'] ?? [], true)
    && in_array('manage_packages', $permissionMap['api.gpm.write'] ?? [], true),
    'permissionMap groups tools by their gating permission'
);

$call = $server->dispatch(['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call', 'params' => ['name' => 'site_info', 'arguments' => []]]);
check($call['result']['isError'] === false, 'tools/call site_info succeeds outside Grav');

$badTool = $server->dispatch(['jsonrpc' => '2.0', 'id' => 5, 'method' => 'tools/call', 'params' => ['name' => 'nope']]);
check($badTool['error']['code'] === -32602, 'unknown tool is a -32602 protocol error');

$badMethod = $server->dispatch(['jsonrpc' => '2.0', 'id' => 6, 'method' => 'nope']);
check($badMethod['error']['code'] === -32601, 'unknown method is a -32601 protocol error');

check($server->dispatch(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']) === null, 'notifications produce no response');

check(McpServer::bearerToken('Bearer grav_abc') === 'grav_abc', 'bearerToken extracts the token');
check(McpServer::bearerToken('bearer grav_abc') === 'grav_abc', 'bearerToken is case-insensitive per RFC 6749');
check(McpServer::bearerToken('Basic dXNlcjpwdw==') === null, 'bearerToken ignores non-Bearer schemes');
check(McpServer::bearerToken('') === null, 'bearerToken ignores a missing header');

// --- Resources & prompts (phase 4) ---

$resourcesList = $server->dispatch(['jsonrpc' => '2.0', 'id' => 7, 'method' => 'resources/list']);
$resourceDescriptors = $resourcesList['result']['resources'];
check(count($resourceDescriptors) === 5, 'resources/list returns exactly 5 resources, got ' . count($resourceDescriptors));
foreach ($resourceDescriptors as $descriptor) {
    check(str_starts_with((string) ($descriptor['uri'] ?? ''), 'grav://'), 'every resource has a grav:// URI');
    check(($descriptor['mimeType'] ?? '') === 'application/json', 'every resource declares mimeType application/json');
}

$readOk = $server->dispatch(['jsonrpc' => '2.0', 'id' => 8, 'method' => 'resources/read', 'params' => ['uri' => 'grav://languages']]);
check(str_contains($readOk['result']['contents'][0]['text'], 'error'), 'resources/read of grav://languages outside Grav returns the error payload');

$readBad = $server->dispatch(['jsonrpc' => '2.0', 'id' => 9, 'method' => 'resources/read', 'params' => ['uri' => 'grav://nope']]);
check($readBad['error']['code'] === -32002, 'unknown resource URI is a -32002 protocol error');

$promptsList = $server->dispatch(['jsonrpc' => '2.0', 'id' => 10, 'method' => 'prompts/list']);
check(count($promptsList['result']['prompts']) === 7, 'prompts/list returns exactly 7 prompts, got ' . count($promptsList['result']['prompts']));
// Every prompt renders and names only tools that exist — a renamed tool once left a prompt pointing at nothing.
$toolNames = array_column($server->dispatch(['jsonrpc' => '2.0', 'id' => 13, 'method' => 'tools/list'])['result']['tools'], 'name');
foreach ($promptsList['result']['prompts'] as $p) {
    $args = [];
    foreach ($p['arguments'] as $arg) {
        $args[$arg['name']] = 'x';
    }
    $text = $server->dispatch(['jsonrpc' => '2.0', 'id' => 14, 'method' => 'prompts/get', 'params' => ['name' => $p['name'], 'arguments' => $args]])['result']['messages'][0]['content']['text'] ?? '';
    check($text !== '', sprintf('prompt %s renders', $p['name']));
    // "Use <tool>" / "use <tool>": any current tool name (so single-word names
    // like whoami count), or any snake_case token (so a stale name is flagged).
    // Prose like "use ETags" matches neither. Ceiling: a stale single-word
    // name would slip through — none has ever existed.
    $known = implode('|', array_map(static fn(string $n): string => preg_quote($n, '/'), $toolNames));
    preg_match_all('/\buse (' . $known . '|[a-z]+(?:_[a-z]+)+)\b/i', $text, $m);
    $unknown = array_diff(array_unique($m[1]), $toolNames);
    check($m[1] !== [] && $unknown === [], sprintf('prompt %s names only existing tools (unknown: %s)', $p['name'], implode(', ', $unknown)));
}

$promptGet = $server->dispatch(['jsonrpc' => '2.0', 'id' => 11, 'method' => 'prompts/get', 'params' => ['name' => 'create_blog_post', 'arguments' => ['topic' => 'X']]]);
check(str_contains($promptGet['result']['messages'][0]['content']['text'], 'X'), 'prompts/get create_blog_post interpolates the topic argument');

$promptBad = $server->dispatch(['jsonrpc' => '2.0', 'id' => 12, 'method' => 'prompts/get', 'params' => ['name' => 'nope']]);
check($promptBad['error']['code'] === -32602, 'unknown prompt is a -32602 protocol error');

// --- OAuth: pure protocol pieces ---

// RFC 7636 appendix B test vector
check(
    OAuthServer::verifyPkce('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk', 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM'),
    'PKCE S256 verifies the RFC 7636 test vector'
);
check(!OAuthServer::verifyPkce('wrong-verifier-wrong-verifier-wrong-verifier', 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM'), 'PKCE rejects a wrong verifier');
check(!OAuthServer::verifyPkce('anything', ''), 'PKCE rejects an empty challenge');

$as = OAuthServer::authorizationServerMetadata('https://example.com', '/mcp');
check($as['issuer'] === 'https://example.com', 'AS metadata issuer');
check($as['authorization_endpoint'] === 'https://example.com/mcp/oauth/authorize', 'AS metadata authorize endpoint');
check($as['token_endpoint'] === 'https://example.com/mcp/oauth/token', 'AS metadata token endpoint');
check($as['registration_endpoint'] === 'https://example.com/mcp/oauth/register', 'AS metadata registration endpoint');
check($as['revocation_endpoint'] === 'https://example.com/mcp/oauth/revoke', 'AS metadata revocation endpoint');
check($as['code_challenge_methods_supported'] === ['S256'], 'AS metadata requires S256 PKCE');

$pr = OAuthServer::protectedResourceMetadata('https://example.com', '/mcp');
check($pr['resource'] === 'https://example.com/mcp', 'resource metadata resource URL');
check($pr['authorization_servers'] === ['https://example.com'], 'resource metadata points at this site as AS');

// --- OAuth scopes: vocabulary and request filtering ---

check(!array_key_exists('scopes_supported', $as), 'metadata omits scopes_supported when no vocabulary is passed');
$supported = OAuthServer::supportedScopes();
check(in_array('api.pages.read', $supported, true) && in_array('api.gpm.write', $supported, true), 'supportedScopes derives the tool permissions from ToolRegistry');
check(!in_array('', $supported, true), 'supportedScopes drops the no-permission bucket');
$asScoped = OAuthServer::authorizationServerMetadata('https://example.com', '/mcp', $supported);
check(($asScoped['scopes_supported'] ?? []) === $supported, 'AS metadata advertises the supported scopes');
check((OAuthServer::protectedResourceMetadata('https://example.com', '/mcp', $supported)['scopes_supported'] ?? []) === $supported, 'resource metadata advertises the supported scopes');

check(
    OAuthServer::filterScopes(" api.pages.read openid email api.pages.read admin.super * \n") === ['api.pages.read', 'admin.super', '*'],
    'filterScopes keeps api.* / admin.super / * entries, deduplicated, and drops the rest'
);
check(OAuthServer::filterScopes('') === [], 'filterScopes of an empty request is empty (unscoped)');
check(OAuthServer::filterScopes('openid profile email') === [], 'filterScopes of a wholly unrecognized request is empty');
check(OAuthServer::filterScopes('api') === [], 'filterScopes drops a bare "api" (only api.* leaves are scopes)');

// A request that limits nothing must be identified as full account access.
check(OAuthServer::coversAllSupported(['*']), 'the wildcard scope covers everything');
check(OAuthServer::coversAllSupported(OAuthServer::supportedScopes()), 'requesting the whole advertised vocabulary covers everything (claude.ai default)');
check(!OAuthServer::coversAllSupported(['api.pages.read']), 'a real subset does not cover everything');
check(!OAuthServer::coversAllSupported(['api']), 'the bare api prefix leaves admin.super uncovered');

// Consent-time narrowing (issue #1): what the screen offered as checkboxes,
// intersected with what came back ticked. Null = nothing kept, which the
// consent screen must refuse rather than mint (an empty list would be UNSCOPED).
$all = OAuthServer::supportedScopes();
check(OAuthServer::resolveGrant([], $all, false) === [], 'a limit-nothing request with everything ticked stays unscoped');
check(OAuthServer::resolveGrant(['*'], $all, false) === [], 'the wildcard resolves to unscoped, never to a key');
check(OAuthServer::resolveGrant([], $all, true) === $all, 'the freeze box caps a limit-nothing grant at the whole vocabulary');
check(OAuthServer::resolveGrant([], ['api.pages.read', 'bogus.scope'], false) === ['api.pages.read'], 'unticking narrows a limit-nothing request to the kept subset; forged entries are dropped');
check(OAuthServer::resolveGrant([], [], false) === null, 'nothing ticked on a limit-nothing request resolves to null, not to unscoped');
check(OAuthServer::resolveGrant(['api.pages.read', 'api.pages.write'], ['api.pages.write', 'api.users.write'], false) === ['api.pages.write'], 'a partial request narrows to its ticked subset and cannot grow');
check(OAuthServer::resolveGrant(['api.pages.read'], [], true) === null, 'nothing ticked on a partial request resolves to null');
check(OAuthServer::resolveGrant(['api.pages.write', 'api.pages.read'], ['api.pages.read', 'api.pages.write'], false) === ['api.pages.write', 'api.pages.read'], 'the kept subset keeps the offered order (stable scope string)');

// --- Scoped-key tool visibility (issue #16) ---

$scoped = new ToolRegistry();
$scoped->configure(null, ['api.pages.read']);
$scopedNames = array_column($scoped->list(), 'name');
check(in_array('list_pages', $scopedNames, true), 'a pages-read key sees list_pages');
check(!in_array('update_site_dashboard_layout', $scopedNames, true), 'a pages-read key does not see the super-only site dashboard tool');
check(!in_array('manage_users', $scopedNames, true), 'a pages-read key does not see user-write tools');

// --- OAuth store: lockout + revocation mechanics (phase 5) ---

$storeFile = sys_get_temp_dir() . '/mcp-oauth-smoke-' . getmypid() . '.json';
@unlink($storeFile);

$store = new OAuthStore($storeFile);
check($store->failureCount('ip:1.2.3.4') === 0, 'an unknown throttle key has no failures');
$store->recordFailure('ip:1.2.3.4', 900);
$store->recordFailure('ip:1.2.3.4', 900);
check($store->failureCount('ip:1.2.3.4') === 2, 'recordFailure increments the count');
check((new OAuthStore($storeFile))->failureCount('ip:1.2.3.4') === 2, 'failure counts survive a new instance');
$store->clearFailures('ip:1.2.3.4');
check($store->failureCount('ip:1.2.3.4') === 0, 'clearFailures resets the count');

$store->recordFailure('user:bob', 0);
check($store->failureCount('user:bob') === 0, 'an expired failure window counts as zero');

$store->putRefresh('a', ['client_id' => 'c', 'username' => 'bob', 'key_id' => 'k1', 'expires' => time() + 60]);
$store->putRefresh('b', ['client_id' => 'c', 'username' => 'bob', 'key_id' => 'k2', 'expires' => time() + 60]);
$store->deleteRefreshByKeyId('k1');
check($store->takeRefresh('a') === null, 'deleteRefreshByKeyId drops the matching refresh token');
check($store->takeRefresh('b') !== null, 'deleteRefreshByKeyId leaves other refresh tokens alone');

$store->putCode('c1', ['client_id' => 'c', 'username' => 'bob', 'expires' => time() + 60]);
check(is_array($store->takeCode('c1')), 'takeCode returns the stored code');
check($store->takeCode('c1') === null, 'authorization codes are single-use');

// Concurrency: two instances = two simultaneous requests, each constructed
// while the code exists. take* re-reads under an exclusive lock, so the
// second redemption must lose even though its constructor snapshot is stale.
$store->putCode('race', ['client_id' => 'c', 'expires' => time() + 60]);
$firstInstance = new OAuthStore($storeFile);
$secondInstance = new OAuthStore($storeFile);
check(is_array($firstInstance->takeCode('race')), 'the first concurrent redemption wins');
check($secondInstance->takeCode('race') === null, 'the second concurrent redemption loses (reload under lock)');

// Refresh replay: the first take marks the token used; a later take returns
// the tombstone so the server can treat replay as theft and sweep the family.
$store->putRefresh('gen1', ['client_id' => 'c', 'username' => 'bob', 'key_id' => 'kOld', 'family' => 'famX', 'expires' => time() + 60]);
$liveTake = $store->takeRefresh('gen1');
check(is_array($liveTake) && empty($liveTake['used']), 'a live refresh token comes back without the used flag');
$replayTake = $store->takeRefresh('gen1');
check(is_array($replayTake) && !empty($replayTake['used']), 'a replayed refresh token comes back flagged used');
$store->putRefresh('gen2', ['client_id' => 'c', 'username' => 'bob', 'key_id' => 'kNew', 'family' => 'famX', 'expires' => time() + 60]);
$swept = (new OAuthStore($storeFile))->revokeFamily('famX');
sort($swept);
check($swept === ['kNew', 'kOld'], 'revokeFamily sweeps the family and returns the key of every member to revoke, the used ancestor included');
check($store->takeRefresh('gen2') === null, 'the swept descendant refresh token is gone');
check($store->revokeFamily('') === [], 'an empty family never sweeps (pre-family tokens all share the missing value)');

// liveKeyIds: the keys connectors hold now — not tombstones, not expired.
$keyStore = new OAuthStore(sys_get_temp_dir() . '/mcp-oauth-smoke-keys-' . getmypid() . '.json');
$keyStore->putRefresh('lk1', ['client_id' => 'c', 'key_id' => 'kLive', 'expires' => time() + 60]);
$keyStore->putRefresh('lk2', ['client_id' => 'c', 'key_id' => 'kUsed', 'expires' => time() + 60]);
$keyStore->takeRefresh('lk2');
$keyStore->putRefresh('lk3', ['client_id' => 'c', 'key_id' => 'kGone', 'expires' => time() - 1]);
check($keyStore->liveKeyIds() === ['kLive'], 'liveKeyIds lists only live, unused refresh tokens\' keys');
@unlink(sys_get_temp_dir() . '/mcp-oauth-smoke-keys-' . getmypid() . '.json');
@unlink(sys_get_temp_dir() . '/mcp-oauth-smoke-keys-' . getmypid() . '.json.lock');

// Registration-time pruning: stale clients drop, referenced and recent stay.
$store->putClient(['client_id' => 'stale', 'created' => time() - 200 * 86400]);
$store->putClient(['client_id' => 'referenced', 'created' => time() - 200 * 86400]);
$store->putRefresh('r-ref', ['client_id' => 'referenced', 'username' => 'bob', 'key_id' => 'k9', 'expires' => time() + 60]);
$store->putClient(['client_id' => 'fresh', 'created' => time()]);
check($store->getClient('stale') === null, 'putClient prunes old clients nothing references');
check($store->getClient('referenced') !== null, 'putClient keeps clients with a live refresh token');
check($store->getClient('fresh') !== null, 'putClient keeps the client being registered');

// The pending cap: a registration flood inside the day window cannot grow the
// store past MAX_PENDING — oldest unconsented clients are evicted, clients
// referenced by a live token never are.
$capFile = sys_get_temp_dir() . '/mcp-oauth-smoke-cap-' . getmypid() . '.json';
@unlink($capFile);
$capStore = new OAuthStore($capFile);
$capStore->putClient(['client_id' => 'live-client', 'created' => time() - 3600]);
$capStore->putRefresh('r-live', ['client_id' => 'live-client', 'username' => 'bob', 'key_id' => 'kL', 'expires' => time() + 60]);
for ($i = 0; $i <= OAuthStore::MAX_PENDING; $i++) { // one more than the cap
    $capStore->putClient(['client_id' => "flood-{$i}", 'created' => time() - 600 + $i]);
}
check($capStore->getClient('flood-0') === null, 'the cap evicts the oldest unconsented client');
check($capStore->getClient('flood-' . OAuthStore::MAX_PENDING) !== null, 'the cap keeps the newest registration');
check($capStore->getClient('live-client') !== null, 'the cap never evicts a client with a live token');
$capData = (array) json_decode((string) file_get_contents($capFile), true);
check(count($capData['clients']) === OAuthStore::MAX_PENDING + 1, 'the store holds exactly MAX_PENDING pending clients plus the live one');
@unlink($capFile);

// A corrupted store self-heals instead of TypeError-ing into a 500.
file_put_contents($storeFile, json_encode(['refresh_tokens' => ['x' => 'not-an-array'], 'failures' => ['y' => 'junk']]));
$corrupt = new OAuthStore($storeFile);
check($corrupt->failureCount('y') === 0, 'a corrupt failure entry counts as zero');
$corrupt->deleteRefreshByKeyId('anything');
check($corrupt->takeRefresh('x') === null, 'corrupt refresh entries are dropped, not fatal');

@unlink($storeFile);

// meta the api sends beside data that a tool keeps: get_config's shadowed list
// and an email change's confirmation message (api 1.0.50); fromResponse drops meta.
$metaBridge = new class(null, null) extends \Grav\Plugin\McpServer\ApiBridge {
    public function request(string $method, string $path, array $query = [], ?array $body = null, array $headers = [], array $files = []): array
    {
        return ['status' => 200, 'headers' => [], 'json' => ['data' => ['username' => 'u'], 'meta' => [
            'shadowed' => [['path' => 'enabled', 'source' => 'environment']],
            'message' => 'We sent a confirmation link to new@example.com.',
        ]]];
    }
};
$toolsByName = \Grav\Plugin\McpServer\Tools\ConfigTools::tools() + \Grav\Plugin\McpServer\Tools\UsersTools::tools();
$config = json_decode($toolsByName['get_config']['handler']($metaBridge, ['scope' => 'plugins/x'])['content'][0]['text'], true);
check(($config['shadowed'][0]['path'] ?? null) === 'enabled', 'get_config keeps meta.shadowed');
$resent = json_decode($toolsByName['manage_users']['handler']($metaBridge, ['action' => 'resend_email_change', 'username' => 'u'])['content'][0]['text'], true);
check(str_contains($resent['message'] ?? '', 'confirmation link'), 'manage_users resend_email_change keeps meta.message');

// A row action that can't run answers 200 with {status: "error"} (api 1.1.42);
// send_password_link surfaces that as isError, and a sent link as a plain result.
$rowBridge = static fn(string $status) => new class($status) extends \Grav\Plugin\McpServer\ApiBridge {
    public array $sent = [];
    public function __construct(private string $rowStatus) {}
    public function request(string $method, string $path, array $query = [], ?array $body = null, array $headers = [], array $files = []): array
    {
        $this->sent = [$method, $path, $body];
        return ['status' => 200, 'headers' => [], 'json' => ['data' => ['status' => $this->rowStatus, 'message' => "msg-{$this->rowStatus}"]]];
    }
};
$failBridge = $rowBridge('error');
$failed = $toolsByName['manage_users']['handler']($failBridge, ['action' => 'send_password_link', 'username' => 'u']);
check(($failed['isError'] ?? false) === true && str_contains($failed['content'][0]['text'], 'msg-error'), 'send_password_link maps a row-action error to isError');
check($failBridge->sent === ['POST', '/users/u/row-action', ['id' => 'api-password-reset']], 'send_password_link posts the built-in row action');
$sent = $toolsByName['manage_users']['handler']($rowBridge('success'), ['action' => 'send_password_link', 'username' => 'u']);
check(!($sent['isError'] ?? false) && str_contains($sent['content'][0]['text'], 'msg-success'), 'send_password_link passes a sent link through');

// ChatGPT shows a result whose JSON has a top-level "content" key as {}
// (openai/tunnel-client#91, found here by PR #40), so page records return their
// body as "markdown". Every tool that returns one page passes it through.
$pageBridge = new class(null, null) extends \Grav\Plugin\McpServer\ApiBridge {
    public bool $missing = false;

    public function request(string $method, string $path, array $query = [], ?array $body = null, array $headers = [], array $files = []): array
    {
        return $this->missing
            ? ['status' => 404, 'headers' => [], 'json' => ['detail' => 'Page not found']]
            : ['status' => 200, 'headers' => ['etag' => '"page-1"'], 'json' => ['data' => [
                'route' => '/a', 'title' => 'Article', 'content' => '# Article', 'content_html' => '<h1>Article</h1>',
            ]]];
    }
};
$pageTools = \Grav\Plugin\McpServer\Tools\PagesTools::tools() + \Grav\Plugin\McpServer\Tools\MultilingualTools::tools();
foreach ([
    'get_page' => ['route' => '/a'],
    'create_page' => ['route' => '/a', 'title' => 'Article'],
    'update_page' => ['route' => '/a', 'title' => 'Article'],
    'transfer_page move' => ['mode' => 'move', 'route' => '/a', 'parent' => '/b'],
    'transfer_page copy' => ['mode' => 'copy', 'route' => '/a', 'destination_route' => '/b'],
    'manage_page_translation create' => ['action' => 'create', 'route' => '/a', 'language' => 'fr'],
    'manage_page_translation adopt' => ['action' => 'adopt', 'route' => '/a', 'language' => 'fr'],
    'manage_page_translation sync' => ['action' => 'sync', 'route' => '/a', 'language' => 'fr', 'source_language' => 'en'],
] as $label => $args) {
    $text = $pageTools[explode(' ', $label)[0]]['handler']($pageBridge, $args)['content'][0]['text'];
    $record = json_decode($text, true);
    check(
        ($record['markdown'] ?? null) === '# Article' && !array_key_exists('content', $record) && array_key_first($record) === 'route',
        "{$label} returns the page body as markdown, with no top-level content key"
    );
}
$record = json_decode($pageTools['get_page']['handler']($pageBridge, ['route' => '/a'])['content'][0]['text'], true);
check(array_keys($record) === ['route', 'title', 'markdown', 'content_html', '_etag'], 'get_page keeps key order, content_html and the ETag');
$pageBridge->missing = true;
check($pageTools['get_page']['handler']($pageBridge, ['route' => '/a'])['isError'] === true, 'get_page still reports a missing page as an error');
check(\Grav\Plugin\McpServer\ApiBridge::pageRecord(['data' => [['content' => 'x']]]) === ['data' => [['content' => 'x']]], 'pageRecord leaves a content key outside children alone');
check(
    \Grav\Plugin\McpServer\ApiBridge::pageRecord(['route' => '/b', 'content' => 'p', 'children' => [['route' => '/b/c', 'content' => 'c', 'children' => [['route' => '/b/c/d', 'content' => 'd']]]]])
        === ['route' => '/b', 'markdown' => 'p', 'children' => [['route' => '/b/c', 'markdown' => 'c', 'children' => [['route' => '/b/c/d', 'markdown' => 'd']]]]],
    'pageRecord renames content to markdown in children at every depth'
);

// A delete a plugin can undo answers 200 with {undo} instead of 204 (api 1.1.3);
// delete_page keeps it beside its message, and a plain 204 still reads as before.
$deleteBridge = new class(null, null) extends \Grav\Plugin\McpServer\ApiBridge {
    public ?array $undo = null;

    public function request(string $method, string $path, array $query = [], ?array $body = null, array $headers = [], array $files = []): array
    {
        return $this->undo === null
            ? ['status' => 204, 'headers' => [], 'json' => null]
            : ['status' => 200, 'headers' => [], 'json' => ['data' => ['undo' => $this->undo]]];
    }
};
$deletePage = \Grav\Plugin\McpServer\Tools\PagesTools::tools()['delete_page']['handler'];
$plain = json_decode($deletePage($deleteBridge, ['route' => '/a'])['content'][0]['text'], true);
check(($plain['success'] ?? false) === true && !isset($plain['undo']), 'delete_page answers a 204 with its message alone');
$deleteBridge->undo = ['method' => 'POST', 'endpoint' => '/trash/restore', 'label' => 'Restore'];
$undone = json_decode($deletePage($deleteBridge, ['route' => '/a'])['content'][0]['text'], true);
check(($undone['undo']['endpoint'] ?? null) === '/trash/restore' && str_contains($undone['message'] ?? '', 'deleted'), 'delete_page keeps the undo a plugin attached');

// serverInfo.version is reported to every MCP client, so it must match the
// version GPM installs. These drifted the first time blueprints.yaml was bumped.
$blueprints = (string) file_get_contents(__DIR__ . '/../blueprints.yaml');

preg_match('/^version:\s*(\S+)/m', $blueprints, $m);
check(
    ($m[1] ?? '') === McpServer::VERSION,
    sprintf('McpServer::VERSION (%s) matches blueprints.yaml (%s)', McpServer::VERSION, $m[1] ?? 'missing')
);

// The runtime outdated-api warning compares against MIN_API_VERSION; keep it
// honest against the dependency floor blueprints.yaml declares to GPM.
preg_match('/name:\s*api,\s*version:\s*"?>=([0-9.]+)"?/', $blueprints, $m);
check(
    ($m[1] ?? '') === McpServer::MIN_API_VERSION,
    sprintf('McpServer::MIN_API_VERSION (%s) matches the blueprints.yaml api floor (%s)', McpServer::MIN_API_VERSION, $m[1] ?? 'missing')
);

// --- Admin hint for servers that strip the Authorization header (#42) ---

$now = 1_000_000;
$old = $now - AuthHeaderHint::GRACE_SECONDS - 1;
$keys = [
    'unused' => ['created' => $old, 'last_used' => null, 'active' => true],
    'used' => ['created' => $old, 'last_used' => $now - 10, 'active' => true],
    'young' => ['created' => $now - 60, 'last_used' => null, 'active' => true],
    'inactive' => ['created' => $old, 'last_used' => null, 'active' => false],
];
check(
    AuthHeaderHint::unusedKeyCount(['unused', 'used', 'young', 'inactive', 'missing'], $keys, $now) === 1,
    'unusedKeyCount counts only active keys past the grace period that were never used'
);

check(AuthHeaderHint::serverMayStrip('fpm-fcgi', 'Apache/2.4.72', "RewriteEngine On\n"), 'Apache + FPM without a pass-through rule may strip');
check(AuthHeaderHint::serverMayStrip('cgi-fcgi', 'Apache', null), 'an unreadable .htaccess counts as no rule');
check(!AuthHeaderHint::serverMayStrip('fpm-fcgi', 'Apache', "RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]"), 'the rewrite pass-through rule clears the server signal');
check(!AuthHeaderHint::serverMayStrip('fpm-fcgi', 'Apache', "CGIPassAuth On"), 'CGIPassAuth On clears the server signal');
check(
    AuthHeaderHint::serverMayStrip('fpm-fcgi', 'Apache', "RewriteEngine On\n  # CGIPassAuth On\n# RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]\n"),
    'commented-out pass-through rules do not clear the server signal'
);
check(!AuthHeaderHint::serverMayStrip('fpm-fcgi', 'Apache', "# pass auth\n    CGIPassAuth On\n"), 'an indented live directive after a comment still counts');
check(!AuthHeaderHint::serverMayStrip('apache2handler', 'Apache', null), 'mod_php passes the header');
check(!AuthHeaderHint::serverMayStrip('fpm-fcgi', 'nginx/1.27', null), 'nginx + FPM passes the header');
check(!AuthHeaderHint::serverMayStrip('cli', '', null), 'the CLI (bin/gpm) never fires the signal');

$closed = AuthHeaderHint::section(0, false);
check(str_starts_with($closed, "<details>\n"), 'the hint is collapsed when no signal fires');
check(str_contains($closed, 'E=HTTP_AUTHORIZATION:%{HTTP:Authorization}'), 'the collapsed hint still carries the fix');
check(str_starts_with(AuthHeaderHint::section(0, true), '<details open>'), 'the server signal opens the hint');
$unusedHint = AuthHeaderHint::section(2, false);
check(str_starts_with($unusedHint, '<details open>') && str_contains($unusedHint, '2 OAuth connector keys'), 'unused keys open the hint and are counted');
check(str_contains(AuthHeaderHint::section(1, true), '1 OAuth connector key issued'), 'the unused-key lead wins over the server guess');

echo "smoke: OK\n";
