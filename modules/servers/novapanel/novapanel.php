<?php
/**
 * NovaPanel provisioning module for WHMCS.
 *
 * Copyright 2026 NovaPanel
 * SPDX-License-Identifier: Apache-2.0
 *
 * Set-up guide: README.md, or https://novapanel.dev/docs/howto/whmcs
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/lib/Client.php';

use WHMCS\Database\Capsule;
use WHMCS\Module\Server\Novapanel\ApiException;
use WHMCS\Module\Server\Novapanel\Client;

function novapanel_MetaData()
{
    return [
        'DisplayName' => 'NovaPanel',
        'APIVersion' => '1.1',
        'RequiresServer' => true,
        'DefaultNonSSLPort' => '2087',
        'DefaultSSLPort' => '2087',
        'ServiceSingleSignOnLabel' => 'Log in to NovaPanel',
        // Sync Accounts. Every command here finds the account by username.
        'ListAccountsUniqueIdentifierDisplayName' => 'Username',
        'ListAccountsUniqueIdentifierField' => 'username',
        'ListAccountsProductField' => 'configoption1',
    ];
}

function novapanel_ConfigOptions()
{
    return [
        'Package' => [ // configoption1
            'Type' => 'text',
            'Size' => '25',
            'Loader' => 'novapanel_ListPackages',
            'SimpleMode' => true,
            'Description' => 'The hosting package on the NovaPanel server',
        ],
        'Keep backups' => [ // configoption2
            'Type' => 'yesno',
            'SimpleMode' => true,
            'Description' => 'When an account is terminated, keep its backups on the server',
        ],
    ];
}

/** Fills the Package list on the product page. WHMCS shows a thrown message. */
function novapanel_ListPackages(array $params)
{
    $list = [];
    foreach ((new Client($params, 20))->call('GET', '/packages', [], __FUNCTION__) as $package) {
        $list[$package['name']] = $package['name'];
    }

    return $list;
}

function novapanel_TestConnection(array $params)
{
    try {
        (new Client($params, 20))->call('GET', '/packages', [], __FUNCTION__);

        return ['success' => true, 'error' => ''];
    } catch (\Throwable $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/** Runs a module command and turns any error into the text WHMCS shows. */
function novapanel_run(callable $command)
{
    try {
        $command();

        return 'success';
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

function novapanel_CreateAccount(array $params)
{
    return novapanel_run(function () use ($params) {
        $api = new Client($params);
        $domain = strtolower(trim((string) $params['domain']));
        if ($domain === '') {
            throw new ApiException('This service has no domain. Set one on the service, or turn on "Require Domain" for the product.');
        }
        $payload = [
            'domain' => $domain,
            'username' => strtolower(trim((string) $params['username'])),
            'password' => (string) $params['password'],
            'email' => trim((string) ($params['clientsdetails']['email'] ?? '')),
        ];
        if (trim((string) $params['configoption1']) !== '') {
            $payload['package_id'] = $api->packageId($params['configoption1'], 'CreateAccount');
            if (!$payload['package_id']) {
                throw new ApiException('NovaPanel has no package named "' . $params['configoption1'] . '". Choose the package again on the product\'s Module Settings tab.');
            }
        }

        // An email address and a username belong to one account only in
        // NovaPanel. A client's second hosting service therefore gets
        // admin@<its domain>, and a username that is taken is replaced by one
        // the panel makes from the domain. Each is tried once.
        for ($attempt = 1; ; $attempt++) {
            try {
                $created = $api->call('POST', '/accounts', $payload, 'CreateAccount');
                break;
            } catch (ApiException $e) {
                if ($e->apiCode !== 'USER_EXISTS' || $attempt === 3) {
                    throw $e;
                }
                $fallback = 'admin@' . $domain;
                if ($payload['username'] !== '' && ($payload['email'] === $fallback || novapanel_exists($api, $payload['username']))) {
                    $payload['username'] = '';
                } elseif ($payload['email'] !== $fallback) {
                    $payload['email'] = $fallback;
                } else {
                    throw $e;
                }
            }
        }

        $username = (string) $created['account']['username'];
        if ($username !== $params['username']) {
            novapanel_saveUsername($params, $username);
        }

        // The account exists, so this is a success; but a website that could
        // not be made must not go unnoticed.
        $problems = [];
        foreach ($created['hosting']['steps'] ?? [] as $step) {
            if (in_array($step['status'], ['failed', 'blocked'], true)) {
                $problems[] = $step['step'] . (empty($step['detail']) ? '' : ' (' . $step['detail'] . ')');
            }
        }
        if (!empty($created['warning'])) {
            $problems[] = $created['warning'];
        }
        if ($problems && function_exists('logActivity')) {
            logActivity('NovaPanel created the account ' . $username . ' for ' . $domain . ', but these steps did not complete: ' . implode('; ', $problems)
                . ' - Service ID: ' . (int) $params['serviceid'], (int) ($params['userid'] ?? 0));
        }
    });
}

function novapanel_exists(Client $api, $username)
{
    try {
        $api->account($username, 'CreateAccount');

        return true;
    } catch (ApiException $e) {
        if ($e->apiCode === 'NOT_FOUND') {
            return false;
        }
        throw $e;
    }
}

function novapanel_saveUsername(array $params, $username)
{
    if (!empty($params['addonId'])) {
        $params['model']->serviceProperties->save(['username' => $username]);

        return;
    }
    Capsule::table('tblhosting')->where('id', (int) $params['serviceid'])->update(['username' => $username]);
}

/** One call on this service's account. */
function novapanel_onAccount(array $params, $method, $suffix, $action, array $data = [])
{
    $api = new Client($params);
    $account = $api->account($params['username'], $action);

    return $api->call($method, '/users/' . rawurlencode($account['id']) . $suffix, $data, $action);
}

function novapanel_SuspendAccount(array $params)
{
    return novapanel_run(function () use ($params) {
        novapanel_onAccount($params, 'POST', '/suspend', 'SuspendAccount');
    });
}

function novapanel_UnsuspendAccount(array $params)
{
    return novapanel_run(function () use ($params) {
        novapanel_onAccount($params, 'POST', '/unsuspend', 'UnsuspendAccount');
    });
}

/** Deletes the account with its websites, databases, mail and files. */
function novapanel_TerminateAccount(array $params)
{
    return novapanel_run(function () use ($params) {
        // A service that was never set up can carry the username of somebody
        // else's account: a failed Create because the name was taken, say.
        if (empty($params['addonId'])
            && Capsule::table('tblhosting')->where('id', (int) $params['serviceid'])->value('domainstatus') === 'Pending') {
            throw new ApiException('Nothing was deleted: this service is still Pending, so WHMCS never set up an account for it. If the account "' . $params['username'] . '" really belongs to it, set the service to Active first.');
        }
        try {
            novapanel_onAccount($params, 'DELETE', ($params['configoption2'] ?? '') === 'on' ? '?keep_backups=true' : '', 'TerminateAccount');
        } catch (ApiException $e) {
            // Already gone. An error here would keep the service active, and
            // the daily run would try again for ever.
            if ($e->apiCode !== 'NOT_FOUND') {
                throw $e;
            }
        }
    });
}

function novapanel_ChangePassword(array $params)
{
    return novapanel_run(function () use ($params) {
        novapanel_onAccount($params, 'POST', '/password', 'ChangePassword', ['password' => (string) $params['password']]);
    });
}

function novapanel_ChangePackage(array $params)
{
    return novapanel_run(function () use ($params) {
        $id = (new Client($params))->packageId($params['configoption1'], 'ChangePackage');
        if (!$id) {
            throw new ApiException('NovaPanel has no package named "' . $params['configoption1'] . '". Choose the package again on the product\'s Module Settings tab.');
        }
        novapanel_onAccount($params, 'PUT', '', 'ChangePackage', ['package_id' => $id]);
    });
}

/**
 * The button that signs a customer (or staff) straight into the account.
 *
 * With np_page in the request (the shortcuts on the service page) the panel
 * opens on that page. Panels before 2.4.7 ignore it and open the home page.
 */
function novapanel_ServiceSingleSignOn(array $params)
{
    try {
        $link = novapanel_onAccount($params, 'POST', '/login-link', 'ServiceSingleSignOn');

        $page = isset($_REQUEST['np_page']) && is_string($_REQUEST['np_page']) ? $_REQUEST['np_page'] : '';
        $shortcuts = require __DIR__ . '/lib/shortcuts.php';

        return ['success' => true, 'redirectTo' => $link['url'] . (isset($shortcuts[$page]) ? '&to=/' . $page : '')];
    } catch (\Throwable $e) {
        return ['success' => false, 'errorMsg' => $e->getMessage()];
    }
}

/** The link next to the server under System Settings > Servers. */
function novapanel_AdminLink(array $params)
{
    try {
        $url = htmlspecialchars((new Client($params))->adminUrl(), ENT_QUOTES);

        return '<a href="' . $url . '/" target="_blank" rel="noopener" class="btn btn-default btn-sm">NovaPanel admin</a>';
    } catch (\Throwable $e) {
        return '';
    }
}

/**
 * Daily: disk space and this month's traffic per account, in MB, 0 = unlimited.
 *
 * Traffic needs NovaPanel 2.4.7. Older panels report it from the current
 * access log only, which is not the month WHMCS bills overages from, so
 * nothing is sent for them.
 */
function novapanel_UsageUpdate(array $params)
{
    $api = new Client($params);
    $ids = array_column($api->accounts('UsageUpdate'), 'id', 'username');

    $services = Capsule::table('tblhosting')->where('server', (int) $params['serverid'])
        ->whereIn('domainstatus', ['Active', 'Suspended'])->get(['id', 'username']);
    $calls = 0;
    foreach ($services as $service) {
        $id = $ids[strtolower((string) $service->username)] ?? null;
        if (!$id) {
            continue;
        }
        if (++$calls % 500 === 0) {
            sleep(60); // the panel accepts 600 calls a minute from one key
        }
        try {
            $usage = $api->call('GET', '/users/' . rawurlencode($id) . '/usage', [], 'UsageUpdate');
        } catch (ApiException $e) {
            continue; // logged; one account must not stop the others
        }
        $update = [
            'diskusage' => (int) $usage['disk_used_mb'],
            'disklimit' => (int) $usage['disk_quota_mb'],
            'lastupdate' => date('Y-m-d H:i:s'),
        ];
        if (isset($usage['traffic_days'])) {
            $update['bwusage'] = (int) $usage['bandwidth_mb'];
            $update['bwlimit'] = (int) ($usage['limits']['bandwidth_mb'] ?? 0);
        }
        Capsule::table('tblhosting')->where('id', $service->id)->update($update);
    }
}

/**
 * System Settings > Servers > Sync Accounts: every account on the server.
 *
 * WHMCS offers to terminate a service whose account is not in the list, so
 * this returns the whole list or an error, never a part of it.
 */
function novapanel_ListAccounts(array $params)
{
    try {
        $api = new Client($params);
        $packages = array_column($api->call('GET', '/packages', [], 'ListAccounts'), 'name', 'id');
        $list = [];
        foreach ($api->accounts('ListAccounts') as $account) {
            if (!array_key_exists('domain', $account)) {
                throw new ApiException('Sync Accounts needs NovaPanel 2.4.7 or newer. Update the panel first.');
            }
            $list[] = [
                'email' => $account['email'],
                'username' => $account['username'],
                'domain' => $account['domain'],
                'uniqueIdentifier' => $account['username'],
                'product' => $packages[$account['package_id'] ?? ''] ?? '',
                'primaryip' => (string) ($params['serverip'] ?? ''),
                'created' => date('Y-m-d H:i:s', strtotime($account['created_at'])),
                'status' => $account['is_active'] ? 'Active' : 'Suspended', // WHMCS\Service\Status
            ];
        }

        return ['success' => true, 'accounts' => $list];
    } catch (\Throwable $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/** The account's live state, on the service page of the admin area. */
function novapanel_AdminServicesTabFields(array $params)
{
    if ((string) $params['username'] === '') {
        return [];
    }
    try {
        $api = new Client($params, 10);
        $account = $api->account($params['username'], 'AdminServicesTabFields');
        $usage = $api->call('GET', '/users/' . rawurlencode($account['id']) . '/usage', [], 'AdminServicesTabFields');
        $parts = [];
        foreach (novapanel_usageRows($usage, novapanel_lang('english')) as $row) {
            $parts[] = $row['label'] . ': ' . $row['used'] . ' / ' . $row['limit'];
        }
        $text = ($account['suspended'] ? 'Suspended' : 'Active') . ' - ' . $account['email'] . "\n" . implode(', ', $parts);
    } catch (\Throwable $e) {
        $text = $e->getMessage();
    }

    return ['On the NovaPanel server' => nl2br(htmlspecialchars($text, ENT_QUOTES))];
}

/** The texts of the customer's page, in English where a language has none. */
function novapanel_lang($language)
{
    $language = strtolower((string) $language);
    if (strpos($language, 'portuguese') === 0) { // portuguese-br, portuguese-pt
        $language = 'portuguese';
    }
    $texts = require __DIR__ . '/lib/lang/english.php';
    $file = __DIR__ . '/lib/lang/' . $language . '.php';

    return preg_match('/^[a-z]+$/', $language) && is_file($file) ? (require $file) + $texts : $texts;
}

/** What the customer sees on the service page, in the language they use. */
function novapanel_ClientArea(array $params)
{
    // The language picked in the page's menu, then the client's own, then the site's.
    $lang = novapanel_lang(($_SESSION['Language'] ?? '') ?: ($params['clientsdetails']['language'] ?? '') ?: ($GLOBALS['CONFIG']['Language'] ?? ''));
    $vars = [
        'np_lang' => $lang,
        'np_id' => (int) $params['serviceid'], 'np_username' => $params['username'], 'np_email' => '',
        'np_server' => (string) ($params['serverhostname'] ?? ''), 'np_suspended' => false,
        'np_shortcuts' => [], 'np_rows' => [], 'np_traffic' => null,
    ];
    try {
        $api = new Client($params, 10);
        $account = $api->account($params['username'], 'ClientArea');
        $usage = $api->call('GET', '/users/' . rawurlencode($account['id']) . '/usage', [], 'ClientArea');
        $vars['np_email'] = $account['email'];
        $vars['np_suspended'] = (bool) $account['suspended'];
        $vars['np_rows'] = novapanel_usageRows($usage, $lang);
        $vars['np_traffic'] = novapanel_traffic($usage, $lang);
        foreach (require __DIR__ . '/lib/shortcuts.php' as $page => $shortcut) {
            // Not a page the package gives nothing on.
            $limit = $usage['limits'][['email' => 'email_accounts', 'databases' => 'databases'][$page] ?? ''] ?? null;
            if ($limit !== 0) {
                $vars['np_shortcuts'][] = ['page' => $page, 'label' => $lang['page_' . $page] ?? $shortcut[0], 'icon' => $shortcut[1]];
            }
        }
    } catch (\Throwable $e) {
        // The page still shows; the reason is in the module log, for staff.
    }

    return ['tabOverviewModuleOutputTemplate' => 'templates/overview.tpl', 'templateVariables' => $vars];
}

function novapanel_size($bytes)
{
    foreach (['GB' => 1073741824, 'MB' => 1048576, 'KB' => 1024] as $unit => $size) {
        if ($bytes >= $size) {
            return round($bytes / $size, $bytes >= 100 * $size ? 0 : 1) . ' ' . $unit;
        }
    }

    return (int) $bytes . ' B';
}

/** The traffic graph: a bar per day, or null on a panel before 2.4.7. */
function novapanel_traffic(array $usage, array $lang)
{
    $days = $usage['traffic_days'] ?? [];
    if (!$days) {
        return null;
    }
    $max = max(array_column($days, 'bytes'));
    $bars = [];
    foreach ($days as $day) {
        $bars[] = [
            'date' => date($lang['date'], strtotime($day['date'])), 'size' => novapanel_size($day['bytes']), 'requests' => number_format($day['requests']),
            // Always visible when there was any traffic at all.
            'height' => $day['bytes'] > 0 ? max(2, round($day['bytes'] / $max * 100, 1)) : 0,
        ];
    }
    $limit = (int) ($usage['limits']['bandwidth_mb'] ?? 0);

    return [
        'bars' => $bars, 'max' => novapanel_size($max), 'empty' => $max === 0, 'month' => novapanel_size($usage['bytes_out']),
        'limit' => $limit > 0 ? novapanel_size($limit * 1048576) : '', 'first' => $bars[0]['date'], 'last' => $bars[count($bars) - 1]['date'],
        'percent' => $limit > 0 ? min(100, (int) round($usage['bytes_out'] / 1048576 / $limit * 100)) : null,
    ];
}

/** Usage figures as rows of label, used, limit and percent (null = unlimited). */
function novapanel_usageRows(array $usage, array $lang)
{
    $disk = (int) ($usage['disk_used_mb'] ?? 0);
    $quota = (int) ($usage['disk_quota_mb'] ?? 0);
    $rows = [[
        'label' => $lang['disk'], 'used' => $disk ? novapanel_size($disk * 1048576) : '0 MB', 'limit' => $quota > 0 ? novapanel_size($quota * 1048576) : $lang['unlimited'],
        'percent' => $quota > 0 ? min(100, (int) round($disk / $quota * 100)) : null,
    ]];
    foreach (['sites' => 'sites', 'databases' => 'databases', 'email_accounts' => 'mailboxes'] as $key => $label) {
        $used = (int) ($usage[$key] ?? 0);
        $limit = $usage['limits'][$key] ?? null; // missing = unlimited, 0 = none allowed
        $rows[] = [
            'label' => $lang[$label], 'used' => (string) $used, 'limit' => $limit === null ? $lang['unlimited'] : (string) $limit,
            'percent' => $limit === null ? null : ($limit > 0 ? min(100, (int) round($used / $limit * 100)) : 0),
        ];
    }

    return $rows;
}
