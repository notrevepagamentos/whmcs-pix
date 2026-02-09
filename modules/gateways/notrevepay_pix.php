<?php
/**
 * Notreve Pay PIX - WHMCS Payment Gateway Module
 * Versao: 1.0.1
 *
 * Mudancas principais:
 * - Nao cria cobranca em reload
 * - Botao "Pagar com PIX" dentro da fatura
 * - Reaproveita a mesma cobranca pendente
 * - Sem abrir em nova aba
 * - Polling leve para atualizar automaticamente quando pago
 * - Suporte a MED (monitoramento) com registro/nota
 *
 * Docs: https://docs.notrevepay.com.br
 */

use WHMCS\Database\Capsule;

/**
 * Endpoint interno (nao e callback): usado apenas para consultar status/PIX existente.
 * IMPORTANTE: este endpoint NAO cria cobranca.
 */
if (!defined('WHMCS')) {
    header('access-control-allow-origin: *');

    require_once __DIR__ . '/../../init.php';
    $whmcs->load_function('gateway');

    $gatewayCode = 'notrevepay_pix';
    $GATEWAY = getGatewayVariables($gatewayCode);

    if (empty($GATEWAY['type'])) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Gateway nao encontrado/nao ativado.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $action = $_GET['action'] ?? 'status';
    $invoiceId = isset($_GET['invoiceid']) ? (int)$_GET['invoiceid'] : 0;

    if ($invoiceId <= 0) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'invoiceid invalido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Valida token do link (opcional, mas recomendado)
    $linkToken = (string)($_GET['t'] ?? '');
    $secret = trim((string)($GATEWAY['webhook_secret'] ?? ''));
    if (!empty($secret)) {
        $expected = hash_hmac('sha256', (string)$invoiceId, $secret);
        if (!hash_equals($expected, $linkToken)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Token invalido.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    // Somente status/consulta
    if ($action !== 'status') {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Acao nao suportada.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        notrevepay_pix_ensure_table();

        $row = Capsule::table('mod_notrevepay_pix')
            ->where('invoice_id', $invoiceId)
            ->orderByDesc('id')
            ->first();

        $invoiceStatus = (string)Capsule::table('tblinvoices')->where('id', $invoiceId)->value('status');
        $paid = (strtolower($invoiceStatus) === 'paid');

        $qrcodeBase64 = $row ? (string)$row->qrcode_base64 : '';

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => true,
            'invoiceid' => $invoiceId,
            'invoice_status' => $invoiceStatus,
            'paid' => $paid,
            'transaction_id' => $row ? (string)$row->transaction_id : null,
            'status' => $row ? (string)$row->status : null,
            'qrcode' => $row ? (string)$row->qrcode : null,
            'qrcode_image_data_uri' => (!empty($qrcodeBase64) ? ('data:image/png;base64,' . $qrcodeBase64) : null),
            'med_status' => $row ? (string)($row->med_status ?? '') : null,
        ], JSON_UNESCAPED_UNICODE);
        exit;

    } catch (\Throwable $e) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Erro: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

/**
 * Configuracao do gateway no WHMCS.
 */
function notrevepay_pix_config()
{
    return [
        'FriendlyName' => [
            'Type'  => 'System',
            'Value' => 'Notreve Pay - PIX',
        ],
        'nota' => [
            'FriendlyName' => 'Sobre o modulo',
            'Description'  => "
                <div style='padding:10px 12px;border:1px solid #e5e7eb;border-radius:8px'>
                    <strong>Notreve Pay - Modulo PIX (v1.0.1)</strong><br>
                    Desenvolvido por <strong>Notreve Pagamentos LTDA</strong>.<br><br>
                    <em>Modulo de boleto sera lancado em breve.</em><br><br>
                    Documentacao: <a href='https://docs.notrevepay.com.br' target='_blank'>docs.notrevepay.com.br</a>
                </div>
            ",
        ],
        'api_base' => [
            'FriendlyName' => 'Base URL API',
            'Type' => 'text',
            'Size' => '60',
            'Default' => 'https://api.notrevepay.com.br/v2',
            'Description' => 'Padrao: https://api.notrevepay.com.br/v2',
        ],
        'bearer_token' => [
            'FriendlyName' => 'Bearer Token',
            'Type' => 'password',
            'Size' => '80',
            'Description' => 'Token para Authorization: Bearer SEU_TOKEN. (API v2)',
        ],
        'user_agent' => [
            'FriendlyName' => 'User-Agent obrigatorio',
            'Type' => 'text',
            'Size' => '100',
            'Description' => 'Obrigatorio na Notreve Pay: "RAZAO SOCIAL | email@dominio". Requisicoes sem isso sao bloqueadas.',
        ],
        'webhook_secret' => [
            'FriendlyName' => 'Segredo (recomendado)',
            'Type' => 'password',
            'Size' => '60',
            'Description' => 'Usado para validar webhooks e consultas internas. Defina um segredo e mantenha privado.',
        ],
        'admin_user' => [
            'FriendlyName' => 'Admin (para localAPI)',
            'Type' => 'text',
            'Size' => '40',
            'Description' => 'Opcional: username de admin do WHMCS. Se vazio, o modulo tenta selecionar automaticamente.',
        ],
        'monitorar_med' => [
            'FriendlyName' => 'Monitorar MED (infracao)',
            'Type' => 'yesno',
            'Description' => 'Se marcado, o callback registra med_iniciada/med_finalizada no log do WHMCS e adiciona nota na fatura (quando possivel).',
        ],
    ];
}

/**
 * HTML exibido na fatura.
 */
function notrevepay_pix_link($params)
{
    try {
        notrevepay_pix_ensure_table();

        $invoiceId = (int)$params['invoiceid'];
        $invoiceStatus = (string)($params['status'] ?? '');
        $isPaid = (strtolower($invoiceStatus) === 'paid');

        $systemurl = rtrim((string)$params['systemurl'], '/');
        $secret = trim((string)$params['webhook_secret']);
        $t = !empty($secret) ? hash_hmac('sha256', (string)$invoiceId, $secret) : '';
        $statusUrl = $systemurl . '/modules/gateways/notrevepay_pix.php?action=status&invoiceid=' . $invoiceId . (!empty($t) ? ('&t=' . $t) : '');

        // Busca ultima transacao ligada a esta fatura
        $row = Capsule::table('mod_notrevepay_pix')
            ->where('invoice_id', $invoiceId)
            ->orderByDesc('id')
            ->first();

        // Se o usuario clicou no botao "Pagar com PIX", cria APENAS se nao existir pendente
        $shouldCreate = (
            isset($_POST['notrevepay_pix_action'])
            && (string)$_POST['notrevepay_pix_action'] === 'create'
            && (int)($_POST['invoiceid'] ?? 0) === $invoiceId
        );

        if (!$isPaid && $shouldCreate) {
            // Revalida: se ja existe pendente, reaproveita
            $pending = Capsule::table('mod_notrevepay_pix')
                ->where('invoice_id', $invoiceId)
                ->whereIn('status', ['pending', 'created'])
                ->orderByDesc('id')
                ->first();

            if (!$pending) {
                $invoice = [
                    'invoiceid' => $invoiceId,
                    'total' => (float)$params['amount'],
                    'description' => 'Fatura WHMCS #' . $invoiceId,
                ];
                notrevepay_pix_create_cashin($params, $invoice);
            }

            // Recarrega a row apos criar
            $row = Capsule::table('mod_notrevepay_pix')
                ->where('invoice_id', $invoiceId)
                ->orderByDesc('id')
                ->first();
        }

        $html = "";
        $html .= "<div style='margin:10px 0 6px 0'><strong>PIX (Notreve Pay)</strong></div>";

        if ($isPaid) {
            $html .= "<div class='alert alert-success' style='margin-top:10px'>✅ Pagamento confirmado. Esta fatura ja esta marcada como <strong>Paga</strong>.</div>";
            return $html;
        }

        // Se nao existe cobranca ainda, mostra botao (nao cria automaticamente)
        if (!$row || empty($row->qrcode) || empty($row->transaction_id)) {
            $token = '';
            if (function_exists('generate_token')) {
                $token = generate_token('plain');
            }

            $html .= "<div class='alert alert-info' style='margin-top:10px'>Clique no botao abaixo para gerar o PIX desta fatura.</div>";
            $html .= "<form method='post' action='' style='margin-top:10px'>";
            if (!empty($token)) {
                $html .= "<input type='hidden' name='token' value='" . htmlentities($token) . "'>";
            }
            $html .= "<input type='hidden' name='invoiceid' value='" . (int)$invoiceId . "'>";
            $html .= "<input type='hidden' name='notrevepay_pix_action' value='create'>";
            $html .= "<button type='submit' class='btn btn-success'>💠 Pagar com PIX</button>";
            $html .= "</form>";
            return $html;
        }

        // Existe cobranca: mostra QR e copia/cola (reutiliza sempre)
        $qrcode = (string)$row->qrcode;
        $qrcodeBase64 = (string)$row->qrcode_base64;
        $imgDataUri = !empty($qrcodeBase64) ? ('data:image/png;base64,' . $qrcodeBase64) : '';

        if (!empty($imgDataUri)) {
            $html .= "<div style='background:#fff;display:inline-block;padding:10px;border-radius:12px;border:1px solid #e5e7eb'>";
            $html .= "<img width='220' height='220' alt='QR Code PIX' src='" . htmlentities($imgDataUri) . "'>";
            $html .= "</div>";
        }

        $safe = htmlentities($qrcode);
        $html .= "<div style='margin-top:10px'><textarea readonly style='width:100%;max-width:520px;height:110px;border-radius:10px;border:1px solid #cbd5e1;padding:10px;font-size:12px;box-sizing:border-box'>{$safe}</textarea></div>";
        $html .= "<div style='margin-top:8px'><button type='button' class='btn btn-success' onclick=\"navigator.clipboard.writeText(" . json_encode($qrcode) . ")\">Copiar PIX</button></div>";
        $html .= "<div id='notrevepayPixStatus' style='margin-top:10px' class='alert alert-warning'>Aguardando pagamento... (atualiza automaticamente)</div>";

        // Polling leve: se pago, recarrega a fatura e o WHMCS exibe como Paid.
        $html .= "<script>(function(){\n";
        $html .= "  var url=" . json_encode($statusUrl) . ";\n";
        $html .= "  var el=document.getElementById('notrevepayPixStatus');\n";
        $html .= "  function tick(){\n";
        $html .= "    fetch(url,{credentials:'same-origin'})\n";
        $html .= "      .then(function(r){return r.json();})\n";
        $html .= "      .then(function(j){\n";
        $html .= "        if(!j || !j.success) return;\n";
        $html .= "        if(j.paid){\n";
        $html .= "          if(el){el.className='alert alert-success'; el.textContent='✅ Pagamento confirmado. Atualizando...';}\n";
        $html .= "          setTimeout(function(){window.location.reload();},1200);\n";
        $html .= "          return;\n";
        $html .= "        }\n";
        $html .= "        if(el){\n";
        $html .= "          var extra = j.med_status ? (' • MED: '+j.med_status) : '';\n";
        $html .= "          el.textContent='Aguardando pagamento...'+extra;\n";
        $html .= "        }\n";
        $html .= "      })\n";
        $html .= "      .catch(function(){ /* ignora */ });\n";
        $html .= "  }\n";
        $html .= "  tick();\n";
        $html .= "  setInterval(tick, 8000);\n";
        $html .= "})();</script>";

        return $html;

    } catch (\Throwable $e) {
        return "<div class='alert alert-danger'>Erro no modulo Notreve Pay PIX: " . htmlentities($e->getMessage()) . "</div>";
    }
}

/**
 * ===== Helpers internos =====
 */

function notrevepay_pix_ensure_table()
{
    if (!class_exists('\\WHMCS\\Database\\Capsule')) {
        return;
    }

    $schema = Capsule::schema();

    // Cria tabela se nao existir
    if (!$schema->hasTable('mod_notrevepay_pix')) {
        $schema->create('mod_notrevepay_pix', function ($table) {
            $table->increments('id');
            $table->integer('invoice_id')->index();
            $table->string('transaction_id', 128)->unique();
            $table->string('status', 32)->default('pending')->index();
            $table->decimal('value', 11, 2)->default(0);
            $table->text('qrcode')->nullable();
            $table->longText('qrcode_base64')->nullable();
            $table->string('end2end_id', 64)->nullable();

            // Campos de MED (monitoramento)
            $table->string('med_status', 32)->nullable()->index(); // aberto | aprovado | negado
            $table->string('med_event', 32)->nullable(); // med_iniciada | med_finalizada
            $table->timestamp('med_updated_at')->nullable();

            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        return;
    }

    // "Migracao" leve: adiciona colunas novas se o modulo foi atualizado
    try {
        if (!$schema->hasColumn('mod_notrevepay_pix', 'med_status')) {
            $schema->table('mod_notrevepay_pix', function ($table) {
                $table->string('med_status', 32)->nullable()->index();
            });
        }
        if (!$schema->hasColumn('mod_notrevepay_pix', 'med_event')) {
            $schema->table('mod_notrevepay_pix', function ($table) {
                $table->string('med_event', 32)->nullable();
            });
        }
        if (!$schema->hasColumn('mod_notrevepay_pix', 'med_updated_at')) {
            $schema->table('mod_notrevepay_pix', function ($table) {
                $table->timestamp('med_updated_at')->nullable();
            });
        }
    } catch (\Throwable $e) {
        // sem fatal
    }
}

function notrevepay_pix_http($baseUrl, $path, array $headers, $method = 'GET', $body = null)
{
    $url = rtrim($baseUrl, '/') . '/' . ltrim($path, '/');

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

    $method = strtoupper($method);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    } elseif ($method !== 'GET') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
    }

    $headerLines = [];
    foreach ($headers as $k => $v) {
        if (is_int($k)) $headerLines[] = $v;
        else $headerLines[] = $k . ': ' . $v;
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headerLines);

    $resp = curl_exec($ch);
    $err  = curl_error($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [$code, $resp, $err];
}

function notrevepay_pix_create_cashin($params, array $invoice)
{
    $baseUrl = trim((string)$params['api_base']);
    $token = trim((string)$params['bearer_token']);
    $userAgent = trim((string)$params['user_agent']);

    if (empty($baseUrl) || empty($token) || empty($userAgent)) {
        throw new \Exception('Configuracao incompleta: api_base, bearer_token e user_agent sao obrigatorios.');
    }

    $systemurl = rtrim((string)$params['systemurl'], '/');
    $secret = trim((string)$params['webhook_secret']);
    $cbToken = !empty($secret) ? hash_hmac('sha256', 'whmcs_webhook', $secret) : '';
    $webhookUrl = $systemurl . '/modules/gateways/callback/notrevepay_pix.php' . (!empty($cbToken) ? ('?t=' . $cbToken) : '');

    $payload = [
        'value' => (float)$invoice['total'],
        'description' => (string)$invoice['description'],
        'webhook_url' => $webhookUrl,
    ];

    $headers = [
        'User-Agent' => $userAgent,
        'Authorization' => 'Bearer ' . $token,
        'Content-Type' => 'application/json',
        'Accept' => 'application/json',
    ];

    [$status, $resp, $err] = notrevepay_pix_http($baseUrl, '/pix/cashin', $headers, 'POST', json_encode($payload));

    if ($status < 200 || $status >= 300) {
        $msg = 'HTTP ' . $status . ' ao criar PIX.';
        if (!empty($err)) $msg .= ' cURL: ' . $err;
        throw new \Exception($msg . ' Resposta: ' . substr((string)$resp, 0, 500));
    }

    $json = json_decode((string)$resp, true);
    if (!is_array($json) || empty($json['success'])) {
        throw new \Exception('Resposta inesperada da API ao criar PIX: ' . substr((string)$resp, 0, 500));
    }

    $data = $json['data'] ?? [];
    $transactionId = (string)($data['transaction_id'] ?? '');
    $qrcode = (string)($data['qrcode'] ?? '');
    $qrcodeBase64 = (string)($data['qrcode_base64'] ?? '');
    $statusStr = (string)($data['status'] ?? 'pending');

    if (empty($transactionId) || empty($qrcode)) {
        throw new \Exception('API retornou sem transaction_id/qrcode.');
    }

    Capsule::table('mod_notrevepay_pix')->insert([
        'invoice_id' => (int)$invoice['invoiceid'],
        'transaction_id' => $transactionId,
        'status' => $statusStr,
        'value' => (float)$invoice['total'],
        'qrcode' => $qrcode,
        'qrcode_base64' => $qrcodeBase64,
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);

    return [
        'transaction_id' => $transactionId,
        'status' => $statusStr,
        'qrcode' => $qrcode,
        'qrcode_base64' => $qrcodeBase64,
    ];
}
