<?php
/**
 * HOSTGROW SMS for WHMCS – event hooks. Each hook only sends when the event is switched on
 * in Addons → HOSTGROW SMS → SMS events and has a DLT template chosen.
 */

use HostgrowSms\Notifier as N;
use WHMCS\Database\Capsule;

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/lib/Api.php';
require_once __DIR__ . '/lib/Events.php';
require_once __DIR__ . '/lib/Notifier.php';

if (!function_exists('hostgrowsms_active')) {
    function hostgrowsms_active()
    {
        static $on = null;
        if ($on === null) {
            try {
                $on = Capsule::schema()->hasTable('mod_hostgrowsms_events')
                    && Capsule::table('tbladdonmodules')->where('module', 'hostgrowsms')->where('setting', 'version')->exists();
            } catch (\Throwable $e) {
                $on = false;
            }
        }
        return $on;
    }
}

// ---------------------------------------------------------------- clients
add_hook('ClientAdd', 1, function ($vars) {
    if (!hostgrowsms_active()) {
        return;
    }
    $id = isset($vars['userid']) ? $vars['userid'] : (isset($vars['client_id']) ? $vars['client_id'] : 0);
    N::fire('client_welcome', $id, [], $id);
    N::fire('admin_new_client', $id, [], $id);
});

// ---------------------------------------------------------------- orders
add_hook('AfterShoppingCartCheckout', 1, function ($vars) {
    if (!hostgrowsms_active() || empty($vars['OrderID'])) {
        return;
    }
    list($uid, $ctx) = N::orderContext($vars['OrderID']);
    N::fire('order_placed', $uid, $ctx, $vars['OrderID']);
    N::fire('admin_new_order', $uid, $ctx, $vars['OrderID']);
});

add_hook('AcceptOrder', 1, function ($vars) {
    if (!hostgrowsms_active() || empty($vars['orderid'])) {
        return;
    }
    list($uid, $ctx) = N::orderContext($vars['orderid']);
    N::fire('order_accepted', $uid, $ctx, $vars['orderid']);
});

// ---------------------------------------------------------------- invoices
add_hook('InvoiceCreated', 1, function ($vars) {
    if (!hostgrowsms_active() || empty($vars['invoiceid'])) {
        return;
    }
    list($uid, $ctx) = N::invoiceContext($vars['invoiceid']);
    if ($uid && (float) $ctx['total'] > 0) {
        N::fire('invoice_created', $uid, $ctx, $vars['invoiceid']);
    }
});

add_hook('InvoicePaid', 1, function ($vars) {
    if (!hostgrowsms_active() || empty($vars['invoiceid'])) {
        return;
    }
    list($uid, $ctx) = N::invoiceContext($vars['invoiceid']);
    N::fire('invoice_paid', $uid, $ctx, $vars['invoiceid']);
    N::fire('admin_invoice_paid', $uid, $ctx, $vars['invoiceid']);
});

add_hook('InvoicePaymentReminder', 1, function ($vars) {
    if (!hostgrowsms_active() || empty($vars['invoiceid'])) {
        return;
    }
    list($uid, $ctx) = N::invoiceContext($vars['invoiceid']);
    $types = ['reminder' => 'Reminder', 'firstoverdue' => 'First overdue', 'secondoverdue' => 'Second overdue', 'thirdoverdue' => 'Third overdue'];
    $type = isset($vars['type']) ? $vars['type'] : 'reminder';
    $ctx['remindertype'] = isset($types[$type]) ? $types[$type] : $type;
    N::fire('invoice_reminder', $uid, $ctx, $vars['invoiceid'] . '-' . $type . '-' . date('Ymd'));
});

// ---------------------------------------------------------------- services
$hostgrowsmsService = function ($event) {
    return function ($vars) use ($event) {
        if (!hostgrowsms_active()) {
            return;
        }
        $p = isset($vars['params']) ? $vars['params'] : $vars;
        $sid = isset($p['serviceid']) ? $p['serviceid'] : 0;
        if (!$sid) {
            return;
        }
        list($uid, $ctx) = N::serviceContext($sid);
        if (isset($vars['suspendreason'])) {
            $ctx['reason'] = $vars['suspendreason'];
        } elseif (isset($p['suspendreason'])) {
            $ctx['reason'] = $p['suspendreason'];
        }
        if (!isset($ctx['reason'])) {
            $ctx['reason'] = (string) Capsule::table('tblhosting')->where('id', $sid)->value('suspendreason');
        }
        N::fire($event, $uid, $ctx, $sid . '-' . date('YmdHi'));
    };
};
add_hook('AfterModuleCreate', 1, $hostgrowsmsService('service_created'));
add_hook('AfterModuleSuspend', 1, $hostgrowsmsService('service_suspended'));
add_hook('AfterModuleUnsuspend', 1, $hostgrowsmsService('service_unsuspended'));
add_hook('AfterModuleTerminate', 1, $hostgrowsmsService('service_terminated'));

