<?php

/**
 * Anonymous health probe for Railway, served at /healthz (see site.conf.template).
 *
 * Railway's health check path accepts only letters and "/", so it cannot point at a
 * .php file directly, and every Grocy route worth probing is behind authentication.
 * This opens Grocy's own SQLite database and reads through the schema the migrations
 * create, so a container whose bootstrap failed reports unhealthy instead of serving
 * a login page over an empty database.
 */

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

$dataPath = getenv('GROCY_DATAPATH');
if ($dataPath === false || $dataPath === '')
{
	$dataPath = '/config/data';
}

try
{
	$pdo = new PDO('sqlite:' . $dataPath . '/grocy.db');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

	$userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
	if ($userCount < 1)
	{
		throw new RuntimeException('no users in the database');
	}

	echo "ok\n";
}
catch (Throwable $ex)
{
	http_response_code(503);
	echo "unhealthy\n";
}
