# Instalacao

## Passo a passo
1. Extraia o ZIP do modulo
2. Copie as pastas **modules/** e **includes/** para a raiz do WHMCS (mesma pasta onde existe o arquivo index.php do WHMCS)
3. No painel WHMCS:
   - Setup -> Payments -> Payment Gateways
   - Ative **Notreve Pay - PIX**

## Arquivos instalados
- modules/gateways/notrevepay_pix.php
- modules/gateways/callback/notrevepay_pix.php
- modules/gateways/notrevepay_pix/ (logo, assets, whmcs.json)
- includes/hooks/create_notrevepay_pix.php

## Teste rapido
- Crie uma fatura
- Selecione o gateway "Notreve Pay - PIX"
- Clique em **Pagar com PIX** e confirme que aparece QR Code + copia e cola