add_hook('CancellationRequest', 1, function ($vars) {
    if (!hostgrowsms_active() || empty($vars['relid'])) {
        return;
    }
    list($uid, $ctx) = N::serviceContext($vars['relid']);
    $ctx['type'] = isset($vars['type']) ? $vars['type'] : '';
    N::fire('cancellation', $uid, $ctx, $vars['relid']);
    N::fire('admin_cancellation', $uid, $ctx, $vars['relid']);
});

// ---------------------------------------------------------------- domains
$hostgrowsmsDomain = function ($event) {
    return function ($vars) use ($event) {
        if (!hostgrowsms_active()) {
            return;
        }
        $p = isset($vars['params']) ? $vars['params'] : $vars;
        $did = isset($p['domainid']) ? $p['domainid'] : 0;
        if (!$did) {
            return;
        }
        list($uid, $ctx) = N::domainContext($did);
        N::fire($event, $uid, $ctx, $did . '-' . date('Ymd'));
    };
};
add_hook('AfterRegistrarRegistration', 1, $hostgrowsmsDomain('domain_registered'));
add_hook('AfterRegistrarRenewal', 1, $hostgrowsmsDomain('domain_renewed'));

add_hook('DailyCronJob', 1, function ($vars) {
    if (!hostgrowsms_active()) {
        return;
    }
    $cfg = N::eventConfig('domain_expiry');
    if ($cfg && $cfg->enabled) {
        foreach (array_filter(array_map('intval', preg_split('/[\s,;]+/', N::setting('expiry_days', '30,7,1')))) as $days) {
            $date = date('Y-m-d', strtotime('+' . $days . ' days'));
            $rows = Capsule::table('tbldomains')->where('status', 'Active')->where('expirydate', $date)->get(['id']);
            foreach ($rows as $d) {
                list($uid, $ctx) = N::domainContext($d->id);
                $ctx['daysleft'] = $days;
                N::fire('domain_expiry', $uid, $ctx, $d->id . '-' . $date . '-' . $days);
            }
        }
    }
    // keep the log small
    $keep = max(7, (int) N::setting('log_days', '90'));
    try {
        Capsule::table('mod_hostgrowsms_log')->where('created_at', '<', date('Y-m-d H:i:s', strtotime('-' . $keep . ' days')))->delete();
    } catch (\Throwable $e) {
    }
});

// ---------------------------------------------------------------- tickets
add_hook('TicketOpen', 1, function ($vars) {
    if (!hostgrowsms_active() || empty($vars['ticketid'])) {
        return;
    }
    list($uid, $ctx) = N::ticketContext($vars['ticketid']);
    if ($uid) {
        N::fire('ticket_opened', $uid, $ctx, $vars['ticketid']);
    }
    N::fire('admin_ticket_opened', $uid, $ctx, $vars['ticketid']);
});

add_hook('TicketOpenAdmin', 1, function ($vars) {
    if (!hostgrowsms_active() || empty($vars['ticketid'])) {
        return;
    }
    list($uid, $ctx) = N::ticketContext($vars['ticketid']);
    if ($uid) {
        N::fire('ticket_opened', $uid, $ctx, $vars['ticketid']);
    }
});

add_hook('TicketAdminReply', 1, function ($vars) {
    if (!hostgrowsms_active() || empty($vars['ticketid'])) {
        return;
    }
    list($uid, $ctx) = N::ticketContext($vars['ticketid']);
    if ($uid) {
        N::fire('ticket_reply', $uid, $ctx, $vars['ticketid'] . '-' . (isset($vars['replyid']) ? $vars['replyid'] : time()));
    }
});

add_hook('TicketUserReply', 1, function ($vars) {
    if (!hostgrowsms_active() || empty($vars['ticketid'])) {
        return;
    }
    list($uid, $ctx) = N::ticketContext($vars['ticketid']);
    N::fire('admin_ticket_reply', $uid, $ctx, $vars['ticketid'] . '-' . (isset($vars['replyid']) ? $vars['replyid'] : time()));
});

add_hook('TicketClose', 1, function ($vars) {
    if (!hostgrowsms_active() || empty($vars['ticketid'])) {
        return;
    }
    list($uid, $ctx) = N::ticketContext($vars['ticketid']);
    if ($uid) {
        N::fire('ticket_closed', $uid, $ctx, $vars['ticketid'] . '-' . date('YmdHi'));
    }
});

// ---------------------------------------------------------------- admin: "Send SMS" on the client summary page
add_hook('AdminAreaClientSummaryActionLinks', 1, function ($vars) {
    if (!hostgrowsms_active() || empty($vars['userid'])) {
        return [];
    }
    return ['<a href="addonmodules.php?module=hostgrowsms&tab=send&clientid=' . (int) $vars['userid'] . '"><img src="images/icons/sms.png" border="0" align="absmiddle" onerror="this.remove()"> Send SMS (HOSTGROW SMS)</a>'];
});
