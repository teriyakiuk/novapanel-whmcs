<?php
/**
 * Runs every module function against a real NovaPanel server, with stand-ins
 * for the few WHMCS functions the module uses. Creates two accounts and
 * deletes them again. Not part of the download.
 *
 *   NP_HOST=panel.example.com NP_KEY=np_live_... NP_PACKAGE=Starter NP_PACKAGE2=Professional php tests/live.php
 *
 * The two packages need different disk limits.
 */

namespace WHMCS\Database {
    class Capsule
    {
        public static $rows = [];
        private $where = [];
        public static function table($t) { return new self; }
        public function where($k, $v) { $this->where[$k] = (array) $v; return $this; }
        public function whereIn($k, $v) { $this->where[$k] = $v; return $this; }
        private function match() { return array_filter(self::$rows, function ($r) { foreach ($this->where as $k => $v) { if (!in_array($r[$k], $v)) { return false; } } return true; }); }
        public function value($c) { foreach ($this->match() as $r) { return $r[$c]; } return null; }
        public function get($c) { return array_map(function ($r) { return (object) $r; }, $this->match()); }
        public function update(array $v) { foreach ($this->match() as $i => $r) { self::$rows[$i] = $v + $r; } }
    }
}

namespace {
    use WHMCS\Database\Capsule;

    error_reporting(E_ALL);
    set_error_handler(function ($n, $m, $f, $l) { throw new ErrorException($m, 0, $n, $f, $l); });
    define('WHMCS', true);
    $GLOBALS['log'] = '';
    function logModuleCall($m, $a, $req, $res, $p, $mask) { $GLOBALS['log'] .= str_replace($mask, '***', "$a $req\n$res\n"); }
    function logActivity($m) { echo "  activity: $m\n"; }
    require dirname(__DIR__) . '/modules/servers/novapanel/novapanel.php';

    $failed = 0;
    function check($what, $ok, $got = '') { global $failed; $failed += $ok ? 0 : 1; echo ($ok ? 'ok    ' : 'FAIL  ') . $what . ($got === '' ? '' : ': ' . (is_string($got) ? $got : json_encode($got))) . "\n"; }

    $id = substr(md5(uniqid('', true)), 0, 5);
    $email = "client$id@example.invalid";
    $base = ['serverid' => 1, 'serverhostname' => getenv('NP_HOST'), 'serverip' => '', 'serverport' => '', 'serverpassword' => getenv('NP_KEY'), 'serveraccesshash' => '',
        'configoption1' => getenv('NP_PACKAGE'), 'configoption2' => '', 'clientsdetails' => ['email' => $email], 'userid' => 1, 'addonId' => 0];
    Capsule::$rows = [
        ['id' => 1, 'server' => 1, 'username' => "whm$id", 'domainstatus' => 'Pending'],
        ['id' => 2, 'server' => 1, 'username' => "whm$id", 'domainstatus' => 'Pending'],
    ];
    $service = function ($n) use (&$base, $id) { return ['serviceid' => $n, 'domain' => "whmcs$n-$id.example.test", 'username' => Capsule::$rows[$n - 1]['username'], 'password' => 'Tmp"\\/&<' . $id . 'Aa1!'] + $base; };

    check('test connection', novapanel_TestConnection($base)['success']);
    check('wrong key', !($r = novapanel_TestConnection(['serverpassword' => 'np_live_wrong'] + $base))['success'], $r['error']);
    check('no key', !($r = novapanel_TestConnection(['serverpassword' => 'x'] + $base))['success'], $r['error']);
    check('IP address', !($r = novapanel_TestConnection(['serverhostname' => gethostbyname(getenv('NP_HOST'))] + $base))['success'], $r['error']);
    check('wrong port', !($r = novapanel_TestConnection(['serverport' => '443'] + $base))['success'], $r['error']);
    check('package list', isset(novapanel_ListPackages($base)[getenv('NP_PACKAGE')]), novapanel_ListPackages($base));

    check('create', ($r = novapanel_CreateAccount($service(1))) === 'success', $r);
    check('terminate while Pending is refused', strpos($r = novapanel_TerminateAccount($service(1)), 'Nothing was deleted') === 0, $r);
    check('same domain again is refused', ($r = novapanel_CreateAccount($service(1))) !== 'success', $r);
    check('unknown package is refused', ($r = novapanel_CreateAccount(['configoption1' => 'nope'] + $service(2))) !== 'success', $r);
    // Same client, so the same email; and the same username as service 1.
    check('second service of the client', ($r = novapanel_CreateAccount($service(2))) === 'success', $r);
    check('it got its own username', Capsule::$rows[1]['username'] !== Capsule::$rows[0]['username'], Capsule::$rows[1]['username']);
    Capsule::$rows[0]['domainstatus'] = Capsule::$rows[1]['domainstatus'] = 'Active';

