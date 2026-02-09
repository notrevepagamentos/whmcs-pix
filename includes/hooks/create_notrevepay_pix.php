<?php
if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

/**
 * Merge field {codigo_pix} para e-mails de fatura.
 * IMPORTANTE: nao cria cobranca automaticamente (evita duplicidade/reload).
 * - Se ja existir PIX pendente: envia QR + copia-e-cola
 * - Se nao existir: envia instrucoes para acessar a fatura e clicar em "Pagar com PIX"
 */
add_hook('EmailPreSend', 1, function ($vars) {
    $mergeFields = [];
    $emailTemplate = $vars['messagename'] ?? '';
    $invoiceId = (int)($vars['relid'] ?? 0);

    $targetTemplates = [
        'Invoice Created',
        'Invoice Payment Reminder',
        'First Invoice Overdue Notice',
        'Second Invoice Overdue Notice',
        'Third Invoice Overdue Notice',
    ];

    if (!in_array($emailTemplate, $targetTemplates, true) || $invoiceId <= 0) {
        return [];
    }

    $systemUrl = rtrim(\App::getSystemUrl(), '/');
    $invoiceUrl = $systemUrl . '/viewinvoice.php?id=' . $invoiceId;

    // Token opcional (se existir segredo no modulo)
    $gateway = getGatewayVariables('notrevepay_pix');
    $secret = trim((string)($gateway['webhook_secret'] ?? ''));
    $t = !empty($secret) ? hash_hmac('sha256', (string)$invoiceId, $secret) : '';

    // Consulta apenas PIX existente (nao cria)
    $jsonUrl = $systemUrl . '/modules/gateways/notrevepay_pix.php?action=status&invoiceid=' . $invoiceId . '&json=1' . (!empty($t) ? ('&t=' . $t) : '');

    $resp = '';
    try {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $jsonUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        $resp = (string)curl_exec($ch);
        curl_close($ch);
    } catch (\Throwable $e) {
        // segue sem PIX
    }

    $result = json_decode((string)$resp, true);
    $code = (is_array($result) && !empty($result['success'])) ? (string)($result['qrcode'] ?? '') : '';
    $img  = (is_array($result) && !empty($result['success'])) ? (string)($result['qrcode_image_data_uri'] ?? '') : '';

    if (!empty($code)) {
        $html = "<div style='text-align:center'>";
        if (!empty($img)) {
            $html .= "<img width='320' height='320' alt='QR Code PIX' src='" . htmlentities($img) . "'><br>";
        }
        $html .= "<h2 style='font-size:16px;color:#000'>Pague via PIX (Notreve Pay)</h2>";
        $html .= "<div style='font-size:13px;color:#000'>Copie e cole o codigo abaixo no seu app:</div>";
        $html .= "<div style='font-size:12px;word-break:break-all;background:#f5f5f5;border:1px solid #ddd;border-radius:8px;padding:10px;margin:10px auto;max-width:560px;text-align:left'><strong>" . htmlentities($code) . "</strong></div>";
        $html .= "<div style='margin-top:12px;font-size:13px'><a href='" . htmlentities($invoiceUrl) . "' target='_blank'>Abrir fatura</a></div>";
        $html .= "<div style='margin-top:10px;font-size:12px;color:#6b7280'>© 2026 Notreve Pagamentos</div>";
        $html .= "</div>";

        $mergeFields['codigo_pix'] = $html;
        return ['mergefields' => $mergeFields];
    }

    // Sem PIX existente: instrucoes
    $html = "<div style='text-align:left'>";
    $html .= "<strong>Pagamento via PIX (Notreve Pay)</strong><br>";
    $html .= "Para gerar o QR Code e pagar, acesse a sua fatura e clique em <strong>Pagar com PIX</strong>.<br>";
    $html .= "<a href='" . htmlentities($invoiceUrl) . "' target='_blank'>Abrir fatura</a>";
    $html .= "<div style='margin-top:10px;font-size:12px;color:#6b7280'>© 2026 Notreve Pagamentos</div>";
    $html .= "</div>";

    $mergeFields['codigo_pix'] = $html;
    return ['mergefields' => $mergeFields];
});
