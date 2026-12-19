# Clínica Smile — Luxury Dental & Aesthetic Institute

Plataforma web completa em **PHP 8.2+ (MVC + PDO)** composta por **Site Institucional Público**, **Painel Administrativo (Smile Management)** e **área do cliente Minha Consulta**, entregues **sem senha para avaliação** (acesso demonstrativo aberto, dados fictícios).

> **AMBIENTE DEMONSTRATIVO — TODOS OS DADOS SÃO FICTÍCIOS.**

**Site publicado:** https://clinica-smile.infinityfreeapp.com/
**Repositório:** https://github.com/eidison081/clinica-smile

**Roteiro rápido do avaliador:** abra o site → solicite um agendamento e
guarde o código → no painel (sem senha, demonstração) siga o **Percurso de
avaliação** no dashboard: solicitações → agenda → pacientes → financeiro e
caixa → Minha Consulta em demonstração direta (botão POST com CSRF).

---

## 1. Arquitetura e Organização

```text
clinica-smile/
├── config/                 # Configurações de aplicação, banco e rotas
├── database/
│   ├── migrations/         # Schemas relacionais SQLite e MySQL
│   └── seeds/              # Massa de dados demonstrativos coerentes
├── public/                 # DocumentRoot público (index.php, .htaccess, assets)
├── scripts/                # Utilitários CLI (migrate.php, reset_demo.php)
├── src/
│   ├── Core/               # Router, Request, Response, Database, View, Csrf, Validator
│   ├── Models/             # Modelos PDO com consultas preparadas
│   ├── Services/           # Regras de negócio (Agenda, Solicitações, Financeiro, Dashboard)
│   └── Controllers/        # SiteController, ApiController e Admin/*
├── storage/logs/           # Logs internos fora da área pública
├── tests/                  # Suíte automatizada de integração (tests/run_tests.php)
└── views/                  # Templates públicos, administrativos e parciais
```

---

## 2. Requisitos Mínimos de Servidor

- **PHP 8.2+** (testado em **PHP 8.4.28**)
- Extensões PHP habilitadas:
  - `PDO` + `pdo_sqlite` (padrão zero-config) e/ou `pdo_mysql` (produção MySQL)
  - `json`, `session`, `pcre`, `filter`
  - `mbstring` (declarada como `ext-mbstring` no `composer.json`; se a hospedagem não a tiver, os helpers de texto em `src/Core/Helpers.php` usam fallback UTF-8 seguro)
- Servidor Web compatível:
  - **Apache 2.4+** com `mod_rewrite` habilitado (`public/.htaccess` incluso)
  - **Nginx** com PHP-FPM (`nginx.conf.example` incluso)
  - Ou servidor embutido do PHP para validação local

---

## 3. Execução Local Rápida (SQLite)

1. Inicialize/reinicie o banco demonstrativo (opcional, pois a aplicação também inicializa automaticamente no primeiro acesso):
   ```bash
   php scripts/migrate.php
   ```
2. Suba o servidor apontando o DocumentRoot para `public/`:
   ```bash
   DEMO_OPEN_ACCESS=true php -S 127.0.0.1:8080 -t public
   ```
   (o `DEMO_OPEN_ACCESS=true` é o que abre a demonstração local sem
   senha; sem ele, o padrão do código é fechado e o painel pede login)
3. Acesse:
   - Site Institucional: `http://127.0.0.1:8080/`
   - Agendamento Público: `http://127.0.0.1:8080/agendamento`
   - Painel Smile Management (abre direto, sem senha, com o comando acima): `http://127.0.0.1:8080/admin`
   - Área do cliente Minha Consulta: `http://127.0.0.1:8080/minha-consulta`
   - Demonstração da área do cliente em 1 clique, sem código: botão em `http://127.0.0.1:8080/minha-consulta` (o botão envia `POST /minha-consulta/demonstracao` com CSRF; abrir a rota por GET não entra nem altera dados)

