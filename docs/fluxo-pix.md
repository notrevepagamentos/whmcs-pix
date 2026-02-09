# Fluxo de pagamento PIX

1. Cliente abre a fatura no WHMCS
2. Seleciona o gateway **Notreve Pay - PIX**
3. Na fatura aparece o botao **Pagar com PIX**
4. Ao clicar:
   - se nao existir cobranca pendente: cria uma cobranca na Notreve Pay
   - se ja existir pendente: reutiliza e so exibe
5. Cliente paga via app do banco (QR Code / copia e cola)
6. A Notreve Pay envia webhook `pix_cashin` com status `paid`
7. O WHMCS marca a fatura como paga e a tela passa a exibir o status correto

## Anti-duplicidade
- Reload nao cria nova cobranca
- O modulo persiste transaction_id por invoiceid e reaproveita enquanto estiver pendente
