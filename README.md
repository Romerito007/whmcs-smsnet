SMSNET - Notificações Inteligentes via WhatsApp
Descrição
O módulo SMSNET é uma solução para o WHMCS que permite enviar notificações via SMS e WhatsApp para clientes, com suporte a lembretes programados, integração com gateways de pagamento (Mercado Pago, PagHiper, BoletoFacil, Asaas), e logs detalhados para monitoramento de erros e atividades. O módulo suporta templates personalizáveis, agendamento de lembretes, e execução manual de tarefas cron.
Versão: 1.2Autor: SMSNETCopyright: © 2023-2025 SMSNETWebsite: https://smsnet.com.br
Funcionalidades

Envio de notificações automáticas para eventos como criação de faturas, pagamento, tickets, e serviços.
Suporte a links de boleto e PIX de gateways de pagamento (Mercado Pago, PagHiper, BoletoFacil, Asaas).
Agendamento de lembretes para faturas em aberto, configurável por dias.
Interface para edição de templates de mensagens.
Logs detalhados para monitoramento de erros e atividades (ativável/desativável).
Botão para executar cron manualmente e tutorial para configuração do cron.
Suporte a campos personalizados para telefone e permissão de recebimento de mensagens.

Requisitos

WHMCS 7.0 ou superior.
PHP 7.2 ou superior.
Módulos de pagamento compatíveis (Mercado Pago, PagHiper, BoletoFacil, Asaas) para links de boleto/PIX.
Acesso ao painel de controle do servidor (cPanel, Plesk, ou Windows) para configurar o cron.
Credenciais da API SMSNET (https://sistema.smsnet.com.br).

Instalação

Faça o download do módulo SMSNET.
Extraia os arquivos para a pasta /modules/addons/smsnet no diretório do seu WHMCS.
Acesse o WHMCS como administrador e vá para Configuração > Módulos de Addon.
Localize o módulo SMSNET e clique em Ativar.
Configure o módulo com suas credenciais da API SMSNET e outros parâmetros (veja abaixo).

Configuração

Acesse o Módulo:
Vá para Addons > SMSNET no painel administrativo do WHMCS.


Configurações Gerais:
Usuário e Senha: Insira suas credenciais da API SMSNET.
Status: Ative ou desative o módulo.
Dias para Lembretes: Defina os dias para envio de lembretes (ex.: -1,0,5,10,15 para antes, no dia, e após o vencimento).
Logs Detalhados: Ative para registrar informações detalhadas de erros e atividades no log do WHMCS.
Seletor de Telefone: Escolha um campo personalizado para o número de telefone, se necessário.
Aceitação de Mensagem: Configure um campo personalizado para permitir que clientes optem por receber ou não notificações.


Configuração do Cron:
Clique em Configurar Tarefa Cron para exibir o tutorial com instruções para Linux/cPanel e Windows.
Copie o comando fornecido e configure no painel do servidor (ex.: cPanel > Cron Jobs).
Exemplo de comando para Linux: 0 0 * * * php -q /home/usuario/public_html/whmcs/modules/addons/smsnet/cron.php


Teste o Cron:
Use o botão Executar Cron Manualmente na aba "Definições" para testar o envio de lembretes.
Verifique a aba "Logs" para confirmar a execução.



Integração com Gateways de Pagamento
O módulo suporta os seguintes gateways para links de boleto e PIX:

BoletoFacil: Links de boleto extraídos da tabela faturas_boletofacil (coluna xml).
PagHiper: Links de boleto (url_slip_pdf) e PIX (pix_url) da tabela mod_paghiper.
Asaas (ModulesPay): Links de boleto da tabela mod_cobrancaasaasmpay (coluna url_boleto).
Mercado Pago: Links PIX da tabela mercadopago_transactions (coluna pix_url).

Para adicionar novos gateways:

Edite o arquivo hooks.php e adicione um bloco condicional no hook InvoiceCreated, InvoiceCancelled, etc., para buscar os links de boleto/PIX do novo gateway.
Exemplo para Asaas (se usar uma tabela diferente):elseif ($invoice->paymentmethod == "asaas") {
    $asaas = Capsule::table('tabela_asaas')->where('fatura_id', $invoice->id)->first();
    $URLBoleto = $asaas && !empty($asaas->url_boleto) ? $asaas->url_boleto : "";
    $URLPix = $asaas && !empty($asaas->pix_url) ? $asaas->pix_url : "";
}


Certifique-se de que o gateway segue o padrão do WHMCS para armazenar dados de transação (geralmente uma tabela com invoice_id ou order_id).

Logs

Localização: Os logs são armazenados na tabela tblactivitylog do WHMCS e exibidos na aba "Logs" do módulo.
Logs Detalhados: Ative a opção "Logs Detalhados" na aba "Definições" para registrar informações adicionais, como:
Erros de comunicação com a API SMSNET (códigos HTTP e respostas).
Falhas na obtenção de links de boleto/PIX.
Validações de entrada (ex.: números de telefone inválidos, faturas não encontradas).


Exemplo de Log:[SMSNET Gateway] Erro no envio de mensagem para cliente ID 123: Erro de comunicação, HTTP Code: 403, Resposta: Unauthorized


Para suporte técnico, envie os logs detalhados para suporte@smsnet.com.br.

Configuração do Cron
O módulo requer um cron job para processar lembretes agendados. Configure-o conforme o tutorial na aba "Definições" ou siga estas instruções:
Linux/cPanel

Acesse Cron Jobs no cPanel.
Configure o intervalo (ex.: diariamente às 00:00).
Use o comando:0 0 * * * php -q /caminho/para/whmcs/modules/addons/smsnet/cron.php


Substitua /caminho/para/whmcs pelo caminho real do seu WHMCS.

Windows

Abra o Agendador de Tarefas.
Crie uma tarefa diária com:
Programa: C:\caminho\para\php.exe
Argumentos: -q C:\caminho\para\whmcs\modules\addons\smsnet\cron.php


Substitua os caminhos pelo local do PHP e WHMCS.

Teste
Execute manualmente:
php -q /caminho/para/whmcs/modules/addons/smsnet/cron.php

Verifique a aba "Logs" para confirmar.
Solução de Problemas

Mensagens não enviadas: Verifique as credenciais da API, o status do módulo, e os logs detalhados.
Links de boleto/PIX ausentes: Confirme que o gateway de pagamento está configurado e que as tabelas/colunas correspondentes existem.
Cron não executa: Verifique o comando no servidor e teste manualmente. Consulte os logs na aba "Logs".
Suporte: Contate suporte@smsnet.com.br com os logs detalhados ativados.

Estrutura de Arquivos

smsnet.php: Arquivo principal do módulo, contém a interface e configurações.
SMSNET.php: Classe principal com lógica de envio de mensagens e ações.
hooks.php: Hooks do WHMCS para eventos como criação de faturas e tickets.
Utils.php: Funções utilitárias para alertas, formatação de mensagens, e variáveis de template.
cron.php: Script para processar lembretes agendados.

Contribuições
Para contribuir ou reportar problemas, envie um e-mail para suporte@smsnet.com.br ou abra uma issue no repositório oficial (se disponível).

SMSNET © 2023-2025. Todos os direitos reservados.
