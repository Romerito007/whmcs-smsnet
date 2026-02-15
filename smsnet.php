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

function smsnet_config()
{
    return [
        'name' => 'SMSNET',
        'description' => 'Módulo de envios de SMS e WhatsApp no WHMCS pelo SMSNET, com suporte a lembretes programados, links PIX, execução manual de cron e logs detalhados.',
        'version' => '1.2',
        'language' => 'portuguese-br',
        'author' => 'SMSNET'
    ];
}

function smsnet_activate()
{
    try {
        Capsule::schema()->dropIfExists('mod_smsnet');
        Capsule::schema()->dropIfExists('mod_smsnet_templates');
        Capsule::schema()->dropIfExists('mod_smsnet_logs');
        Capsule::schema()->dropIfExists('mod_smsnet_schedules');
        Capsule::schema()->create('mod_smsnet', function ($table) {
            $table->increments('id');
            $table->longText('username');
            $table->longText('password');
            $table->enum('status', ['active', 'deactive'])->default('deactive');
            $table->integer('clientpermissionfieldid')->default(0);
            $table->integer('alternativephonefieldid')->default(0);
            $table->text('reminder_days')->nullable();
            $table->boolean('enable_detailed_logs')->default(0);
            $table->text('created_at');
            $table->text('updated_at');
        });
        Capsule::schema()->create('mod_smsnet_templates', function ($table) {
            $table->increments('id');
            $table->text('type');
            $table->binary('message');
            $table->enum('status', ['active', 'deactive']);
            $table->text('created_at');
            $table->text('updated_at');
        });
        Capsule::schema()->create('mod_smsnet_logs', function ($table) {
            $table->increments('id');
            $table->text('message');
            $table->integer('clientid');
            $table->text('created_at');
            $table->text('updated_at');
        });
        Capsule::schema()->create('mod_smsnet_schedules', function ($table) {
            $table->increments('id');
            $table->integer('invoiceid');
            $table->integer('clientid');
            $table->text('message');
            $table->date('send_date');
            $table->enum('status', ['pending', 'sent', 'failed'])->default('pending');
            $table->text('created_at');
            $table->text('updated_at');
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'createdinvoice',
                'message' => 'Olá %name%! Informamos que a fatura N° %invoiceid%, com vencimento em %duedate%, tem o valor total de R$ %value%, já encontra-se disponível. Itens: %invoice_items%. Pague via PIX: %linkpix% ou boleto: %linkboleto%.',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'invoicereminder',
                'message' => 'Olá %name%! Lembrete: sua fatura N° %invoiceid% vence em %duedate%, com valor de R$ %value%. Itens: %invoice_items%. Pague via PIX: %linkpix% ou boleto: %linkboleto%. Evite transtornos!',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'invoicepaid',
                'message' => 'Olá %name%! Informamos que o pagamento de sua fatura N° %invoiceid%, foi confirmado com sucesso. Itens: %invoice_items%. Agradecemos a sua confiança.',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'ticketcreated',
                'message' => 'Olá %name%! Recebemos o seu ticket %title% - de N° %ticket% em %date% às %hour% em nosso sistema. Aguarde, em breve um de nossos atendentes irá lhe atender.',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'ticketreplied',
                'message' => 'Olá %name%! O seu ticket %title% - de N° %ticket% foi respondido por nossa equipe neste exato momento (%date% - %hour%). Visite sua área de cliente para conferir maiores informações.',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'servicecreated',
                'message' => 'Olá %name%! O seu produto %product% foi ativado! Para sua segurança os dados de acesso foram encaminhados ao seu e-mail neste momento. Caso não encontre entre em contato conosco.',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'servicesuspended',
                'message' => 'Olá %name%! Informamos que o produto %product% foi suspenso, para mais informações acesse a área do cliente.',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'servicereactived',
                'message' => 'Olá %name%! Informamos que o produto %product% foi reativado, para mais informações acesse a área do cliente.',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'servicecancelled',
                'message' => 'Olá %name%! Informamos que o produto %product% foi cancelado, para mais informações acesse a área do cliente.',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'welcome',
                'message' => 'Olá %name%! Seja bem-vindo a %company%! Agradecemos a preferência em nossa plataforma, ficamos contentes com a sua chegada.',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'clientlogin',
                'message' => 'Olá %name%! Identificamos um acesso à sua conta originado do endereço de IP %ipaddr%. Caso desconheça este IP recomendamos alterar sua senha imediatamente',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'failedaccess',
                'message' => 'Olá %name%! Identificamos uma falha de login originada deste IP %ipaddr% em %date% às %hour% sua conta: %email%. Caso você desconheça este IP ou tenha certeza que não foi você recomendamos alterar sua senha imediatamente',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'invoicecancelled',
                'message' => 'Olá %name%! Informamos que a fatura N° %invoiceid%, com vencimento em %duedate% e o valor total de R$ %value% foi cancelada em sua conta. Para mais detalhes entre em contato com o nosso suporte via ticket em sua área do cliente',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'clientchangepwd',
                'message' => 'Olá %name%! Informamos que a senha da sua conta (%email%) foi alterada neste momento e por isso achamos prudente te notificar. IP: %ipaddr%, Data da alteração: %date%, Hora: %hour%. Se você desconhece essa ação recomendamos recuperar sua senha neste momento e em seguida entre em contato com nosso suporte via ticket em sua área do cliente',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'serviceready',
                'message' => 'Olá %name%! Informamos o serviço %product% encontra-se pronto para uso a partir de agora. Veja alguns detalhes sobre: Domínio: %domain%, IP: %ip%, Valor: R$ %value%, Vencimento: %duedate%. Outros detalhes como: nome de usuário e senha do serviço foram encaminhados ao seu e-mail por uma questão de segurança. Caso não tenha recebido entre em contato com nosso suporte via ticket em sua área do cliente',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'invoicefirstoverdue',
                'message' => '*1° aviso de vencimento!* Olá %name%! Informamos que sua fatura N° %invoiceid% venceu em %duedate%, com valor de R$ %value%. Itens: %invoice_items%. Pague via PIX: %linkpix% ou boleto: %linkboleto%. Regularize para evitar transtornos!',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'invoicesecondoverdue',
                'message' => '*2° aviso de vencimento!* Olá %name%! Informamos que sua fatura N° %invoiceid% venceu em %duedate%, com valor de R$ %value%. Itens: %invoice_items%. Pague via PIX: %linkpix% ou boleto: %linkboleto%. Regularize para evitar transtornos!',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'invoicethirdoverdue',
                'message' => '*3° aviso de vencimento!* Olá %name%! Informamos que sua fatura N° %invoiceid% venceu em %duedate%, com valor de R$ %value%. Itens: %invoice_items%. Pague via PIX: %linkpix% ou boleto: %linkboleto%. Regularize para evitar transtornos!',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        return ['status' => 'success', 'description' => 'Módulo ativado com sucesso.'];
    } catch (\Exception $e) {
        logActivity('[SMSNET Gateway] Erro ao ativar o módulo: ' . $e->getMessage());
        return ['status' => 'error', 'description' => 'Erro ao ativar o módulo, debug: ' . $e->getMessage()];
    }
}

function smsnet_deactivate()
{
    try {
        Capsule::schema()->dropIfExists('mod_smsnet');
        Capsule::schema()->dropIfExists('mod_smsnet_templates');
        Capsule::schema()->dropIfExists('mod_smsnet_logs');
        Capsule::schema()->dropIfExists('mod_smsnet_schedules');
        logActivity('[SMSNET Gateway] Módulo desativado com sucesso');
        return ['status' => 'success', 'description' => 'Módulo desativado com sucesso.'];
    } catch (\Exception $e) {
        logActivity('[SMSNET Gateway] Erro ao desativar o módulo: ' . $e->getMessage());
        return ['status' => 'error', 'description' => 'Ocorreu um erro ao desativar o módulo, debug: ' . $e->getMessage()];
    }
}

function smsnet_output($vars)
{
    $core = new SMSNET;
    if (isset($_SERVER['REQUEST_METHOD'])) {
        $core->SetParameters($_GET, $_POST);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $validate = $core->PerformAction();
            echo alert_smsnet($validate['message'], $validate['result'] === true ? 'success' : 'danger', $validate['allow_html'] ?? true);
        }
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            if (isset($_GET['outputaction'])) {
                $validate = $core->OutputAction();
                echo alert_smsnet($validate['message'], $validate['result'] === true ? 'success' : 'danger', $validate['allow_html'] ?? true);
            } elseif (isset($_GET['action']) && in_array($_GET['action'], ['configure_cron', 'run_cron'])) {
                $validate = $core->PerformAction();
                echo alert_smsnet($validate['message'], $validate['result'] === true ? 'success' : 'danger', $validate['allow_html'] ?? true);
            }
        }
    }
    $smsnet = Capsule::table('mod_smsnet')->first();
    if (!$smsnet) {
        $smsnet = (object) [
            'username' => '',
            'password' => '',
            'status' => 'deactive',
            'clientpermissionfieldid' => 0,
            'alternativephonefieldid' => 0,
            'reminder_days' => '-1,0,5,10,15',
            'enable_detailed_logs' => 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
    }

    $templates = Capsule::table('mod_smsnet_templates');
    $logs = Capsule::table('mod_smsnet_logs');
    $schedules = Capsule::table('mod_smsnet_schedules');
    $customfields = Capsule::table('tblcustomfields')->where('type', 'client')->get();

    $customFieldIds = [];
    foreach ($customfields as $field) {
        $customFieldIds[] = (int) $field->id;
    }

    $smsnet->alternativephonefieldid = (int) ($smsnet->alternativephonefieldid ?? 0);
    if ($smsnet->alternativephonefieldid !== 0 && !in_array($smsnet->alternativephonefieldid, $customFieldIds, true)) {
        $smsnet->alternativephonefieldid = 0;
    }

    $smsnet->clientpermissionfieldid = (int) ($smsnet->clientpermissionfieldid ?? 0);
    if ($smsnet->clientpermissionfieldid !== 0 && !in_array($smsnet->clientpermissionfieldid, $customFieldIds, true)) {
        $smsnet->clientpermissionfieldid = 0;
    }
    ?>
    <style>
        /* --- Fix das abas: garante esconder panes não ativos em qualquer tema --- */
        .smsnet-wrapper .tab-content > .tab-pane { display: none; }
        .smsnet-wrapper .tab-content > .tab-pane.active { display: block; }

        /* Força texto visível em selects dentro do módulo */
        .smsnet-panel select.form-control {
            color: #1b365d !important;
            background-color: #ffffff !important;
            text-shadow: 0 0 0 #1b365d !important;
            -webkit-text-fill-color: #1b365d !important;
            appearance: menulist;
            -webkit-appearance: menulist;
            -moz-appearance: menulist;
        }

        .smsnet-panel select.form-control option {
            color: #1b365d !important;
            background-color: #ffffff !important;
        }

        .smsnet-panel select.form-control:invalid {
            color: #1b365d !important;
            -webkit-text-fill-color: #1b365d !important;
            text-shadow: 0 0 0 #1b365d !important;
        }

        .smsnet-wrapper {
            max-width: 1180px;
            margin: 0 auto 40px;
        }

        .smsnet-card {
            border-radius: 14px;
            border: 1px solid #e6edf5;
            box-shadow: 0 18px 35px rgba(27, 54, 93, 0.08);
            background: #ffffff;
        }

        .smsnet-hero {
            padding: 28px 32px;
            margin-bottom: 30px;
        }

        .smsnet-brand {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }

        .smsnet-brand__logo {
            max-width: 190px;
            height: auto;
        }

        .smsnet-brand__title {
            font-size: 28px;
            font-weight: 600;
            margin: 0;
            color: #1b365d;
        }

        .smsnet-brand__subtitle {
            margin: 6px 0 0;
            color: #4f5d78;
            font-size: 15px;
        }

        .smsnet-hero__badges {
            margin-top: 18px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .smsnet-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(27, 154, 170, 0.12);
            color: #1b365d;
            border-radius: 999px;
            padding: 7px 16px;
            font-weight: 600;
            font-size: 12px;
            letter-spacing: .04em;
            text-transform: uppercase;
        }

        .smsnet-alert {
            margin: 0 auto 28px;
            border-radius: 14px;
            border: none;
            box-shadow: 0 12px 30px rgba(27, 54, 93, 0.12);
            font-size: 15px;
            padding: 0;
            max-width: 960px;
            width: 100%;
        }

        .smsnet-alert__content {
            display: flex;
            align-items: center;
            gap: 12px;
            justify-content: flex-start;
            padding: 18px 30px;
            text-align: left;
        }

        .smsnet-alert__content i {
            font-size: 18px;
        }

        .smsnet-tabs {
            margin-top: 0;
            border: none;
            display: flex;
            flex-wrap: wrap;
            gap: 4px;
        }

        .smsnet-tabs > li > a {
            border: none !important;
            border-bottom: 3px solid transparent !important;
            padding: 12px 24px;
            border-radius: 10px 10px 0 0;
            font-weight: 600;
            color: #4f5d78;
            transition: all .2s ease;
        }

        .smsnet-tabs > li.active > a,
        .smsnet-tabs > li > a:focus,
        .smsnet-tabs > li > a:hover {
            background: #ffffff;
            color: #1b365d;
            border-bottom: 3px solid #1b9aaa !important;
        }

        .smsnet-panel {
            margin-top: 0;
        }

        .smsnet-panel .panel-heading {
            background: linear-gradient(135deg, #1b9aaa, #1b365d);
            color: #ffffff;
            padding: 24px 28px;
            border-bottom: none;
        }

        .smsnet-panel .panel-heading h3 {
            margin: 0;
            font-size: 21px;
            font-weight: 600;
        }

        .smsnet-panel .panel-heading p {
            margin: 10px 0 0;
            font-size: 13px;
            opacity: .85;
        }

        .smsnet-panel .panel-body {
            padding: 30px;
        }

        .smsnet-panel .form-group label {
            font-weight: 600;
            color: #1b365d;
        }

        .smsnet-panel .form-control {
            border-radius: 10px;
            border: 1px solid #d8e1ef;
            box-shadow: none;
            background-color: #ffffff;
            color: #1b365d;
        }

        .smsnet-panel .form-control option {
            color: #1b365d;
        }

        .smsnet-panel .form-control:focus {
            border-color: #1b9aaa;
            box-shadow: 0 0 0 2px rgba(27, 154, 170, 0.2);
        }

        .smsnet-switch {
            display: flex;
            align-items: flex-start;
            gap: 14px;
            padding: 14px 18px;
            background: #f8fbff;
            border-radius: 12px;
            border: 1px dashed #d8e1ef;
        }

        .smsnet-switch label {
            font-weight: 600;
            color: #1b365d;
        }

        .smsnet-hint {
            font-size: 12px;
            margin-top: 6px;
            display: block;
        }

        .smsnet-actions {
            display: flex;
            flex-direction: column;
            gap: 12px;
            margin-top: 18px;
        }

        .smsnet-actions .btn {
            border-radius: 10px;
            font-weight: 600;
            padding: 12px 16px;
        }

        .smsnet-modal .modal-content {
            border-radius: 16px;
            border: none;
            box-shadow: 0 22px 48px rgba(27, 54, 93, 0.25);
        }

        .smsnet-modal .modal-header {
            background: linear-gradient(135deg, #1b365d, #1b9aaa);
            color: #fff;
            border-top-left-radius: 16px;
            border-top-right-radius: 16px;
            border-bottom: none;
        }

        .smsnet-modal .modal-header .close {
            color: #fff;
            opacity: .75;
            text-shadow: none;
        }

        .smsnet-modal .modal-body {
            padding: 26px 28px;
        }

        .smsnet-modal .modal-footer {
            border-top: 1px solid rgba(255, 255, 255, 0.2);
            padding: 18px 28px;
        }

        .smsnet-table-card .panel-heading {
            padding: 20px 26px;
        }

        .smsnet-table-card .panel-body {
            padding: 26px 30px 34px;
        }

        .smsnet-table-card .panel-body > .table-responsive {
            border-radius: 12px;
            border: 1px solid #e6edf5;
            box-shadow: inset 0 1px 0 rgba(230, 237, 245, 0.6);
            background: #ffffff;
            overflow: hidden;
            overflow-x: auto;
            padding: 22px 26px 26px;
        }

        .smsnet-table-card .table {
            margin-bottom: 0;
        }

        .smsnet-table-card .table thead th {
            background: #f4f7fb;
            color: #1b365d;
            font-weight: 600;
            border-bottom: 0;
            padding: 14px 18px;
        }

        .smsnet-table-card .table > tbody > tr > th,
        .smsnet-table-card .table > tbody > tr > td {
            vertical-align: middle;
            padding: 14px 18px;
            border-top: 1px solid #e6edf5;
        }

        .smsnet-table-card .label {
            border-radius: 999px;
            padding: 6px 14px;
            font-weight: 600;
        }

        .smsnet-empty-state {
            padding: 40px 20px;
            text-align: center;
            color: #4f5d78;
        }

        @media (max-width: 992px) {
            .smsnet-panel .panel-body {
                padding: 24px;
            }

            .smsnet-tabs > li > a {
                padding: 10px 18px;
            }
        }

        @media (max-width: 768px) {
            .smsnet-alert__content {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }
        }

        @media (max-width: 768px) {
            .smsnet-brand {
                justify-content: center;
                text-align: center;
            }

            .smsnet-actions {
                flex-direction: column;
            }

            .smsnet-switch {
                flex-direction: column;
            }
        }
    </style>
    <div class="smsnet-wrapper">
        <div class="smsnet-card smsnet-hero">
            <div class="smsnet-brand">
                <?php if (file_exists(__DIR__ . '/logo.svg')): ?>
                    <img src="../modules/addons/smsnet/logo.svg" alt="SMSNET" class="smsnet-brand__logo">
                <?php endif; ?>
                <div>
                    <h2 class="smsnet-brand__title">SMSNET</h2>
                    <p class="smsnet-brand__subtitle">Automatize envios de WhatsApp, SMS e lembretes inteligentes diretamente pelo WHMCS.</p>
                </div>
            </div>
            <div class="smsnet-hero__badges">
                <span class="smsnet-badge"><i class="fa fa-code" aria-hidden="true"></i> Versão <?= htmlspecialchars($vars['version'] ?? '1.2', ENT_QUOTES, 'UTF-8') ?></span>
                <span class="smsnet-badge"><i class="fa fa-signal" aria-hidden="true"></i> <?= $smsnet->status === 'active' ? 'Módulo Ativo' : 'Módulo Desativado' ?></span>
                <span class="smsnet-badge"><i class="fa fa-clock-o" aria-hidden="true"></i> Atualizado em <?= htmlspecialchars(date('d/m/Y H:i', strtotime($smsnet->updated_at)), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>
        <?php if ($smsnet->status === 'deactive') : ?>
            <?= alert_smsnet('<i class="fa fa-exclamation-circle" aria-hidden="true"></i> <strong>Sistema Desativado!</strong> O módulo está desativado e nenhum envio será realizado.', 'danger', true); ?>
        <?php endif; ?>
        <ul class="nav nav-tabs admin-tabs smsnet-tabs" role="tablist">
            <li <?= (!isset($_GET['action']) || in_array($_GET['action'], ['configure', 'manualmessage', 'configure_cron', 'run_cron'])) ? 'class="active"' : '' ?>>
                <a class="tab-top" href="#tab1" role="tab" data-toggle="tab" id="tabLink1" data-tab-id="1"><i class="fa fa-sliders" aria-hidden="true"></i> Definições</a>
            </li>
            <li <?= isset($_GET['action']) && $_GET['action'] === 'updatetemplate' ? 'class="active"' : '' ?>>
                <a class="tab-top" href="#tab2" role="tab" data-toggle="tab" id="tabLink2" data-tab-id="2"><i class="fa fa-commenting" aria-hidden="true"></i> Configurar Mensagens</a>
            </li>
            <li><a class="tab-top" href="#tab3" role="tab" data-toggle="tab" id="tabLink3" data-tab-id="3"><i class="fa fa-list-alt" aria-hidden="true"></i> Logs</a></li>
            <li><a class="tab-top" href="#tab4" role="tab" data-toggle="tab" id="tabLink4" data-tab-id="4"><i class="fa fa-calendar-check-o" aria-hidden="true"></i> Agendamentos</a></li>
        </ul>
        <div class="tab-content admin-tabs">
            <div class="tab-pane <?= !isset($_GET['action']) || in_array($_GET['action'], ['configure', 'manualmessage', 'configure_cron', 'run_cron']) ? 'active' : '' ?>" id="tab1">
                <div class="panel smsnet-card smsnet-panel">
                    <div class="panel-heading">
                        <h3><i class="fa fa-cogs" aria-hidden="true"></i> Ajustes do Módulo</h3>
                        <p>Defina as credenciais de integração, regras de lembrete e opções avançadas de envio.</p>
                    </div>
                    <div class="panel-body">
                        <form action="addonmodules.php?module=smsnet&action=configure" method="post">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="inputUsername">Usuário</label>
                                        <input type="text" name="username" class="form-control"
                                               value="<?= isset($smsnet->username) ? htmlspecialchars($smsnet->username, ENT_QUOTES, 'UTF-8') : '' ?>"
                                               placeholder="Exemplo: email@email.com"
                                               required>
                                    </div>
                                    <div class="form-group">
                                        <label for="inputPassword">Senha</label>
                                        <input type="password" name="password" class="form-control" value=""
                                               placeholder="Por questões de segurança a senha não é exibida" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="inputStatus">Status (Ativado/Desativado)</label>
                                        <select class="form-control" name="status">
                                            <option value="active" <?= isset($smsnet->status) && $smsnet->status === 'active' ? 'selected' : '' ?>>Ativado</option>
                                            <option value="deactive" <?= isset($smsnet->status) && $smsnet->status === 'deactive' ? 'selected' : '' ?>>Desativado</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="reminder_days">Dias para Lembretes de Fatura</label>
                                        <input type="text" name="reminder_days" class="form-control"
                                               value="<?= isset($smsnet->reminder_days) ? htmlspecialchars($smsnet->reminder_days, ENT_QUOTES, 'UTF-8') : '-1,0,5,10,15' ?>"
                                               placeholder="Exemplo: -1,0,5,10,15" required>
                                        <span class="smsnet-hint text-info">Use números inteiros separados por vírgula. Valores negativos enviam antes do vencimento; positivos, após.</span>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group smsnet-switch">
                                        <input id="enable_detailed_logs" class="form-check-input" type="checkbox"
                                               name="enable_detailed_logs" <?= isset($smsnet->enable_detailed_logs) && $smsnet->enable_detailed_logs ? 'checked' : '' ?>>
                                        <div>
                                            <label class="form-check-label" for="enable_detailed_logs">Ativar Logs Detalhados</label>
                                            <span class="smsnet-hint text-info">Registra informações técnicas completas no log do WHMCS para facilitar o suporte.</span>
                                        </div>
                                    </div>
                                    <div class="form-group smsnet-switch">
                                        <input id="clearlogs" class="form-check-input" type="checkbox"
                                               name="clearlogs" <?= $logs->count() > 0 ? '' : 'disabled' ?>>
                                        <div>
                                            <label class="form-check-label" for="clearlogs">Limpar Logs?</label>
                                            <span class="smsnet-hint text-danger">Marque para apagar o histórico registrado na aba &quot;Logs&quot;.</span>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label for="alternativephonefieldid">Seletor de Telefone (WhatsApp)</label>
                                        <select class="form-control" name="alternativephonefieldid">
                                            <option value="0" <?= isset($smsnet->alternativephonefieldid) && $smsnet->alternativephonefieldid == 0 ? 'selected' : '' ?>>- Padrão do WHMCS (Telefone)</option>
                                            <?php foreach ($customfields as $customfield) : ?>
                                                <option value="<?= $customfield->id ?>" <?= isset($smsnet->alternativephonefieldid) && $smsnet->alternativephonefieldid == $customfield->id ? 'selected' : '' ?>>Id: <?= htmlspecialchars($customfield->id, ENT_QUOTES, 'UTF-8') ?> - Nome: <?= htmlspecialchars($customfield->fieldname, ENT_QUOTES, 'UTF-8') ?></option>
                                            <?php endforeach ?>
                                        </select>
                                        <span class="smsnet-hint text-info">Permite escolher um campo personalizado de telefone com DDI + DDD. O sistema complementa o DDI pelo telefone padrão quando necessário.</span>
                                    </div>
                                    <div class="form-group">
                                        <label for="clientpermissionfieldid">Aceitação de Mensagem</label>
                                        <select class="form-control" name="clientpermissionfieldid">
                                            <option value="0" <?= isset($smsnet->clientpermissionfieldid) && $smsnet->clientpermissionfieldid == 0 ? 'selected' : '' ?>>- Nenhum</option>
                                            <?php foreach ($customfields as $customfield) : ?>
                                                <option value="<?= $customfield->id ?>" <?= isset($smsnet->clientpermissionfieldid) && $smsnet->clientpermissionfieldid == $customfield->id ? 'selected' : '' ?>>Id: <?= htmlspecialchars($customfield->id, ENT_QUOTES, 'UTF-8') ?> - Nome: <?= htmlspecialchars($customfield->fieldname, ENT_QUOTES, 'UTF-8') ?></option>
                                            <?php endforeach ?>
                                        </select>
                                        <span class="smsnet-hint text-info">Crie um campo personalizado para clientes com as opções &quot;Sim&quot; e &quot;Não&quot; e selecione-o aqui para respeitar a preferência de contato.</span>
                                    </div>
                                    <div class="smsnet-actions">
                                        <button type="button" class="btn btn-info" data-toggle="modal" data-target="#cronSetupModal"><i class="fa fa-clock-o" aria-hidden="true"></i> Configurar Tarefa Cron</button>
                                        <button type="button" class="btn btn-warning" data-toggle="modal" data-target="#runCronModal"><i class="fa fa-paper-plane" aria-hidden="true"></i> Executar Cron Manualmente</button>
                                        <button type="submit" class="btn btn-success"><i class="fa fa-floppy-o" aria-hidden="true"></i> Autenticar &amp; Salvar</button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="tab-pane <?= isset($_GET['action']) && $_GET['action'] === 'updatetemplate' ? 'active' : '' ?>" id="tab2">
            <div class="panel smsnet-card smsnet-table-card">
                <div class="panel-heading">
                    <h3><i class="fa fa-commenting" aria-hidden="true"></i> Templates de Mensagens</h3>
                    <p>Personalize o texto enviado em cada evento automático do WHMCS.</p>
                </div>
                <div class="panel-body">
                    <?= alert_smsnet('Os templates definem o conteúdo que será entregue ao seu cliente. Utilize as variáveis disponíveis para deixar cada mensagem personalizada.', 'info', true); ?>
                    <div class="table-responsive">
                        <table id="tabletemplates" class="table table-striped table-hover" style="width: 100% !important">
                            <thead>
                            <tr>
                                <th>#</th>
                                <th>Tipo da Mensagem</th>
                                <th>Mensagem</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($templates->get() as $template) : ?>
                                <tr>
                                    <th><?= htmlspecialchars($template->id, ENT_QUOTES, 'UTF-8') ?></th>
                                    <th><?= htmlspecialchars(messagetype_smsnet($template->type), ENT_QUOTES, 'UTF-8') ?></th>
                                    <th><?= htmlspecialchars($template->message, ENT_QUOTES, 'UTF-8') ?></th>
                                    <th><label class="label label-<?= $template->status === 'active' ? 'success' : 'danger' ?>"><span><?= $template->status === 'active' ? 'Ativado' : 'Desativado' ?></span></label></th>
                                    <th>
                                        <button class="btn btn-info btn-sm" data-toggle="modal" data-target="#editmodal-<?= htmlspecialchars($template->id, ENT_QUOTES, 'UTF-8') ?>">Editar</button>
                                    </th>
                                </tr>
                                <div class="modal fade smsnet-modal" id="editmodal-<?= htmlspecialchars($template->id, ENT_QUOTES, 'UTF-8') ?>" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
                                    <div class="modal-dialog" role="document">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title" id="exampleModalLabel">Mensagem: #<?= htmlspecialchars($template->id, ENT_QUOTES, 'UTF-8') ?> - <?= htmlspecialchars(messagetype_smsnet($template->type), ENT_QUOTES, 'UTF-8') ?></h5>
                                                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                                    <span aria-hidden="true">&times;</span>
                                                </button>
                                            </div>
                                            <form action="addonmodules.php?module=smsnet&action=updatetemplate" method="post">
                                                <input type="hidden" name="messageid" value="<?= htmlspecialchars($template->id, ENT_QUOTES, 'UTF-8') ?>">
                                                <div class="modal-body">
                                                    <div class="form-group">
                                                        <label>Mensagem</label>
                                                        <textarea class="form-control" name="message" rows="10" style="resize: none;" required><?= htmlspecialchars($template->message, ENT_QUOTES, 'UTF-8') ?></textarea>
                                                    </div>
                                                    <hr>
                                                    <p><strong>Variáveis Disponíveis</strong></p>
                                                    <?= variables_smsnet($template->id) ?>
                                                    <hr>
                                                    <div class="form-group">
                                                        <label>Status</label>
                                                        <select class="form-control" name="status">
                                                            <option value="active" <?= $template->status === 'active' ? 'selected' : '' ?>>Ativado</option>
                                                            <option value="deactive" <?= $template->status === 'deactive' ? 'selected' : '' ?>>Desativado</option>
                                                        </select>
                                                        <small class="text-danger">* Se desativado, esta mensagem não será enviada</small>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                                                    <button type="submit" class="btn btn-primary">Salvar</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            </div>
            <div class="tab-pane" id="tab3">
            <div class="panel smsnet-card smsnet-table-card">
                <div class="panel-heading">
                    <h3><i class="fa fa-list-alt" aria-hidden="true"></i> Logs de Entrega</h3>
                    <p>Acompanhe o histórico completo de mensagens enviadas para cada cliente.</p>
                </div>
                <div class="panel-body">
                    <div class="table-responsive">
                        <table id="tablelog" class="table table-striped table-hover" style="width: 100% !important">
                            <thead>
                            <tr>
                                <th>#</th>
                                <th>Cliente</th>
                                <th>Mensagem</th>
                                <th>Data do Envio</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($logs->get() as $log):
                                $client = Client::find($log->clientid); ?>
                                <tr>
                                    <th><?= htmlspecialchars($log->id, ENT_QUOTES, 'UTF-8') ?></th>
                                    <th><a href="clientssummary.php?userid=<?= (int)$log->clientid ?>" target="_blank"><?= $client ? htmlspecialchars($client->firstname . ' ' . $client->lastname . ' (Id: ' . $log->clientid . ')', ENT_QUOTES, 'UTF-8') : 'Cliente ID: ' . htmlspecialchars($log->clientid, ENT_QUOTES, 'UTF-8') ?></a></th>
                                    <th><?= htmlspecialchars($log->message, ENT_QUOTES, 'UTF-8') ?></th>
                                    <th><?= htmlspecialchars(date('d/m/Y H:i:s', strtotime($log->created_at)), ENT_QUOTES, 'UTF-8') ?></th>
                                </tr>
                            <?php endforeach ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            </div>
            <div class="tab-pane" id="tab4">
            <div class="panel smsnet-card smsnet-table-card">
                <div class="panel-heading">
                    <h3><i class="fa fa-calendar-check-o" aria-hidden="true"></i> Agendamentos de Lembretes</h3>
                    <p>Monitore os envios programados automaticamente e acompanhe o status de cada lembrete.</p>
                </div>
                <div class="panel-body">
                    <div class="table-responsive">
                        <table id="tableschedules" class="table table-striped table-hover" style="width: 100% !important">
                            <thead>
                            <tr>
                                <th>#</th>
                                <th>Fatura</th>
                                <th>Cliente</th>
                                <th>Mensagem</th>
                                <th>Data de Envio</th>
                                <th>Status</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($schedules->get() as $schedule):
                                $client = Client::find($schedule->clientid); ?>
                                <tr>
                                    <th><?= htmlspecialchars($schedule->id, ENT_QUOTES, 'UTF-8') ?></th>
                                    <th><?= htmlspecialchars($schedule->invoiceid, ENT_QUOTES, 'UTF-8') ?></th>
                                    <th><a href="clientssummary.php?userid=<?= (int)$schedule->clientid ?>" target="_blank"><?= $client ? htmlspecialchars($client->firstname . ' ' . $client->lastname, ENT_QUOTES, 'UTF-8') : 'Cliente ID: ' . htmlspecialchars($schedule->clientid, ENT_QUOTES, 'UTF-8') ?></a></th>
                                    <th><?= htmlspecialchars($schedule->message, ENT_QUOTES, 'UTF-8') ?></th>
                                    <th><?= htmlspecialchars(date('d/m/Y', strtotime($schedule->send_date)), ENT_QUOTES, 'UTF-8') ?></th>
                                    <th><label class="label label-<?= $schedule->status === 'pending' ? 'warning' : ($schedule->status === 'sent' ? 'success' : 'danger') ?>"><?= htmlspecialchars(ucfirst($schedule->status), ENT_QUOTES, 'UTF-8') ?></label></th>
                                </tr>
                            <?php endforeach ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            </div>
        </div>
        <div class="modal fade smsnet-modal" id="cronSetupModal" tabindex="-1" role="dialog" aria-labelledby="cronSetupModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="cronSetupModalLabel">Configurar Tarefa Cron para Lembretes</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <p>Para enviar lembretes agendados automaticamente, você precisa configurar uma tarefa cron no seu servidor. Siga as instruções abaixo com base no seu ambiente de hospedagem:</p>
                        <h6><strong>1. Servidores Linux/cPanel</strong></h6>
                        <p>1. Acesse o painel de controle do cPanel e vá para <strong>"Cron Jobs"</strong>.</p>
                        <p>2. Adicione uma nova tarefa cron com a seguinte configuração:</p>
                        <ul>
                            <li><strong>Intervalo</strong>: Diariamente às 00:00 (ou escolha outro horário).</li>
                            <li><strong>Comando</strong>: <code>php -q /caminho/para/whmcs/modules/addons/smsnet/cron.php</code></li>
                        </ul>
                        <p>Exemplo de comando (substitua pelo caminho real do seu WHMCS):</p>
                        <pre><code>0 0 * * * php -q /home/usuario/public_html/whmcs/modules/addons/smsnet/cron.php</code></pre>
                        <button class="btn btn-secondary btn-sm" onclick="navigator.clipboard.writeText('0 0 * * * php -q /home/usuario/public_html/whmcs/modules/addons/smsnet/cron.php')">Copiar Comando</button>
                        <h6><strong>2. Servidores Windows</strong></h6>
                        <p>1. Abra o <strong>Agendador de Tarefas</strong> no Windows.</p>
                        <p>2. Crie uma nova tarefa com as seguintes configurações:</p>
                        <ul>
                            <li><strong>Acionador</strong>: Diariamente às 00:00.</li>
                            <li><strong>Ação</strong>: Iniciar um programa.</li>
                            <li><strong>Programa</strong>: <code>C:\caminho\para\php.exe</code></li>
                            <li><strong>Argumentos</strong>: <code>-q C:\caminho\para\whmcs\modules\addons\smsnet\cron.php</code></li>
                        </ul>
                        <p>Exemplo de argumentos (substitua pelos caminhos reais):</p>
                        <pre><code>-q C:\inetpub\wwwroot\whmcs\modules\addons\smsnet\cron.php</code></pre>
                        <button class="btn btn-secondary btn-sm" onclick="navigator.clipboard.writeText('-q C:\\inetpub\\wwwroot\\whmcs\\modules\\addons\\smsnet\\cron.php')">Copiar Argumentos</button>
                        <h6><strong>3. Testando o Cron</strong></h6>
                        <p>Para testar, execute o comando manualmente no terminal (Linux) ou prompt de comando (Windows):</p>
                        <pre><code>php -q /caminho/para/whmcs/modules/addons/smsnet/cron.php</code></pre>
                        <p>Verifique a aba "Logs" no módulo SMSNET para confirmar que o cron foi executado.</p>
                        <h6><strong>Notas</strong></h6>
                        <ul>
                            <li>Substitua <code>/caminho/para/whmcs</code> pelo caminho real do seu WHMCS no servidor.</li>
                            <li>Certifique-se de que o PHP está acessível via linha de comando. No Linux, use <code>which php</code> para encontrar o caminho. No Windows, verifique o caminho do <code>php.exe</code>.</li>
                            <li>Se você usa um painel como Plesk, procure pela seção de tarefas agendadas e configure de forma semelhante.</li>
                        </ul>
                    </div><!-- .modal-body -->
                </div><!-- .modal-content -->
            </div><!-- .modal-dialog -->
        </div><!-- .modal -->
        <div class="modal fade smsnet-modal" id="runCronModal" tabindex="-1" role="dialog" aria-labelledby="runCronModalLabel" aria-hidden="true">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="runCronModalLabel">Executar Cron Manualmente</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <p>Você está prestes a executar o cron manualmente para processar todos os lembretes agendados para hoje. Isso enviará mensagens para faturas em aberto conforme configurado.</p>
                        <p><strong>Atenção:</strong> Certifique-se de que o módulo está ativo e as configurações de envio estão corretas antes de prosseguir.</p>
                    </div><!-- .modal-body -->
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                        <a href="addonmodules.php?module=smsnet&action=run_cron" class="btn btn-warning">Executar Agora</a>
                    </div>
                </div><!-- .modal-content -->
            </div><!-- .modal-dialog -->
        </div><!-- .modal -->
    <script>
        // --- Fix das abas: ativa/desativa panes e respeita hash/estado inicial ---
        (function($){
            var $wrapper = $('.smsnet-wrapper');
            var $tabs = $wrapper.find('.smsnet-tabs');
            var $content = $wrapper.find('.tab-content');

            function activateTab(target) {
                if (!$wrapper.length) {
                    return;
                }

                // Normaliza target
                if (!target || !$content.find(target).length) {
                    var $current = $tabs.find('li.active a.tab-top');
                    target = $current.length ? $current.attr('href') : '#tab1';
                }

                $tabs.find('li').removeClass('active');
                $tabs.find('a[href="'+target+'"]').parent().addClass('active');

                $content.find('.tab-pane').removeClass('active');
                $content.find(target).addClass('active');
            }

            $(function(){
                if (!$wrapper.length) {
                    return;
                }

                // Inicial: por hash ou pelo li.active definido pelo PHP
                var initial = window.location.hash && $content.find(window.location.hash).length ? window.location.hash : ($tabs.find('li.active a').attr('href') || '#tab1');
                activateTab(initial);

                // Clique nas abas
                $tabs.on('click', 'a.tab-top', function(e){
                    e.preventDefault();
                    var href = $(this).attr('href');
                    activateTab(href);
                    if (history && history.replaceState) {
                        history.replaceState(null, null, href);
                    } else {
                        window.location.hash = href;
                    }
                });
            });
        })(jQuery);

        // DataTables
        $(document).ready(function () {
            $("#tabletemplates").DataTable({
                "pageLength": 25
            });
            $("#tablelog").DataTable({
                "order": [[0, "desc"]]
            });
            $("#tableschedules").DataTable({
                "pageLength": 25,
                "order": [[0, "desc"]]
            });

            $('a.tab-top').on('shown.bs.tab', function () {
                $.fn.dataTable
                    .tables({ visible: true, api: true })
                    .columns.adjust();
            });
        });
    </script>
<?php } ?>
