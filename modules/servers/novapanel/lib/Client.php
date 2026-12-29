<?php
/**
 * NovaPanel API client for the WHMCS module.
 *
 * Copyright 2026 NovaPanel
 * SPDX-License-Identifier: Apache-2.0
 */

namespace WHMCS\Module\Server\Novapanel;

/** An error whose message can be shown to WHMCS staff as it is. */
class ApiException extends \Exception
{
    /** @var string the panel's own error code, e.g. NOT_FOUND */
    public $apiCode;

    public function __construct($message, $apiCode = '')
    {
        parent::__construct($message);
        $this->apiCode = $apiCode;
    }
}

class Client
{
    private $host;
    private $port;
    private $key;
    private $timeout;

    public function __construct(array $params, $timeout = 120)
    {
        $this->host = trim((string) (($params['serverhostname'] ?? '') ?: ($params['serverip'] ?? '')));
        $this->port = (int) ($params['serverport'] ?? 0) ?: 2087;
        $this->timeout = $timeout;

        // The Password field is where the key belongs: WHMCS encrypts it in
        // its database. A key in Access Hash works too.
        foreach (['serverpassword', 'serveraccesshash'] as $field) {
            $value = preg_replace('/\s+/', '', (string) ($params[$field] ?? ''));
            if (strpos($value, 'np_') === 0) {
                $this->key = $value;
                break;
            }
        }
        if ($this->host === '') {
            throw new ApiException('No NovaPanel server is set for this service. Choose one, or add its hostname under System Settings > Servers.');
        }
        if (!$this->key) {
            throw new ApiException('No NovaPanel API key is set on this server. Create one in NovaPanel under Settings > API Keys and paste it into the Password field of the server in WHMCS. It starts with np_live_.');
        }
    }

    public function adminUrl()
    {
        return 'https://' . $this->host . ':' . $this->port;
    }

    /**
     * Make one API call and return its "data".
     *
     * @param array  $data     query for GET, JSON body otherwise
     * @param string $action   the module function, for the WHMCS module log
     */
    public function call($method, $path, array $data = [], $action = '')
    {
        $url = $this->adminUrl() . '/api/v1' . $path;
        if ($method === 'GET' && $data) {
            $url .= '?' . http_build_query($data);
        }
        $headers = ['X-API-Key: ' . $this->key, 'Accept: application/json'];
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min(15, $this->timeout),
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false, // never carry the key elsewhere
        ];
        if ($method !== 'GET') {
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_POSTFIELDS] = $data ? json_encode($data) : '{}';
        }
        $options[CURLOPT_HTTPHEADER] = $headers;

        $curl = curl_init();
        curl_setopt_array($curl, $options);
        $body = curl_exec($curl);
        $errno = curl_errno($curl);
        $error = curl_error($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        unset($curl);

        $json = is_string($body) ? json_decode($body, true) : null;
        $this->log($action ?: $path, $method . ' ' . $url, $data, $body === false ? $error : $body, $json);

        if ($body === false) {
            if (in_array($errno, [35, 51, 60], true)) { // TLS handshake, wrong name, untrusted
                throw new ApiException('No trusted https connection to ' . $this->adminUrl() . ' (' . $error . '). In WHMCS, use the panel\'s hostname, not its IP address, and check that the address opens in a browser without a warning.');
            }
            throw new ApiException('Could not reach NovaPanel at ' . $this->adminUrl() . ' (' . $error . '). Check the hostname, and that port ' . $this->port . ' is open for this WHMCS server.');
        }
        if ($status >= 400 && isset($json['error']['message'])) {
            $code = (string) ($json['error']['code'] ?? '');
            $message = (string) $json['error']['message'];
            if ($code === 'TIER_REQUIRED') {
                $message = 'The licence of this NovaPanel server does not include API access. It needs a Pro or Developer licence. (' . $message . ')';
            } elseif ($status === 401) {
                $message = 'NovaPanel refused the API key. Check that it was copied whole and has not been deleted in the panel. (' . $message . ')';
            }
            throw new ApiException($message, $code);
        }
        if ($status >= 400 || !is_array($json) || !array_key_exists('data', $json)) {
            throw new ApiException($this->adminUrl() . ' did not answer like a NovaPanel admin panel (HTTP ' . $status . '). Check the hostname and the port; the admin panel is on 2087 by default.');
        }

        return is_array($json['data']) ? $json['data'] : [];
    }

    /** Every customer account on the server. */
    public function accounts($action = '')
    {
        $all = [];
        $page = 1;
        do {
            $users = $this->call('GET', '/users', ['page' => $page++, 'per_page' => 200], $action);
            foreach ($users as $user) {
                $all[$user['id']] = $user; // by id: a new account moves the pages on
            }
        } while (count($users) === 200);

        return array_values($all);
    }

    /** The account with this username: id, email, suspended. */
    public function account($username, $action = '')
    {
        if ((string) $username === '') {
            throw new ApiException('This service has no username yet, so there is no account to work on.', 'NOT_FOUND');
        }
        try {
            return $this->call('GET', '/users/lookup', ['username' => $username], $action);
        } catch (ApiException $e) {
            if ($e->apiCode === 'NOT_FOUND') {
                throw new ApiException('There is no account named "' . $username . '" on this NovaPanel server.', 'NOT_FOUND');
            }
            throw $e;
        }
    }

    /** The id of the hosting package with this name, or null. */
    public function packageId($name, $action = '')
    {
        foreach ($this->call('GET', '/packages', [], $action) as $package) {
            if (strcasecmp(trim((string) $package['name']), trim((string) $name)) === 0) {
                return $package['id'];
            }
        }

        return null;
    }

    /** Write to WHMCS's module log, without the key, passwords or login links. */
    private function log($action, $request, array $data, $response, $json)
    {
        if (!function_exists('logModuleCall')) {
            return;
        }
        logModuleCall('novapanel', $action, $request . ($data ? "\n" . json_encode(self::redact($data)) : ''),
            is_array($json) ? json_encode(self::redact($json)) : $response, '', [$this->key]);
    }

    private static function redact(array $data)
    {
        array_walk_recursive($data, function (&$value, $key) {
            if (stripos((string) $key, 'password') !== false && is_string($value)
                || $key === 'url' && strpos((string) $value, '/sso?') !== false) {
                $value = '***';
            }
        });

        return $data;
    }
}
