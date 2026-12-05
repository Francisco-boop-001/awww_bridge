<?php
declare(strict_types=1);

if (getenv('WSL_DISTRO_NAME') !== 'DwemerAI4Skyrim3-test2' || PHP_SAPI !== 'cli') {
    throw new RuntimeException('Integration fixtures run on the disposable WSL clone only');
}
$fixtureDb = getenv('AWWW_FIXTURE_DB');
if (!is_string($fixtureDb) || preg_match('/\Achim_awww_test_[0-9]+_[0-9]+\z/', $fixtureDb) !== 1) {
    throw new RuntimeException('Missing disposable fixture database');
}
$pg = pg_connect("dbname=$fixtureDb user=postgres connect_timeout=3");
if (!$pg || pg_dbname($pg) !== $fixtureDb) {
    throw new RuntimeException('Could not connect to the disposable fixture database');
}

$core = '/var/www/html/HerikaServer';
require_once $core . '/lib/postgresql.class.php';
require_once $core . '/lib/settings.php';
require_once $core . '/lib/core/npc_master.class.php';
require_once $core . '/lib/chat_helper_functions.php';
require_once dirname(__DIR__) . '/support.php';

// Core's constructor always connects to its main database. Bind the real adapter to this fixture's peer connection.
$sql = new ReflectionClass(sql::class);
$GLOBALS['db'] = $sql->newInstanceWithoutConstructor();
$sql->getProperty('link')->setValue(null, $pg);

$GLOBALS['PLAYER_NAME'] = 'Dova';
$GLOBALS['CACHE_PEOPLE_LIMITED'] = '';
$GLOBALS['CACHE_PEOPLE'] = '';
$GLOBALS['CACHE_LOCATION'] = '';
$GLOBALS['CACHE_PARTY'] = '[]';

function finishFixture(): never
{
    global $checks, $failures;
    foreach ($failures as $label) {
        fwrite(STDERR, "FAIL $label\n");
    }
    if ($failures !== []) {
        exit(1);
    }
    echo "OK $checks integration checks\n";
    exit(0);
}
