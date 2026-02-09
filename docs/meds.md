# MED (Infracoes PIX)

O modulo suporta os eventos:
- med_iniciada
- med_finalizada

## O que o modulo faz
- Registra log no WHMCS (logTransaction)
- Atualiza o status MED internamente (para auditoria)
- Opcionalmente cria nota na fatura

## O que o modulo NAO faz
- Nao cancela fatura automaticamente
- Nao estorna automaticamente

Motivo: MED pode ser disputa/avaliacao e nao deve alterar financeiro sem validacao operacional.