    $area = novapanel_ClientArea($service(1))['templateVariables'];
    check('client area', count($area['np_rows']) === 4 && $area['np_email'] === $email && count($area['np_shortcuts']) === 12, $area['np_rows']);
    $words = [];
    foreach (glob(dirname(__DIR__) . '/modules/servers/novapanel/lib/lang/*.php') as $f) { $words[basename($f, '.php')] = array_keys(require $f); }
    check('every language has every text', count($words) === 11 && count(array_unique(array_map('serialize', $words))) === 1, implode(' ', array_keys($words)));
    $_SESSION['Language'] = 'romanian';
    check('client area in Romanian', novapanel_ClientArea($service(1))['templateVariables']['np_rows'][0]['label'] === 'Spațiu pe disc');
    $_SESSION['Language'] = '../english';
    check('client area in an unknown language', novapanel_ClientArea($service(1))['templateVariables']['np_rows'][0]['label'] === 'Disk space');
    $_SESSION['Language'] = '';
    $sync = novapanel_ListAccounts(['serverip' => '192.0.2.1'] + $base);
    $mine = array_values(array_filter($sync['accounts'] ?? [], function ($a) use ($id) { return $a['username'] === "whm$id"; }));
    check('sync accounts', count($mine) === 1 && $mine[0]['email'] === $email && $mine[0]['domain'] === "whmcs1-$id.example.test" && $mine[0]['product'] === getenv('NP_PACKAGE') && $mine[0]['status'] === 'Active', $mine ?: $sync);
    check('sync with a wrong key is an error, not an empty list', novapanel_ListAccounts(['serverpassword' => 'np_live_wrong'] + $base)['success'] === false);
    check('traffic graph', count($area['np_traffic']['bars'] ?? []) === 31, ['bars' => count($area['np_traffic']['bars'] ?? [])] + ($area['np_traffic'] ?? []) ? 'month ' . ($area['np_traffic']['month'] ?? 'none') . ' / ' . ($area['np_traffic']['limit'] ?? '') : '');
    check('second service email', ($a = novapanel_ClientArea($service(2))['templateVariables']['np_email']) === "admin@whmcs2-$id.example.test", $a);
    check('admin fields', count($r = novapanel_AdminServicesTabFields($service(1))) === 1, $r);
    check('single sign-on', ($r = novapanel_ServiceSingleSignOn($service(1)))['success'], preg_replace('/t=.*/', 't=...', $r['redirectTo'] ?? $r['errorMsg']));
    if (getenv('NP_SSO_FILE')) { file_put_contents(getenv('NP_SSO_FILE'), $r['redirectTo'] ?? ''); }
    $_REQUEST['np_page'] = 'email';
    check('sign-on to a page', substr(novapanel_ServiceSingleSignOn($service(1))['redirectTo'] ?? '', -10) === '&to=/email');
    $_REQUEST['np_page'] = '/evil.example';
    check('sign-on to an unknown page', strpos(novapanel_ServiceSingleSignOn($service(1))['redirectTo'] ?? '&to', '&to') === false);
    unset($_REQUEST['np_page']);
    check('change password', ($r = novapanel_ChangePassword(['password' => "New-$id-Bb2!"] + $service(1))) === 'success', $r);
    check('short password is refused', ($r = novapanel_ChangePassword(['password' => 'abc'] + $service(1))) !== 'success', $r);
    $before = $area['np_rows'][0]['limit'];
    check('change package', ($r = novapanel_ChangePackage(['configoption1' => getenv('NP_PACKAGE2')] + $service(1))) === 'success', $r);
    $after = novapanel_ClientArea($service(1))['templateVariables']['np_rows'][0]['limit'];
    check('the limits changed', $after !== $before, "$before -> $after");
    check('suspend', ($r = novapanel_SuspendAccount($service(1))) === 'success', $r);
    check('sign-on while suspended is refused', !($r = novapanel_ServiceSingleSignOn($service(1)))['success'], $r['errorMsg'] ?? '');
    check('shown as suspended', strpos($r = current(novapanel_AdminServicesTabFields($service(1))), 'Suspended') === 0, $r);
    check('unsuspend', ($r = novapanel_UnsuspendAccount($service(1))) === 'success', $r);
    novapanel_UsageUpdate($base);
    check('usage update', isset(Capsule::$rows[0]['diskusage'], Capsule::$rows[1]['disklimit']) && (Capsule::$rows[0]['bwlimit'] ?? 0) > 0 && isset(Capsule::$rows[0]['bwusage']), Capsule::$rows);
    foreach ([1, 2] as $n) { check("terminate $n", ($r = novapanel_TerminateAccount($service($n))) === 'success', $r); }
    check('terminate again', ($r = novapanel_TerminateAccount($service(1))) === 'success', $r);
    check('suspend a missing account fails', ($r = novapanel_SuspendAccount($service(1))) !== 'success', $r);

    $leaks = array_filter([getenv('NP_KEY'), $service(1)['password'], trim(json_encode($service(1)['password']), '"'), "New-$id-Bb2!", '/sso?t='], function ($s) { return strpos($GLOBALS['log'], $s) !== false; });
    check('no secrets in the module log', !$leaks && strlen($GLOBALS['log']) > 1000, $leaks ? 'LEAKED ' . count($leaks) : '');
    preg_match_all('/"[a-z_]*password":"([^"]*)"/', $GLOBALS['log'], $m);
    check('all password fields masked', array_unique($m[1]) === ['***'], array_unique($m[1]));
    exit($failed ? 1 : 0);
}
