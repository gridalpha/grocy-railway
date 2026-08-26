<?php

/**
 * Build-time patch: give Grocy's session cookie the flags it ships without.
 *
 * Grocy emits its session cookie with no path, no HttpOnly, no Secure and no SameSite,
 * and the application has no CSRF tokens anywhere - so on a public instance any other
 * site can drive a logged-in user's Grocy with a cross-site form POST. SameSite=Lax
 * closes that, HttpOnly keeps the cookie away from injected script, and Secure is set
 * from the forwarded scheme so it is on behind Railway's edge and off on plain HTTP.
 *
 * Guarded on the exact upstream call: if a future release rewrites it, the build says so
 * and continues rather than shipping a half-applied patch.
 */

$old = "\t\tsetcookie(SessionService::SESSION_COOKIE_NAME, \$sessionKey, PHP_INT_SIZE == 4 ? PHP_INT_MAX : PHP_INT_MAX >> 32);";

$new = <<<'PHP'
		setcookie(SessionService::SESSION_COOKIE_NAME, $sessionKey, [
			'expires' => PHP_INT_SIZE == 4 ? PHP_INT_MAX : PHP_INT_MAX >> 32,
			'path' => empty(GROCY_BASE_PATH) ? '/' : GROCY_BASE_PATH,
			'httponly' => true,
			'samesite' => 'Lax',
			'secure' => (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ($_SERVER['REQUEST_SCHEME'] ?? 'http')) === 'https')
		]);
PHP;

$patched = 0;
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('/app/www/middleware'));

foreach ($iterator as $file)
{
	if (!$file->isFile() || $file->getExtension() !== 'php')
	{
		continue;
	}

	$contents = file_get_contents($file->getPathname());
	if (strpos($contents, $old) === false)
	{
		continue;
	}

	file_put_contents($file->getPathname(), str_replace($old, $new, $contents));
	echo '[patch] hardened the session cookie in ' . $file->getPathname() . PHP_EOL;
	$patched++;
}

if ($patched === 0)
{
	echo '[patch] WARNING: session-cookie call not found - upstream changed it, skipping.' . PHP_EOL;
}
