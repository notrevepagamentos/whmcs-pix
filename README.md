# Notreve Pay – PIX para WHMCS

Modulo oficial de pagamento PIX para WHMCS integrado a Notreve Pay.

- Gera PIX direto na fatura (botao "Pagar com PIX")
- Reutiliza cobranca pendente (nao duplica PIX em reload)
- Confirma automaticamente via webhook (pix_cashin)
- Suporta MED (med_iniciada / med_finalizada) para monitoramento e auditoria
- Logs completos no WHMCS

## Requisitos
- WHMCS 8.x+
- PHP 7.4+
- Conta ativa na Notreve Pay
- Token de API (Bearer)

## Instalacao (copiar na raiz do WHMCS)
1. Baixe o ZIP da release deste repositorio
2. Extraia e envie as pastas **modules/** e **includes/** para a raiz do seu WHMCS
3. No WHMCS: Setup -> Payments -> Payment Gateways
4. Ative **Notreve Pay - PIX**
5. Configure Token, User-Agent e (opcional) Webhook Secret

Guias:
- Instalacao: docs/instalacao.md
- Configuracao: docs/configuracao.md
- Webhook: docs/webhook.md
- Fluxo PIX: docs/fluxo-pix.md
- MED: docs/meds.md
- FAQ: docs/faq.md

## Webhook (Notreve Pay)
Aponte o webhook para:

`https://SEU-DOMINIO/modules/gateways/callback/notrevepay_pix.php`

Eventos suportados:
- pix_cashin: paid, refunded, expired
- med_iniciada
- med_finalizada

## Versao
- v1.0.1

## Licenca
MIT © 2026 Notreve Pagamentos LTDA
