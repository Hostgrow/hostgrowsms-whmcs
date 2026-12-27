<?php
/**
 * HOSTGROW SMS for WHMCS
 *
 * Sends DLT-approved SMS from WHMCS (invoices, payments, services, domains, tickets, admin alerts)
 * through your HOSTGROW SMS panel's REST API.
 *
 * Install: upload the "hostgrowsms" folder to <whmcs>/modules/addons/, then
 * Setup → Addon Modules (System Settings → Addon Modules) → HOSTGROW SMS → Activate → Configure.
 */

use HostgrowSms\Events;
use HostgrowSms\Notifier;
use WHMCS\Database\Capsule;

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/lib/Api.php';
require_once __DIR__ . '/lib/Events.php';
require_once __DIR__ . '/lib/Notifier.php';

function hostgrowsms_config()
{
    return [
        'name' => 'HOSTGROW SMS',
        'description' => 'Send DLT-approved SMS for invoices, payments, services, domains and tickets through your HOSTGROW SMS panel.',
        'author' => 'HOSTGROW SMS',
        'language' => 'english',
        'version' => '1.0.0',
        'fields' => [
            'api_url' => ['FriendlyName' => 'SMS panel address', 'Type' => 'text', 'Size' => '50', 'Default' => 'https://sms.hostgrow.in',
                          'Description' => 'Your HOSTGROW SMS panel, e.g. https://sms.hostgrow.in'],
            'api_key' => ['FriendlyName' => 'API key', 'Type' => 'password', 'Size' => '60',
                          'Description' => 'Panel → Developer → API keys → Create key (starts with hg_live_)'],
            'default_sender' => ['FriendlyName' => 'Default Sender ID', 'Type' => 'text', 'Size' => '12',
                                 'Description' => 'Approved 6-letter DLT header, e.g. HGSMSX (each event can use its own)'],
            'entity_id' => ['FriendlyName' => 'DLT Entity ID', 'Type' => 'text', 'Size' => '25', 'Description' => 'Optional — the panel uses the one on the template'],
            'admin_mobiles' => ['FriendlyName' => 'Admin mobile numbers', 'Type' => 'textarea', 'Rows' => '2', 'Cols' => '40',
                                'Description' => 'For "Admin: …" alerts. Comma separated, e.g. 9876543210, 9123456789'],
            'expiry_days' => ['FriendlyName' => 'Domain expiry reminder days', 'Type' => 'text', 'Size' => '15', 'Default' => '30,7,1',
                              'Description' => 'Days before expiry (daily cron)'],
            'optout_field' => ['FriendlyName' => 'Client opt-out field', 'Type' => 'text', 'Size' => '30',
                               'Description' => 'Optional: name of a client tick-box custom field, e.g. "No SMS". Ticked = no SMS to that client'],
            'log_days' => ['FriendlyName' => 'Keep SMS log (days)', 'Type' => 'text', 'Size' => '5', 'Default' => '90'],
        ],
    ];
}

function hostgrowsms_activate()
{
    try {
        $schema = Capsule::schema();
        if (!$schema->hasTable('mod_hostgrowsms_events')) {
            $schema->create('mod_hostgrowsms_events', function ($t) {
                $t->string('event', 40)->primary();
                $t->boolean('enabled')->default(false);
                $t->string('sender', 11)->default('');
                $t->string('template_id', 30)->default('');
                $t->text('template_text')->nullable();
                $t->text('vars')->nullable();
            });
        }
        if (!$schema->hasTable('mod_hostgrowsms_log')) {
            $schema->create('mod_hostgrowsms_log', function ($t) {
                $t->increments('id');
                $t->dateTime('created_at')->index();
                $t->string('event', 40)->default('');
                $t->integer('client_id')->default(0)->index();
                $t->string('mobile', 20)->default('');
                $t->string('template_id', 30)->default('');
                $t->string('message_id', 64)->default('');
                $t->string('status', 10)->default('')->index();
                $t->string('info', 500)->default('');
                $t->string('reference', 80)->default('');
            });
        }
        return ['status' => 'success', 'description' => 'HOSTGROW SMS is active. Open Addons → HOSTGROW SMS to choose a template for each event.'];
    } catch (\Throwable $e) {
        return ['status' => 'error', 'description' => 'Could not create the tables: ' . $e->getMessage()];
    }
}

