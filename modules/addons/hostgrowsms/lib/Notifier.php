<?php
/**
 * HOSTGROW SMS for WHMCS – builds the message values for an event and sends it through the SMS panel API.
 * Hooks call Notifier::fire(); it never throws, so a failed SMS can never break WHMCS.
 */
namespace HostgrowSms;

use WHMCS\Database\Capsule;

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

class Notifier
{
    const MODULE = 'hostgrowsms';
    const TAG_RE = '/\{#(var|number|numeric|alphanumeric|url|urlott|cbn|email)#\}/i';

    private static $settings = null;

    // ------------------------------------------------------------------ settings
    public static function settings()
    {
        if (self::$settings === null) {
            self::$settings = [];
            foreach (Capsule::table('tbladdonmodules')->where('module', self::MODULE)->get() as $row) {
                self::$settings[$row->setting] = $row->value;
            }
        }
        return self::$settings;
    }

    public static function setting($name, $default = '')
    {
        $s = self::settings();
        return isset($s[$name]) && $s[$name] !== '' ? $s[$name] : $default;
    }

    public static function api()
    {
        return new Api(self::setting('api_url'), self::setting('api_key'));
    }

    public static function eventConfig($event)
    {
        $row = Capsule::table('mod_hostgrowsms_events')->where('event', $event)->first();
        if (!$row) {
            return null;
        }
        $row->vars = json_decode($row->vars ?: '[]', true) ?: [];
        return $row;
    }

    // ------------------------------------------------------------------ numbers & values
    /** 91XXXXXXXXXX for an Indian mobile, else '' (the panel sends to India only). */
    public static function normalizeMobile($raw, $country = 'IN')
    {
        $d = preg_replace('/\D+/', '', (string) $raw);
        if (strlen($d) === 11 && $d[0] === '0') {
            $d = substr($d, 1);
        }
        if (strlen($d) === 12 && substr($d, 0, 2) === '91') {
            $d = substr($d, 2);
        } elseif (strlen($d) === 10 && $country && strtoupper($country) !== 'IN') {
            return '';
        }
        return (strlen($d) === 10 && strpos('6789', $d[0]) !== false) ? '91' . $d : '';
    }

    public static function tags($templateText)
    {
        preg_match_all(self::TAG_RE, (string) $templateText, $m);
        return array_map('strtolower', $m[1]);
    }

