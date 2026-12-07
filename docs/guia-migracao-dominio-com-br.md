# Guia de migração do domínio para auteliemodapet.com.br

Havia duas instalações WordPress na mesma conta, não uma loja só com a pasta errada.

| Instalação | Caminho no Softaculous | Banco | Endereço antes deste corte |
| --- | --- | --- | --- |
| Original | `/home2/vini8650/public_html` | `vini8650_wp643` | `https://auteliemodapet.online` |
| Clone do `.com.br` | `/home2/vini8650/auteliemodapet.com.br` | `vini8650_wp470` | `https://auteliemodapet.com.br` |

O `wp-config.php` de `public_html` aponta para `vini8650_wp643`. O banco `vini8650_wp470` já estava com `siteurl` e `home` em `https://auteliemodapet.com.br` antes de qualquer SQL deste corte. Esse banco não foi alterado.

O que este corte fez foi outro caminho: apontou o domínio `.com.br` para `public_html` e reescreveu o banco da loja original. As duas telas do instalador (caminho `auteliemodapet.com.br` e caminho `public_html`, as duas com URL `https://auteliemodapet.com.br`) são esses dois registros. O preview igual nas duas aparece porque, depois da troca de document root, o hostname `.com.br` passou a ler os arquivos de `public_html`.

Publicação de `wp-content` e `petshop-db.sql`: [guia-publicacao-hostgator-cpanel.md](guia-publicacao-hostgator-cpanel.md).

Não grave neste guia senha de banco, chaves `AUTH_*`/`SECURE_AUTH_*` nem o token `cpsess` da sessão do cPanel.

## Sintoma que abriu o corte

O Apache respondia `AH01276: Cannot serve directory` e `directory index forbidden` para:

```text
/home2/vini8650/auteliemodapet.com.br/
```

e para duas pastas de host temporário `*.meusitehostgator.com.br`. Essas pastas estavam vazias, sem `index.php`. O WordPress não mora nelas.

## O que não fazer

- Não apontar o addon `.com.br` para `public_html`. Esse passo junta o clone e a loja original no mesmo diretório.
- Não reescrever `vini8650_wp643` para o `.com.br`. Esse banco é a loja original. O endereço `.com.br` já estava em `vini8650_wp470`.
- Não remover o domínio addon para “consertar” a loja. A remoção só entra quando o pedido é tornar esse hostname o domínio principal da conta, e só depois de ler o aviso do cPanel. O aviso deste corte dizia que a remoção apaga o domínio da conta e não apaga a raiz `/home2/vini8650/public_html`. Sem essa frase, não confirmar. Não remover o domínio principal. Detalhe na seção 8.
- Não criar redirect no cPanel de `.online` para `.com.br`.
- Não trocar o domínio solto. `auteliemodapet.online` e `auteliemodapet.com.br` aparecem em e-mails (`atendimento@auteliemodapet.online` e os endereços de pedido/SMTP). A troca vale só para `https://` e `http://`.
- Não inventar `WP_HOME` / `WP_SITEURL` neste `wp-config.php`. Elas não existem; as opções do banco é que valem.
- Não alterar `siteurl` nem `home` se o pedido não for mudar o endereço canônico. Essa troca faz o WordPress redirecionar o domínio antigo. Não foi pedida neste corte. A volta está na seção 5.
- Não limpar dados do navegador. Histórico, cookies, cache e configurações de sites do Chrome inteiro estão fora deste corte. O atalho `Ctrl+Shift+Delete` e o botão **Excluir dados** são proibidos. Detalhe na seção 6.

## 1. O que foi feito no domínio

No cPanel, o document root de `auteliemodapet.com.br` foi trocado de `/home2/vini8650/auteliemodapet.com.br` para `/home2/vini8650/public_html`. Trocar o document root não move arquivo e não clona o site. A pasta do clone ficou no lugar. O hostname `.com.br` passou a executar o WordPress original.

Na hora dessa troca, o gerenciador de arquivos mostrava `/home2/vini8650/auteliemodapet.com.br/` sem `index.php`. Por isso o Apache respondia `AH01276`. Isso não identifica qual banco o Softaculous gravou nessa instalação: o nome do banco fica em **Detalhes do Banco de Dados** nessa tela, e esse bloco não foi aberto.

## 2. Banco da loja original

`public_html/wp-config.php` neste corte:

```text
DB_NAME      = vini8650_wp643
DB_HOST      = localhost
table_prefix = wp_
WP_HOME      = ausente
WP_SITEURL   = ausente
WP_CACHE     = true   (SpeedyCache)
```

Há chave do Really Simple SSL no mesmo arquivo. Não copie esse arquivo para o repositório.

Confira as opções antes de gravar. O resultado deste corte, antes da troca, foi:

```text
vini8650_wp470  siteurl/home = https://auteliemodapet.com.br   (clone; não foi alterado)
vini8650_wp643  siteurl/home = https://auteliemodapet.online   (original, em public_html)
```

## 3. SQL que rodou na loja original

Isto foi executado em `vini8650_wp643` e é o que faz `.online` redirecionar. Não repetir.

```sql
UPDATE vini8650_wp643.wp_options
SET option_value = 'https://auteliemodapet.com.br'
WHERE option_name IN ('siteurl', 'home')
  AND option_value = 'https://auteliemodapet.online';
```

Neste corte: 2 linhas.

## 4. URLs gravadas no conteúdo

`auteliemodapet.online` e `auteliemodapet.com.br` têm 21 caracteres. `.online` e `.com.br` têm 7. O `REPLACE` só do esquema `http://` / `https://` preserva o tamanho das strings serializadas do PHP.

Não rode `REPLACE` do domínio sem `://`. Não é necessário trocar `https:\/\/`: neste corte essa forma não apareceu.

```sql
UPDATE vini8650_wp643.wp_options
SET option_value = REPLACE(
  REPLACE(option_value, 'https://auteliemodapet.online', 'https://auteliemodapet.com.br'),
  'http://auteliemodapet.online', 'http://auteliemodapet.com.br')
WHERE option_value LIKE '%://auteliemodapet.online%';

UPDATE vini8650_wp643.wp_posts
SET post_content = REPLACE(REPLACE(post_content, 'https://auteliemodapet.online', 'https://auteliemodapet.com.br'), 'http://auteliemodapet.online', 'http://auteliemodapet.com.br'),
    post_excerpt = REPLACE(REPLACE(post_excerpt, 'https://auteliemodapet.online', 'https://auteliemodapet.com.br'), 'http://auteliemodapet.online', 'http://auteliemodapet.com.br'),
    guid         = REPLACE(REPLACE(guid, 'https://auteliemodapet.online', 'https://auteliemodapet.com.br'), 'http://auteliemodapet.online', 'http://auteliemodapet.com.br')
WHERE post_content LIKE '%://auteliemodapet.online%'
   OR post_excerpt LIKE '%://auteliemodapet.online%'
   OR guid LIKE '%://auteliemodapet.online%';

UPDATE vini8650_wp643.wp_postmeta
SET meta_value = REPLACE(
  REPLACE(meta_value, 'https://auteliemodapet.online', 'https://auteliemodapet.com.br'),
  'http://auteliemodapet.online', 'http://auteliemodapet.com.br')
WHERE meta_value LIKE '%://auteliemodapet.online%';
```

Neste corte: 9 linhas em `wp_options`, 2375 em `wp_posts`, 0 em `wp_postmeta`.

O que deve continuar com `auteliemodapet.online` são e-mails. Depois da troca ainda havia 12 opções com o domínio antigo, todas de correio (`admin_email`, remetente e reply-to do WooCommerce, SMTP, avisos de pedido). A home ficou com uma ocorrência: `atendimento@auteliemodapet.online`.

## 5. Redirecionamento do domínio antigo (colateral)

Trocar `siteurl` e `home` para `https://auteliemodapet.com.br` faz o WordPress responder isto em `https://auteliemodapet.online/`:

```text
301
Location: https://auteliemodapet.com.br/
X-Redirect-By: WordPress
Cache-Control: max-age=7200
```

Não há redirect desse host no cPanel. O header `X-Redirect-By: WordPress` sai do banco original: depois que o document root do `.com.br` passou a ser `public_html`, os dois hostnames leem o mesmo WordPress, e o `home` de `vini8650_wp643` deixou de ser `.online`.

Esse 301 não foi pedido. O `.com.br` já era o endereço do outro banco, `vini8650_wp470`.

A seção abaixo descreve a volta enquanto `auteliemodapet.com.br` ainda era domínio adicional apontando para `public_html`. Em 06/11/2026 o pedido passou a ser o contrário: `.com.br` como domínio principal da conta. Esse caminho está na seção 8 e substitui estes dois passos.

### Como separar de novo

