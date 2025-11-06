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

require_once __DIR__ . '/Utils.php';

use WHMCS\Database\Capsule;
use WHMCS\User\Client;

if (!defined('WHMCS')) {
    die('Denied access');
}

class SMSNET
{
    public $templates = [];
    public $config;
    private $post;
    private $get;
    private $data = [];

    /**
     * __construct
     * Realizamos um truque: obtemos todos os templates e os armazenamos
     * em um array para facil utilização externa ou interna através do seu id
     */
    public function __construct()
    {
        $this->config = Capsule::table('mod_smsnet')->first();
        foreach (Capsule::table('mod_smsnet_templates')->get() as $template) {
            $this->templates[$template->id] = $template;
        }
    }

    /**
     * SetParameters
     * Definimos parâmetros recebidos do $_GET ou $_POST
     */
    public function SetParameters($get, $post)
    {
        $this->get = $get;
        $this->post = $post;
    }

    /**
     * PerformAction
     * Um switch estático para realizar funções internas baseado no tipo de requisição efetuado no módulo
     */
    public function PerformAction()
    {
        if (isset($this->get['action']) && !empty($this->get['action'])) {
            switch ($this->get['action']) {
                case 'configure':
                    return $this->__ConfigureModule();
                    break;
                case 'updatetemplate':
                    return $this->__EditTemplate();
                    break;
                case 'manualmessage':
                    return $this->__ManualMessage();
                    break;
                case 'configure_cron':
                    return $this->__ConfigureCron();
                    break;
                case 'run_cron':
                    return $this->__RunCron();
                    break;
            }
        }
        if ($this->config && $this->config->enable_detailed_logs) {
            logActivity('[SMSNET Gateway] Erro ao processar ação: Ação inválida ou não fornecida');
        }
        return ['result' => false, 'message' => '<b>Erro!</b> Ação inválida ou não fornecida.'];
    }

    /**
     * __ConfigureModule
     * Função interna para salvar configurações do módulo
     */
    private function __ConfigureModule()
    {
        // Validar reminder_days
        $reminder_days = isset($this->post['reminder_days']) ? trim($this->post['reminder_days']) : '-1,0,5,10,15';
        $days = array_filter(array_map('trim', explode(',', $reminder_days)), function($day) {
            return is_numeric($day) && (int)$day == $day;
        });
        if (empty($days)) {
            logActivity('[SMSNET Gateway] Erro ao salvar configurações: Dias de lembrete inválidos');
            return ['result' => false, 'message' => '<b>Erro!</b> Os dias de lembrete devem ser números inteiros separados por vírgulas (ex.: -1,0,5,10,15).'];
        }

        // Validar username e password
        if (empty($this->post['username']) || empty($this->post['password'])) {
            logActivity('[SMSNET Gateway] Erro ao salvar configurações: Usuário ou senha não fornecidos');
            return ['result' => false, 'message' => '<b>Erro!</b> Usuário e senha são obrigatórios.'];
        }

        Capsule::table('mod_smsnet')->truncate();

        Capsule::table('mod_smsnet')->insert(
            [
                'username' => $this->post['username'],
                'password' => $this->post['password'],
                'status' => $this->post['status'],
                'clientpermissionfieldid' => (int)$this->post['clientpermissionfieldid'],
                'alternativephonefieldid' => (int)$this->post['alternativephonefieldid'],
                'reminder_days' => implode(',', $days),
                'enable_detailed_logs' => isset($this->post['enable_detailed_logs']) ? 1 : 0,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);

        if (isset($this->post['clearlogs'])) {
            Capsule::table('mod_smsnet_logs')->truncate();
            logActivity('[SMSNET Gateway] Logs do módulo limpos pelo usuário');
        }

        logActivity('[SMSNET Gateway] Configurações do módulo salvas com sucesso');
        return ['result' => true, 'message' => '<i class="fa fa-check-circle" aria-hidden="true"></i> Tudo certo! <b>Dados do módulo atualizados com sucesso.</b>'];
    }

    /**
     * __ConfigureCron
     * Função interna para registrar a tentativa de configuração do cron
     */
    private function __ConfigureCron()
    {
        logActivity('[SMSNET Gateway] Configuração de cron registrada pelo usuário');
        return ['result' => true, 'message' => '<i class="fa fa-check-circle" aria-hidden="true"></i> Instruções de configuração do cron exibidas. Siga o tutorial para configurar no servidor.'];
    }

    /**
     * __RunCron
     * Função interna para executar o cron manualmente
     */
    private function __RunCron()
    {
        // Verificar se é um administrador logado
        if (!isset($_SESSION['adminid'])) {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Tentativa de executar cron manualmente rejeitada: Usuário não é administrador');
            }
            return ['result' => false, 'message' => '<b>Erro!</b> Apenas administradores podem executar o cron manualmente.'];
        }

        if ($this->config->status !== 'active') {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Tentativa de executar cron manualmente rejeitada: Módulo desativado');
            }
            return ['result' => false, 'message' => '<b>Erro!</b> O módulo está desativado.'];
        }

