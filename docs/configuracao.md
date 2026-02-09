# Configuracao

Acesse: Setup -> Payments -> Payment Gateways -> Notreve Pay - PIX

## Campos
- Bearer Token: token de API da Notreve Pay
- User-Agent: obrigatorio no formato `RAZAO SOCIAL | email@dominio`
- Webhook Secret: opcional (recomendado). Se preenchido, o callback valida a assinatura/secret do webhook.
- Monitorar MED: opcional. Quando ativado, registra e anota eventos med_iniciada e med_finalizada na fatura (sem estornar automaticamente).

## Observacoes
- Sem User-Agent valido a Notreve Pay pode recusar a requisicao.
- O modulo evita criacao duplicada: 1 fatura = 1 cobranca PIX pendente.