    /** Make each value fit its DLT variable type, so the panel accepts it. */
    public static function fitValue($tag, $value)
    {
        $v = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $value)));
        switch ($tag) {
            case 'number':
            case 'numeric':
                if (preg_match('/^-?\d+\.\d+$/', $v)) {
                    $v = (string) round((float) $v);  // 1180.00 -> 1180 (digits only allowed)
                }
                $v = preg_replace('/\D+/', '', $v);
                return $v === '' ? '0' : substr($v, 0, 40);
            case 'alphanumeric':
                $v = trim(preg_replace('/[^A-Za-z0-9 ]+/', '', $v));
                return $v === '' ? 'NA' : substr($v, 0, 40);
            case 'var':
                $v = function_exists('mb_substr') ? mb_substr($v, 0, 30) : substr($v, 0, 30);
                return $v === '' ? '-' : $v;
            default:
                return $v === '' ? '-' : substr($v, 0, 200);
        }
    }

    public static function render($text, array $ctx)
    {
        return preg_replace_callback('/\{([a-z_]+)\}/', function ($m) use ($ctx) {
            if (array_key_exists($m[1], $ctx)) {
                return (string) $ctx[$m[1]];
            }
            // a known field without a value here (e.g. {firstname} for a plain number) becomes empty
            return in_array($m[1], self::knownFields(), true) ? '' : $m[0];
        }, (string) $text);
    }

    public static function knownFields()
    {
        static $all = null;
        if ($all === null) {
            $all = Events::CLIENT_FIELDS;
            foreach (Events::all() as $def) {
                $all = array_merge($all, $def[2]);
            }
            $all = array_values(array_unique($all));
        }
        return $all;
    }

    private static function money($v)
    {
        return number_format((float) $v, 2, '.', '');
    }

    private static function date($v)
    {
        $t = strtotime((string) $v);
        return ($t && substr((string) $v, 0, 4) !== '0000') ? date('d-m-Y', $t) : '';
    }

    // ------------------------------------------------------------------ context builders
    public static function config($name)
    {
        return (string) Capsule::table('tblconfiguration')->where('setting', $name)->value('value');
    }

    public static function clientContext($clientId)
    {
        $c = Capsule::table('tblclients')->where('id', (int) $clientId)->first();
        if (!$c) {
            return null;
        }
        return [
            'clientid' => $c->id, 'firstname' => $c->firstname, 'lastname' => $c->lastname,
            'fullname' => trim($c->firstname . ' ' . $c->lastname), 'companyname' => $c->companyname, 'email' => $c->email,
            'credit' => self::money($c->credit), 'company' => self::config('CompanyName'), 'url' => rtrim(self::config('SystemURL'), '/'),
            '_mobile' => self::normalizeMobile($c->phonenumber, $c->country), '_phone_raw' => $c->phonenumber,
        ];
    }

    public static function invoiceContext($invoiceId)
    {
        $i = Capsule::table('tblinvoices')->where('id', (int) $invoiceId)->first();
        if (!$i) {
            return [null, []];
        }
        $gw = Capsule::table('tblpaymentgateways')->where('gateway', $i->paymentmethod)->where('setting', 'name')->value('value');
        return [$i->userid, ['invoiceid' => $i->id, 'invoicenum' => $i->invoicenum ?: $i->id, 'total' => self::money($i->total),
                             'duedate' => self::date($i->duedate), 'paymentmethod' => $gw ?: $i->paymentmethod]];
    }

    public static function serviceContext($serviceId)
    {
        $s = Capsule::table('tblhosting')->where('id', (int) $serviceId)->first();
        if (!$s) {
            return [null, []];
        }
        $p = Capsule::table('tblproducts')->where('id', $s->packageid)->value('name');
        return [$s->userid, ['serviceid' => $s->id, 'productname' => $p, 'domain' => $s->domain, 'username' => $s->username,
                             'ip' => $s->dedicatedip]];
    }

    public static function ticketContext($ticketId)
    {
        $t = Capsule::table('tbltickets')->where('id', (int) $ticketId)->first();
        if (!$t) {
            return [null, []];
        }
        $dept = Capsule::table('tblticketdepartments')->where('id', $t->did)->value('name');
        return [$t->userid, ['ticketid' => $t->id, 'ticketno' => $t->tid, 'subject' => $t->title, 'department' => $dept,
                             'status' => $t->status, 'priority' => $t->urgency]];
    }

    public static function domainContext($domainId)
    {
        $d = Capsule::table('tbldomains')->where('id', (int) $domainId)->first();
        if (!$d) {
            return [null, []];
        }
        return [$d->userid, ['domain' => $d->domain, 'expirydate' => self::date($d->expirydate)]];
    }

    public static function orderContext($orderId)
    {
        $o = Capsule::table('tblorders')->where('id', (int) $orderId)->first();
        if (!$o) {
            return [null, []];
        }
        return [$o->userid, ['orderid' => $o->id, 'ordernumber' => $o->ordernum, 'amount' => self::money($o->amount),
                             'invoiceid' => $o->invoiceid]];
    }

    private static function optedOut($clientId)
    {
        $name = self::setting('optout_field');
        if ($name === '') {
            return false;
        }
        $fieldId = Capsule::table('tblcustomfields')->where('type', 'client')->where('fieldname', $name)->value('id');
        if (!$fieldId) {
            return false;
        }
        $v = strtolower((string) Capsule::table('tblcustomfieldsvalues')->where('fieldid', $fieldId)->where('relid', $clientId)->value('value'));
        return in_array($v, ['on', 'yes', '1', 'true'], true);
    }

    // ------------------------------------------------------------------ sending
    /**
     * Send the SMS for an event. $reference keeps the same event from being sent twice
     * (the panel returns the first message for a repeated client_reference).
     */
    public static function fire($event, $clientId, array $extra, $reference)
    {
        try {
            $cfg = self::eventConfig($event);
            if (!$cfg || !$cfg->enabled || $cfg->template_id === '') {
                return;
            }
            $all = Events::all();
            $who = isset($all[$event]) ? $all[$event][1] : 'client';
            $ctx = $clientId ? self::clientContext($clientId) : null;
            $ctx = array_merge($ctx ?: ['company' => self::config('CompanyName'), 'url' => rtrim(self::config('SystemURL'), '/')], $extra);
            $tags = self::tags($cfg->template_text);
            $values = [];
            foreach ($tags as $i => $tag) {
                $values[] = self::fitValue($tag, self::render(isset($cfg->vars[$i]) ? $cfg->vars[$i] : '', $ctx));
            }
            $sender = $cfg->sender !== '' ? $cfg->sender : self::setting('default_sender');
            $ref = 'whmcs-' . $event . '-' . $reference;
            if ($who === 'admin') {
                $n = 0;
                foreach (preg_split('/[\s,;]+/', self::setting('admin_mobiles')) as $raw) {
                    $mobile = self::normalizeMobile($raw);
                    if ($mobile !== '') {
                        self::sendOne($event, null, $mobile, $sender, $cfg->template_id, $values, $ref . '-a' . (++$n));
                    }
                }
                return;
            }
            if (empty($ctx['clientid'])) {
                return;
            }
            if (self::optedOut($ctx['clientid'])) {
                self::log($event, $ctx['clientid'], '', $cfg->template_id, '', 'skipped', 'Client turned SMS off', $ref);
                return;
            }
            if (empty($ctx['_mobile'])) {
                self::log($event, $ctx['clientid'], (string) $ctx['_phone_raw'], $cfg->template_id, '', 'skipped',
                          'No valid Indian mobile number on the client profile', $ref);
                return;
            }
            self::sendOne($event, $ctx['clientid'], $ctx['_mobile'], $sender, $cfg->template_id, $values, $ref);
        } catch (\Throwable $e) {
            self::log($event, $clientId, '', '', '', 'failed', 'Module error: ' . $e->getMessage(), (string) $reference);
        }
    }

    public static function sendOne($event, $clientId, $mobile, $sender, $templateId, array $values, $ref)
    {
        if ($sender === '') {
            self::log($event, $clientId, $mobile, $templateId, '', 'failed', 'No Sender ID chosen', $ref);
            return [false, 'No Sender ID chosen'];
        }
        list($ok, $data, $err) = self::api()->send($mobile, $sender, $templateId, $values, $ref, self::setting('entity_id'));
        $msgId = $ok && isset($data['message_id']) ? $data['message_id'] : '';
        self::log($event, $clientId, $mobile, $templateId, $msgId, $ok ? 'sent' : 'failed', $ok ? implode(' | ', $values) : $err, $ref);
        return [$ok, $ok ? $msgId : $err];
    }

    public static function log($event, $clientId, $mobile, $templateId, $messageId, $status, $info, $ref)
    {
        try {
            Capsule::table('mod_hostgrowsms_log')->insert([
                'created_at' => date('Y-m-d H:i:s'), 'event' => substr((string) $event, 0, 40), 'client_id' => (int) $clientId,
                'mobile' => substr((string) $mobile, 0, 20), 'template_id' => substr((string) $templateId, 0, 30),
                'message_id' => substr((string) $messageId, 0, 64), 'status' => $status, 'info' => substr((string) $info, 0, 500),
                'reference' => substr((string) $ref, 0, 80),
            ]);
        } catch (\Throwable $e) {
            // logging must never break WHMCS
        }
    }
}