## Acesso sem senha para avaliação

**O professor não precisa de senha nem código para analisar o sistema.**

- Site público: aberto.
- Painel administrativo: `GET /admin` abre direto, com acesso total
  demonstrativo (agenda, pacientes, profissionais, procedimentos,
  solicitações, finanças e caixa). `/admin/login` apenas redireciona para
  `/admin`; sair do painel não bloqueia o retorno.
- Minha Consulta: o botão **“Ver demonstração da área do cliente — sem
  código”** entra direto na
  consulta fictícia de Clara Bittencourt. O fluxo real do cliente, com
  código de acompanhamento + telefone/e-mail, continua disponível abaixo
  do botão.

Isso é controlado por `DEMO_OPEN_ACCESS`. **O padrão do código é
`false` (fechado)**: sem a variável no ambiente, o painel exige login e
a Minha Consulta exige código+telefone. A **demo pública publicada
define `DEMO_OPEN_ACCESS=true` explicitamente** no `.env` do hosting
(o `.env.example` traz esse valor justamente para a demonstração).

> **Segurança:** acesso aberto é somente para demonstração/avaliação com
> dados fictícios. **Em produção, mantenha `DEMO_OPEN_ACCESS=false`**
> (ou remova a variável) para o login do painel (perfis Gestor total e
> Avaliador somente leitura, cujas senhas são definidas só por variáveis
> de ambiente) e o código+telefone na área do cliente. Nunca publique
> dados reais com o acesso aberto ligado.

**Content-Security-Policy:** toda resposta HTML leva CSP
(`src/Core/Response.php`) compatível com o layout: scripts só da própria
origem + inline com nonce por requisição (sem `unsafe-inline` em
`script-src`; handlers inline removidos), estilos próprios + Google
Fonts, fontes de `fonts.gstatic.com`, imagens próprias/`data:`, fetch só
para a própria origem, `object-src 'none'` e `frame-ancestors 'self'`.
Atributos `style=""` legados são liberados só via `style-src-attr`.

## Fluxo de caixa (como ler)

Em **Financeiro** cada contrato mostra, lado a lado: **valor total** do procedimento,
**sinal / já pago** (entrada + parcelas recebidas) e **falta** (saldo até quitar),
com status **Pendente**, **Sinal pago** ou **Quitado**. As entradas do caixa nascem
automaticamente dos pagamentos registrados; despesas são lançadas manualmente.

## Área do cliente — Minha Consulta

Ao enviar a solicitação em `/agendamento`, o cliente recebe um **código de
acompanhamento** (ex.: `SMILE-8K4P2QX7`). Em `/minha-consulta`, com esse código
+ telefone ou e-mail do cadastro, ele vê somente os próprios dados:
procedimento, data, horário, especialista, status, valor total, sinal/já pago,
quanto falta e histórico de pagamentos. Não há pagamento online: os valores
são registrados pela clínica no painel e refletidos na área do cliente.

Logado, a área funciona como **confirmação**: selo de status, resumo do que
está marcado, linha do tempo (Solicitado → Confirmado → Sinal registrado →
Consulta), botão **Adicionar à agenda** (arquivo `.ics`) e **Imprimir
confirmação**.

No cantinho de todo o site ficam o **botão de WhatsApp** e o **Assistente
Smile** (assistente virtual demonstrativo, respostas locais sem API externa —
não é atendimento ao vivo). Logado na Minha Consulta, o assistente responde
com o que está marcado e quanto falta, só com os dados do próprio cliente, e
o WhatsApp abre com mensagem já identificada pelo código de acompanhamento.
O número exibido é demonstrativo; para trocar pelo real, edite **um único
lugar**: `clinic.whatsapp` e `clinic.whatsapp_number` em `config/app.php`
(rodapé, contato, botão flutuante e assistente leem de lá).

