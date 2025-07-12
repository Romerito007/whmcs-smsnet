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
                'message' => 'Olá %name%! Informamos que a fatura N° %invoiceid%, com vencimento em %duedate%, tem o valor total de R$ %value%, já encontra-se disponível. Pague via PIX: %linkpix% ou boleto: %linkboleto%.',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'invoicereminder',
                'message' => 'Olá %name%! Lembrete: sua fatura N° %invoiceid% vence em %duedate%, com valor de R$ %value%. Pague via PIX: %linkpix% ou boleto: %linkboleto%. Evite transtornos!',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'invoicepaid',
                'message' => 'Olá %name%! Informamos que o pagamento de sua fatura N° %invoiceid%, foi confirmado com sucesso, agradecemos a sua confiança.',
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
                'message' => '*1° aviso de vencimento!* Olá %name%! Informamos que sua fatura N° %invoiceid% venceu em %duedate%, com valor de R$ %value%. Pague via PIX: %linkpix% ou boleto: %linkboleto%. Regularize para evitar transtornos!',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'invoicesecondoverdue',
                'message' => '*2° aviso de vencimento!* Olá %name%! Informamos que sua fatura N° %invoiceid% venceu em %duedate%, com valor de R$ %value%. Pague via PIX: %linkpix% ou boleto: %linkboleto%. Regularize para evitar transtornos!',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        });
        Capsule::connection()->transaction(function ($handler) {
            $handler->table('mod_smsnet_templates')->insert([
                'type' => 'invoicethirdoverdue',
                'message' => '*3° aviso de vencimento!* Olá %name%! Informamos que sua fatura N° %invoiceid% venceu em %duedate%, com valor de R$ %value%. Pague via PIX: %linkpix% ou boleto: %linkboleto%. Regularize para evitar transtornos!',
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
            echo alert_smsnet(htmlspecialchars($validate['message'], ENT_QUOTES, 'UTF-8'), $validate['result'] === true ? 'success' : 'danger');
        }
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            if (isset($_GET['outputaction'])) {
                $validate = $core->OutputAction();
                echo alert_smsnet(htmlspecialchars($validate['message'], ENT_QUOTES, 'UTF-8'), $validate['result'] === true ? 'success' : 'danger');
            } elseif (isset($_GET['action']) && in_array($_GET['action'], ['configure_cron', 'run_cron'])) {
                $validate = $core->PerformAction();
                echo alert_smsnet(htmlspecialchars($validate['message'], ENT_QUOTES, 'UTF-8'), $validate['result'] === true ? 'success' : 'danger');
            }
        }
    }
    $smsnet = Capsule::table('mod_smsnet')->first();
    $templates = Capsule::table('mod_smsnet_templates');
    $logs = Capsule::table('mod_smsnet_logs');
    $schedules = Capsule::table('mod_smsnet_schedules');
    $customfields = Capsule::table('tblcustomfields')->where('type', 'client');
    ?>
    <div class="text-center">
        <?php if (file_exists(__DIR__ . '/logo.svg')): ?>
            <img src="modules/addons/smsnet/logo.svg" alt="SMSNET Logo" style="max-width: 200px; margin-bottom: 20px;">
        <?php endif; ?>
    </div>
    <?php if ($smsnet->status === 'deactive') : ?>
    <div class="alert alert-danger text-center"><i class="fa fa-exclamation-circle" aria-hidden="true"></i>
        <b>Sistema Desativado!</b> O sistema não está em funcionamento porque o módulo encontra-se desativado.
    </div>
    <?php endif; ?>
    <ul class="nav nav-tabs admin-tabs" role="tablist">
        <li <?= (!isset($_GET['action']) || in_array($_GET['action'], ['configure', 'manualmessage', 'configure_cron', 'run_cron'])) ? 'class="active"' : '' ?>>
            <a class="tab-top" href="#tab1" role="tab" data-toggle="tab" id="tabLink1" data-tab-id="1">Definições</a>
        </li>
        <li <?= isset($_GET['action']) && $_GET['action'] === 'updatetemplate' ? 'class="active"' : '' ?>>
            <a class="tab-top" href="#tab2" role="tab" data-toggle="tab" id="tabLink2" data-tab-id="2">Configurar Mensagens</a>
        </li>
        <li><a class="tab-top" href="#tab3" role="tab" data-toggle="tab" id="tabLink3" data-tab-id="3">Logs</a></li>
        <li><a class="tab-top" href="#tab4" role="tab" data-toggle="tab" id="tabLink4" data-tab-id="4">Agendamentos</a></li>
    </ul>
    <div class="tab-content admin-tabs">
        <div class="tab-pane <?= !isset($_GET['action']) || in_array($_GET['action'], ['configure', 'manualmessage', 'configure_cron', 'run_cron']) ? 'active' : '' ?>" id="tab1">
            <div class="auth-container" style="margin: 20px auto;">
                <form action="addonmodules.php?module=smsnet&action=configure" method="post">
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
                        <small class="text-info">Digite os dias para envio de lembretes (negativo para antes do vencimento, 0 para o dia do vencimento, positivo para após). Separar por vírgulas.</small>
                    </div>
                    <div class="form-group">
                        <div class="form-check">
                            <input id="enable_detailed_logs" class="form-check-input" type="checkbox"
                                   name="enable_detailed_logs" <?= isset($smsnet->enable_detailed_logs) && $smsnet->enable_detailed_logs ? 'checked' : '' ?>>
                            <label class="form-check-label">Ativar Logs Detalhados</label>
                        </div>
                        <small class="text-info">* Ative para registrar informações detalhadas de erros e atividades no log do WHMCS. Útil para suporte técnico.</small>
                    </div>
                    <div class="form-group">
                        <div class="form-check">
                            <input id="clearlogs" class="form-check-input" type="checkbox"
                                   name="clearlogs" <?= $logs->count() > 0 ? '' : 'disabled' ?>>
                            <label class="form-check-label">Limpar Logs?</label>
                        </div>
                        <small class="text-danger">* Marque para limpar os logs da aba "Logs"</small>
                    </div>
                    <div class="form-group">
                        <label for="alternativephonefieldid">Seletor de Telefone (WhatsApp)</label>
                        <select class="form-control" name="alternativephonefieldid">
                            <option value="0" <?= isset($smsnet->alternativephonefieldid) && $smsnet->alternativephonefieldid == 0 ? 'selected' : '' ?>>- Padrão do WHMCS (Telefone)</option>
                            <?php foreach ($customfields->get() as $customfield) : ?>
                                <option value="<?= $customfield->id ?>" <?= isset($smsnet->alternativephonefieldid) && $smsnet->alternativephonefieldid == $customfield->id ? 'selected' : '' ?>>Id: <?= htmlspecialchars($customfield->id, ENT_QUOTES, 'UTF-8') ?> - Nome: <?= htmlspecialchars($customfield->fieldname, ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach ?>
                        </select>
                        Dúvida? Entenda <i class="fas fa-question-circle" aria-hidden="true" data-toggle="tooltip"
                                           data-placement="top" data-html="true"
                                           title="Permite usar um campo customizado de Telefone diferente do padrão do WHMCS. <b>É importante salientar que os envios irão exigir DDI + DDD + Telefone.</b> Caso não seja identificado o DDI no campo customizado o sistema irá obter o DDI do campo de Telefone padrão do WHMCS<br /><br />Formato de uso ideal:<br />(11) 9 9999-9999"></i>
                    </div>
                    <div class="form-group">
                        <label for="clientpermissionfieldid">Aceitação de Mensagem</label>
                        <select class="form-control" name="clientpermissionfieldid">
                            <option value="0" <?= isset($smsnet->clientpermissionfieldid) && $smsnet->clientpermissionfieldid == 0 ? 'selected' : '' ?>>- Nenhum</option>
                            <?php foreach ($customfields->get() as $customfield) : ?>
                                <option value="<?= $customfield->id ?>" <?= isset($smsnet->clientpermissionfieldid) && $smsnet->clientpermissionfieldid == $customfield->id ? 'selected' : '' ?>>Id: <?= htmlspecialchars($customfield->id, ENT_QUOTES, 'UTF-8') ?> - Nome: <?= htmlspecialchars($customfield->fieldname, ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach ?>
                        </select>
                        Dúvida? Entenda <i class="fas fa-question-circle" aria-hidden="true" data-toggle="tooltip"
                                           data-placement="top" data-html="true"
                                           title="Crie um campo customizado <b>para clientes</b> com qualquer nome, mas <b>com os valores: Sim e Não.</b> Você deve dar ao cliente a opção de escolher se quer ou não ser notificado por WhatsApp. Após criá-lo, defina nesta configuração, selecionando o campo pelo seu nome na lista.<br />Ao optar por usar 'Nenhum', o sistema enviará mensagens mesmo que o cliente não queira receber."></i>
                    </div>
                    <div class="form-group">
                        <button type="button" class="btn btn-info btn-block" data-toggle="modal" data-target="#cronSetupModal">Configurar Tarefa Cron</button>
                    </div>
                    <div class="form-group">
                        <button type="button" class="btn btn-warning btn-block" data-toggle="modal" data-target="#runCronModal">Executar Cron Manualmente</button>
                    </div>
                    <button type="submit" class="btn btn-success btn-block">Autenticar & Salvar</button>
                </form>
                <div class="modal fade" id="cronSetupModal" tabindex="-1" role="dialog" aria-labelledby="cronSetupModalLabel" aria-hidden="true">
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
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal fade" id="runCronModal" tabindex="-1" role="dialog" aria-labelledby="runCronModalLabel" aria-hidden="true">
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
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                                <a href="addonmodules.php?module=smsnet&action=run_cron" class="btn btn-warning">Executar Agora</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="tab-pane <?= isset($_GET['action']) && $_GET['action'] === 'updatetemplate' ? 'active' : '' ?>" id="tab2">
            <div class="alert alert-info text-center">
                Os templates de mensagens são os modelos a serem utilizados em cada ação efetuada pelo WHMCS, e cada um possui suas variáveis de uso (veja em editar).
            </div>
            <table id="tabletemplates" class="table table-striped table-responsive" style="width: 100% !important">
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
                            <button class="btn btn-info btn-sm" data-toggle="modal" data-target="#editmodal-<?= htmlspecialchars($template->id, ENT_QUOTES, 'UTF-8') ?>">EDITAR</button>
                        </th>
                    </tr>
                    <div class="modal fade" id="editmodal-<?= htmlspecialchars($template->id, ENT_QUOTES, 'UTF-8') ?>" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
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
                                        <p>Variáveis Disponíveis</p>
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
        <div class="tab-pane" id="tab3">
            <div class="alert alert-info text-center">Os logs registram todas as mensagens enviadas pelo módulo</div>
            <table id="tablelog" class="table table-striped table-responsive" style="width: 100% !important">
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
        <div class="tab-pane" id="tab4">
            <div class="alert alert-info text-center">Lista de lembretes agendados para envio.</div>
            <table id="tableschedules" class="table table-striped table-responsive" style="width: 100% !important">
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
    <script>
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
        });
    </script>
<?php } ?>
