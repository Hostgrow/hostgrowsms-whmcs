<?php
/**
 * HOSTGROW SMS REST API client (https://your-panel/api/v1/…, Authorization: Bearer hg_live_…).
 */
namespace HostgrowSms;

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

class Api
{
    private $base;
    private $key;

    public function __construct($baseUrl, $apiKey)
    {
        $this->base = rtrim(trim((string) $baseUrl), '/');
        $this->key = trim((string) $apiKey);
    }

    public function ready()
    {
        return $this->base !== '' && $this->key !== '';
    }

    /**
     * @return array [bool ok, array data, string error, int httpCode]
     */
    public function request($method, $path, $body = null, $timeout = 15)
    {
        if (!$this->ready()) {
            return [false, [], 'Panel address or API key is missing (Addons → HOSTGROW SMS → Settings).', 0];
        }
        if (!function_exists('curl_init')) {
            return [false, [], 'The PHP cURL extension is not installed on this server.', 0];
        }
        $ch = curl_init($this->base . '/api/v1/' . ltrim($path, '/'));
        $headers = ['Authorization: Bearer ' . $this->key, 'Accept: application/json', 'User-Agent: HOSTGROW-SMS-WHMCS/1.0'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            return [false, [], 'Could not reach the SMS panel: ' . $err, 0];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return [false, [], 'Unexpected reply from the SMS panel (HTTP ' . $code . ').', $code];
        }
        if ($code >= 400 || (isset($data['status']) && $data['status'] !== 'success')) {
            $e = isset($data['error']) && is_array($data['error']) ? $data['error'] : $data;
            $msg = isset($e['message']) ? $e['message'] : (isset($data['detail']) ? $data['detail'] : 'Error (HTTP ' . $code . ')');
            if (isset($e['code'])) {
                $msg .= ' [' . $e['code'] . ']';
            }
            if (!empty($e['details'])) {
                $msg .= ' ' . json_encode($e['details']);
            }
            return [false, $data, $msg, $code];
        }
        return [true, $data, '', $code];
    }

    public function balance()
    {
        return $this->request('GET', 'sms/balance/');
    }

    public function dlt()
    {
        return $this->request('GET', 'dlt/');
    }

    public function send($mobile, $senderId, $templateId, array $variables, $reference = '', $entityId = '')
    {
        $body = ['mobile' => $mobile, 'sender_id' => $senderId, 'dlt_template_id' => $templateId, 'variables' => array_values($variables)];
        if ($reference !== '') {
            $body['client_reference'] = substr($reference, 0, 64);
        }
        if ($entityId !== '') {
            $body['dlt_entity_id'] = $entityId;
        }
        return $this->request('POST', 'sms/send/', $body, 20);
    }
}
