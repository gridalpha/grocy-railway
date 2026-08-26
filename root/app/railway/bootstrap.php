<?php

/**
 * Grocy first-boot bootstrap for Railway.
 *
 * Grocy creates its schema lazily, on the first request to "/", and migration 0027
 * seeds the documented default login admin/admin unless the constants GROCY_HTTP_USER
 * and GROCY_HTTP_PASSWORD are already defined. Running the migration runner here, with
 * those constants defined from the service's own variables, means the default password
 * never exists at any point - not even for the seconds between the container going
 * green and someone logging in.
 *
 * On later boots the schema is already there, so the operator's credentials are only
 * re-applied when they actually changed: a hash of the pair is stamped on the volume
 * and compared. Without that guard every deploy would silently revert a password the
 * operator had changed in Grocy's own UI.
 */

const RAILWAY_STAMP_FILE = '/config/.railway-admin-credentials';
const RAILWAY_GENERATED_PASSWORD_FILE = '/config/initial-admin-password.txt';

function railway_log(string $message): void
{
	fwrite(STDOUT, '[railway-bootstrap] ' . $message . PHP_EOL);
}

$dataPath = getenv('GROCY_DATAPATH');
if ($dataPath === false || $dataPath === '')
{
	$dataPath = '/config/data';
}

$username = getenv('GROCY_ADMIN_USERNAME');
if ($username === false || trim($username) === '')
{
	$username = 'admin';
}
$username = trim($username);

$password = getenv('GROCY_ADMIN_PASSWORD');
if ($password === false || $password === '')
{
	// Never fall through to Grocy's admin/admin. Mint a strong password instead and
	// leave it on the volume, readable only by the app user, rather than in the log.
	$password = rtrim(strtr(base64_encode(random_bytes(24)), '+/', 'Aa'), '=');
	file_put_contents(RAILWAY_GENERATED_PASSWORD_FILE, $password . PHP_EOL);
	chmod(RAILWAY_GENERATED_PASSWORD_FILE, 0600);
	railway_log('GROCY_ADMIN_PASSWORD is not set - generated one and wrote it to ' . RAILWAY_GENERATED_PASSWORD_FILE);
	railway_log('Set GROCY_ADMIN_PASSWORD on the service to choose your own; it is applied on the next deploy.');
}

define('GROCY_IS_EMBEDDED_INSTALL', false);
define('GROCY_DATAPATH', $dataPath);

// Consumed by Grocy's migration 0027 when it creates the very first user.
define('GROCY_HTTP_USER', $username);
define('GROCY_HTTP_PASSWORD', $password);

require_once '/app/www/packages/autoload.php';
require_once GROCY_DATAPATH . '/config.php';
require_once '/app/www/config-dist.php'; // Defaults for anything config.php does not set

if (GROCY_MODE !== 'production')
{
	railway_log('WARNING: GROCY_MODE is "' . GROCY_MODE . '" - Grocy disables authentication outside production mode.');
}

$freshDatabase = !file_exists(GROCY_DATAPATH . '/grocy.db');

// Grocy's own migration runner, so the schema is created exactly the way a first
// request would have created it - never by restating its DDL here.
\Grocy\Services\DatabaseMigrationService::GetInstance()->MigrateDatabase();
railway_log($freshDatabase ? 'Database created and migrated.' : 'Database schema is up to date.');

$stamp = hash('sha256', $username . "\0" . $password);
$stampMatches = file_exists(RAILWAY_STAMP_FILE) && trim(file_get_contents(RAILWAY_STAMP_FILE)) === $stamp;

if (!$stampMatches)
{
	$db = \Grocy\Services\DatabaseService::GetInstance()->GetDbConnection();
	$admin = $db->users()->orderBy('id')->limit(1)->fetch();

	if ($admin === null)
	{
		$usersService = \Grocy\Services\UsersService::GetInstance();
		$usersService->CreateUser($username, null, null, $password);
		railway_log('No user existed - created "' . $username . '".');
	}
	elseif (!$freshDatabase)
	{
		// Migration 0027 already used these credentials on a fresh database, so only an
		// existing install needs the update.
		$admin->update([
			'username' => $username,
			'password' => password_hash($password, PASSWORD_DEFAULT)
		]);
		railway_log('Applied the configured credentials to user id ' . $admin->id . ' ("' . $username . '").');
	}

	file_put_contents(RAILWAY_STAMP_FILE, $stamp . PHP_EOL);
	chmod(RAILWAY_STAMP_FILE, 0600);
}
else
{
	railway_log('Admin credentials unchanged - leaving the user table alone.');
}

railway_log('Bootstrap complete.');
