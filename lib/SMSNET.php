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
    private $detailedLoggingEnabled = false;
    private $defaultCountryCode = '55';
    private $lastApiResponse = ['httpcode' => null, 'body' => null];

    /**
     * __call
     * Fornece compatibilidade retroativa para métodos renomeados
     */
    public function __call($name, $arguments)
    {
        if ($name === 'logDetailed') {
            $message = $arguments[0] ?? '';
            $force = $arguments[1] ?? false;

            return $this->recordDetailedLog($message, $force);
        }

        throw new \BadMethodCallException(sprintf('Call to undefined method %s::%s()', __CLASS__, $name));
    }

    /**
     * __construct
     * Realizamos um truque: obtemos todos os templates e os armazenamos
     * em um array para facil utilização externa ou interna através do seu id
     */
    public function __construct()
    {
        $this->ensureSchedulesTableExists();

        if (!Capsule::schema()->hasTable('mod_smsnet')) {
            $this->recordDetailedLog('[SMSNET Gateway] Tabela de configuração mod_smsnet ausente. Ative o módulo para concluir a instalação.', true);
            return;
        }

        $this->config = Capsule::table('mod_smsnet')->first();
        if ($this->config && isset($this->config->enable_detailed_logs)) {
            $this->detailedLoggingEnabled = (int)$this->config->enable_detailed_logs === 1;
        }

        if ($this->config && isset($this->config->default_country_code) && !empty($this->config->default_country_code)) {
            $countryCode = preg_replace('/\D+/', '', $this->config->default_country_code);
            if (!empty($countryCode)) {
                $this->defaultCountryCode = $countryCode;
            }
        } elseif (defined('SMSNET_DEFAULT_COUNTRY_CODE')) {
            $countryCode = preg_replace('/\D+/', '', SMSNET_DEFAULT_COUNTRY_CODE);
            if (!empty($countryCode)) {
                $this->defaultCountryCode = $countryCode;
            }
        }

        if (Capsule::schema()->hasTable('mod_smsnet_templates')) {
            foreach (Capsule::table('mod_smsnet_templates')->get() as $template) {
                $this->templates[$template->id] = $template;
            }
        } else {
            $this->recordDetailedLog('[SMSNET Gateway] Tabela de templates mod_smsnet_templates ausente. Reative o módulo para recriar os dados padrão.', true);
        }
    }

    /**
     * ensureSchedulesTableExists
     * Garante que a tabela de agendamentos exista para instalações antigas
     */
    private function ensureSchedulesTableExists()
    {
        try {
            $schema = Capsule::schema();
            if ($schema->hasTable('mod_smsnet_schedules')) {
                return;
            }

            $schema->create('mod_smsnet_schedules', function ($table) {
                $table->increments('id');
                $table->integer('invoiceid');
                $table->integer('clientid');
                $table->text('message');
                $table->date('send_date');
                $table->enum('status', ['pending', 'sent', 'failed'])->default('pending');
                $table->text('created_at');
                $table->text('updated_at');
            });

            $this->recordDetailedLog('[SMSNET Gateway] Estrutura de agendamentos criada automaticamente (mod_smsnet_schedules).', true);
        } catch (\Throwable $exception) {
            $this->recordDetailedLog('[SMSNET Gateway] Falha ao garantir estrutura de agendamentos: ' . $exception->getMessage(), true);
        }
    }

    /**
     * recordDetailedLog
     * Centraliza o controle de registro de logs detalhados do módulo
     */
    private function recordDetailedLog($message, $force = false)
    {
        if ($force || $this->detailedLoggingEnabled) {
            logActivity($message);
        }
    }

    /**
     * refreshConfiguration
     * Recarrega as configurações do módulo após uma atualização
     */
    private function refreshConfiguration()
    {
        $this->config = Capsule::table('mod_smsnet')->first();
        if ($this->config && isset($this->config->enable_detailed_logs)) {
            $this->detailedLoggingEnabled = (int)$this->config->enable_detailed_logs === 1;
        }
        if ($this->config && isset($this->config->default_country_code) && !empty($this->config->default_country_code)) {
            $countryCode = preg_replace('/\D+/', '', $this->config->default_country_code);
            if (!empty($countryCode)) {
                $this->defaultCountryCode = $countryCode;
            }
        }
    }

    /**
     * buildMessageForClient
     * Aplica substituições padrão e personalizadas em mensagens
     */
    private function buildMessageForClient($message, $client, array $variables = [])
    {
        if (!$client) {
            return trim((string)$message);
        }

        $replacements = [
            '%name%' => $client->firstname,
            '%completename%' => trim($client->firstname . ' ' . $client->lastname),
            '%company%' => $client->companyname,
            '%email%' => $client->email,
            '%phone%' => $client->phonenumber,
        ];

        foreach ($variables as $key => $value) {
            $key = (string)$key;
            if ($key !== '') {
                $replacements['%' . $key . '%'] = $value;
            }
        }

        return strtr($message, $replacements);
    }

    /**
     * normalizeTemplateVariables
     * Aplica formatações padrão em variáveis utilizadas nos templates
     */
    private function normalizeTemplateVariables(array $variables)
    {
        if (isset($variables['duedate'])) {
            $variables['duedate'] = $this->AdjustDate($variables['duedate']);
        }

        if (isset($variables['value'])) {
            $variables['value'] = $this->AdjustValue($variables['value']);
        }

        return $variables;
    }

    /**
     * sanitizeMessage
     * Remove caracteres inválidos e normaliza espaços na mensagem
     */
    private function sanitizeMessage($message)
    {
        $message = preg_replace("/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u", ' ', (string)$message);
        $message = preg_replace('/[ \t]{2,}/', ' ', $message);
        return trim($message);
    }

    /**
     * normalizePhoneNumber
     * Normaliza e valida números de telefone, adicionando o DDI quando necessário
     */
    private function normalizePhoneNumber($number)
    {
        $digits = preg_replace('/\D+/', '', (string)$number);

        if (empty($digits)) {
            return '';
        }

        if (strpos($digits, $this->defaultCountryCode) !== 0) {
            if (strlen($digits) >= 10 && strlen($digits) <= 11) {
                $digits = $this->defaultCountryCode . $digits;
            }
        }

        if (strlen($digits) < 10 || strlen($digits) > 13) {
            return '';
        }

        return $digits;
    }

    /**
     * buildMessageForClient
     * Aplica substituições padrão e personalizadas em mensagens
     */
    private function buildMessageForClient($message, $client, array $variables = [])
    {
        if (!$client) {
            return trim((string)$message);
        }

        $replacements = [
            '%name%' => $client->firstname,
            '%completename%' => trim($client->firstname . ' ' . $client->lastname),
            '%company%' => $client->companyname,
            '%email%' => $client->email,
            '%phone%' => $client->phonenumber,
        ];

        foreach ($variables as $key => $value) {
            $key = (string)$key;
            if ($key !== '') {
                $replacements['%' . $key . '%'] = $value;
            }
        }

        return strtr($message, $replacements);
    }

    /**
     * normalizeTemplateVariables
     * Aplica formatações padrão em variáveis utilizadas nos templates
     */
    private function normalizeTemplateVariables(array $variables)
    {
        if (isset($variables['duedate'])) {
            $variables['duedate'] = $this->AdjustDate($variables['duedate']);
        }

        if (isset($variables['value'])) {
            $variables['value'] = $this->AdjustValue($variables['value']);
        }

        return $variables;
    }

    /**
     * sanitizeMessage
     * Remove caracteres inválidos e normaliza espaços na mensagem
     */
    private function sanitizeMessage($message)
    {
        $message = preg_replace("/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u", ' ', (string)$message);
        $message = preg_replace('/[ \t]{2,}/', ' ', $message);
        return trim($message);
    }

    /**
     * normalizePhoneNumber
     * Normaliza e valida números de telefone, adicionando o DDI quando necessário
     */
    private function normalizePhoneNumber($number)
    {
        $digits = preg_replace('/\D+/', '', (string)$number);

        if (empty($digits)) {
            return '';
        }

        if (strpos($digits, $this->defaultCountryCode) !== 0) {
            if (strlen($digits) >= 10 && strlen($digits) <= 11) {
                $digits = $this->defaultCountryCode . $digits;
            }
        }

        if (strlen($digits) < 10 || strlen($digits) > 13) {
            return '';
        }

        return $digits;
    }

    /**
     * logDetailed
     * Centraliza o controle de registro de logs detalhados do módulo
     */
    private function logDetailed($message, $force = false)
    {
        if ($force || $this->detailedLoggingEnabled) {
            logActivity($message);
        }
    }

    /**
     * refreshConfiguration
     * Recarrega as configurações do módulo após uma atualização
     */
    private function refreshConfiguration()
    {
        $this->config = Capsule::table('mod_smsnet')->first();
        if ($this->config && isset($this->config->enable_detailed_logs)) {
            $this->detailedLoggingEnabled = (int)$this->config->enable_detailed_logs === 1;
        }
        if ($this->config && isset($this->config->default_country_code) && !empty($this->config->default_country_code)) {
            $countryCode = preg_replace('/\D+/', '', $this->config->default_country_code);
            if (!empty($countryCode)) {
                $this->defaultCountryCode = $countryCode;
            }
        }
    }

    /**
     * buildMessageForClient
     * Aplica substituições padrão e personalizadas em mensagens
     */
    private function buildMessageForClient($message, $client, array $variables = [])
    {
        if (!$client) {
            return trim((string)$message);
        }

        $replacements = [
            '%name%' => $client->firstname,
            '%completename%' => trim($client->firstname . ' ' . $client->lastname),
            '%company%' => $client->companyname,
            '%email%' => $client->email,
            '%phone%' => $client->phonenumber,
        ];

        foreach ($variables as $key => $value) {
            $key = (string)$key;
            if ($key !== '') {
                $replacements['%' . $key . '%'] = $value;
            }
        }

        return strtr($message, $replacements);
    }

    /**
     * normalizeTemplateVariables
     * Aplica formatações padrão em variáveis utilizadas nos templates
     */
    private function normalizeTemplateVariables(array $variables)
    {
        if (isset($variables['duedate'])) {
            $variables['duedate'] = $this->AdjustDate($variables['duedate']);
        }

        if (isset($variables['value'])) {
            $variables['value'] = $this->AdjustValue($variables['value']);
        }

        return $variables;
    }

    /**
     * sanitizeMessage
     * Remove caracteres inválidos e normaliza espaços na mensagem
     */
    private function sanitizeMessage($message)
    {
        $message = preg_replace("/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u", ' ', (string)$message);
        $message = preg_replace('/[ \t]{2,}/', ' ', $message);
        return trim($message);
    }

    /**
     * normalizePhoneNumber
     * Normaliza e valida números de telefone, adicionando o DDI quando necessário
     */
    private function normalizePhoneNumber($number)
    {
        $digits = preg_replace('/\D+/', '', (string)$number);

        if (empty($digits)) {
            return '';
        }

        if (strpos($digits, $this->defaultCountryCode) !== 0) {
            if (strlen($digits) >= 10 && strlen($digits) <= 11) {
                $digits = $this->defaultCountryCode . $digits;
            }
        }

        if (strlen($digits) < 10 || strlen($digits) > 13) {
            return '';
        }

        return $digits;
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
        $this->recordDetailedLog('[SMSNET Gateway] Erro ao processar ação: Ação inválida ou não fornecida');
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
            $this->recordDetailedLog('[SMSNET Gateway] Erro ao salvar configurações: Dias de lembrete inválidos', true);
            return ['result' => false, 'message' => '<b>Erro!</b> Os dias de lembrete devem ser números inteiros separados por vírgulas (ex.: -1,0,5,10,15).'];
        }

        // Validar username e password
        if (empty($this->post['username']) || empty($this->post['password'])) {
            $this->recordDetailedLog('[SMSNET Gateway] Erro ao salvar configurações: Usuário ou senha não fornecidos', true);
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
            $this->recordDetailedLog('[SMSNET Gateway] Logs do módulo limpos pelo usuário', true);
        }

        $this->refreshConfiguration();

        $this->recordDetailedLog('[SMSNET Gateway] Configurações do módulo salvas com sucesso', true);
        return ['result' => true, 'message' => '<i class="fa fa-check-circle" aria-hidden="true"></i> Tudo certo! <b>Dados do módulo atualizados com sucesso.</b>'];
    }

    /**
     * __ConfigureCron
     * Função interna para registrar a tentativa de configuração do cron
     */
    private function __ConfigureCron()
    {
        $this->recordDetailedLog('[SMSNET Gateway] Configuração de cron registrada pelo usuário', true);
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
            $this->recordDetailedLog('[SMSNET Gateway] Tentativa de executar cron manualmente rejeitada: Usuário não é administrador');
            return ['result' => false, 'message' => '<b>Erro!</b> Apenas administradores podem executar o cron manualmente.'];
        }

        if ($this->config->status !== 'active') {
            $this->recordDetailedLog('[SMSNET Gateway] Tentativa de executar cron manualmente rejeitada: Módulo desativado');
            return ['result' => false, 'message' => '<b>Erro!</b> O módulo está desativado.'];
        }

        $today = date('Y-m-d');
        $schedules = Capsule::table('mod_smsnet_schedules')
            ->where('send_date', $today)
            ->where('status', 'pending')
            ->get();

        if ($schedules->isEmpty()) {
            $this->recordDetailedLog('[SMSNET Gateway] Cron manual executado: Nenhum lembrete agendado para hoje (' . $today . ')');
            return ['result' => true, 'message' => '<i class="fa fa-check-circle" aria-hidden="true"></i> Tudo certo! <b>Nenhum lembrete agendado para hoje.</b>'];
        }

        $success_count = 0;
        $fail_count = 0;

        foreach ($schedules as $schedule) {
            $invoice = Capsule::table('tblinvoices')->where('id', $schedule->invoiceid)->first();
            if (!$invoice) {
                $this->recordDetailedLog('[SMSNET Gateway] Cron manual: Fatura #' . $schedule->invoiceid . ' não encontrada para o lembrete ID ' . $schedule->id);
                Capsule::table('mod_smsnet_schedules')
                    ->where('id', $schedule->id)
                    ->update(['status' => 'failed', 'updated_at' => date('Y-m-d H:i:s')]);
                $fail_count++;
                continue;
            }

            if ($invoice->status !== 'Unpaid') {
                $this->recordDetailedLog('[SMSNET Gateway] Cron manual: Fatura #' . $schedule->invoiceid . ' não está em aberto, marcando lembrete ID ' . $schedule->id . ' como enviado');
                Capsule::table('mod_smsnet_schedules')
                    ->where('id', $schedule->id)
                    ->update(['status' => 'sent', 'updated_at' => date('Y-m-d H:i:s')]);
                $success_count++;
                continue;
            }

            $client = Client::find($schedule->clientid);
            if (!$client) {
                $this->recordDetailedLog('[SMSNET Gateway] Cron manual: Cliente ID ' . $schedule->clientid . ' não encontrado para o lembrete ID ' . $schedule->id);
                Capsule::table('mod_smsnet_schedules')
                    ->where('id', $schedule->id)
                    ->update(['status' => 'failed', 'updated_at' => date('Y-m-d H:i:s')]);
                $fail_count++;
                continue;
            }

            if ($this->SendMessage($client, $schedule->message)) {
                $this->recordDetailedLog('[SMSNET Gateway] Cron manual: Lembrete ID ' . $schedule->id . ' enviado com sucesso para cliente ID ' . $schedule->clientid);
                Capsule::table('mod_smsnet_schedules')
                    ->where('id', $schedule->id)
                    ->update(['status' => 'sent', 'updated_at' => date('Y-m-d H:i:s')]);
                $success_count++;
            } else {
                $this->recordDetailedLog('[SMSNET Gateway] Cron manual: Falha ao enviar lembrete ID ' . $schedule->id . ' para cliente ID ' . $schedule->clientid);
                Capsule::table('mod_smsnet_schedules')
                    ->where('id', $schedule->id)
                    ->update(['status' => 'failed', 'updated_at' => date('Y-m-d H:i:s')]);
                $fail_count++;
            }
        }

        $this->recordDetailedLog('[SMSNET Gateway] Cron manual finalizado: Processados ' . $schedules->count() . ' lembretes, ' . $success_count . ' enviados com sucesso, ' . $fail_count . ' falharam', true);
        return ['result' => true, 'message' => '<i class="fa fa-check-circle" aria-hidden="true"></i> Tudo certo! <b>Cron executado: ' . $success_count . ' lembretes enviados, ' . $fail_count . ' falharam.</b>'];
    }

    /**
     * __EditTemplate
     * Função interna para salvar edições de templates
     */
    private function __EditTemplate()
    {
        if (!isset($this->post['messageid'])) {
            $this->recordDetailedLog('[SMSNET Gateway] Erro ao editar template: ID do template não fornecido');
            return ['result' => false, 'message' => '<b>Erro!</b> ID do template não fornecido.'];
        }

        if (!Capsule::table('mod_smsnet_templates')->where('id', $this->post['messageid'])->exists()) {
            $this->recordDetailedLog('[SMSNET Gateway] Erro ao editar template #' . $this->post['messageid'] . ': Template não encontrado');
            return ['result' => false, 'message' => '<b>Erro!</b> O template solicitado para edição não existe no banco de dados.'];
        }

        Capsule::table('mod_smsnet_templates')->where('id', $this->post['messageid'])->update(
            [
                'message' => $this->post['message'],
                'status' => $this->post['status'],
                'updated_at' => date('Y-m-d H:i:s')
            ]);

        $this->recordDetailedLog('[SMSNET Gateway] Template #' . $this->post['messageid'] . ' editado com sucesso', true);
        return ['result' => true, 'message' => '<i class="fa fa-check-circle" aria-hidden="true"></i> Tudo certo! <b>Template #' . $this->post['messageid'] . ' editado com sucesso</b>'];
    }

    /**
     * __ManualMessage
     * Função interna para envio de mensagem manual vindo da página de usuários (modal)
     */
    private function __ManualMessage()
    {
        if (!isset($this->post['userid'])) {
            $this->recordDetailedLog('[SMSNET Gateway] Erro no envio de mensagem manual: ID do cliente não fornecido');
            return ['result' => false, 'message' => '<b>Erro!</b> ID do cliente não fornecido.'];
        }

        if ($this->config->username === null || $this->config->password === null || $this->config->status === 'deactive') {
            $this->recordDetailedLog('[SMSNET Gateway] Envio de mensagem manual rejeitado: Configurações inválidas ou módulo desativado');
            return ['result' => false, 'message' => '<b>Erro!</b> Configurações do módulo inválidas ou desativadas.'];
        }

        $client = Client::find($this->post['userid']);
        if (!$client) {
            $this->recordDetailedLog('[SMSNET Gateway] Envio de mensagem manual rejeitado: Cliente ID ' . $this->post['userid'] . ' não encontrado');
            return ['result' => false, 'message' => '<b>Erro!</b> Cliente não encontrado.'];
        }

        if ($this->VerifyClientPermission($client) === false) {
            $this->recordDetailedLog('[SMSNET Gateway] Envio de mensagem manual rejeitado: O cliente ' . $client->firstname . ' ' . $client->lastname . ' (' . $client->email . ') não deseja ser notificado');
            return ['result' => false, 'message' => '<b>Erro!</b> O cliente não deseja ser notificado.'];
        }

        $message = $this->buildMessageForClient($this->post['message'], $client);

        if ($this->SendMessage($client, $message)) {
            $this->recordDetailedLog('[SMSNET Gateway] Mensagem manual enviada com sucesso para cliente ID ' . $this->post['userid'], true);
            return ['result' => true, 'message' => '<i class="fa fa-check-circle" aria-hidden="true"></i> Tudo certo! <b>Mensagem manual enviada com sucesso!</b>'];
        } else {
            $apiInfo = $this->GetLastApiResponse();
            $error = $apiInfo['body'] ?? 'erro de comunicação';
            $this->recordDetailedLog('[SMSNET Gateway] Erro no envio de mensagem manual para cliente ID ' . $this->post['userid'] . ': ' . $error);
            return ['result' => false, 'message' => '<b>Erro!</b> Falha ao enviar mensagem manual (debug: ' . $error . ').'];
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
                    $this->recordDetailedLog('[SMSNET Gateway] Verificação de permissão: Cliente ID ' . $client->id . ' recusou notificações');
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

        $number = '';

        if ($phonefieldid != 0) {
            $field = Capsule::table('tblcustomfieldsvalues')->where('fieldid', $phonefieldid)->where('relid', $client->id)->first();
            if ($field && !empty($field->value)) {
                $number = $field->value;
            } elseif (!$field) {
                $this->recordDetailedLog('[SMSNET Gateway] Erro ao formatar número de telefone para cliente ID ' . $client->id . ': Campo personalizado não encontrado');
            }
        }

        if ($number === '') {
            $number = $client->phonenumber;
        }

        $normalized = $this->normalizePhoneNumber($number);

        if (empty($normalized)) {
            $this->recordDetailedLog('[SMSNET Gateway] Erro ao formatar número de telefone para cliente ID ' . $client->id . ': Número inválido ou vazio');
        }

        return $normalized;
    }

    /**
     * cURL
     * Método para realizar chamadas à API SMSNET
     */
    private function cURL()
    {
        if (empty($this->data)) {
            $this->recordDetailedLog('[SMSNET Gateway] Erro interno: Parâmetros necessários não definidos ou nulos');
            throw new Exception('[SMSNET Gateway] Erro interno: Parâmetros necessários não definidos ou nulos.');
        }

        $url = 'https://sistema.smsnet.com.br/sms/global' . '?' . http_build_query($this->data);
        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        $body = curl_exec($curl);
        if ($body === false) {
            $error = curl_error($curl);
            $httpcode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            curl_close($curl);
            $this->lastApiResponse = ['httpcode' => $httpcode ?: 0, 'body' => $error];
            $this->recordDetailedLog('[SMSNET Gateway] Erro no processo de envio de mensagem: ' . $error);
            return false;
        }

        $httpcode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        $this->lastApiResponse = ['httpcode' => $httpcode, 'body' => $body];

        if ($httpcode == 200) {
            return true;
        }

        $this->recordDetailedLog('[SMSNET Gateway] Erro no processo de envio de mensagem, HTTP Code: ' . $httpcode . ', Resposta: ' . $body);
        return false;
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
                $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar lembrete de fatura: Fatura #' . $this->get['invoiceid'] . ' não encontrada');
                return ['result' => false, 'message' => '<b>Erro!</b> Fatura não encontrada.'];
            }

            if ($invoice->total !== '0.00' && $invoice->status === 'Unpaid') {
                // Integração Envio de PDF e PIX
                if ($invoice->paymentmethod == "boletofacil") {
                    $boletofacil = Capsule::table('faturas_boletofacil')->where('fatura', $invoice->id)->first();
                    $ArquivoXML = $boletofacil ? simplexml_load_string($boletofacil->xml) : null;
                    $URLBoleto = ($ArquivoXML && !empty($ArquivoXML->data->charges->charge->link)) ? $ArquivoXML->data->charges->charge->link : "";
                    $URLPix = "";
                    if ($this->detailedLoggingEnabled && empty($URLBoleto)) {
                        $this->recordDetailedLog('[SMSNET Gateway] Erro ao obter link de boleto para fatura #' . $invoice->id . ': Dados do BoletoFacil não encontrados');
                    }
                } elseif ($invoice->paymentmethod == "paghiper") {
                    $paghiper = Capsule::table('mod_paghiper')->where('order_id', $invoice->id)->first();
                    $URLBoleto = $paghiper && !empty($paghiper->url_slip_pdf) ? $paghiper->url_slip_pdf : "";
                    $URLPix = $paghiper && !empty($paghiper->pix_url) ? $paghiper->pix_url : "";
                    if ($this->detailedLoggingEnabled && (empty($URLBoleto) && empty($URLPix))) {
                        $this->recordDetailedLog('[SMSNET Gateway] Erro ao obter links para fatura #' . $invoice->id . ': Dados do PagHiper não encontrados');
                    }
                } elseif ($invoice->paymentmethod == "cobrancaasaasmpay") {
                    $cobrancaasaasmpay = Capsule::table('mod_cobrancaasaasmpay')->where('fatura_id', $invoice->id)->first();
                    $URLBoleto = $cobrancaasaasmpay && !empty($cobrancaasaasmpay->url_boleto) ? $cobrancaasaasmpay->url_boleto : "";
                    $URLPix = "";
                    if ($this->detailedLoggingEnabled && empty($URLBoleto)) {
                        $this->recordDetailedLog('[SMSNET Gateway] Erro ao obter link de boleto para fatura #' . $invoice->id . ': Dados do Asaas não encontrados');
                    }
                } elseif ($invoice->paymentmethod == "mercadopago") {
                    $mercadopago = Capsule::table('mercadopago_transactions')->where('invoice_id', $invoice->id)->first();
                    $URLBoleto = "";
                    $URLPix = $mercadopago && !empty($mercadopago->pix_url) ? $mercadopago->pix_url : "";
                    if ($this->detailedLoggingEnabled && empty($URLPix)) {
                        $this->recordDetailedLog('[SMSNET Gateway] Erro ao obter link PIX para fatura #' . $invoice->id . ': Dados do Mercado Pago não encontrados');
                    }
                } else {
                    $URLBoleto = "";
                    $URLPix = "";
                    $this->recordDetailedLog('[SMSNET Gateway] Método de pagamento não suportado para fatura #' . $invoice->id . ': ' . $invoice->paymentmethod);
                }
                $client = Client::find($invoice->userid);
                if (!$client) {
                    $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar lembrete de fatura #' . $this->get['invoiceid'] . ': Cliente ID ' . $invoice->userid . ' não encontrado');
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
                    $this->recordDetailedLog('[SMSNET Gateway] Lembrete de fatura #' . $this->get['invoiceid'] . ' enviado com sucesso para cliente ID ' . $invoice->userid, true);
                    return ['result' => true, 'message' => '<i class="fa fa-check-circle" aria-hidden="true"></i> Tudo certo! <b>Lembrete de fatura enviado com sucesso!</b>'];
                } else {
                    $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar lembrete de fatura #' . $this->get['invoiceid'] . ' para cliente ID ' . $invoice->userid . ': Erro de comunicação');
                    return ['result' => false, 'message' => '<b>Erro!</b> Falha ao enviar lembrete de fatura (debug: erro de comunicação).'];
                }
            }

            $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar lembrete de fatura #' . $this->get['invoiceid'] . ': Fatura não está em aberto ou valor é zero');
            return ['result' => false, 'message' => '<b>Erro!</b> A fatura não está em aberto ou o valor é zero.'];
        }

        if ($this->get['outputaction'] === 'service_ready' && isset($this->get['serviceid']) && $this->templates[15]->status === 'active') {
            $service = Capsule::table('tblhosting')->where('id', $this->get['serviceid'])->first();
            if (!$service) {
                $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar notificação de serviço pronto: Serviço ID ' . $this->get['serviceid'] . ' não encontrado');
                return ['result' => false, 'message' => '<b>Erro!</b> Serviço não encontrado.'];
            }

            $product = Capsule::table('tblproducts')->where('id', $service->packageid)->first();
            if (!$product) {
                $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar notificação de serviço pronto: Produto para serviço ID ' . $this->get['serviceid'] . ' não encontrado');
                return ['result' => false, 'message' => '<b>Erro!</b> Produto não encontrado.'];
            }

            if ($service->domainstatus === 'Active') {
                $client = Client::find($service->userid);
                if (!$client) {
                    $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar notificação de serviço pronto para serviço ID ' . $this->get['serviceid'] . ': Cliente ID ' . $service->userid . ' não encontrado');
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
                    $this->recordDetailedLog('[SMSNET Gateway] Notificação de serviço pronto enviada com sucesso para serviço ID ' . $this->get['serviceid'] . ' e cliente ID ' . $service->userid, true);
                    return ['result' => true, 'message' => '<i class="fa fa-check-circle" aria-hidden="true"></i> Tudo certo! <b>Notificação de Serviço Pronto enviado com sucesso!</b>'];
                } else {
                    $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar notificação de serviço pronto para serviço ID ' . $this->get['serviceid'] . ': Erro de comunicação');
                    return ['result' => false, 'message' => '<b>Erro!</b> Falha ao enviar notificação de Serviço Pronto (debug: erro de comunicação).'];
                }
            }

            $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar notificação de serviço pronto: Serviço ID ' . $this->get['serviceid'] . ' não está ativo');
            return ['result' => false, 'message' => '<b>Erro!</b> O serviço não está com o status "Ativo"'];
        }

        $this->recordDetailedLog('[SMSNET Gateway] Erro ao processar ação de saída: Ação inválida ou parâmetros ausentes');
        return ['result' => false, 'message' => '<b>Erro!</b> Ação inválida ou parâmetros ausentes.'];
    }


    /**
     * AdjustDate
     * Método fácil de formatação de datas (01/01/2020)
     */
    private function AdjustDate($date)
    {
        if (empty($date) || $date === '0000-00-00') {
            $this->recordDetailedLog('[SMSNET Gateway] Erro ao formatar data: valor vazio ou inválido recebido');
            return '';
        }

        $timestamp = strtotime($date);
        if ($timestamp === false) {
            $this->recordDetailedLog('[SMSNET Gateway] Erro ao formatar data: não foi possível converter "' . $date . '"');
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
            $this->recordDetailedLog('[SMSNET Gateway] Erro ao formatar valor: valor vazio ou nulo recebido');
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
     * SendTemplateMessage
     * Envia uma mensagem baseada em um template salvo no módulo
     */
    public function SendTemplateMessage($templateId, $client, array $variables = [], $forceInactive = false)
    {
        if (!isset($this->templates[$templateId])) {
            $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar mensagem por template: Template #' . $templateId . ' não encontrado');
            return false;
        }

        $template = $this->templates[$templateId];

        if ($template->status !== 'active' && !$forceInactive) {
            $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar mensagem por template: Template #' . $templateId . ' está inativo');
            return false;
        }

        $variables = $this->normalizeTemplateVariables($variables);
        $message = $this->buildMessageForClient($template->message, $client, $variables);

        return $this->SendMessage($client, $message);
    }

    /**
     * SendBulkMessages
     * Envia uma mensagem para vários clientes e retorna um resumo com estatísticas
     */
    public function SendBulkMessages(array $clientIds, $message, $stopOnError = false, array $variablesPerClient = [])
    {
        $summary = [
            'requested' => count($clientIds),
            'processed' => 0,
            'sent' => 0,
            'failed' => 0,
            'errors' => [],
        ];

        $uniqueIds = array_values(array_unique(array_filter(array_map('intval', $clientIds), function ($id) {
            return $id > 0;
        })));

        foreach ($uniqueIds as $clientId) {
            $summary['processed']++;
            $client = Client::find($clientId);

            if (!$client) {
                $this->recordDetailedLog('[SMSNET Gateway] Envio em massa: Cliente ID ' . $clientId . ' não encontrado');
                $summary['failed']++;
                $summary['errors'][$clientId] = 'Cliente não encontrado';
                if ($stopOnError) {
                    break;
                }
                continue;
            }

            $variables = $variablesPerClient[$clientId] ?? [];
            $personalizedMessage = $this->buildMessageForClient($message, $client, $this->normalizeTemplateVariables($variables));

            if ($this->SendMessage($client, $personalizedMessage)) {
                $summary['sent']++;
            } else {
                $summary['failed']++;
                $apiInfo = $this->GetLastApiResponse();
                $summary['errors'][$clientId] = $apiInfo['body'] ?? 'Falha na comunicação com a API';
                if ($stopOnError) {
                    break;
                }
            }
        }

        if ($summary['processed'] === 0) {
            $this->recordDetailedLog('[SMSNET Gateway] Envio em massa cancelado: Nenhum cliente válido informado');
        }

        return $summary;
    }

    /**
     * SendMessage
     * Realiza o envio de mensagens para o cliente informado
     */
    public function SendMessage($client, $message)
    {
        if (!$this->config) {
            $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar mensagem: Configuração do módulo não encontrada', true);
            $this->lastApiResponse = ['httpcode' => null, 'body' => 'Configuração não encontrada'];
            return false;
        }

        if ($this->config->username === null || $this->config->password === null || $this->config->status === 'deactive') {
            $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar mensagem: Configurações inválidas ou módulo desativado');
            $this->lastApiResponse = ['httpcode' => null, 'body' => 'Configuração inválida'];
            return false;
        }

        if (!$client) {
            $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar mensagem: Objeto de cliente inválido');
            $this->lastApiResponse = ['httpcode' => null, 'body' => 'Cliente inválido'];
            return false;
        }

        if ($this->VerifyClientPermission($client) === false) {
            $this->recordDetailedLog('[SMSNET Gateway] Envio de mensagem cancelado: Cliente ID ' . $client->id . ' optou por não receber notificações');
            $this->lastApiResponse = ['httpcode' => null, 'body' => 'Cliente sem permissão'];
            return false;
        }

        $number = $this->AdjustNumber($client);
        if (empty($number)) {
            $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar mensagem: Número de telefone inválido para o cliente ID ' . $client->id);
            $this->lastApiResponse = ['httpcode' => null, 'body' => 'Telefone inválido'];
            return false;
        }

        $message = $this->sanitizeMessage($message);
        if ($message === '') {
            $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar mensagem: Conteúdo da mensagem vazio para o cliente ID ' . $client->id);
            $this->lastApiResponse = ['httpcode' => null, 'body' => 'Mensagem vazia'];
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
            $httpCode = isset($this->lastApiResponse['httpcode']) ? $this->lastApiResponse['httpcode'] : 200;
            $this->recordDetailedLog('[SMSNET Gateway] Mensagem enviada com sucesso para o cliente ID ' . $client->id . ', HTTP Code: ' . $httpCode);
            return true;
        }

        $this->recordDetailedLog('[SMSNET Gateway] Erro ao enviar mensagem: Falha na comunicação com a API para o cliente ID ' . $client->id);

        return false;
    }

    /**
     * GetLastApiResponse
     * Retorna o último HTTP Code e corpo recebidos da API
     */
    public function GetLastApiResponse()
    {
        return $this->lastApiResponse;
    }
}