Cliente demonstrativo (dados fictícios) para apresentação: use o botão
**“Ver demonstração da área do cliente — sem código”** em
`/minha-consulta` (Clara Bittencourt, facetas, sinal pago e saldo
restante). O código `SMILE-DEMO2026` + telefone `(11) 99812-3002`
continuam válidos apenas para demonstrar o fluxo real do cliente.

Para restaurar os dados demonstrativos originais a qualquer momento:
```bash
php scripts/reset_demo.php
```

---

## 4. Preparação para Publicação em Produção (MySQL / Hospedagem PHP)

1. Copie `.env.example` para `.env` na raiz do projeto (fora de `public/`) e **desligue o acesso aberto**:
   ```ini
   DEMO_OPEN_ACCESS=false
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://seu-dominio-real.com

   DB_DRIVER=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=clinica_smile
   DB_USERNAME=usuario_db
   DB_PASSWORD=senha_forte
   DB_CHARSET=utf8mb4
   ```
2. Importe o schema MySQL `database/migrations/001_schema_mysql.sql` no banco de dados criado e execute:
   ```bash
   php scripts/migrate.php
   ```
3. Configure o **DocumentRoot** do domínio para a pasta `public/` (garantindo que `src/`, `config/`, `database/`, `storage/` e `.env` permaneçam inacessíveis via HTTP).
4. Verifique permissões de escrita em `storage/logs/` (e em `database/` caso utilize SQLite em produção).
5. Em Apache, certifique-se de que `AllowOverride All` está ativo para que `public/.htaccess` processe as URLs amigáveis e bloqueie arquivos sensíveis. Em Nginx, utilize `nginx.conf.example` como base.

---

## 5. Suíte de Testes Automatizados

Execute os testes de integração (não são E2E de navegador) (cobrindo rotas GET, CSRF, CRUD de pacientes, exclusão controlada, profissionais, procedimentos, API de horários, solicitação pública, aprovação, bloqueio de conflito, reagendamento, cancelamento, contratos com pagamento parcial, despesas, dashboard e exportação CSV):

```bash
php tests/run_tests.php
```


### Última rodada de auditoria (18/12/2026)

- Agenda: transições de status validadas no backend; concluído/cancelado/ausência só voltam por reativação explícita atômica com revalidação de disponibilidade; bloqueios não conflitam com consultas; reagendamento recusa atendimentos encerrados.
- Reset da demonstração escolhe vaga real futura via `ScheduleService` (sem horário fixo).
- Dashboard: próximos atendimentos sem horários passados (fuso America/Sao_Paulo).
- Rate limit persistente (contato e Minha Consulta) com janelas atômicas SQLite/MySQL, identificadores em SHA-256; redirect CSRF só interno; duplicidade de pacientes tratada no CRUD; FK nas tabelas auxiliares da Minha Consulta; migrations com lock (flock/GET_LOCK) e recuperação de falha.
- Dependência `ext-mbstring` declarada no `composer.json`, com helpers de fallback UTF-8.
- Resultados reais: `php tests/run_tests.php` **127/127** (inclui concorrência com processos reais no SQLite); MySQL/MariaDB 10.11 local executado de verdade — migrations 001–005, seed, contato com rate limit concorrente (12 processos → 5 aceitos), transição/reativação e reset demo OK. Playwright (Chromium) nos fluxos home/contato/agendamento/painel/mensagens/agenda/Minha Consulta demo: 9/10; único erro de console foi Google Fonts via proxy do ambiente de teste, não da aplicação.

### Auditoria final de avaliação (19/12/2026)

