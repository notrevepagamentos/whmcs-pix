# Notreve Pay – PIX para WHMCS

Módulo oficial de pagamento PIX para WHMCS integrado à Notreve Pay.

Permite gerar cobranças PIX diretamente na fatura, com atualização automática
de status via webhook, sem redirecionamentos externos e sem cobranças duplicadas.

---

## ✨ Funcionalidades

- Geração de PIX direto na fatura
- Botão "Pagar com PIX"
- QR Code + Copia e Cola
- Anti-duplicidade (idempotência)
- Atualização automática da fatura após pagamento
- Suporte a Webhooks de pagamento
- Monitoramento de MED (infrações PIX)
- Logs completos no WHMCS

---

## 📦 Requisitos

- WHMCS 8.x ou superior
- PHP 7.4+
- Conta ativa na Notreve Pay
- Token de API válido

---

## 🚀 Instalação rápida

1. Baixe o módulo
2. Envie a pasta `modules/` para a raiz do WHMCS
3. Acesse:
   - Setup → Payments → Payment Gateways
4. Ative **Notreve Pay - PIX**
5. Configure o Token e User-Agent

📘 Guia completo: [docs/instalacao.md](docs/instalacao.md)

---

## 🔗 Webhook

Configure o webhook na Notreve Pay apontando para:

