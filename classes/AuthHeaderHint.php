<?php

declare(strict_types=1);

namespace Grav\Plugin\McpServer;

/**
 * Admin "Connecting Clients" troubleshooting section for servers that drop
 * the Authorization header before PHP sees it (Apache + FastCGI/PHP-FPM).
 * Hosted connectors can only send `Authorization: Bearer`, so on such a
 * server OAuth sign-in succeeds, a key is minted, and every MCP request then
 * arrives unauthenticated (issue #42).
 *
 * The section is always rendered, collapsed; it opens itself when either
 * signal fires:
 *   - an OAuth-issued key past a grace period has never been used — the
 *     symptom itself, independent of server type;
 *   - PHP runs as (Fast)CGI under Apache and the root .htaccess shows no
 *     pass-through rule — a guess about the setup, useful before anyone
 *     connects.
 * Pure functions over plain inputs so smoke can test the decisions; the
 * plugin gathers the inputs.
 */
final class AuthHeaderHint
{
    /** A working client calls tools/list right after connecting; well inside this. */
    public const int GRACE_SECONDS = 900;

    /**
     * How many of the given OAuth key ids are past the grace period and still
     * unused. Keys missing from the store or inactive are not counted.
     *
     * @param list<string> $oauthKeyIds
     * @param array<array-key, mixed> $keys the api plugin's key store (id => entry)
     */
    public static function unusedKeyCount(array $oauthKeyIds, array $keys, int $now): int
    {
        $count = 0;
        foreach ($oauthKeyIds as $id) {
            $key = $keys[$id] ?? null;
            if (!is_array($key) || ($key['active'] ?? true) === false || !empty($key['last_used'])) {
                continue;
            }
            if ((int) ($key['created'] ?? $now) <= $now - self::GRACE_SECONDS) {
                $count++;
            }
        }

        return $count;
    }

    /** Apache running PHP as (Fast)CGI, with no pass-through rule in the root .htaccess. */
    public static function serverMayStrip(string $sapi, string $serverSoftware, ?string $htaccess): bool
    {
        if (!in_array($sapi, ['fpm-fcgi', 'cgi-fcgi', 'cgi'], true) || stripos($serverSoftware, 'apache') === false) {
            return false;
        }

        // Only directive lines count: a commented-out rule forwards nothing.
        return $htaccess === null || preg_match('/^(?!\s*#).*(HTTP_AUTHORIZATION|CGIPassAuth\s+On)/im', $htaccess) !== 1;
    }

    /** Markdown (with a <details> wrapper) for the admin notice. */
    public static function section(int $unusedKeys, bool $serverMayStrip): string
    {
        $lead = '';
        if ($unusedKeys > 0) {
            $lead = sprintf(
                "**%d OAuth connector key%s issued more than %d minutes ago %s never been used.** "
                . "This server might be dropping the `Authorization` header before PHP sees it.\n\n",
                $unusedKeys,
                $unusedKeys === 1 ? '' : 's',
                intdiv(self::GRACE_SECONDS, 60),
                $unusedKeys === 1 ? 'has' : 'have',
            );
        } elseif ($serverMayStrip) {
            $lead = "**This server runs PHP as FastCGI under Apache**, which might drop the `Authorization` "
                . "header before PHP sees it, and the site's `.htaccess` doesn't appear to pass it through.\n\n";
        }
        $open = $lead !== '' ? ' open' : '';

        return <<<MD
        <details{$open}>
        <summary><strong>Troubleshooting: sign-in works but the client can't connect</strong></summary>

        {$lead}If a connector completes sign-in and its key is created, but the client can't connect
        and the key shows *Last Used: Never*, the web server might be dropping the
        `Authorization` header. Apache running PHP as FastCGI/PHP-FPM does this by default.
        Grav 2.2.46 and newer add the fix to the root `.htaccess` on upgrade; on an older Grav,
        or if the lines are missing, add them right after `RewriteEngine On`:

        ```
        RewriteCond %{HTTP:Authorization} .
        RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
        ```

        (or `CGIPassAuth On`, on Apache 2.4.13+ where the host allows it). CLI clients can
        send the key as `X-API-Key: grav_...` instead; hosted connectors can't.

        </details>
        MD;
    }
}
