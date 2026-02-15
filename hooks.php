<?php

/**
 * SMSNET - Notificações Inteligentes via WhatsApp
 */

require_once __DIR__ . '/lib/SMSNET.php';

use WHMCS\Database\Capsule;
use WHMCS\User\Client;

if (!defined('WHMCS')) {
    die('Denied access');
}

function AdjustValue_smsnet($value)
{
    return number_format((float)$value, 2, ',', '.');
}

function AdjustDate_smsnet($date)
{
    return date('d/m/Y', strtotime($date));
}

function AdjustHour_smsnet($hour)
{
    return date('H:i', strtotime($hour));
}

function smsnetGetInvoiceItems($invoiceId)
{
    $items = Capsule::table('tblinvoiceitems')
        ->where('invoiceid', $invoiceId)
        ->orderBy('id', 'asc')
        ->pluck('description')
        ->filter(function ($description) {
            return trim((string)$description) !== '';
        })
        ->map(function ($description) {
            return trim(preg_replace('/\s+/', ' ', (string)$description));
        })
        ->values()
        ->toArray();

    return empty($items) ? 'Sem itens informados' : implode(', ', $items);
}

function smsnetGetPaymentLinks($invoice, $detailedLogs = false)
{
    $urlBoleto = '';
    $urlPix = '';

    if ($invoice->paymentmethod === 'boletofacil') {
        $boletofacil = Capsule::table('faturas_boletofacil')->where('fatura', $invoice->id)->first();
        $xml = $boletofacil ? simplexml_load_string($boletofacil->xml) : null;
        $urlBoleto = ($xml && !empty($xml->data->charges->charge->link)) ? (string)$xml->data->charges->charge->link : '';
    } elseif ($invoice->paymentmethod === 'paghiper') {
        $paghiper = Capsule::table('mod_paghiper')->where('order_id', $invoice->id)->first();
        $urlBoleto = $paghiper && !empty($paghiper->url_slip_pdf) ? $paghiper->url_slip_pdf : '';
        $urlPix = $paghiper && !empty($paghiper->pix_url) ? $paghiper->pix_url : '';
    } elseif ($invoice->paymentmethod === 'cobrancaasaasmpay') {
        $asaas = Capsule::table('mod_cobrancaasaasmpay')->where('fatura_id', $invoice->id)->first();
        $urlBoleto = $asaas && !empty($asaas->url_boleto) ? $asaas->url_boleto : '';
    } elseif ($invoice->paymentmethod === 'mercadopago') {
        $mercadopago = Capsule::table('mercadopago_transactions')->where('invoice_id', $invoice->id)->first();
        $urlPix = $mercadopago && !empty($mercadopago->pix_url) ? $mercadopago->pix_url : '';
    }

    if ($detailedLogs && $urlBoleto === '' && $urlPix === '') {
        logActivity('[SMSNET Gateway] Nenhum link de cobrança encontrado para fatura #' . $invoice->id . ' (gateway: ' . $invoice->paymentmethod . ')');
    }

    return [$urlBoleto, $urlPix];
}

function smsnetBuildInvoiceMessage($templateMessage, $client, $invoice, $invoiceId, $urlBoleto, $urlPix)
{
    $invoiceItems = smsnetGetInvoiceItems($invoice->id);

    return str_replace(
        ['%name%', '%email%', '%invoiceid%', '%duedate%', '%value%', '%linkboleto%', '%linkpix%', '%invoice_items%'],
        [$client->firstname, $client->email, $invoiceId, AdjustDate_smsnet($invoice->duedate), AdjustValue_smsnet($invoice->total), $urlBoleto, $urlPix, $invoiceItems],
        $templateMessage
    );
}

