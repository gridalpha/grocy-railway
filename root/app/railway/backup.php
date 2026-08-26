<?php

/**
 * Nightly SQLite backup, run from cron as the app user.
 *
 * Grocy keeps everything in one SQLite file on one Railway volume, so that file is the
 * whole deployment. "VACUUM INTO" takes a consistent copy while the app keeps serving -
 * unlike a plain file copy, which can capture a torn write.
 */

$dataPath = getenv('GROCY_DATAPATH');
if ($dataPath === false || $dataPath === '')
{
	$dataPath = '/config/data';
}

$source = $dataPath . '/grocy.db';
$backupDir = '/config/backups';

$keep = (int) getenv('GROCY_BACKUP_KEEP');
if ($keep < 1)
{
	$keep = 7;
}

if (!file_exists($source))
{
	fwrite(STDERR, "[railway-backup] No database at $source yet - nothing to back up.\n");
	exit(0);
}

if (!is_dir($backupDir) && !mkdir($backupDir, 0750, true) && !is_dir($backupDir))
{
	fwrite(STDERR, "[railway-backup] Could not create $backupDir.\n");
	exit(1);
}

$target = $backupDir . '/grocy-' . date('Y-m-d-His') . '.db';

try
{
	$pdo = new PDO('sqlite:' . $source);
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('VACUUM INTO ' . $pdo->quote($target));
}
catch (Throwable $ex)
{
	fwrite(STDERR, '[railway-backup] Backup failed: ' . $ex->getMessage() . "\n");
	exit(1);
}

chmod($target, 0640);
echo '[railway-backup] Wrote ' . $target . ' (' . filesize($target) . " bytes)\n";

// Retention: keep the newest $keep files, delete the rest.
$existing = glob($backupDir . '/grocy-*.db');
sort($existing); // Timestamped names sort chronologically
$stale = array_slice($existing, 0, max(0, count($existing) - $keep));
foreach ($stale as $file)
{
	unlink($file);
	echo '[railway-backup] Removed old backup ' . $file . "\n";
}