O 301 some quando a loja original volta a ser o endereço `.online` e o domínio `.com.br` volta a ler a pasta do clone, não `public_html`.

1. No phpMyAdmin, só em `vini8650_wp643`, devolver `siteurl` e `home`:

```sql
UPDATE vini8650_wp643.wp_options
SET option_value = 'https://auteliemodapet.online'
WHERE option_name IN ('siteurl', 'home')
  AND option_value = 'https://auteliemodapet.com.br';
```

O esperado são 2 linhas.

2. No cPanel, em **Domínios**, devolver o document root de `auteliemodapet.com.br` para `/home2/vini8650/auteliemodapet.com.br`. Sem este passo, `.com.br` continua abrindo os arquivos de `public_html`.

`vini8650_wp470` permanece como estava. Se a pasta do clone continuar sem `index.php`, o `.com.br` volta a responder `AH01276` até essa instalação ter os arquivos dela. Isso é o estado anterior à troca de document root, não um terceiro site.

A troca de URLs dentro de posts (seção 4) não é este 301. Ela só altera links já gravados. O `REPLACE` inverso fica para um pedido explícito.

Quem já recebeu o 301 de `.online` para `.com.br` guarda esse redirect por até duas horas (`max-age=7200`). Se `home` voltar para `.online` enquanto esse cache existe, o navegador vai de `.online` para `.com.br` e de `.com.br` para `.online`, e a home entra de novo em `ERR_TOO_MANY_REDIRECTS`. Conferir a volta com `curl -sI --max-redirs 0`, sem usar o Chrome da máquina e sem apagar histórico.

`/shop/` → `/loja/` é a rota da loja (`X-Redirect-By: Petshop localized WooCommerce routes`). `/pt/store` e `/pt/store-not-found` respondem 404 (“Loja não encontrada”) e não servem para aceitar a migração.

## 6. Cache do 301 antigo — e o que o navegador não autoriza

O SpeedyCache envia `Cache-Control: max-age=7200`. O navegador que guardou o 301 de `.com.br` para `.online` (de antes do `UPDATE`) entra em loop: o cache manda para `.online`, e o WordPress agora manda de volta para `.com.br`.

Nesse estado o Chrome mostra `ERR_TOO_MANY_REDIRECTS` na home e em `www`, enquanto um cliente sem esse cache recebe 200. A vitrine `/loja/` pode abrir no mesmo Chrome se essa URL não estava no cache de redirect. O cache expira cerca de duas horas depois do 301 antigo. Visitante novo não vê o loop.

`ERR_TOO_MANY_REDIRECTS` neste Chrome não autoriza limpar o navegador. Quem opera a migração espera o cache expirar, ou a pessoa dona do Chrome apaga, ela mesma, só o que quiser. O agente não faz isso.

### Proibição registrada neste corte

No Chrome já aberto, o agente apertou `Ctrl+Shift+Delete`. Abriu **Excluir dados de navegação** (`chrome://settings/clearBrowserData`) já em **Todo o período**, com marcados:

- Cookies e outros dados de sites
- Imagens e arquivos em cache (229 MB)
- Configurações de sites (31 sites)

Confirmar **Excluir dados** nessa tela apaga histórico de navegação, cookies, cache e ajustes do Chrome inteiro: cPanel, WhatsApp Web e qualquer outra sessão. Isso jamais foi permitido. O botão não foi confirmado porque a pessoa interrompeu a sessão. Se esse diálogo ainda estiver aberto, a única ação é **Cancelar**.

Também não repetir o passo anterior: **Excluir os dados exibidos** em Configurações → Privacidade, mesmo filtrado por `auteliemodapet`. Esse botão desconecta a conta nos sites listados. Não é etapa da migração.

Regra para o próximo corte:

- Não abrir `chrome://settings/clearBrowserData`.
- Não usar `Ctrl+Shift+Delete`.
- Não marcar nem confirmar histórico, cookies, cache ou configurações de sites, em nenhum intervalo (últimos 15 minutos, última hora, todo o período).
- Não clicar em **Excluir dados**, **Excluir os dados exibidos** nem na lixeira ao lado de um site.
- Diálogo já aberto: só **Cancelar**.

## 7. Aceite deste corte (06/11/2026)

Servidor, sem cache de navegador:

- `https://auteliemodapet.com.br/` responde 200.
- Canonical e `og:url` são `https://auteliemodapet.com.br/`.
- Título da home: `Acessórios para Banho e Tosa | Auteliê Moda Pet`.
- Imagens de upload saem em `auteliemodapet.com.br`.
- O 301 de `auteliemodapet.online` para `.com.br` é colateral da troca de `siteurl`/`home`. Não é critério de aceite. A volta está na seção 5.
- `https://auteliemodapet.com.br/loja/` responde 200, título `Loja - Auteliê Moda Pet`.

No Chrome já aberto, `/loja/` renderizou a vitrine (filtros, cards, botão Comprar). A home nesse mesmo Chrome ainda pode mostrar `ERR_TOO_MANY_REDIRECTS` até o 301 em cache sair, como na seção 6.

## Hosts que não são a loja

Pastas vazias. Acesso a elas continua gerando `AH01276`. Não aponte o addon para nenhuma delas.

```text
viniciusgarciapaladi1786862173000.0330439.meusitehostgator.com.br
viniciusgarciapaladi1786862253000.0330439.meusitehostgator.com.br
viniciusgarciapaladi1786862104000.0330439.meusitehostgator.com.br
```

O host `auteliemodapet.com.br.auteliemodapet.online` também não é a loja.

No cPanel, confira o cadeado do addon (apex e `www`) pelo AutoSSL. Renovar o certificado não exige mudar o document root de novo.

## 8. `.com.br` como domínio principal da conta (06/11/2026)

O cPanel não troca o domínio principal na tela **Manage the domain**. Essa tela, para `auteliemodapet.online`, só informava que não havia opções e que a raiz era `/public_html`. A troca fica no Portal do Cliente: **Sites** → a linha marcada **Domínio principal** → **Alterar domínio**.

A HostGator recusa o formulário enquanto o domínio novo ainda é adicional na mesma conta. O botão **Continuar** gira e volta para a mesma tela, sem mensagem. O endereço certo do formulário termina em `/auteliemodapet.online`. O formulário que termina em `/auteliemodapet.com.br` troca o domínio errado: ele substituiria o `.com.br`.

Ordem que foi executada, com o Chrome já aberto. Sem apagar `public_html`, sem SQL e sem limpar o navegador.

1. No cPanel, **Domínios** → **Gerenciar** em `auteliemodapet.com.br` → **Remove the domain**. O aviso lido na tela: a remoção apaga o domínio da conta e não pode ser desfeita; **não** remove a raiz `/home2/vini8650/public_html`. Confirmação: **Yes, Remove This Domain**. O cPanel respondeu que removeu `auteliemodapet.com.br` e os redirecionamentos associados. A lista ficou com 3 itens: `auteliemodapet.online` como domínio principal em `/public_html`, mais os dois hosts temporários.
2. No portal, **Alterar domínio** na linha `auteliemodapet.online` (Domínio principal). Valor enviado: `auteliemodapet.com.br`, sem `www`. A tela seguinte: **Estamos configurando tudo para você. Aguarde até 2 horas para que o site entre no ar.** Não clicar em **Adicionar** do Yoast nem em oferta de ciclo de pagamento.
3. **Meus Sites** depois disso: Plano M, **Sites: 3**, `auteliemodapet.com.br` marcado **Domínio principal**. A linha `auteliemodapet.online` saiu da lista. Os dois `*.meusitehostgator.com.br` continuam.

Conferência imediata, no mesmo minuto, a partir de outra máquina (`curl -sI --max-redirs 0`). Os dois hostnames resolvem para `108.179.193.33`.

- `https://auteliemodapet.com.br/` ainda não abre a loja. O certificado não confere com o hostname (`SEC_E_WRONG_PRINCIPAL`) e, ignorando o certificado, a resposta é `302` para `/404.html`. O portal avisou que o site fica fora até o processo terminar, até 2 horas.
- `https://auteliemodapet.online/` continua `301` para `https://auteliemodapet.com.br/`, header `X-Redirect-By: WordPress`, `Cache-Control: max-age=7200`. Isso mostra que o WordPress de `public_html` seguia no ar, com `home` em `.com.br`. Não é redirect do cPanel.

A lista de **Domínios** do cPanel não foi reaberta depois que o portal concluiu a tela. A raiz `/public_html` foi lida antes do envio, ainda com `.online` como principal. Não houve segundo diálogo pedindo para apagar arquivos.

O campo do portal desenha o placeholder `www. meusite.com` na primeira linha e o valor digitado na segunda. O valor aceito foi o apex `auteliemodapet.com.br`. Se o autofill de senha cobrir o campo, a ação é `Escape`. Não escolher uma conta salva.
