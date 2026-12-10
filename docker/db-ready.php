<?php
/**
 * Used by docker/entrypoint.sh: wait until MySQL answers (hosted databases can take a moment),
 * create the database if it is missing, then print how many schools it holds.
 * Reads DB_HOST, DB_PORT, DB_USER, DB_PASSWORD, DB_NAME, DB_SSL, DB_SSL_CA_FILE.
 */
mysqli_report(MYSQLI_REPORT_OFF);
$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = (int) (getenv('DB_PORT') ?: 3306);
$name = getenv('DB_NAME') ?: 'alfafln';
$ssl  = ! in_array(strtolower((string) getenv('DB_SSL')), ['', '0', 'false', 'no'], true);
$ca   = (string) getenv('DB_SSL_CA_FILE');
// no provider CA given: verify against the system's trusted certificates (TiDB Cloud uses a public CA)
if ($ssl && ($ca === '' || ! is_file($ca))) {
    foreach (['/etc/ssl/certs/ca-certificates.crt', '/etc/pki/tls/certs/ca-bundle.crt', '/etc/ssl/cert.pem'] as $sys) {
        if (is_file($sys)) {
            $ca = $sys;
            break;
        }
    }
}
for ($i = 1; $i <= 30; $i++) {
    $m     = mysqli_init();
    $flags = 0;
    if ($ssl) {
        if ($ca !== '' && is_file($ca)) {
            $m->ssl_set(null, null, $ca, null, null);
            $m->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, true);
        } else {
            $flags |= MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
        }
        $flags |= MYSQLI_CLIENT_SSL;
    }
    if (@$m->real_connect($host, getenv('DB_USER') ?: 'root', getenv('DB_PASSWORD') ?: '', null, $port, null, $flags)) {
        $m->query('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $name) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $m->select_db($name);
        $r = @$m->query('SELECT COUNT(*) FROM schools');
        echo $r ? (int) $r->fetch_row()[0] : 0;
        exit(0);
    }
    fwrite(STDERR, "database not reachable yet ({$i}/30): " . mysqli_connect_error() . ($i === 1 ? ' [tls ' . ($ssl ? ($ca !== '' ? 'verify ' . $ca : 'no-verify') : 'off') . ', user ' . (getenv('DB_USER') ?: '') . ', password length ' . strlen((string) getenv('DB_PASSWORD')) . ']' : '') . "\n");
    sleep(3);
}
fwrite(STDERR, "*** Could not reach the database at {$host}:{$port}. Check DB_HOST, DB_PORT, DB_USER, DB_PASSWORD and DB_SSL.\n");
exit(1);