        $today = date('Y-m-d');
        $schedules = Capsule::table('mod_smsnet_schedules')
            ->where('send_date', $today)
            ->where('status', 'pending')
            ->get();

        if ($schedules->isEmpty()) {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Cron manual executado: Nenhum lembrete agendado para hoje (' . $today . ')');
            }
            return ['result' => true, 'message' => '<i class="fa fa-check-circle" aria-hidden="true"></i> Tudo certo! <b>Nenhum lembrete agendado para hoje.</b>'];
        }

        $success_count = 0;
        $fail_count = 0;

        foreach ($schedules as $schedule) {
            $invoice = Capsule::table('tblinvoices')->where('id', $schedule->invoiceid)->first();
            if (!$invoice) {
                if ($this->config && $this->config->enable_detailed_logs) {
                    logActivity('[SMSNET Gateway] Cron manual: Fatura #' . $schedule->invoiceid . ' não encontrada para o lembrete ID ' . $schedule->id);
                }
                Capsule::table('mod_smsnet_schedules')
                    ->where('id', $schedule->id)
                    ->update(['status' => 'failed', 'updated_at' => date('Y-m-d H:i:s')]);
                $fail_count++;
                continue;
            }

            if ($invoice->status !== 'Unpaid') {
                if ($this->config && $this->config->enable_detailed_logs) {
                    logActivity('[SMSNET Gateway] Cron manual: Fatura #' . $schedule->invoiceid . ' não está em aberto, marcando lembrete ID ' . $schedule->id . ' como enviado');
                }
                Capsule::table('mod_smsnet_schedules')
                    ->where('id', $schedule->id)
                    ->update(['status' => 'sent', 'updated_at' => date('Y-m-d H:i:s')]);
                $success_count++;
                continue;
            }

            $client = Client::find($schedule->clientid);
            if (!$client) {
                if ($this->config && $this->config->enable_detailed_logs) {
                    logActivity('[SMSNET Gateway] Cron manual: Cliente ID ' . $schedule->clientid . ' não encontrado para o lembrete ID ' . $schedule->id);
                }
                Capsule::table('mod_smsnet_schedules')
                    ->where('id', $schedule->id)
                    ->update(['status' => 'failed', 'updated_at' => date('Y-m-d H:i:s')]);
                $fail_count++;
                continue;
            }

            if ($this->SendMessage($client, $schedule->message)) {
                if ($this->config && $this->config->enable_detailed_logs) {
                    logActivity('[SMSNET Gateway] Cron manual: Lembrete ID ' . $schedule->id . ' enviado com sucesso para cliente ID ' . $schedule->clientid);
                }
                Capsule::table('mod_smsnet_schedules')
                    ->where('id', $schedule->id)
                    ->update(['status' => 'sent', 'updated_at' => date('Y-m-d H:i:s')]);
                $success_count++;
            } else {
                if ($this->config && $this->config->enable_detailed_logs) {
                    logActivity('[SMSNET Gateway] Cron manual: Falha ao enviar lembrete ID ' . $schedule->id . ' para cliente ID ' . $schedule->clientid);
                }
                Capsule::table('mod_smsnet_schedules')
                    ->where('id', $schedule->id)
                    ->update(['status' => 'failed', 'updated_at' => date('Y-m-d H:i:s')]);
                $fail_count++;
            }
        }

        logActivity('[SMSNET Gateway] Cron manual finalizado: Processados ' . $schedules->count() . ' lembretes, ' . $success_count . ' enviados com sucesso, ' . $fail_count . ' falharam');
        return ['result' => true, 'message' => '<i class="fa fa-check-circle" aria-hidden="true"></i> Tudo certo! <b>Cron executado: ' . $success_count . ' lembretes enviados, ' . $fail_count . ' falharam.</b>'];
    }

    /**
     * __EditTemplate
     * Função interna para salvar edições de templates
     */
    private function __EditTemplate()
    {
        if (!isset($this->post['messageid'])) {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao editar template: ID do template não fornecido');
            }
            return ['result' => false, 'message' => '<b>Erro!</b> ID do template não fornecido.'];
        }

        if (!Capsule::table('mod_smsnet_templates')->where('id', $this->post['messageid'])->exists()) {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao editar template #' . $this->post['messageid'] . ': Template não encontrado');
            }
            return ['result' => false, 'message' => '<b>Erro!</b> O template solicitado para edição não existe no banco de dados.'];
        }

        Capsule::table('mod_smsnet_templates')->where('id', $this->post['messageid'])->update(
            [
                'message' => $this->post['message'],
                'status' => $this->post['status'],
                'updated_at' => date('Y-m-d H:i:s')
            ]);

        logActivity('[SMSNET Gateway] Template #' . $this->post['messageid'] . ' editado com sucesso');
        return ['result' => true, 'message' => '<i class="fa fa-check-circle" aria-hidden="true"></i> Tudo certo! <b>Template #' . $this->post['messageid'] . ' editado com sucesso</b>'];
    }

    /**
     * __ManualMessage
     * Função interna para envio de mensagem manual vindo da página de usuários (modal)
     */
    private function __ManualMessage()
    {
        if (!isset($this->post['userid'])) {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro no envio de mensagem manual: ID do cliente não fornecido');
            }
            return ['result' => false, 'message' => '<b>Erro!</b> ID do cliente não fornecido.'];
        }

        if ($this->config->username === null || $this->config->password === null || $this->config->status === 'deactive') {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Envio de mensagem manual rejeitado: Configurações inválidas ou módulo desativado');
            }
            return ['result' => false, 'message' => '<b>Erro!</b> Configurações do módulo inválidas ou desativadas.'];
        }

        $client = Client::find($this->post['userid']);
        if (!$client) {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Envio de mensagem manual rejeitado: Cliente ID ' . $this->post['userid'] . ' não encontrado');
            }
            return ['result' => false, 'message' => '<b>Erro!</b> Cliente não encontrado.'];
        }

        if ($this->VerifyClientPermission($client) === false) {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Envio de mensagem manual rejeitado: O cliente ' . $client->firstname . ' ' . $client->lastname . ' (' . $client->email . ') não deseja ser notificado');
            }
            return ['result' => false, 'message' => '<b>Erro!</b> O cliente não deseja ser notificado.'];
        }

        $this->post['message'] = str_replace('%name%', $client->firstname, $this->post['message']);
        $this->post['message'] = str_replace('%completename%', $client->firstname . ' ' . $client->lastname, $this->post['message']);
        $this->post['message'] = str_replace('%company%', $client->companyname, $this->post['message']);
        $this->post['message'] = str_replace('%email%', $client->email, $this->post['message']);
        $this->post['message'] = str_replace('%phone%', $client->phonenumber, $this->post['message']);
        $this->data = [
            'username' => $this->config->username,
            'password' => $this->config->password,
            'to' => $this->AdjustNumber($client),
            'msg' => $this->post['message'],
        ];
        if ($this->cURL()) {
            Capsule::table('mod_smsnet_logs')->insert(
                [
                    'message' => $this->post['message'],
                    'clientid' => $this->post['userid'],
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);

            logActivity('[SMSNET Gateway] Mensagem manual enviada com sucesso para cliente ID ' . $this->post['userid']);
            return ['result' => true, 'message' => '<i class="fa fa-check-circle" aria-hidden="true"></i> Tudo certo! <b>Mensagem manual enviada com sucesso!</b>'];
        } else {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro no envio de mensagem manual para cliente ID ' . $this->post['userid'] . ': Erro de comunicação');
            }
            return ['result' => false, 'message' => '<b>Erro!</b> Falha ao enviar mensagem manual (debug: erro de comunicação).'];
        }
    }

    /**
     * VerifyClientPermission
     * Usamos este método para verificar a permissão de recebimento de mensagem do cliente
     * @param object $client
     * @return bool
     */
    private function VerifyClientPermission($client)
    {
        $this->config->clientpermissionfieldid = (int)$this->config->clientpermissionfieldid;

        if ($this->config->clientpermissionfieldid != 0) {
            $field = Capsule::table('tblcustomfieldsvalues')->where('fieldid', $this->config->clientpermissionfieldid)->where('relid', $client->id)->first();

            if (!empty($field->value)) {
                $field->value = trim($field->value);

                if ($field->value === 'NÃO' || $field->value === 'Não' || $field->value === 'Nao' || $field->value === 'N' || $field->value === 'n') {
                    if ($this->config && $this->config->enable_detailed_logs) {
                        logActivity('[SMSNET Gateway] Verificação de permissão: Cliente ID ' . $client->id . ' recusou notificações');
                    }
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * AdjustNumber
     * Formatação completa de telefone
     */
    private function AdjustNumber($client)
    {
        $phonefieldid = (int)$this->config->alternativephonefieldid;

        if ($phonefieldid != 0) {
            $field = Capsule::table('tblcustomfieldsvalues')->where('fieldid', $phonefieldid)->where('relid', $client->id)->first();
            if (!$field) {
                if ($this->config && $this->config->enable_detailed_logs) {
                    logActivity('[SMSNET Gateway] Erro ao formatar número de telefone para cliente ID ' . $client->id . ': Campo personalizado não encontrado');
                }
                return '';
            }
            $number = str_replace(['(', ')', ' ', '-', '.', '+'], '', $field->value);
            $number = trim($number);
        } else {
            $number = str_replace(['(', ')', ' ', '-', '.', '+'], '', $client->phonenumber);
            $number = trim($number);
        }

        if (empty($number)) {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao formatar número de telefone para cliente ID ' . $client->id . ': Número inválido ou vazio');
            }
        }
        return $number;
    }

    /**
     * cURL
     * Método para realizar chamadas à API SMSNET
     */
    private function cURL()
    {
        if (empty($this->data)) {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro interno: Parâmetros necessários não definidos ou nulos');
            }
            throw new Exception('[SMSNET Gateway] Erro interno: Parâmetros necessários não definidos ou nulos.');
        }

        $url = 'https://sistema.smsnet.com.br/sms/global' . '?' . http_build_query($this->data);
        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        $body = curl_exec($curl);
        $httpcode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($httpcode == 200) {
            return true;
        } else {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro no processo de envio de mensagem, HTTP Code: ' . $httpcode . ', Resposta: ' . $body);
            }
            return false;
        }
    }

    /**
     * OutputAction
     * Método público para realizar ações de fora do template: `invoice_reminder` (template 2) ou `service_ready` (template 15)
     */
    public function OutputAction()
    {
        if ($this->get['outputaction'] === 'invoice_reminder' && isset($this->get['invoiceid']) && $this->templates[2]->status === 'active') {
            $invoice = Capsule::table('tblinvoices')->where('id', $this->get['invoiceid'])->first();

            if (!$invoice) {
                if ($this->config && $this->config->enable_detailed_logs) {
                    logActivity('[SMSNET Gateway] Erro ao enviar lembrete de fatura: Fatura #' . $this->get['invoiceid'] . ' não encontrada');
                }
                return ['result' => false, 'message' => '<b>Erro!</b> Fatura não encontrada.'];
            }

            if ($invoice->total !== '0.00' && $invoice->status === 'Unpaid') {
                // Integração Envio de PDF e PIX
                if ($invoice->paymentmethod == "boletofacil") {
                    $boletofacil = Capsule::table('faturas_boletofacil')->where('fatura', $invoice->id)->first();
                    $ArquivoXML = $boletofacil ? simplexml_load_string($boletofacil->xml) : null;
                    $URLBoleto = ($ArquivoXML && !empty($ArquivoXML->data->charges->charge->link)) ? $ArquivoXML->data->charges->charge->link : "";
                    $URLPix = "";
                    if ($this->config && $this->config->enable_detailed_logs && empty($URLBoleto)) {
                        logActivity('[SMSNET Gateway] Erro ao obter link de boleto para fatura #' . $invoice->id . ': Dados do BoletoFacil não encontrados');
                    }
                } elseif ($invoice->paymentmethod == "paghiper") {
                    $paghiper = Capsule::table('mod_paghiper')->where('order_id', $invoice->id)->first();
                    $URLBoleto = $paghiper && !empty($paghiper->url_slip_pdf) ? $paghiper->url_slip_pdf : "";
                    $URLPix = $paghiper && !empty($paghiper->pix_url) ? $paghiper->pix_url : "";
                    if ($this->config && $this->config->enable_detailed_logs && (empty($URLBoleto) && empty($URLPix))) {
                        logActivity('[SMSNET Gateway] Erro ao obter links para fatura #' . $invoice->id . ': Dados do PagHiper não encontrados');
                    }
                } elseif ($invoice->paymentmethod == "cobrancaasaasmpay") {
                    $cobrancaasaasmpay = Capsule::table('mod_cobrancaasaasmpay')->where('fatura_id', $invoice->id)->first();
                    $URLBoleto = $cobrancaasaasmpay && !empty($cobrancaasaasmpay->url_boleto) ? $cobrancaasaasmpay->url_boleto : "";
                    $URLPix = "";
                    if ($this->config && $this->config->enable_detailed_logs && empty($URLBoleto)) {
                        logActivity('[SMSNET Gateway] Erro ao obter link de boleto para fatura #' . $invoice->id . ': Dados do Asaas não encontrados');
                    }
                } elseif ($invoice->paymentmethod == "mercadopago") {
                    $mercadopago = Capsule::table('mercadopago_transactions')->where('invoice_id', $invoice->id)->first();
                    $URLBoleto = "";
                    $URLPix = $mercadopago && !empty($mercadopago->pix_url) ? $mercadopago->pix_url : "";
                    if ($this->config && $this->config->enable_detailed_logs && empty($URLPix)) {
                        logActivity('[SMSNET Gateway] Erro ao obter link PIX para fatura #' . $invoice->id . ': Dados do Mercado Pago não encontrados');
                    }
                } else {
                    $URLBoleto = "";
                    $URLPix = "";
                    if ($this->config && $this->config->enable_detailed_logs) {
                        logActivity('[SMSNET Gateway] Método de pagamento não suportado para fatura #' . $invoice->id . ': ' . $invoice->paymentmethod);
                    }
                }
                $client = Client::find($invoice->userid);
                if (!$client) {
                    if ($this->config && $this->config->enable_detailed_logs) {
                        logActivity('[SMSNET Gateway] Erro ao enviar lembrete de fatura #' . $this->get['invoiceid'] . ': Cliente ID ' . $invoice->userid . ' não encontrado');
                    }
                    return ['result' => false, 'message' => '<b>Erro!</b> Cliente não encontrado.'];
                }

                $this->templates[2]->message = str_replace('%name%', $client->firstname, $this->templates[2]->message);
                $this->templates[2]->message = str_replace('%email%', $client->email, $this->templates[2]->message);
                $this->templates[2]->message = str_replace('%invoiceid%', $this->get['invoiceid'], $this->templates[2]->message);
                $this->templates[2]->message = str_replace('%duedate%', $this->AdjustDate($invoice->duedate), $this->templates[2]->message);
                $this->templates[2]->message = str_replace('%value%', $this->AdjustValue($invoice->total), $this->templates[2]->message);
                $this->templates[2]->message = str_replace('%linkboleto%', $URLBoleto, $this->templates[2]->message);
                $this->templates[2]->message = str_replace('%linkpix%', $URLPix, $this->templates[2]->message);

                if ($this->SendMessage($client, $this->templates[2]->message)) {
                    logActivity('[SMSNET Gateway] Lembrete de fatura #' . $this->get['invoiceid'] . ' enviado com sucesso para cliente ID ' . $invoice->userid);
                    return ['result' => true, 'message' => '<i class="fa fa-check-circle" aria-hidden="true"></i> Tudo certo! <b>Lembrete de fatura enviado com sucesso!</b>'];
                } else {
                    if ($this->config && $this->config->enable_detailed_logs) {
                        logActivity('[SMSNET Gateway] Erro ao enviar lembrete de fatura #' . $this->get['invoiceid'] . ' para cliente ID ' . $invoice->userid . ': Erro de comunicação');
                    }
                    return ['result' => false, 'message' => '<b>Erro!</b> Falha ao enviar lembrete de fatura (debug: erro de comunicação).'];
                }
            }

            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao enviar lembrete de fatura #' . $this->get['invoiceid'] . ': Fatura não está em aberto ou valor é zero');
            }
            return ['result' => false, 'message' => '<b>Erro!</b> A fatura não está em aberto ou o valor é zero.'];
        }

        if ($this->get['outputaction'] === 'service_ready' && isset($this->get['serviceid']) && $this->templates[15]->status === 'active') {
            $service = Capsule::table('tblhosting')->where('id', $this->get['serviceid'])->first();
            if (!$service) {
                if ($this->config && $this->config->enable_detailed_logs) {
                    logActivity('[SMSNET Gateway] Erro ao enviar notificação de serviço pronto: Serviço ID ' . $this->get['serviceid'] . ' não encontrado');
                }
                return ['result' => false, 'message' => '<b>Erro!</b> Serviço não encontrado.'];
            }

            $product = Capsule::table('tblproducts')->where('id', $service->packageid)->first();
            if (!$product) {
                if ($this->config && $this->config->enable_detailed_logs) {
                    logActivity('[SMSNET Gateway] Erro ao enviar notificação de serviço pronto: Produto para serviço ID ' . $this->get['serviceid'] . ' não encontrado');
                }
                return ['result' => false, 'message' => '<b>Erro!</b> Produto não encontrado.'];
            }

            if ($service->domainstatus === 'Active') {
                $client = Client::find($service->userid);
                if (!$client) {
                    if ($this->config && $this->config->enable_detailed_logs) {
                        logActivity('[SMSNET Gateway] Erro ao enviar notificação de serviço pronto para serviço ID ' . $this->get['serviceid'] . ': Cliente ID ' . $service->userid . ' não encontrado');
                    }
                    return ['result' => false, 'message' => '<b>Erro!</b> Cliente não encontrado.'];
                }

                $this->templates[15]->message = str_replace('%name%', $client->firstname, $this->templates[15]->message);
                $this->templates[15]->message = str_replace('%email%', $client->email, $this->templates[15]->message);
                $this->templates[15]->message = str_replace('%product%', $product->name, $this->templates[15]->message);
                $this->templates[15]->message = str_replace('%id%', $service->id, $this->templates[15]->message);
                $this->templates[15]->message = str_replace('%duedate%', $this->AdjustDate($service->nextduedate), $this->templates[15]->message);
                $this->templates[15]->message = str_replace('%value%', $this->AdjustValue($service->amount), $this->templates[15]->message);
                $this->templates[15]->message = str_replace('%ip%', $service->dedicatedip, $this->templates[15]->message);
                $this->templates[15]->message = str_replace('%domain%', $service->domain, $this->templates[15]->message);
                $this->templates[15]->message = str_replace('%user%', $service->username, $this->templates[15]->message);
                $this->templates[15]->message = str_replace('%password%', decrypt($service->password), $this->templates[15]->message);

                if ($this->SendMessage($client, $this->templates[15]->message)) {
                    logActivity('[SMSNET Gateway] Notificação de serviço pronto enviada com sucesso para serviço ID ' . $this->get['serviceid'] . ' e cliente ID ' . $service->userid);
                    return ['result' => true, 'message' => '<i class="fa fa-check-circle" aria-hidden="true"></i> Tudo certo! <b>Notificação de Serviço Pronto enviado com sucesso!</b>'];
                } else {
                    if ($this->config && $this->config->enable_detailed_logs) {
                        logActivity('[SMSNET Gateway] Erro ao enviar notificação de serviço pronto para serviço ID ' . $this->get['serviceid'] . ': Erro de comunicação');
                    }
                    return ['result' => false, 'message' => '<b>Erro!</b> Falha ao enviar notificação de Serviço Pronto (debug: erro de comunicação).'];
                }
            }

            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao enviar notificação de serviço pronto: Serviço ID ' . $this->get['serviceid'] . ' não está ativo');
            }
            return ['result' => false, 'message' => '<b>Erro!</b> O serviço não está com o status "Ativo"'];
        }

        if ($this->config && $this->config->enable_detailed_logs) {
            logActivity('[SMSNET Gateway] Erro ao processar ação de saída: Ação inválida ou parâmetros ausentes');
        }
        return ['result' => false, 'message' => '<b>Erro!</b> Ação inválida ou parâmetros ausentes.'];
    }


    /**
     * AdjustDate
     * Método fácil de formatação de datas (01/01/2020)
     */
    private function AdjustDate($date)
    {
        if (empty($date) || $date === '0000-00-00') {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao formatar data: valor vazio ou inválido recebido');
            }
            return '';
        }

        $timestamp = strtotime($date);
        if ($timestamp === false) {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao formatar data: não foi possível converter "' . $date . '"');
            }
            return '';
        }

        return date('d/m/Y', $timestamp);
    }

    /**
     * AdjustValue
     * Método fácil de formatação de valores (0,00)
     */
    private function AdjustValue($value)
    {
        if ($value === null || $value === '') {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao formatar valor: valor vazio ou nulo recebido');
            }
            return '0,00';
        }

        if (is_string($value)) {
            $normalized = str_replace(' ', '', $value);
            if (strpos($normalized, ',') !== false && strpos($normalized, '.') === false) {
                $normalized = str_replace(',', '.', $normalized);
            } else {
                $normalized = str_replace(',', '', $normalized);
            }
            $value = $normalized;
        }

        $number = (float)$value;
        return number_format($number, 2, ',', '.');
    }

    /**
     * SendMessage
     * Realiza o envio de mensagens para o cliente informado
     */
    public function SendMessage($client, $message)
    {
        if (!$this->config) {
            logActivity('[SMSNET Gateway] Erro ao enviar mensagem: Configuração do módulo não encontrada');
            return false;
        }

        if ($this->config->username === null || $this->config->password === null || $this->config->status === 'deactive') {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao enviar mensagem: Configurações inválidas ou módulo desativado');
            }
            return false;
        }

        if (!$client) {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao enviar mensagem: Objeto de cliente inválido');
            }
            return false;
        }

        if ($this->VerifyClientPermission($client) === false) {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Envio de mensagem cancelado: Cliente ID ' . $client->id . ' optou por não receber notificações');
            }
            return false;
        }

        $number = $this->AdjustNumber($client);
        if (empty($number)) {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao enviar mensagem: Número de telefone inválido para o cliente ID ' . $client->id);
            }
            return false;
        }

        $message = trim((string)$message);
        if ($message === '') {
            if ($this->config && $this->config->enable_detailed_logs) {
                logActivity('[SMSNET Gateway] Erro ao enviar mensagem: Conteúdo da mensagem vazio para o cliente ID ' . $client->id);
            }
            return false;
        }

        $this->data = [
            'username' => $this->config->username,
            'password' => $this->config->password,
            'to' => $number,
            'msg' => $message,
        ];

        $result = $this->cURL();
        $this->data = [];

        if ($result) {
            Capsule::table('mod_smsnet_logs')->insert([
                'message' => $message,
                'clientid' => $client->id,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
            return true;
        }

        if ($this->config && $this->config->enable_detailed_logs) {
            logActivity('[SMSNET Gateway] Erro ao enviar mensagem: Falha na comunicação com a API para o cliente ID ' . $client->id);
        }

        return false;
    }
}
