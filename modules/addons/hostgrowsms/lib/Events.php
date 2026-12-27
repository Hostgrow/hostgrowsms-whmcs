<?php
/**
 * HOSTGROW SMS for WHMCS – the events that can send an SMS, and the merge fields each one offers.
 */
namespace HostgrowSms;

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

class Events
{
    /** Merge fields every event has (about the client). */
    const CLIENT_FIELDS = ['firstname', 'lastname', 'fullname', 'companyname', 'email', 'clientid', 'credit', 'company', 'url'];

    /**
     * key => [label, who gets it, extra merge fields, short description]
     * who: client | admin
     */
    public static function all()
    {
        return [
            // ---------------- client
            'client_welcome'      => ['New client sign-up (welcome)', 'client', [], 'When a new client account is created.'],
            'order_placed'        => ['Order placed', 'client', ['orderid', 'ordernumber', 'amount', 'invoiceid'], 'After checkout.'],
            'order_accepted'      => ['Order accepted', 'client', ['orderid', 'ordernumber', 'amount'], 'When an admin accepts the order.'],
            'invoice_created'     => ['Invoice created', 'client', ['invoiceid', 'invoicenum', 'total', 'duedate', 'paymentmethod'], 'When an unpaid invoice is created.'],
            'invoice_paid'        => ['Payment received (invoice paid)', 'client', ['invoiceid', 'invoicenum', 'total', 'paymentmethod'], 'When an invoice is marked paid.'],
            'invoice_reminder'    => ['Invoice payment reminder', 'client', ['invoiceid', 'invoicenum', 'total', 'duedate', 'remindertype'], 'WHMCS reminder and overdue notices.'],
            'service_created'     => ['Service activated', 'client', ['serviceid', 'productname', 'domain', 'username', 'ip'], 'After the hosting / product is set up.'],
            'service_suspended'   => ['Service suspended', 'client', ['serviceid', 'productname', 'domain', 'reason'], 'After a service is suspended.'],
            'service_unsuspended' => ['Service unsuspended', 'client', ['serviceid', 'productname', 'domain'], 'After a service is unsuspended.'],
            'service_terminated'  => ['Service terminated', 'client', ['serviceid', 'productname', 'domain'], 'After a service is terminated.'],
            'domain_registered'   => ['Domain registered', 'client', ['domain', 'expirydate'], 'After a domain registration succeeds.'],
            'domain_renewed'      => ['Domain renewed', 'client', ['domain', 'expirydate'], 'After a domain renewal succeeds.'],
            'domain_expiry'       => ['Domain expiry reminder', 'client', ['domain', 'expirydate', 'daysleft'], 'Daily cron: domains expiring in the days set in Settings.'],
            'ticket_opened'       => ['Support ticket opened', 'client', ['ticketid', 'ticketno', 'subject', 'department'], 'Confirmation when the client opens a ticket.'],
            'ticket_reply'        => ['Support ticket reply', 'client', ['ticketid', 'ticketno', 'subject', 'department', 'status'], 'When staff replies to a ticket.'],
            'ticket_closed'       => ['Support ticket closed', 'client', ['ticketid', 'ticketno', 'subject', 'department'], 'When a ticket is closed.'],
            'cancellation'        => ['Cancellation request received', 'client', ['serviceid', 'productname', 'domain', 'type'], 'When the client asks to cancel a service.'],
            // ---------------- admin
            'admin_new_client'    => ['Admin: new client', 'admin', [], 'Tells the admin numbers about a new sign-up.'],
            'admin_new_order'     => ['Admin: new order', 'admin', ['orderid', 'ordernumber', 'amount', 'invoiceid'], 'Tells the admin numbers about a new order.'],
            'admin_invoice_paid'  => ['Admin: payment received', 'admin', ['invoiceid', 'invoicenum', 'total', 'paymentmethod'], 'Tells the admin numbers about a payment.'],
            'admin_ticket_opened' => ['Admin: new ticket', 'admin', ['ticketid', 'ticketno', 'subject', 'department', 'priority'], 'Tells the admin numbers about a new ticket.'],
            'admin_ticket_reply'  => ['Admin: client replied to ticket', 'admin', ['ticketid', 'ticketno', 'subject', 'department'], 'Tells the admin numbers when a client replies.'],
            'admin_cancellation'  => ['Admin: cancellation request', 'admin', ['serviceid', 'productname', 'domain', 'type'], 'Tells the admin numbers about a cancellation request.'],
        ];
    }

    public static function fields($key)
    {
        $all = self::all();
        return isset($all[$key]) ? array_merge(self::CLIENT_FIELDS, $all[$key][2]) : self::CLIENT_FIELDS;
    }
}