function hostgrowsms_deactivate()
{
    // Settings and the SMS log are kept, so re-activating brings everything back.
    return ['status' => 'success', 'description' => 'HOSTGROW SMS is switched off. Your event settings and SMS log were kept.'];
}

function hostgrowsms_upgrade($vars)
{
    hostgrowsms_activate();
}

// ====================================================================== admin page
function hostgrowsms_h($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function hostgrowsms_token_field()
{
    return function_exists('generate_token') ? generate_token('form') : '';
}

function hostgrowsms_check_token()
{
    if (function_exists('check_token')) {
        check_token('WHMCS.admin.default');
    }
}

function hostgrowsms_output($vars)
{
    $base = $vars['modulelink'];
    $tab = isset($_GET['tab']) ? preg_replace('/[^a-z]/', '', $_GET['tab']) : 'dashboard';
    $tabs = ['dashboard' => 'Dashboard', 'events' => 'SMS events', 'send' => 'Send SMS', 'logs' => 'SMS log', 'help' => 'Help'];
    if (!isset($tabs[$tab])) {
        $tab = 'dashboard';
    }
    $notice = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        hostgrowsms_check_token();
        $notice = hostgrowsms_handle_post($tab);
    }
    echo '<style>.hgs-card{background:#fff;border:1px solid #e3e6ef;border-radius:8px;padding:16px;margin-bottom:16px}
.hgs-kpi{display:inline-block;min-width:170px;margin:0 12px 12px 0;padding:12px 16px;border-radius:8px;background:#f6f7fb;border:1px solid #e3e6ef}
.hgs-kpi b{display:block;font-size:22px}.hgs-chip{display:inline-block;padding:1px 7px;margin:2px;border-radius:10px;background:#eef0fb;color:#4338ca;cursor:pointer;font-family:monospace;font-size:11px}
.hgs-tpl{font-size:12px;color:#555;background:#fafafa;border:1px dashed #ddd;border-radius:6px;padding:6px 8px;margin-top:6px;white-space:pre-wrap}
.hgs-vars input{margin-top:4px}.hgs-ev td{vertical-align:top!important}.hgs-muted{color:#888;font-size:12px}</style>';
    echo '<ul class="nav nav-tabs" style="margin-bottom:16px">';
    foreach ($tabs as $k => $label) {
        echo '<li class="' . ($k === $tab ? 'active' : '') . '"><a href="' . $base . '&tab=' . $k . '">' . $label . '</a></li>';
    }
    echo '</ul>' . $notice;
    $fn = 'hostgrowsms_tab_' . $tab;
    $fn($base);
}

function hostgrowsms_alert($type, $msg)
{
    return '<div class="alert alert-' . $type . '">' . $msg . '</div>';
}

function hostgrowsms_dlt(&$error)
{
    list($ok, $data, $err) = Notifier::api()->dlt();
    if (!$ok) {
        $error = $err;
        return ['sender_ids' => [], 'templates' => []];
    }
    return $data['data'];
}

function hostgrowsms_handle_post($tab)
{
    if ($tab === 'events') {
        $posted = isset($_POST['ev']) && is_array($_POST['ev']) ? $_POST['ev'] : [];
        foreach (Events::all() as $key => $def) {
            $p = isset($posted[$key]) ? $posted[$key] : [];
            $vars = isset($p['vars']) && is_array($p['vars']) ? array_values(array_map('strval', $p['vars'])) : [];
            $row = [
                'enabled' => !empty($p['enabled']) ? 1 : 0,
                'sender' => substr(trim(isset($p['sender']) ? $p['sender'] : ''), 0, 11),
                'template_id' => substr(trim(isset($p['template_id']) ? $p['template_id'] : ''), 0, 30),
                'template_text' => isset($p['template_text']) ? (string) $p['template_text'] : '',
                'vars' => json_encode($vars),
            ];
            if ($row['enabled'] && $row['template_id'] === '') {
                $row['enabled'] = 0;
            }
            if (Capsule::table('mod_hostgrowsms_events')->where('event', $key)->exists()) {
                Capsule::table('mod_hostgrowsms_events')->where('event', $key)->update($row);
            } else {
                Capsule::table('mod_hostgrowsms_events')->insert(array_merge(['event' => $key], $row));
            }
        }
        return hostgrowsms_alert('success', 'SMS events saved.');
    }
    if ($tab === 'send') {
        $template = trim(isset($_POST['template_id']) ? $_POST['template_id'] : '');
        $text = isset($_POST['template_text']) ? $_POST['template_text'] : '';
        $sender = trim(isset($_POST['sender']) ? $_POST['sender'] : '') ?: Notifier::setting('default_sender');
        $vals = isset($_POST['vars']) && is_array($_POST['vars']) ? array_values($_POST['vars']) : [];
        if ($template === '') {
            return hostgrowsms_alert('danger', 'Choose a DLT template.');
        }
        $targets = [];  // [clientId|null, mobile]
        if (!empty($_POST['clientid'])) {
            $ctx = Notifier::clientContext((int) $_POST['clientid']);
            if ($ctx && $ctx['_mobile']) {
                $targets[] = [$ctx['clientid'], $ctx['_mobile']];
            }
        }
        foreach (preg_split('/[\s,;]+/', isset($_POST['mobiles']) ? $_POST['mobiles'] : '') as $raw) {
            $m = Notifier::normalizeMobile($raw);
            if ($m !== '') {
                $targets[] = [null, $m];
            }
        }
        if (!empty($_POST['all_active'])) {
            foreach (Capsule::table('tblclients')->where('status', 'Active')->limit(1000)->get(['id']) as $c) {
                $ctx = Notifier::clientContext($c->id);
                if ($ctx && $ctx['_mobile']) {
                    $targets[] = [$c->id, $ctx['_mobile']];
                }
            }
        }
        $seen = [];
        $ok = 0;
        $fail = [];
        $tags = Notifier::tags($text);
        @set_time_limit(600);
        foreach ($targets as $t) {
            if (isset($seen[$t[1]])) {
                continue;
            }
            $seen[$t[1]] = 1;
            $ctx = $t[0] ? Notifier::clientContext($t[0]) : ['company' => Notifier::config('CompanyName')];
            $values = [];
            foreach ($tags as $i => $tag) {
                $values[] = Notifier::fitValue($tag, Notifier::render(isset($vals[$i]) ? $vals[$i] : '', $ctx));
            }
            list($sent, $info) = Notifier::sendOne('manual', $t[0], $t[1], $sender, $template, $values,
                                                   'whmcs-manual-' . $t[1] . '-' . date('YmdHis') . '-' . mt_rand(100, 999));
            if ($sent) {
                $ok++;
            } else {
                $fail[] = $t[1] . ': ' . hostgrowsms_h($info);
            }
        }
        if (!$seen) {
            return hostgrowsms_alert('danger', 'No valid Indian mobile number to send to.');
        }
        return hostgrowsms_alert($fail ? 'warning' : 'success', $ok . ' SMS accepted by the panel.' . ($fail ? '<br>Failed: ' . implode('<br>', array_slice($fail, 0, 20)) : ''));
    }
    return '';
}

// ---------------------------------------------------------------------- tabs
function hostgrowsms_tab_dashboard($base)
{
    list($ok, $data, $err) = Notifier::api()->balance();
    echo '<div class="hgs-card">';
    if ($ok) {
        $b = $data['data'];
        echo '<div class="hgs-kpi"><span class="hgs-muted">Panel connection</span><b style="color:#16a34a">Connected</b></div>';
        echo '<div class="hgs-kpi"><span class="hgs-muted">Wallet balance</span><b>₹' . hostgrowsms_h(number_format((float) $b['balance'], 2)) . '</b></div>';
    } else {
        echo hostgrowsms_alert('danger', '<b>Not connected:</b> ' . hostgrowsms_h($err) . ' — check Setup → Addon Modules → HOSTGROW SMS → Configure.');
    }
    $today = date('Y-m-d 00:00:00');
    foreach (['sent' => ['Sent today', '#16a34a'], 'failed' => ['Failed today', '#dc2626'], 'skipped' => ['Skipped today', '#6b7280']] as $st => $d) {
        $n = Capsule::table('mod_hostgrowsms_log')->where('status', $st)->where('created_at', '>=', $today)->count();
        echo '<div class="hgs-kpi"><span class="hgs-muted">' . $d[0] . '</span><b style="color:' . $d[1] . '">' . $n . '</b></div>';
    }
    $on = Capsule::table('mod_hostgrowsms_events')->where('enabled', 1)->count();
    echo '<div class="hgs-kpi"><span class="hgs-muted">Events switched on</span><b>' . $on . ' / ' . count(Events::all()) . '</b></div>';
    echo '<p style="margin-top:6px"><a class="btn btn-primary" href="' . $base . '&tab=events">Set up SMS events</a> <a class="btn btn-default" href="' . $base . '&tab=send">Send an SMS</a></p></div>';
    echo '<div class="hgs-card"><h4>Latest SMS</h4>';
    hostgrowsms_log_table(Capsule::table('mod_hostgrowsms_log')->orderBy('id', 'desc')->limit(10)->get());
    echo '</div>';
}

function hostgrowsms_templates_js($dlt)
{
    $tpl = [];
    foreach ($dlt['templates'] as $t) {
        $tpl[$t['template_id']] = ['name' => $t['name'], 'content' => $t['content'], 'type' => $t['sms_type']];
    }
    return '<script>var HGS_TPL=' . json_encode($tpl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
var HGS_RE=/\{#(var|number|numeric|alphanumeric|url|urlott|cbn|email)#\}/gi, HGS_FOCUS=null;
function hgsTags(c){var m,t=[];HGS_RE.lastIndex=0;while((m=HGS_RE.exec(c||""))){t.push(m[1].toLowerCase());}return t;}
function hgsDraw(box){var sel=box.querySelector("[data-tpl]"),txt=box.querySelector("[data-text]"),wrap=box.querySelector(".hgs-vars"),prev=box.querySelector(".hgs-tpl"),name=wrap.getAttribute("data-name");
 var id=sel.value,t=HGS_TPL[id];if(t){txt.value=t.content;}var content=txt.value,tags=hgsTags(content);
 var old=[].map.call(wrap.querySelectorAll("input"),function(i){return i.value;});if(!old.length&&wrap.getAttribute("data-saved")){try{old=JSON.parse(wrap.getAttribute("data-saved"));}catch(e){}}
 wrap.innerHTML="";tags.forEach(function(tag,i){var inp=document.createElement("input");inp.className="form-control input-sm";inp.name=name+"["+i+"]";inp.value=old[i]||"";
  inp.placeholder="Variable "+(i+1)+" ("+tag+") e.g. {firstname}";inp.onfocus=function(){HGS_FOCUS=inp;};wrap.appendChild(inp);});
 prev.textContent=content?content:"Choose a template";prev.style.display=id?"block":"none";}
document.addEventListener("click",function(e){if(e.target.classList.contains("hgs-chip")&&HGS_FOCUS){HGS_FOCUS.value+=e.target.textContent;HGS_FOCUS.focus();}});
document.addEventListener("DOMContentLoaded",function(){[].forEach.call(document.querySelectorAll("[data-box]"),function(b){b.querySelector("[data-tpl]").addEventListener("change",function(){hgsDraw(b);});hgsDraw(b);});});</script>';
}

function hostgrowsms_template_select($name, $current, $dlt)
{
    $h = '<select class="form-control input-sm" name="' . $name . '" data-tpl><option value="">— no template —</option>';
    $found = false;
    foreach ($dlt['templates'] as $t) {
        $sel = $t['template_id'] === $current;
        $found = $found || $sel;
        $h .= '<option value="' . hostgrowsms_h($t['template_id']) . '"' . ($sel ? ' selected' : '') . '>' . hostgrowsms_h($t['name'] . ' · ' . $t['template_id']) . '</option>';
    }
    if ($current !== '' && !$found) {
        $h .= '<option value="' . hostgrowsms_h($current) . '" selected>' . hostgrowsms_h($current) . ' (saved)</option>';
    }
    return $h . '</select>';
}

function hostgrowsms_sender_select($name, $current, $dlt, $allowDefault = true)
{
    $h = '<select class="form-control input-sm" name="' . $name . '">';
    if ($allowDefault) {
        $h .= '<option value="">Default (' . hostgrowsms_h(Notifier::setting('default_sender', 'not set')) . ')</option>';
    }
    $found = false;
    foreach ($dlt['sender_ids'] as $s) {
        $sel = $s['header'] === $current;
        $found = $found || $sel;
        $h .= '<option' . ($sel ? ' selected' : '') . '>' . hostgrowsms_h($s['header']) . '</option>';
    }
    if ($current !== '' && !$found) {
        $h .= '<option selected>' . hostgrowsms_h($current) . '</option>';
    }
    return $h . '</select>';
}

function hostgrowsms_tab_events($base)
{
    $err = '';
    $dlt = hostgrowsms_dlt($err);
    if ($err) {
        echo hostgrowsms_alert('warning', 'Could not load your DLT templates from the panel: ' . hostgrowsms_h($err) . '. Saved settings still work.');
    } elseif (!$dlt['templates']) {
        echo hostgrowsms_alert('info', 'No approved DLT templates on your panel account yet. Add them in the panel → DLT → Templates.');
    }
    $saved = [];
    foreach (Capsule::table('mod_hostgrowsms_events')->get() as $r) {
        $saved[$r->event] = $r;
    }
    echo hostgrowsms_templates_js($dlt);
    echo '<div class="hgs-card"><p>For each event, switch it on and choose the <b>DLT template</b> approved for that message. Then fill each template variable — type text or click a <span class="hgs-chip" style="cursor:default">{field}</span> to insert client / invoice details. Values are cut to fit the DLT variable type (e.g. {#var#} = max 30 characters).</p>';
    echo '<form method="post" action="' . $base . '&tab=events">' . hostgrowsms_token_field();
    echo '<table class="table table-striped hgs-ev"><thead><tr><th style="width:60px">On</th><th style="width:24%">Event</th><th style="width:14%">Sender ID</th><th>DLT template and values</th></tr></thead><tbody>';
    foreach (Events::all() as $key => $def) {
        $r = isset($saved[$key]) ? $saved[$key] : null;
        $n = 'ev[' . $key . ']';
        echo '<tr><td><input type="checkbox" name="' . $n . '[enabled]" value="1"' . ($r && $r->enabled ? ' checked' : '') . '></td>';
        echo '<td><b>' . hostgrowsms_h($def[0]) . '</b>' . ($def[1] === 'admin' ? ' <span class="label label-info">admin</span>' : '') . '<div class="hgs-muted">' . hostgrowsms_h($def[3]) . '</div></td>';
        echo '<td>' . hostgrowsms_sender_select($n . '[sender]', $r ? $r->sender : '', $dlt) . '</td>';
        echo '<td data-box>' . hostgrowsms_template_select($n . '[template_id]', $r ? $r->template_id : '', $dlt);
        echo '<textarea name="' . $n . '[template_text]" data-text hidden>' . hostgrowsms_h($r ? $r->template_text : '') . '</textarea>';
        echo '<div class="hgs-tpl" style="display:none"></div><div class="hgs-vars" data-name="' . $n . '[vars]" data-saved="' . hostgrowsms_h($r ? $r->vars : '[]') . '"></div>';
        echo '<div style="margin-top:4px">';
        foreach (Events::fields($key) as $f) {
            echo '<span class="hgs-chip">{' . $f . '}</span>';
        }
        echo '</div></td></tr>';
    }
    echo '</tbody></table><button class="btn btn-primary btn-lg">Save SMS events</button></form></div>';
}

function hostgrowsms_tab_send($base)
{
    $err = '';
    $dlt = hostgrowsms_dlt($err);
    if ($err) {
        echo hostgrowsms_alert('warning', hostgrowsms_h($err));
    }
    $clientId = isset($_GET['clientid']) ? (int) $_GET['clientid'] : (isset($_POST['clientid']) ? (int) $_POST['clientid'] : 0);
    $client = $clientId ? Notifier::clientContext($clientId) : null;
    echo hostgrowsms_templates_js($dlt);
    echo '<div class="hgs-card"><form method="post" action="' . $base . '&tab=send">' . hostgrowsms_token_field();
    if ($client) {
        echo '<input type="hidden" name="clientid" value="' . (int) $clientId . '">';
        echo '<p><b>To client:</b> ' . hostgrowsms_h($client['fullname']) . ' (#' . (int) $clientId . ') — ' .
             ($client['_mobile'] ? '+' . hostgrowsms_h($client['_mobile']) : '<span class="text-danger">no valid Indian mobile on the profile (' . hostgrowsms_h($client['_phone_raw']) . ')</span>') . '</p>';
    }
    echo '<div class="row"><div class="col-md-6"><label>Mobile numbers' . ($client ? ' (optional, more numbers)' : '') . '</label>
<textarea class="form-control" name="mobiles" rows="3" placeholder="9876543210, 9123456789"></textarea>
<label style="margin-top:8px;font-weight:normal"><input type="checkbox" name="all_active" value="1"> Also send to all Active clients with a mobile number (max 1000)</label></div>';
    echo '<div class="col-md-6" data-box><label>Sender ID</label>' . hostgrowsms_sender_select('sender', '', $dlt) .
         '<label style="margin-top:8px">DLT template</label>' . hostgrowsms_template_select('template_id', '', $dlt) .
         '<textarea name="template_text" data-text hidden></textarea><div class="hgs-tpl" style="display:none"></div><div class="hgs-vars" data-name="vars"></div><div style="margin-top:4px">';
    foreach (Events::CLIENT_FIELDS as $f) {
        echo '<span class="hgs-chip">{' . $f . '}</span>';
    }
    echo '</div><p class="hgs-muted">Client fields are filled for each client. Promotional templates only go out 10 AM – 9 PM.</p></div></div>';
    echo '<button class="btn btn-primary" onclick="return confirm(\'Send this SMS now?\')">Send SMS</button></form></div>';
}

function hostgrowsms_log_table($rows)
{
    echo '<table class="table table-condensed table-striped"><thead><tr><th>Time</th><th>Event</th><th>Client</th><th>Mobile</th><th>Template</th><th>Status</th><th>Details</th></tr></thead><tbody>';
    $labels = ['sent' => 'success', 'failed' => 'danger', 'skipped' => 'default'];
    $events = Events::all();
    $any = false;
    foreach ($rows as $r) {
        $any = true;
        echo '<tr><td style="white-space:nowrap">' . hostgrowsms_h($r->created_at) . '</td><td>' . hostgrowsms_h(isset($events[$r->event]) ? $events[$r->event][0] : $r->event) . '</td>';
        echo '<td>' . ($r->client_id ? '<a href="clientssummary.php?userid=' . (int) $r->client_id . '">#' . (int) $r->client_id . '</a>' : '—') . '</td>';
        echo '<td>' . hostgrowsms_h($r->mobile) . '</td><td>' . hostgrowsms_h($r->template_id) . '</td>';
        echo '<td><span class="label label-' . (isset($labels[$r->status]) ? $labels[$r->status] : 'default') . '">' . hostgrowsms_h($r->status) . '</span></td>';
        echo '<td class="hgs-muted" style="max-width:420px;word-break:break-word">' . hostgrowsms_h($r->info) . ($r->message_id ? '<br>ID: ' . hostgrowsms_h($r->message_id) : '') . '</td></tr>';
    }
    if (!$any) {
        echo '<tr><td colspan="7" class="text-center hgs-muted">No SMS yet.</td></tr>';
    }
    echo '</tbody></table>';
}

function hostgrowsms_tab_logs($base)
{
    $q = Capsule::table('mod_hostgrowsms_log');
    $status = isset($_GET['status']) ? preg_replace('/[^a-z]/', '', $_GET['status']) : '';
    $search = isset($_GET['q']) ? trim($_GET['q']) : '';
    if ($status) {
        $q->where('status', $status);
    }
    if ($search !== '') {
        $q->where(function ($w) use ($search) {
            $w->where('mobile', 'like', '%' . $search . '%')->orWhere('info', 'like', '%' . $search . '%')->orWhere('client_id', (int) $search);
        });
    }
    $page = max(1, isset($_GET['page']) ? (int) $_GET['page'] : 1);
    $total = $q->count();
    $rows = $q->orderBy('id', 'desc')->offset(($page - 1) * 50)->limit(50)->get();
    echo '<div class="hgs-card"><form class="form-inline" method="get" style="margin-bottom:10px"><input type="hidden" name="module" value="hostgrowsms"><input type="hidden" name="tab" value="logs">
<input class="form-control input-sm" name="q" value="' . hostgrowsms_h($search) . '" placeholder="Mobile, client ID or text"> <select class="form-control input-sm" name="status"><option value="">All</option>';
    foreach (['sent', 'failed', 'skipped'] as $s) {
        echo '<option' . ($status === $s ? ' selected' : '') . '>' . $s . '</option>';
    }
    echo '</select> <button class="btn btn-default btn-sm">Filter</button> <span class="hgs-muted">' . $total . ' SMS</span></form>';
    hostgrowsms_log_table($rows);
    $pages = (int) ceil($total / 50);
    if ($pages > 1) {
        $qs = '&tab=logs&status=' . urlencode($status) . '&q=' . urlencode($search);
        echo '<p>' . ($page > 1 ? '<a class="btn btn-default btn-sm" href="' . $base . $qs . '&page=' . ($page - 1) . '">&laquo; Newer</a> ' : '') .
             'Page ' . $page . ' of ' . $pages . ($page < $pages ? ' <a class="btn btn-default btn-sm" href="' . $base . $qs . '&page=' . ($page + 1) . '">Older &raquo;</a>' : '') . '</p>';
    }
    echo '</div>';
}

function hostgrowsms_tab_help($base)
{
    echo '<div class="hgs-card"><h4>Setup in 5 steps</h4><ol>
<li>In your HOSTGROW SMS panel: <b>Developer → API keys → Create key</b> and copy it (starts with <code>hg_live_</code>). If you limit the key to IP addresses, add this WHMCS server\'s IP.</li>
<li>WHMCS: <b>System Settings → Addon Modules → HOSTGROW SMS → Configure</b>: paste the panel address and API key, set the default Sender ID and the admin mobile numbers, tick your admin role under Access Control, Save.</li>
<li>In the panel, make sure your Sender IDs and DLT templates are <b>approved</b> (Panel → DLT). WHMCS can only send approved templates.</li>
<li>Here in <b>SMS events</b>: switch on an event, pick its template and fill the variables, e.g. for “Dear {#var#}, invoice {#var#} of Rs {#var#} is due on {#var#}” use <code>{firstname}</code>, <code>{invoicenum}</code>, <code>{total}</code>, <code>{duedate}</code>. Save.</li>
<li>Client mobile numbers come from the client profile phone field (Indian numbers, with or without +91). Test with <b>Send SMS</b>, then check <b>SMS log</b>.</li></ol>
<p class="hgs-muted">Each WHMCS event uses a fixed reference (e.g. <code>whmcs-invoice_paid-123</code>), so the panel never sends the same notice twice. Domain expiry reminders run with the WHMCS daily cron.</p></div>';
}
