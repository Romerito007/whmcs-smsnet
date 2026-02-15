<?php

/**
 * SMSNET - Cron para Processamento de Lembretes Agendados
 * Copyright (c) 2023-2025
 * GARANTIMOS A FUNCIONALIDADE DESTE ARQUIVO CASO O MESMO NÃO SOFRA ALTERAÇÕES.
 *
 * @package   SMSNET
 * @author    SMSNET
 * @copyright 2023-2025
 * @link      https://smsnet.com.br
 * @since     Version 1.1 (12-07-2025)
 */

if (file_exists(__DIR__ . '/../../../init.php')) {
    require_once __DIR__ . '/../../../init.php';
} else {
    require_once __DIR__ . '/../../init.php';
}
require_once __DIR__ . '/lib/SMSNET.php';

use WHMCS\Database\Capsule;
use WHMCS\User\Client;

if (!defined('WHMCS')) {
    die('Denied access');
}

$smsnet = new SMSNET;
if ($smsnet->config->status !== 'active') {
    logActivity('[SMSNET Gateway] Cron abortado: Módulo desativado');
    exit('Módulo desativado');
}

$today = date('Y-m-d');
$schedules = Capsule::table('mod_smsnet_schedules')
    ->where('send_date', $today)
    ->where('status', 'pending')
    ->get();

if ($schedules->isEmpty()) {
    logActivity('[SMSNET Gateway] Cron executado: Nenhum lembrete agendado para hoje (' . $today . ')');
    exit('Nenhum lembrete agendado para hoje');
}

foreach ($schedules as $schedule) {
    $invoice = Capsule::table('tblinvoices')->where('id', $schedule->invoiceid)->first();
    if (!$invoice) {
        logActivity('[SMSNET Gateway] Cron: Fatura #' . $schedule->invoiceid . ' não encontrada para o lembrete ID ' . $schedule->id);
        Capsule::table('mod_smsnet_schedules')
            ->where('id', $schedule->id)
            ->update(['status' => 'failed', 'updated_at' => date('Y-m-d H:i:s')]);
        continue;
    }

    if ($invoice->status !== 'Unpaid') {
        logActivity('[SMSNET Gateway] Cron: Fatura #' . $schedule->invoiceid . ' não está em aberto, marcando lembrete ID ' . $schedule->id . ' como enviado');
        Capsule::table('mod_smsnet_schedules')
            ->where('id', $schedule->id)
            ->update(['status' => 'sent', 'updated_at' => date('Y-m-d H:i:s')]);
        continue;
    }

    $client = Client::find($schedule->clientid);
    if (!$client) {
        logActivity('[SMSNET Gateway] Cron: Cliente ID ' . $schedule->clientid . ' não encontrado para o lembrete ID ' . $schedule->id);
        Capsule::table('mod_smsnet_schedules')
            ->where('id', $schedule->id)
            ->update(['status' => 'failed', 'updated_at' => date('Y-m-d H:i:s')]);
        continue;
    }

    if ($smsnet->SendMessage($client, $schedule->message)) {
        logActivity('[SMSNET Gateway] Cron: Lembrete ID ' . $schedule->id . ' enviado com sucesso para cliente ID ' . $schedule->clientid);
        Capsule::table('mod_smsnet_schedules')
            ->where('id', $schedule->id)
            ->update(['status' => 'sent', 'updated_at' => date('Y-m-d H:i:s')]);
    } else {
        logActivity('[SMSNET Gateway] Cron: Falha ao enviar lembrete ID ' . $schedule->id . ' para cliente ID ' . $schedule->clientid);
        Capsule::table('mod_smsnet_schedules')
            ->where('id', $schedule->id)
            ->update(['status' => 'failed', 'updated_at' => date('Y-m-d H:i:s')]);
    }
}

logActivity('[SMSNET Gateway] Cron finalizado: Processados ' . $schedules->count() . ' lembretes para ' . $today);
exit('Cron executado com sucesso');
?>
