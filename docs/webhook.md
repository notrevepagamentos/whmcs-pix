# Webhook

Configure na Notreve Pay:

URL:
`https://SEU-DOMINIO/modules/gateways/callback/notrevepay_pix.php`

## Eventos suportados

### pix_cashin
- paid: confirma pagamento (addInvoicePayment)
- refunded: registra no log e nota (nao estorna automaticamente)
- expired: registra no log e nota

### med_iniciada
Registra abertura de infracao (MED) e salva internamente.

### med_finalizada
Marca a infracao como resolvida (aprovado/negado) e registra nota e log.

## Boas praticas
- Use Webhook Secret (recomendado)
- Garanta acesso publico ao callback (sem WAF bloqueando POST)
