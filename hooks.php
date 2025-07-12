<?php

/**
 *
 * SMSNET - Notificações Inteligentes via WhatsApp
 * Copyright (c) 2023-2025
 * GARANTIMOS A FUNCIONALIDADE DESTE ARQUIVO CASO O MESMO NÃO SOFRA ALTERAÇÕES.
 *
 * @package   SMSNET
 * @author    SMSNET
 * @copyright 2023-2025
 * @link      https://smsnet.com.br
 * @since     Version 1.2 (12-07-2025)
 *
 */

require_once __DIR__ . '/lib/SMSNET.php';

use WHMCS\Database\Capsule;
use WHMCS\User\Client;

if (!defined('WHMCS')) {
    die('Denied access');
}

function AdjustValue_smsnet($value)
{
    return number_format($value, 2, ',', '.');
}

function AdjustDate_smsnet($date)
{
    return date('d/m/Y', strtotime($date));
}

function AdjustHour_smsnet($hour)
{
    return date('H:i', strtotime($hour));
}

add_hook('InvoiceCreated', 1, function ($vars) {
    $smsnet = new SMSNET;
    if (!$smsnet->config) {
        logActivity('[SMSNET Gateway] Erro ao processar InvoiceCreated: Configuração do módulo não encontrada');
        return;
    }
    $invoice = Capsule::table('tblinvoices')->where('id', $vars['invoiceid'])->first();
    if (!$invoice) {
        if ($smsnet->config->enable_detailed_logs) {
            logActivity('[SMSNET Gateway] Erro ao processar InvoiceCreated: Fatura #' . $vars['invoiceid'] . ' não encontrada');
        }
        return;
    }

    if ($invoice->total !== '0.00' && $smsnet->config->status === 'active' && $smsnet->templates[1]->status === 'active') {
        // Integração Envio de PDF e PIX
        if ($invoice->paymentmethod == "boletofacil") {
            $boletofacil = Capsule::table('faturas_boletofacil')->where('fatura', $invoice->id)->first();
            $ArquivoXML = $boletofacil ? simplexml_load_string($boletofacil->xml) : null;
            $URLBoleto = ($ArquivoXML && !empty($ArquivoXML->data->charges->charge->link)) ? $ArquivoXML->data->charges->charge->link : "";
            $URLPix = "";
            if ($smsnet->config->enable_detailed_logs && empty($URLBoleto)) {
                logActivity('[SMSNET Gateway] Erro ao obter link de boleto para fatura #' . $invoice->id . ': Dados do BoletoFacil não encontrados');
            }
        } elseif ($invoice->paymentmethod == "paghiper") {
            $paghiper = Capsule::table('mod_paghiper')->where('order_id', $invoice->id)->first();
            $URLBoleto = $paghiper && !empty($paghiper->url_slip_pdf) ? $paghiper->url_slip_pdf : "";
            $URLPix = $paghiper && !empty($paghiper->pix_url) ? $paghiper->pix_url : "";
            if ($smsnet->config->enable_detailed_logs && (empty($URLBoleto) && empty($URLPix))) {
                logActivity('[SMSNET Gateway] Erro ao obter links para fatura #' . $invoice->id . ': Dados do PagHiper não encontrados');
            }
        } elseif ($invoice->paymentmethod == "mercadopago") {
            $mercadopago = Capsule::table('mercadopago_transactions')->where('invoice_id', $invoice->id)->first();
            $URLBoleto = "";
            $URLPix = $mercadopago && !empty($mercadopago->pix_url) ? $mercadopago->pix_url : "";
            if ($smsnet->config->enable_detailed_logs && empty($URLPix)) {
                logActivity('[SMSNET Gateway] Erro ao obter link PIX para fatura #' . $invoice->id . ': Dados do Mercado Pago não encontrados');
            }
        } else {
            $URLBoleto = "";
            $URLPix = "";
            if ($smsnet->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Método de pagamento não suportado para fatura #' . $invoice->id . ': ' . $invoice->paymentmethod);
            }
        }
        $client = Client::find($invoice->userid);
        if (!$client) {
            if ($smsnet->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao processar InvoiceCreated: Cliente ID ' . $invoice->userid . ' não encontrado para fatura #' . $vars['invoiceid']);
            }
            return;
        }

        $smsnet->templates[1]->message = str_replace('%name%', $client->firstname, $smsnet->templates[1]->message);
        $smsnet->templates[1]->message = str_replace('%email%', $client->email, $smsnet->templates[1]->message);
        $smsnet->templates[1]->message = str_replace('%invoiceid%', $vars['invoiceid'], $smsnet->templates[1]->message);
        $smsnet->templates[1]->message = str_replace('%duedate%', AdjustDate_smsnet($invoice->duedate), $smsnet->templates[1]->message);
        $smsnet->templates[1]->message = str_replace('%value%', AdjustValue_smsnet($invoice->total), $smsnet->templates[1]->message);
        $smsnet->templates[1]->message = str_replace('%linkboleto%', $URLBoleto, $smsnet->templates[1]->message);
        $smsnet->templates[1]->message = str_replace('%linkpix%', $URLPix, $smsnet->templates[1]->message);

        if ($smsnet->SendMessage($client, $smsnet->templates[1]->message)) {
            logActivity('[SMSNET Gateway] Notificação de fatura criada #' . $vars['invoiceid'] . ' enviada com sucesso para cliente ID ' . $invoice->userid);
        } else {
            if ($smsnet->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao enviar notificação de fatura criada #' . $vars['invoiceid'] . ' para cliente ID ' . $invoice->userid . ': Erro de comunicação');
            }
        }

        // Agendamento de lembretes
        if (!empty($smsnet->config->reminder_days)) {
            $reminder_days = explode(',', $smsnet->config->reminder_days);
            foreach ($reminder_days as $day) {
                $day = (int)trim($day);
                $send_date = date('Y-m-d', strtotime($invoice->duedate . " +$day days"));
                $template_id = ($day <= 0) ? 2 : ($day <= 5 ? 16 : ($day <= 10 ? 17 : 18)); // invoicereminder, invoicefirstoverdue, invoicesecondoverdue, invoicethirdoverdue
                if (isset($smsnet->templates[$template_id]) && $smsnet->templates[$template_id]->status === 'active') {
                    $message = $smsnet->templates[$template_id]->message;
                    $message = str_replace('%name%', $client->firstname, $message);
                    $message = str_replace('%email%', $client->email, $message);
                    $message = str_replace('%invoiceid%', $vars['invoiceid'], $message);
                    $message = str_replace('%duedate%', AdjustDate_smsnet($invoice->duedate), $message);
                    $message = str_replace('%value%', AdjustValue_smsnet($invoice->total), $message);
                    $message = str_replace('%linkboleto%', $URLBoleto, $message);
                    $message = str_replace('%linkpix%', $URLPix, $message);

                    Capsule::table('mod_smsnet_schedules')->insert([
                        'invoiceid' => $vars['invoiceid'],
                        'clientid' => $invoice->userid,
                        'message' => $message,
                        'send_date' => $send_date,
                        'status' => 'pending',
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);

                    if ($smsnet->config->enable_detailed_logs) {
                        logActivity('[SMSNET Gateway] Lembrete agendado para fatura #' . $vars['invoiceid'] . ' em ' . $send_date . ' (template #' . $template_id . ')');
                    }
                }
            }
        }
    } else {
        if ($smsnet->config->enable_detailed_logs) {
            logActivity('[SMSNET Gateway] Erro ao processar InvoiceCreated: Fatura #' . $vars['invoiceid'] . ' tem valor zero, módulo desativado ou template inativo');
        }
    }
});

add_hook('InvoiceCancelled', 1, function ($vars) {
    $smsnet = new SMSNET;
    if (!$smsnet->config) {
        logActivity('[SMSNET Gateway] Erro ao processar InvoiceCancelled: Configuração do módulo não encontrada');
        return;
    }
    $invoice = Capsule::table('tblinvoices')->where('id', $vars['invoiceid'])->first();
    if (!$invoice) {
        if ($smsnet->config->enable_detailed_logs) {
            logActivity('[SMSNET Gateway] Erro ao processar InvoiceCancelled: Fatura #' . $vars['invoiceid'] . ' não encontrada');
        }
        return;
    }

    if ($invoice->total !== '0.00' && $smsnet->config->status === 'active' && $smsnet->templates[13]->status === 'active') {
        // Integração Envio de PDF e PIX
        if ($invoice->paymentmethod == "boletofacil") {
            $boletofacil = Capsule::table('faturas_boletofacil')->where('fatura', $invoice->id)->first();
            $ArquivoXML = $boletofacil ? simplexml_load_string($boletofacil->xml) : null;
            $URLBoleto = ($ArquivoXML && !empty($ArquivoXML->data->charges->charge->link)) ? $ArquivoXML->data->charges->charge->link : "";
            $URLPix = "";
            if ($smsnet->config->enable_detailed_logs && empty($URLBoleto)) {
                logActivity('[SMSNET Gateway] Erro ao obter link de boleto para fatura #' . $invoice->id . ': Dados do BoletoFacil não encontrados');
            }
        } elseif ($invoice->paymentmethod == "paghiper") {
            $paghiper = Capsule::table('mod_paghiper')->where('order_id', $invoice->id)->first();
            $URLBoleto = $paghiper && !empty($paghiper->url_slip_pdf) ? $paghiper->url_slip_pdf : "";
            $URLPix = $paghiper && !empty($paghiper->pix_url) ? $paghiper->pix_url : "";
            if ($smsnet->config->enable_detailed_logs && (empty($URLBoleto) && empty($URLPix))) {
                logActivity('[SMSNET Gateway] Erro ao obter links para fatura #' . $invoice->id . ': Dados do PagHiper não encontrados');
            }
        } elseif ($invoice->paymentmethod == "mercadopago") {
            $mercadopago = Capsule::table('mercadopago_transactions')->where('invoice_id', $invoice->id)->first();
            $URLBoleto = "";
            $URLPix = $mercadopago && !empty($mercadopago->pix_url) ? $mercadopago->pix_url : "";
            if ($smsnet->config->enable_detailed_logs && empty($URLPix)) {
                logActivity('[SMSNET Gateway] Erro ao obter link PIX para fatura #' . $invoice->id . ': Dados do Mercado Pago não encontrados');
            }
        } else {
            $URLBoleto = "";
            $URLPix = "";
            if ($smsnet->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Método de pagamento não suportado para fatura #' . $invoice->id . ': ' . $invoice->paymentmethod);
            }
        }

        $client = Client::find($invoice->userid);
        if (!$client) {
            if ($smsnet->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao processar InvoiceCancelled: Cliente ID ' . $invoice->userid . ' não encontrado para fatura #' . $vars['invoiceid']);
            }
            return;
        }

        $smsnet->templates[13]->message = str_replace('%name%', $client->firstname, $smsnet->templates[13]->message);
        $smsnet->templates[13]->message = str_replace('%email%', $client->email, $smsnet->templates[13]->message);
        $smsnet->templates[13]->message = str_replace('%invoiceid%', $vars['invoiceid'], $smsnet->templates[13]->message);
        $smsnet->templates[13]->message = str_replace('%duedate%', AdjustDate_smsnet($invoice->duedate), $smsnet->templates[13]->message);
        $smsnet->templates[13]->message = str_replace('%value%', AdjustValue_smsnet($invoice->total), $smsnet->templates[13]->message);
        $smsnet->templates[13]->message = str_replace('%linkboleto%', $URLBoleto, $smsnet->templates[13]->message);
        $smsnet->templates[13]->message = str_replace('%linkpix%', $URLPix, $smsnet->templates[13]->message);

        if ($smsnet->SendMessage($client, $smsnet->templates[13]->message)) {
            logActivity('[SMSNET Gateway] Notificação de fatura cancelada #' . $vars['invoiceid'] . ' enviada com sucesso para cliente ID ' . $invoice->userid);
        } else {
            if ($smsnet->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao enviar notificação de fatura cancelada #' . $vars['invoiceid'] . ' para cliente ID ' . $invoice->userid . ': Erro de comunicação');
            }
        }

        // Cancelar lembretes agendados
        $cancelled = Capsule::table('mod_smsnet_schedules')
            ->where('invoiceid', $vars['invoiceid'])
            ->where('status', 'pending')
            ->update(['status' => 'sent', 'updated_at' => date('Y-m-d H:i:s')]);

        if ($smsnet->config->enable_detailed_logs && $cancelled > 0) {
            logActivity('[SMSNET Gateway] Cancelados ' . $cancelled . ' lembretes agendados para fatura #' . $vars['invoiceid']);
        }
    } else {
        if ($smsnet->config->enable_detailed_logs) {
            logActivity('[SMSNET Gateway] Erro ao processar InvoiceCancelled: Fatura #' . $vars['invoiceid'] . ' tem valor zero, módulo desativado ou template inativo');
        }
    }
});

add_hook('InvoicePaymentReminder', 1, function ($vars) {
    $smsnet = new SMSNET;
    if (!$smsnet->config) {
        logActivity('[SMSNET Gateway] Erro ao processar InvoicePaymentReminder: Configuração do módulo não encontrada');
        return;
    }
    $invoice = Capsule::table('tblinvoices')->where('id', $vars['invoiceid'])->first();
    if (!$invoice) {
        if ($smsnet->config->enable_detailed_logs) {
            logActivity('[SMSNET Gateway] Erro ao processar InvoicePaymentReminder: Fatura #' . $vars['invoiceid'] . ' não encontrada');
        }
        return;
    }

    if ($invoice->total !== '0.00' && $smsnet->config->status === 'active' && $smsnet->templates[2]->status === 'active') {
        // Integração Envio de PDF e PIX
        if ($invoice->paymentmethod == "boletofacil") {
            $boletofacil = Capsule::table('faturas_boletofacil')->where('fatura', $invoice->id)->first();
            $ArquivoXML = $boletofacil ? simplexml_load_string($boletofacil->xml) : null;
            $URLBoleto = ($ArquivoXML && !empty($ArquivoXML->data->charges->charge->link)) ? $ArquivoXML->data->charges->charge->link : "";
            $URLPix = "";
            if ($smsnet->config->enable_detailed_logs && empty($URLBoleto)) {
                logActivity('[SMSNET Gateway] Erro ao obter link de boleto para fatura #' . $invoice->id . ': Dados do BoletoFacil não encontrados');
            }
        } elseif ($invoice->paymentmethod == "paghiper") {
            $paghiper = Capsule::table('mod_paghiper')->where('order_id', $invoice->id)->first();
            $URLBoleto = $paghiper && !empty($paghiper->url_slip_pdf) ? $paghiper->url_slip_pdf : "";
            $URLPix = $paghiper && !empty($paghiper->pix_url) ? $paghiper->pix_url : "";
            if ($smsnet->config->enable_detailed_logs && (empty($URLBoleto) && empty($URLPix))) {
                logActivity('[SMSNET Gateway] Erro ao obter links para fatura #' . $invoice->id . ': Dados do PagHiper não encontrados');
            }
        } elseif ($invoice->paymentmethod == "mercadopago") {
            $mercadopago = Capsule::table('mercadopago_transactions')->where('invoice_id', $invoice->id)->first();
            $URLBoleto = "";
            $URLPix = $mercadopago && !empty($mercadopago->pix_url) ? $mercadopago->pix_url : "";
            if ($smsnet->config->enable_detailed_logs && empty($URLPix)) {
                logActivity('[SMSNET Gateway] Erro ao obter link PIX para fatura #' . $invoice->id . ': Dados do Mercado Pago não encontrados');
            }
        } else {
            $URLBoleto = "";
            $URLPix = "";
            if ($smsnet->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Método de pagamento não suportado para fatura #' . $invoice->id . ': ' . $invoice->paymentmethod);
            }
        }

        $client = Client::find($invoice->userid);
        if (!$client) {
            if ($smsnet->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao processar InvoicePaymentReminder: Cliente ID ' . $invoice->userid . ' não encontrado para fatura #' . $vars['invoiceid']);
            }
            return;
        }

        $smsnet->templates[2]->message = str_replace('%name%', $client->firstname, $smsnet->templates[2]->message);
        $smsnet->templates[2]->message = str_replace('%email%', $client->email, $smsnet->templates[2]->message);
        $smsnet->templates[2]->message = str_replace('%invoiceid%', $vars['invoiceid'], $smsnet->templates[2]->message);
        $smsnet->templates[2]->message = str_replace('%duedate%', AdjustDate_smsnet($invoice->duedate), $smsnet->templates[2]->message);
        $smsnet->templates[2]->message = str_replace('%value%', AdjustValue_smsnet($invoice->total), $smsnet->templates[2]->message);
        $smsnet->templates[2]->message = str_replace('%linkboleto%', $URLBoleto, $smsnet->templates[2]->message);
        $smsnet->templates[2]->message = str_replace('%linkpix%', $URLPix, $smsnet->templates[2]->message);

        if ($smsnet->SendMessage($client, $smsnet->templates[2]->message)) {
            logActivity('[SMSNET Gateway] Lembrete de pagamento de fatura #' . $vars['invoiceid'] . ' enviado com sucesso para cliente ID ' . $invoice->userid);
        } else {
            if ($smsnet->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao enviar lembrete de pagamento de fatura #' . $vars['invoiceid'] . ' para cliente ID ' . $invoice->userid . ': Erro de comunicação');
            }
        }
    } else {
        if ($smsnet->config->enable_detailed_logs) {
            logActivity('[SMSNET Gateway] Erro ao processar InvoicePaymentReminder: Fatura #' . $vars['invoiceid'] . ' tem valor zero, módulo desativado ou template inativo');
        }
    }
});

add_hook('InvoicePaid', 1, function ($vars) {
    $smsnet = new SMSNET;
    if (!$smsnet->config) {
        logActivity('[SMSNET Gateway] Erro ao processar InvoicePaid: Configuração do módulo não encontrada');
        return;
    }
    $invoice = Capsule::table('tblinvoices')->where('id', $vars['invoiceid'])->first();
    if (!$invoice) {
        if ($smsnet->config->enable_detailed_logs) {
            logActivity('[SMSNET Gateway] Erro ao processar InvoicePaid: Fatura #' . $vars['invoiceid'] . ' não encontrada');
        }
        return;
    }

    if ($invoice->total !== '0.00' && $smsnet->config->status === 'active' && $smsnet->templates[3]->status === 'active') {
        // Integração Envio de PDF e PIX
        if ($invoice->paymentmethod == "boletofacil") {
            $boletofacil = Capsule::table('faturas_boletofacil')->where('fatura', $invoice->id)->first();
            $ArquivoXML = $boletofacil ? simplexml_load_string($boletofacil->xml) : null;
            $URLBoleto = ($ArquivoXML && !empty($ArquivoXML->data->charges->charge->link)) ? $ArquivoXML->data->charges->charge->link : "";
            $URLPix = "";
            if ($smsnet->config->enable_detailed_logs && empty($URLBoleto)) {
                logActivity('[SMSNET Gateway] Erro ao obter link de boleto para fatura #' . $invoice->id . ': Dados do BoletoFacil não encontrados');
            }
        } elseif ($invoice->paymentmethod == "paghiper") {
            $paghiper = Capsule::table('mod_paghiper')->where('order_id', $invoice->id)->first();
            $URLBoleto = $paghiper && !empty($paghiper->url_slip_pdf) ? $paghiper->url_slip_pdf : "";
            $URLPix = $paghiper && !empty($paghiper->pix_url) ? $paghiper->pix_url : "";
            if ($smsnet->config->enable_detailed_logs && (empty($URLBoleto) && empty($URLPix))) {
                logActivity('[SMSNET Gateway] Erro ao obter links para fatura #' . $invoice->id . ': Dados do PagHiper não encontrados');
            }
        } elseif ($invoice->paymentmethod == "mercadopago") {
            $mercadopago = Capsule::table('mercadopago_transactions')->where('invoice_id', $invoice->id)->first();
            $URLBoleto = "";
            $URLPix = $mercadopago && !empty($mercadopago->pix_url) ? $mercadopago->pix_url : "";
            if ($smsnet->config->enable_detailed_logs && empty($URLPix)) {
                logActivity('[SMSNET Gateway] Erro ao obter link PIX para fatura #' . $invoice->id . ': Dados do Mercado Pago não encontrados');
            }
        } else {
            $URLBoleto = "";
            $URLPix = "";
            if ($smsnet->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Método de pagamento não suportado para fatura #' . $invoice->id . ': ' . $invoice->paymentmethod);
            }
        }

        $client = Client::find($invoice->userid);
        if (!$client) {
            if ($smsnet->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao processar InvoicePaid: Cliente ID ' . $invoice->userid . ' não encontrado para fatura #' . $vars['invoiceid']);
            }
            return;
        }

        $smsnet->templates[3]->message = str_replace('%name%', $client->firstname, $smsnet->templates[3]->message);
        $smsnet->templates[3]->message = str_replace('%email%', $client->email, $smsnet->templates[3]->message);
        $smsnet->templates[3]->message = str_replace('%invoiceid%', $vars['invoiceid'], $smsnet->templates[3]->message);
        $smsnet->templates[3]->message = str_replace('%duedate%', AdjustDate_smsnet($invoice->duedate), $smsnet->templates[3]->message);
        $smsnet->templates[3]->message = str_replace('%value%', AdjustValue_smsnet($invoice->total), $smsnet->templates[3]->message);
        $smsnet->templates[3]->message = str_replace('%linkboleto%', $URLBoleto, $smsnet->templates[3]->message);
        $smsnet->templates[3]->message = str_replace('%linkpix%', $URLPix, $smsnet->templates[3]->message);

        if ($smsnet->SendMessage($client, $smsnet->templates[3]->message)) {
            logActivity('[SMSNET Gateway] Notificação de fatura paga #' . $vars['invoiceid'] . ' enviada com sucesso para cliente ID ' . $invoice->userid);
        } else {
            if ($smsnet->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao enviar notificação de fatura paga #' . $vars['invoiceid'] . ' para cliente ID ' . $invoice->userid . ': Erro de comunicação');
            }
        }

        // Cancelar lembretes agendados
        $cancelled = Capsule::table('mod_smsnet_schedules')
            ->where('invoiceid', $vars['invoiceid'])
            ->where('status', 'pending')
            ->update(['status' => 'sent', 'updated_at' => date('Y-m-d H:i:s')]);

        if ($smsnet->config->enable_detailed_logs && $cancelled > 0) {
            logActivity('[SMSNET Gateway] Cancelados ' . $cancelled . ' lembretes agendados para fatura #' . $vars['invoiceid']);
        }
    } else {
        if ($smsnet->config->enable_detailed_logs) {
            logActivity('[SMSNET Gateway] Erro ao processar InvoicePaid: Fatura #' . $vars['invoiceid'] . ' tem valor zero, módulo desativado ou template inativo');
        }
    }
});

add_hook('TicketOpen', 1, function ($vars) {
    $smsnet = new SMSNET;
    if (!$smsnet->config) {
        logActivity('[SMSNET Gateway] Erro ao processar TicketOpen: Configuração do módulo não encontrada');
        return;
    }
    if ($smsnet->config->status === 'active' && $smsnet->templates[4]->status === 'active') {
        $client = Client::find($vars['userid']);
        if (!$client) {
            if ($smsnet->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao processar TicketOpen: Cliente ID ' . $vars['userid'] . ' não encontrado');
            }
            return;
        }

        $ticket = Capsule::table('tbltickets')->where('id', $vars['ticketid'])->first();
        if (!$ticket) {
            if ($smsnet->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao processar TicketOpen: Ticket #' . $vars['ticketid'] . ' não encontrado');
            }
            return;
        }

        $smsnet->templates[4]->message = str_replace('%name%', $client->firstname, $smsnet->templates[4]->message);
        $smsnet->
