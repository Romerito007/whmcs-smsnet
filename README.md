# SMSNET - Notificações Inteligentes via WhatsApp

O módulo **SMSNET** integra o WHMCS aos canais SMS e WhatsApp para automatizar notificações, lembretes e interações com seus clientes. Ele foi projetado para operar de forma transparente com os processos nativos do WHMCS, oferecendo ferramentas de monitoramento detalhado, envio manual e agendamento por cron. Esta versão adiciona novos recursos de automação, melhorias de estabilidade e uma documentação completamente revisada para acelerar sua implementação.

## Visão Geral
- **Versão:** 1.2  
- **Autor:** SMSNET  
- **Copyright:** © 2023-2025 SMSNET  
- **Website:** [https://smsnet.com.br](https://smsnet.com.br)

## Principais Recursos
- Envio automático de notificações em eventos do WHMCS (faturas, tickets, serviços, autenticação).
- Templates personalizáveis com suporte a variáveis e placeholders dinâmicos.
- Ajuste inteligente de datas, valores monetários e números telefônicos com validação de DDI.
- Logs detalhados opcionais com resumo das tentativas de API e mensagens enviadas.
- Execução manual do cron diretamente pelo painel administrativo.
- **Novo:** método `SendTemplateMessage` para disparar templates ativos com variáveis adicionais.
- **Novo:** método `SendBulkMessages` para envio em massa com estatísticas de sucesso e falha.
- **Novo:** registro do último retorno da API via `GetLastApiResponse` para facilitar diagnósticos.
- Integração com gateways brasileiros para anexar links de boleto e PIX às notificações.

## Requisitos
- WHMCS 7.0 ou superior.
- PHP 7.2 ou superior com cURL habilitado.
- Credenciais da API SMSNET (portal: [https://sistema.smsnet.com.br](https://sistema.smsnet.com.br)).
- Acesso ao painel do servidor (cPanel, Plesk ou Windows) para configurar o cron.
- Gateways compatíveis (Mercado Pago, PagHiper, BoletoFacil, Asaas) para enriquecer as mensagens com links de pagamento.

## Instalação
1. Faça o download do pacote do módulo SMSNET.
2. Extraia os arquivos para `modules/addons/smsnet` dentro da instalação do WHMCS.
3. No painel administrativo, acesse **Configurações > Módulos de Addon**.
4. Localize **SMSNET** e clique em **Ativar**.
5. Configure usuário, senha e parâmetros básicos conforme descrito abaixo.

## Configuração Inicial
1. Acesse **Addons > SMSNET** no WHMCS.
2. Informe usuário e senha da API, estado do módulo (ativo/inativo) e opções de logs detalhados.
3. Defina os dias de lembrete (ex.: `-1,0,5,10,15`). O módulo valida automaticamente o formato e rejeita entradas inválidas.
4. Se desejar usar campos personalizados para telefone ou opt-in/opt-out, selecione os respectivos IDs.
5. Salve para registrar as configurações no banco. O módulo limpa os logs quando solicitado e recarrega automaticamente as preferências.

## Agendamento via Cron
O cron processa lembretes programados e eventos pendentes.

### Linux / cPanel
```bash
0 0 * * * php -q /caminho/para/whmcs/modules/addons/smsnet/cron.php
```

### Windows
```
Programa: C:\caminho\para\php.exe
Argumentos: -q C:\caminho\para\whmcs\modules\addons\smsnet\cron.php
```

Você pode testar o cron manualmente na aba **Definições** do módulo. O resultado da execução é logado com contagem de lembretes enviados e falhas.

## Uso do Módulo
- **Templates:** edite conteúdo e status na aba dedicada. A validação impede o uso de templates inexistentes.
- **Envio manual:** na área de clientes do WHMCS utilize o modal do módulo para enviar mensagens personalizadas. O módulo respeita a preferência do cliente, aplica placeholders e registra a tentativa na API.
- **Logs:** habilite logs detalhados para registrar ações (sucessos, falhas de comunicação, validações, limpeza de logs, etc.).

## Recursos Avançados
### Envio por Template (API interna)
Use `SendTemplateMessage` para disparar qualquer template salvo (e ativo) diretamente do seu código ou hooks:

```php
$sms = new SMSNET();
$cliente = WHMCS\User\Client::find($clientId);

$sms->SendTemplateMessage(
    2, // ID do template
    $cliente,
    [
        'invoiceid' => $invoiceId,
        'duedate'   => $invoiceDueDate,
        'value'     => $invoiceTotal,
        'linkboleto'=> $boletoUrl,
        'linkpix'   => $pixUrl,
    ]
);
```
O módulo normaliza datas e valores automaticamente. Para templates inativos, passe `true` no quarto parâmetro para forçar o envio.

### Envio em Massa
Envie mensagens para vários clientes com um único comando:

```php
$sms = new SMSNET();
$resultado = $sms->SendBulkMessages(
    [1, 2, 3, 4],
    'Olá %name%, sua fatura %invoiceid% vence em %duedate%!',
    false,
    [
        1 => ['invoiceid' => 101, 'duedate' => '2025-07-12'],
        2 => ['invoiceid' => 102, 'duedate' => '2025-07-14'],
    ]
);
```

O retorno fornece estatísticas:

```php
[
    'requested' => 4,
    'processed' => 4,
    'sent'      => 3,
    'failed'    => 1,
    'errors'    => [2 => 'Telefone inválido']
]
```
Defina o parâmetro `stopOnError` como `true` para interromper no primeiro erro.

### Monitoramento da API
Após cada tentativa de envio, recupere informações de status com `GetLastApiResponse()`:

```php
$resposta = $sms->GetLastApiResponse();
// ['httpcode' => 200, 'body' => 'OK']
```
Isso facilita a construção de relatórios ou a exposição de diagnósticos no painel.

### Ajuste de DDI
Os números são normalizados automaticamente para incluir o DDI brasileiro (`55`). Se o seu negócio operar com outro código, defina a constante `SMSNET_DEFAULT_COUNTRY_CODE` no `configuration.php` do WHMCS ou adicione a coluna `default_country_code` na tabela `mod_smsnet` para personalizar o comportamento.

## Integração com Gateways de Pagamento
O módulo já suporta a captura de links dos principais gateways brasileiros:

- **BoletoFacil:** tabela `faturas_boletofacil`, campo `xml`.
- **PagHiper:** tabela `mod_paghiper`, campos `url_slip_pdf` e `pix_url`.
- **Asaas (ModulesPay):** tabela `mod_cobrancaasaasmpay`, campo `url_boleto`.
- **Mercado Pago:** tabela `mercadopago_transactions`, campo `pix_url`.

Para adicionar novos gateways, ajuste o arquivo `hooks.php`, busque os dados necessários e injete nas variáveis `%linkboleto%` e `%linkpix%` dos templates.

## Logs e Solução de Problemas
- Ative **Logs Detalhados** para registrar todas as ações relevantes.
- Em falhas de envio, consulte o retorno de `GetLastApiResponse()` para obter o código HTTP e a resposta textual da API.
- A partir da versão 1.2 o módulo recria automaticamente a tabela `mod_smsnet_schedules` quando ela não estiver presente. Basta acessar a área do addon ou executar o cron uma vez para que a estrutura seja verificada.
- Caso o banco tenha sido restaurado sem as tabelas do módulo, reative-o no WHMCS para repovoar `mod_smsnet` e `mod_smsnet_templates`.
- Os registros ficam disponíveis na tabela `mod_smsnet_logs` e na **Activity Log** do WHMCS.
- A limpeza manual de logs está disponível nas configurações do módulo.

## Estrutura de Arquivos
```
modules/addons/smsnet/
├── smsnet.php          # Entrada do módulo e interface administrativa
├── hooks.php           # Hooks que disparam os envios automáticos
├── cron.php            # Processamento agendado de lembretes
└── lib/
    ├── SMSNET.php      # Classe principal com lógica de negócios e integrações
    └── Utils.php       # Funções auxiliares para templates e interface
```

## Suporte e Contribuição
- Suporte técnico: [suporte@smsnet.com.br](mailto:suporte@smsnet.com.br)
- Envie melhorias ou reporte problemas através do contato oficial.

---
**SMSNET © 2023-2025. Todos os direitos reservados.**