function smsnetHandleInvoiceEvent($vars, $templateId, $eventName, $cancelSchedules = false)
{
    $smsnet = new SMSNET;
    if (!$smsnet->config) {
        logActivity('[SMSNET Gateway] Erro ao processar ' . $eventName . ': Configuração do módulo não encontrada');
        return;
    }

    $invoice = Capsule::table('tblinvoices')->where('id', $vars['invoiceid'])->first();
    if (!$invoice) {
        if ($smsnet->config->enable_detailed_logs) {
            logActivity('[SMSNET Gateway] Erro ao processar ' . $eventName . ': Fatura #' . $vars['invoiceid'] . ' não encontrada');
        }
        return;
    }

    if (
        $invoice->total === '0.00'
        || $smsnet->config->status !== 'active'
        || !isset($smsnet->templates[$templateId])
        || $smsnet->templates[$templateId]->status !== 'active'
    ) {
        if ($smsnet->config->enable_detailed_logs) {
            logActivity('[SMSNET Gateway] ' . $eventName . ' ignorado para fatura #' . $vars['invoiceid'] . ': valor zero, módulo desativado ou template inativo');
        }
        return;
    }

    $client = Client::find($invoice->userid);
    if (!$client) {
        if ($smsnet->config->enable_detailed_logs) {
            logActivity('[SMSNET Gateway] Erro ao processar ' . $eventName . ': Cliente ID ' . $invoice->userid . ' não encontrado para fatura #' . $vars['invoiceid']);
        }
        return;
    }

    [$urlBoleto, $urlPix] = smsnetGetPaymentLinks($invoice, (bool)$smsnet->config->enable_detailed_logs);
    $message = smsnetBuildInvoiceMessage($smsnet->templates[$templateId]->message, $client, $invoice, $vars['invoiceid'], $urlBoleto, $urlPix);

    if ($smsnet->SendMessage($client, $message)) {
        logActivity('[SMSNET Gateway] ' . $eventName . ' enviado com sucesso para fatura #' . $vars['invoiceid'] . ' (cliente ID ' . $invoice->userid . ')');
    } elseif ($smsnet->config->enable_detailed_logs) {
        logActivity('[SMSNET Gateway] Erro ao enviar ' . $eventName . ' para fatura #' . $vars['invoiceid'] . ' (cliente ID ' . $invoice->userid . ')');
    }

    if ($cancelSchedules) {
        Capsule::table('mod_smsnet_schedules')
            ->where('invoiceid', $vars['invoiceid'])
            ->where('status', 'pending')
            ->update(['status' => 'sent', 'updated_at' => date('Y-m-d H:i:s')]);
    }

    if ($templateId !== 1 || empty($smsnet->config->reminder_days)) {
        return;
    }

    $reminderDays = explode(',', $smsnet->config->reminder_days);
    foreach ($reminderDays as $day) {
        $day = (int)trim($day);
        $sendDate = date('Y-m-d', strtotime($invoice->duedate . " +$day days"));
        $reminderTemplateId = ($day <= 0) ? 2 : ($day <= 5 ? 16 : ($day <= 10 ? 17 : 18));

        if (!isset($smsnet->templates[$reminderTemplateId]) || $smsnet->templates[$reminderTemplateId]->status !== 'active') {
            continue;
        }

        $reminderMessage = smsnetBuildInvoiceMessage($smsnet->templates[$reminderTemplateId]->message, $client, $invoice, $vars['invoiceid'], $urlBoleto, $urlPix);

        Capsule::table('mod_smsnet_schedules')->insert([
            'invoiceid' => $vars['invoiceid'],
            'clientid' => $invoice->userid,
            'message' => $reminderMessage,
            'send_date' => $sendDate,
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }
}

add_hook('InvoiceCreated', 1, function ($vars) {
    smsnetHandleInvoiceEvent($vars, 1, 'Notificação de fatura criada');
});

add_hook('InvoicePaymentReminder', 1, function ($vars) {
    smsnetHandleInvoiceEvent($vars, 2, 'Lembrete de pagamento');
});

add_hook('InvoicePaid', 1, function ($vars) {
    smsnetHandleInvoiceEvent($vars, 3, 'Notificação de fatura paga', true);
});

add_hook('InvoiceCancelled', 1, function ($vars) {
    smsnetHandleInvoiceEvent($vars, 13, 'Notificação de fatura cancelada', true);
});

add_hook('AdminAreaFooterOutput', 1, function ($vars) {
    if (($vars['filename'] ?? '') !== 'invoices' || ($_GET['action'] ?? '') !== 'edit' || empty($_GET['id'])) {
        return '';
    }

    $invoiceId = (int)$_GET['id'];
    $url = 'addonmodules.php?module=smsnet&outputaction=invoice_reminder&invoiceid=' . $invoiceId;

    return '<script>
        (function () {
            var saveButton = document.querySelector("button[type=submit][name=savechanges], button.btn-primary");
            if (!saveButton || document.getElementById("smsnet-manual-send-btn")) { return; }
            var btn = document.createElement("a");
            btn.id = "smsnet-manual-send-btn";
            btn.className = "btn btn-default";
            btn.style.marginLeft = "8px";
            btn.href = "' . $url . '";
            btn.innerHTML = "<i class=\"fal fa-paper-plane\"></i> Enviar lembrete SMSNET";
            saveButton.parentNode.appendChild(btn);
        })();
    </script>';
});
