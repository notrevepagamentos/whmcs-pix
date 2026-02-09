<?php
/**
 * Notreve Pay PIX - Callback (Webhook)
 *
 * Recebe webhooks do Notreve Pay:
 * - pix_cashin (status: paid | refunded | expired)
 * - med_iniciada / med_finalizada (monitoramento opcional)
 *
 * Docs WHMCS callbacks: https://developers.whmcs.com/payment-gateways/callbacks/
 */

use WHMCS\Database\Capsule;

require_once __DIR__ . '/../../../init.php';
$whmcs->load_function('gateway');
$whmcs->load_function('invoice');

$gatewayCode = 'notrevepay_pix';
$GATEWAY = getGatewayVariables($gatewayCode);

if (empty($GATEWAY['type'])) {
    http_response_code(500);
    echo "Gateway nao ativo";
    exit;
}

// Validacao simples por token de querystring (recomendado)
$secret = trim((string)($GATEWAY['webhook_secret'] ?? ''));
if (!empty($secret)) {
    $expected = hash_hmac('sha256', 'whmcs_webhook', $secret);
    $t = $_GET['t'] ?? '';
    if (!hash_equals($expected, (string)$t)) {
        http_response_code(403);
        echo "Token invalido";
        exit;
    }
}

// Lê payload JSON
$raw = file_get_contents('php://input');
$data = json_decode((string)$raw, true);

if (!is_array($data)) {
    http_response_code(400);
    echo "JSON invalido";
    exit;
}

$eventType = (string)($data['event_type'] ?? '');
$status    = (string)($data['status'] ?? '');
$transactionId = (string)($data['transaction_id'] ?? '');
$value     = (float)($data['value'] ?? 0);
$end2end    = $data['end2end_id'] ?? null;

logTransaction($gatewayCode, $data, "Webhook recebido: {$eventType} / {$status}");

// Precisamos do transaction_id para correlacionar com a fatura
if (empty($transactionId)) {
    http_response_code(200);
    echo "Ignorado";
    exit;
}

// Tabela de correlacao
if (!Capsule::schema()->hasTable('mod_notrevepay_pix')) {
    http_response_code(200);
    echo "Tabela nao encontrada";
    exit;
}

$row = Capsule::table('mod_notrevepay_pix')->where('transaction_id', $transactionId)->first();
if (!$row) {
    http_response_code(200);
    echo "Transacao nao encontrada";
    exit;
}

$invoiceId = (int)$row->invoice_id;

// PIX CASH-IN
if ($eventType === 'pix_cashin') {

    // Atualiza status local
    Capsule::table('mod_notrevepay_pix')->where('transaction_id', $transactionId)->update([
        'status' => $status,
        'end2end_id' => is_string($end2end) ? $end2end : null,
        'updated_at' => date('Y-m-d H:i:s'),
    ]);

    if ($status === 'paid') {
        checkCbInvoiceID($invoiceId, $gatewayCode);

        // Evita duplicidade
        $existing = Capsule::table('tblaccounts')->where('transid', $transactionId)->first();
        if ($existing) {
            http_response_code(200);
            echo "Ja aplicado";
            exit;
        }

        $fee = (float)($data['fee'] ?? 0);
        addInvoicePayment($invoiceId, $transactionId, $value, $fee, $gatewayCode);
        logTransaction($gatewayCode, $data, "Pagamento aplicado (invoice {$invoiceId})");
    }

    http_response_code(200);
    echo "OK";
    exit;
}

// MED (infracao / mediacao) - opcional
if (in_array($eventType, ['med_iniciada', 'med_finalizada'], true)) {
    $monitorar = !empty($GATEWAY['monitorar_med']);

    if (!$monitorar) {
        http_response_code(200);
        echo "Ignorado";
        exit;
    }

    // Atualiza a transacao interna com o estado de MED (apenas monitoramento, sem mexer em pagamento)
    try {
        Capsule::table('mod_notrevepay_pix')->where('transaction_id', $transactionId)->update([
            'med_status' => $status ?: null,
            'med_event' => $eventType ?: null,
            'med_updated_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    } catch (\Throwable $e) {
        // ignora erro de schema/coluna
    }


    // Tenta adicionar nota na fatura (se o localAPI estiver disponivel)
    $descricao  = (string)($data['descricao'] ?? '');
    $createdAt  = (string)($data['created_at'] ?? '');

    $note  = "Notreve Pay - MED\n";
    $note .= ($eventType === 'med_finalizada' ? "Resolucao: SIM\n" : "Resolucao: NAO\n");
    $note .= "Evento: {$eventType}\n";
    $note .= "Status: {$status}\n";
    $note .= "Transacao: {$transactionId}\n";
    $note .= "Valor: {$value}\n";
    if (!empty($createdAt)) {
        $note .= "Data: {$createdAt}\n";
    }
    if (!empty($descricao)) {
        $note .= "Descricao: {$descricao}\n";
    }

    try {
        // Escolhe admin
        $adminUser = $GATEWAY['admin_user'] ?: null;
        if (empty($adminUser)) {
            $adminUser = Capsule::table('tbladmins')->where('disabled', 0)->value('username');
        }

        if (!empty($adminUser)) {
            $res = localAPI('AddInvoiceNote', [
                'invoiceid' => $invoiceId,
                'note' => $note,
            ], $adminUser);

            if (is_array($res) && ($res['result'] ?? '') === 'success') {
                logTransaction($gatewayCode, $data, "MED registrada em nota (invoice {$invoiceId})");
            } else {
                logTransaction($gatewayCode, $data, "MED recebida, mas nao foi possivel criar nota (invoice {$invoiceId})");
            }
        } else {
            logTransaction($gatewayCode, $data, "MED recebida, mas admin_user nao encontrado (invoice {$invoiceId})");
        }
    } catch (\Throwable $e) {
        logTransaction($gatewayCode, $data, "Erro ao registrar MED: " . $e->getMessage());
    }

    http_response_code(200);
    echo "OK";
    exit;
}

http_response_code(200);
echo "Ignorado";
exit;