- **Percurso de avaliação** no dashboard do painel: 7 links reais na ordem da jornada — site público, testar agendamento, solicitações recebidas, agenda, pacientes, financeiro e caixa e Minha Consulta em demonstração direta (`/minha-consulta/demonstracao`).
- Jornada completa executada em navegador (Chromium/Playwright, banco temporário): home → agendamento com horário real → código de acompanhamento (solicitação pendente, sem confirmação automática) → solicitação no painel → aprovação com profissional da especialidade → agenda → contrato com pagamento parcial (R$ 1.000, sinal R$ 400, saldo R$ 600) → relatórios/caixa → Minha Consulta com código+telefone mostrando só os dados do próprio cliente → demonstração em um clique. **22/22 verificações**, incluindo ausência de rolagem horizontal em 360/390/430/768/1440px (home e painel).
- O antigo **9/10 do Playwright** foi investigado: a única falha é o carregamento do Google Fonts no ambiente de teste (`ERR_TUNNEL_CONNECTION_FAILED`, proxy externo), não da aplicação. As fontes têm fallback local (Georgia/serif e system sans), então a página permanece legível sem a rede externa. Nenhum outro erro de console.
- Correção de usabilidade: a tabela acessível (sr-only) do gráfico do dashboard estourava a largura em 360px; corrigida com `table-layout:fixed`.
- Resultados reais desta rodada: `php tests/run_tests.php` **129/129**; MariaDB 10.11 local executado — migrations 001–005, seed (10 pacientes), home/painel 200 e demonstração 302.

### Hardening demo/CSP (19/12/2026)

- `DEMO_OPEN_ACCESS` passou a ser **fechado por padrão** (`false` em
  `config/app.php` e `src/Core/Auth.php`); a demo pública define
  `=true` explicitamente no `.env` do hosting (`.env.example` documenta).
  Teste novo prova, em processo sem a variável, que o padrão é fechado.
- CSP com nonce em todas as respostas (ver seção de acesso); handlers
  inline (`onclick`/`onsubmit`) removidos em favor de listeners.
  Navegador real (Chromium headless, cópia local com
  `DEMO_OPEN_ACCESS=true`): home, agendamento, painel e Minha Consulta
  demonstração carregaram com **0 violações de CSP**; único erro de
  console foi o Google Fonts pelo proxy do ambiente de teste
  (`ERR_TUNNEL_CONNECTION_FAILED`, já conhecido), com fallback local.
- Financeiro sem alteração; regressões novas: contrato iniciado em
  31/01 com vencimentos 31/01 → 28/02 → 31/03 → 30/04 somando
  R$ 1.000,99 em centavos e pagamento de R$ 250,25 separando recebido e
  saldo exatos.
- Resultado real: `php tests/run_tests.php` **133/133**. Para publicar
  esta versão no hosting da demo, garanta `DEMO_OPEN_ACCESS=true` no
  `.env` de lá antes de extrair o ZIP, senão o painel passa a pedir
  login (comportamento seguro por padrão).

### Auditoria demo POST + pagamento idempotente (19/12/2026)

- **Rota de demonstração sem escrita por GET**: entrar na demonstração
  restaura a consulta fictícia (escrita no banco), então
  `/minha-consulta/demonstracao` aceita somente **POST com CSRF**
  (validado pelo Router). Os botões da Minha Consulta e do Percurso de
  avaliação enviam o formulário em 1 clique, sem código e sem senha;
  GET na rota retorna 404 e não altera nada. A restauração continua
  transacional (rollback em falha) e repetível sem duplicar dados.
- **Pagamento idempotente**: o modal de recebimento gera uma chave de
  idempotência por abertura (migration `006_payments_idempotency_key`,
  SQLite e MySQL, índice único quando presente). Reenvio do mesmo
  formulário (duplo clique/refresh/retry) devolve o pagamento já
  gravado, sem duplicar lançamento nem saldo.
- Resultado real desta rodada: `php tests/run_tests.php` **143/143**
  (8 testes novos: GET sem alteração, POST sem/com CSRF inválido
  rejeitado, POST válido, repetição segura, rollback forçado,
  recuperação após falha e idempotência de pagamento). Sintaxe PHP de
  todos os arquivos OK. MySQL não reexecutado nesta rodada (migration
  006 MySQL com guarda de `information_schema`, a conferir na próxima
  publicação). **Sem deploy nesta rodada.**
