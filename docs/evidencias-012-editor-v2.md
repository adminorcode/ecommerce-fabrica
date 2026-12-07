# Evidências — Plano 012, editor 2D v2

Data: 2026-11-10. Branch: `012-personalizador-produtos-e-fila-producao`. [Ticket](https://app.clickup.com/t/86e2re6au) em `in progress`. Implementação local, sem commit, PR ou deploy. Alterações de outros escopos no worktree foram preservadas.

O comprador pode compor no editor dedicado, revisar, voltar e alterar a arte, comprar por Cart/Checkout Blocks e consultar a versão aprovada no pedido. A operação recebe o documento v2, todos os originais, a prévia e o PNG de produção. O aceite técnico descrito aqui não encerra os gates comerciais e globais do plano.

## Resultado por critério

| Critério | Evidência reproduzível | Resultado |
| --- | --- | --- |
| Rota dedicada, CTA Personalizar e entrada antiga | `validate-012-personalizer-browser.mjs`, função `compose` | PDP sem formulário de compra concorrente, redirecionamento 302 e editor; produto inexistente retorna 404. |
| Três textos, duas imagens e ferramentas | Mesmo script, `compose` e `reviewAndAdd` | Cinco objetos no finalize; multilinha, fonte, HEX, rotação, escala, bloqueio, duplicação, remoção, ordenação e histórico exercitados. |
| Propriedades preservadas | `validate-012-personalizer-accessibility.mjs` | Kalam, HEX, negrito, itálico e texto afirmados explicitamente; duplicação preserva propriedades; objeto restaurado selecionado pela UI após recarga. |
| Zoom, pan e toque | Browser, `compose` | Zoom/pan por mouse; eventos CDP reais de toque e pinça em 390 px; canvas permanece renderizado. |
| Histórico por teclado e foco | Gate de acessibilidade | Tab/Enter, Ctrl+D, setas, Delete, Ctrl+Z, Ctrl+Shift+Z e Escape; retorno do foco à ferramenta. |
| Rascunho e recuperação | Browser, `compose` e `recoveryChecks` | Recarga recupera cinco objetos; expiração avisa e limpa; falha de IndexedDB mantém proteção de saída, gravação recuperada libera proteção. |
| Revisão atualizada e falha de rede | Browser, `reviewAndAdd` | Falha induzida no finalize conserva a composição; retry funciona; mudança de 2026 para Versão final exige nova revisão e aparece no pedido. |
| Imutabilidade durante confirmação | Mesmo cenário, upload retido | Camadas desabilitadas; eventos sintéticos de bloqueio e zoom não alteram composição/viewport durante geração dos artefatos. |
| Clique repetido | Browser, `reviewAndAdd` | Duplo clique resulta em uma linha com quantidade 1 para cada arte. |
| Qualidade efetiva | Browser, `compose` | Ampliação gera aviso de resolução; redução remove o aviso. |
| Pixels de produção | Browser lê cabeçalho PNG; contrato PHP rejeita dimensão incorreta | Bandana de 280 mm, 150 DPI e sangria 3 mm: 1689 × 1689. Adesivo de 100 mm e 300 DPI: 1181 × 1181. |
| Compras por Blocks | Browser, `checkout` | Pedido 3345 convidado em 1440 px e 3346 cliente em 390 px. Ambos contêm bandana e adesivo, duas prévias autorizadas e duas artes distintas. Pagamento local por cheque, sem cobrança real. |
| Cliente recorrente | Browser, `login` e `checkout` | Conta QA com endereço salvo; abre Editar no formulário recolhido e conclui o checkout nativo. |
| Minha conta e operação | Browser, após `checkout` | Cliente vê duas prévias próprias; operador vê dois originais por arte, baixa arquivos protegidos e ZIP com design.json. |
| HPOS, fila e hashes | `validate-012-purchased-orders.php` | 60 verificações: referências dos dois pedidos, quatro arquivos por arte, hashes, passagem a revisão após pagamento local e repetição de hooks sem duplicar histórico. |
| Validação e privacidade | `validate-012-editor-contract.php` | 29 verificações: v2, 100 objetos sem limite comercial, IDs sem colisão de caixa, propriedades inválidas, MIME falso, excesso, ownership, original ausente, v1, snapshot, ZIP incompleto, privacidade e limpeza temporária. |
| Conteúdo administrável e preservação | Contrato PHP e gates gerais de persistência | Seed preserva configuração/mídia/instrução de produto existente. Gates editoriais gerais passaram. Inventário por rota em §6 do plano. |
| Responsividade | Browser, quatro contextos independentes | 390, 768, 1024 e 1440 px sem overflow horizontal. Capturas de edição e revisão nos quatro tamanhos. |
| Alvos e contraste | Gate de acessibilidade em 390 e 1440 px | Controles visíveis com pelo menos 44 × 44 px; foco de 3 px; contraste do CTA medido em 4,67:1. Movimento reduzido ativado. |

## Comandos e artefatos

Gates executados com a stack Docker saudável e Compose Watch ativo:

```powershell
docker compose --profile test run --rm test-runner
node scripts/run-gates.mjs --changed --skip-provision
node scripts/run-gates.mjs --skip-provision
docker compose --profile tools run --rm --no-deps cli wp eval 'require "/var/www/html/scripts/validate-012-editor-contract.php";'
docker compose --profile tools run --rm --no-deps cli wp eval 'require "/var/www/html/scripts/validate-012-purchased-orders.php";'
docker compose --profile tools run --rm --no-deps cli wp petshop personalization doctor
```

Resultados: PHPUnit **68 testes, 259 asserções**; gates gerais e de arquivos alterados aprovados; contrato **29 verificações**; pedidos **60 verificações**; doctor saudável com schema 2, storage privado, GD, ZIP e capabilities.

Browser principal executado no serviço Node do Compose com `PETSHOP_BASE_URL=http://wordpress` e `PETSHOP_CANONICAL_HOST=wordpress`; URLs `home` e `siteurl` temporárias foram restauradas para `http://localhost:8888` ao terminar. O gate de acessibilidade passou no Compose e a versão fortalecida também foi executada no host.

Para reproduzir browser e preparar credenciais locais sem exibi-las, use o orquestrador:

```powershell
node scripts/run-gates.mjs --changed --browser --skip-provision
```

Os arquivos de credenciais permanecem em `.local/012-browser-fixture.json`, ignorado pelo Git. O setup modifica somente produtos e usuários identificados como fixtures QA012; não reutiliza identidades não gerenciadas.

Logs e capturas finais em `.local/evidence/012-v2/`:

- `results.json`, `browser-final.log`: quatro tamanhos, pedidos e erros de terceiros classificados.
- `accessibility.json`, `accessibility-final.log`, `keyboard-390.png`, `keyboard-1440.png`.
- `contract-final.log`, `orders-final.log`, `doctor-final.log`, `phpunit-final.txt`.
- `editor-{largura}-{produto}.png`, `review-{largura}-{produto}.png`, `order-guest.png`, `order-customer.png` e `operator.png`.

Esses artefatos são locais; podem conter arte e dados de pedidos de QA e não são material de publicação.

Revisão independente: `review_012_close` aprovou as correções de integridade e integração. `review_012_handoff` identificou uma lacuna na prova de restauração da tipografia; corrigida e revalidada no navegador. `review_012_evidence` conferiu a correção e os artefatos finais e retornou sem achados P0/P1/P2. Nenhuma revisão substituiu os gates comerciais pendentes.

## Revisão de design

Aprovado tecnicamente: cabeçalho compacto, uma ação principal por etapa, propriedades contextuais, paleta e raios do tema, superfícies neutras, preço WooCommerce, ferramentas inferiores e painel recolhível no celular. Foco visível, rótulos acessíveis e navegação por teclado possuem gate. Zoom/pan preservam as coordenadas de produção.

As cores de fallback repetem os tokens do tema. Tons adicionais de área de trabalho, seleção e avisos são funcionais; não são conteúdo comercial. O ajuste final garante largura de 44 px nos botões de zoom e altura de 44 px no retorno mobile.

Pendência visual comercial: os mockups provisionados são **ilustrações planas de amostra** de bandana triangular e adesivo circular, administráveis na Biblioteca de mídia e no produto. Não equivalem a fotografia comercial, calibração da gráfica ou aprovação visual da loja. Os antigos PNGs técnicos só são substituídos quando o hash gerenciado permanece intacto; edições do lojista são preservadas.

## Como validar manualmente

1. Abra `http://localhost:8888/personalize/editor/1944/` (bandana) ou `/personalize/editor/1948/` (adesivo). Adicione textos e duas imagens; selecione no painel Camadas, altere fonte/cor, ordene e desfaça uma exclusão. Recarregue: a arte deve reaparecer.
2. Use Revisar arte. Confira prévia limpa, preço, quantidade e avisos; volte, altere um texto e revise novamente. O carrinho e o pedido devem mostrar a versão alterada.
3. No WP Admin, abra Produtos → produto → Personalização: substitua mockup/máscara pela Biblioteca de mídia e edite instrução, medidas e sangria. Reabra o editor. Pedidos anteriores devem manter seus arquivos e snapshot.
4. Abra WooCommerce → Personalizações. Filtre o pedido de QA, confira prévia, baixe cada original, produção e pacote. O comprador em Minha conta deve ver somente prévia e estado dos próprios pedidos.

## Limites do aceite

- A compra foi comprovada com pagamento de teste local. Autorização/captura e webhooks de Mercado Pago e Stripe em sandbox continuam pendentes.
- A matriz Docker em HTTP registrou `crypto.randomUUID` e timeout de Melidata, com stack de origem conhecida do Mercado Pago. O gate exclui somente essas mensagens nessa origem; exceções próprias ou desconhecidas continuam fatais. Não houve edição do plugin de terceiros.
- Gates gerais emitiram avisos existentes de sendmail ausente e depreciação WooCommerce. O critério global de ausência total de warnings não foi marcado como concluído.
- Produção foi verificada por dimensões, arquivos, hashes, código de máscara/sangria e preservação do snapshot. Calibração física, conferência dos arquivos pela gráfica e aprovação dos mockups comerciais continuam pendentes.
- Compatibilidade v1 tem gate de leitura e imutabilidade. Uma auditoria visual de todos os pedidos históricos reais não foi realizada.
- Backup/restore ponta a ponta com hashes e aprovação jurídica da licença continuam pendentes no plano original.
- Não foi realizado teste humano com operador sem conhecimento técnico, leitor de tela ou dispositivo físico. A operação foi exercitada por navegador automatizado, incluindo toque via CDP.

O ticket permanece em andamento até seus gates restantes terem evidência. Este relatório não substitui os aceites sem prova por checkboxes concluídos.

## Correção posterior — seleção sem painel automático

Relato: clicar na imagem reabria o painel completo e tomava o espaço de composição. Removida a abertura automática ao carregar o editor e ao selecionar objetos pelo canvas, em desktop e mobile. A seleção oferece **Editar seleção**, um botão compacto; as propriedades completas abrem por ação explícita. O botão é posicionado fora do fluxo para não deslocar o canvas durante seleção/arraste, e respeita o bloqueio durante confirmação.

Gate `scripts/validate-012-personalizer-selection.mjs` aprovado em 390, 768, 1024 e 1440 px: dois cliques de seleção após limpar seleção, painel fechado, ação contextual visível, posição/tamanho do canvas e zoom estáveis, propriedades disponíveis e rotação preservada após fechar e selecionar novamente. Artefatos em `.local/evidence/012-selection/`. Revisão independente `review_012_selection`: sem achados. Acessibilidade revalidada no gate específico.

Validação manual: recarregue o editor, escolha uma imagem, feche as ferramentas e clique na arte. O painel deve permanecer recolhido; use **Editar seleção** para acessar tamanho, rotação e demais propriedades. Fechar e clicar novamente na arte não deve reabrir esse painel.

## Formato confirmado da bandana — 2026-11-11

O usuário forneceu o guia de tamanhos e escolheu **M (27,47 × 13,74 cm)** para a amostra. Corrigida a suposição anterior de área quadrada: a bandana tem base horizontal em cima e ponta central embaixo, com largura aproximadamente duas vezes a altura. O P conserva a pequena diferença de proporção das medidas do guia; tabela completa no guia de cadastro.

`scripts/provision-012-bandana-shape.php` atualiza somente a amostra `PLAN012-BANDANA` quando mídias e medidas ainda correspondem ao material gerenciado. Verifica hashes das mídias anteriores, cria novos attachments M e preserva arquivos e IDs antigos. Não converte outros produtos nem cria variações. O seed novo usa M; reprovisionamento preserva medidas e mídia editadas no painel. A amostra pública mantém sua sangria cadastrada em 0 mm, com produção **1622 × 811 px a 150 DPI**. O mockup continua uma ilustração administrável.

As fixtures QA usam M com sangria de 3 mm, resultando em **1658 × 847 px**. Mockups da amostra e da QA são renderizados pela mesma função, com a sangria de cada configuração; QA não copia um mockup preparado para sangria diferente. Alterar largura/altura/mídia invalida rascunho anterior com aviso, conforme contrato existente. Pedidos já aprovados mantêm seus snapshots e arquivos.

| Verificação | Resultado e evidência |
| --- | --- |
| Máscara, base larga e ponta central | `validate-012-bandana-shape.php`: alfa opaco na base e ponta, transparente nos cantos inferiores, máscara de 720 × 360 px. |
| Preservação e idempotência | Mesmo gate: **122 verificações**, incluindo conjunto completo de arquivos e hashes de **18 artes históricas** dos pedidos QA anteriores, mídia antiga, repetição e alterações administrativas preservadas. |
| Preview e produção | `validate-012-bandana-shape-browser.mjs`: 390 e 1440 px, dimensão **1658 × 847**, alfa triangular e pixels internos somente da arte; dois pixels de borda provam alinhamento do mockup à sangria de QA. |
| Edição e compras M | Browser principal passou em 390/768/1024/1440; pedidos **3349** (convidado) e **3353** (cliente), ambos com bandana e adesivo. |
| HPOS, fila, arquivos e permissões | `validate-012-purchased-orders.php`: **60 verificações** nos pedidos M. |
| Regressão técnica | `run-gates.mjs --changed --skip-provision` passou: lints, docs, contrato v2 **29**, smoke HPOS, busca e card. O caso quadrado **1689 × 1689** continua nos testes matemáticos. |

Comandos específicos, além dos gates existentes:

```powershell
docker compose --profile tools run --rm --no-deps cli wp eval 'require "/var/www/html/scripts/provision-012-bandana-shape.php";'
docker compose --profile tools run --rm --no-deps cli wp eval 'require "/var/www/html/scripts/validate-012-bandana-shape.php";'
# Preparação segura das credenciais QA e browser via orquestrador:
node scripts/run-gates.mjs --changed --browser --skip-provision
```

Logs e capturas em `.local/evidence/012-bandana-m/`: `shape-php.log`, `shape-browser.log`, `browser-results.json`, `editor-390.png`, `editor-1440.png`, `review-390.png`, `review-1440.png`, `production-390.png`, `production-1440.png`, `matrix.log`, `orders.log` e `changed-gates.log`. O browser principal mantém também seus artefatos em `.local/evidence/012-v2/`. URLs locais restauradas após a matriz.

Para conferir a amostra pública, recarregue `/personalize/editor/1944/`: o contorno deve ser largo e baixo e a legenda indicar **274,7 × 137,4 mm**. O formato e as medidas aproximadas do M foram informados pelo lojista; calibração de DPI, sangria, margem, tolerâncias e aprovação comercial dos mockups continuam pendentes.

Revisão independente final `review_012_bandana_final`: sem achados P0/P1/P2 após fortalecer a comparação do conjunto de arquivos históricos e alinhar o mockup QA à sua própria sangria.

## Ações da seleção por ícones — 2026-11-11

Substituídos os oito botões textuais grandes por SVGs locais de alinhamento horizontal/vertical, proporção, ordem de camadas, duplicação, bloqueio e exclusão. As ações mantêm os mesmos `data-action`; rotação e largura continuam como campos explícitos. O conjunto ocupa **duas linhas e 96 px de altura**, com botões de **44 × 44 px**. Rótulos funcionais traduzidos aparecem no hover e no foco e nomeiam os controles para leitor de tela. O cadeado atualiza ícone, estado e descrição ao bloquear/desbloquear. O hover prevalece sobre outro botão focado, exibindo uma descrição por vez.

Conferência por Playwright em contextos independentes de **1440 e 390 px**: oito ícones, ausência de texto grande nos botões, todos os rótulos de hover dentro da largura do painel, estados de bloqueio e uma única descrição visível. Capturas em `.local/evidence/012-icons/icons-1440.png` e `icons-390.png`. Gate existente `validate-012-personalizer-accessibility.mjs` aprovado nos dois tamanhos, incluindo teclado, foco, contraste, alvos e tipografia restaurada; saída em `.local/012-icons-accessibility.log`. Template passou no `php -l`; JS passou no `node --check`.

Validação manual: no painel Seleção, passe o mouse sobre cada ícone ou navegue com Tab para ver a ação. Clique no cadeado: o próximo rótulo deve indicar desbloqueio. Textos e imagens permanecem editáveis com as ações anteriores.

Revisões independentes `review_012_action_icons` e `review_012_icons_final`: sem achados no refinamento e na prioridade do tooltip de hover sobre outro controle focado.

## Ctrl+Y para refazer — 2026-11-11

O editor já tratava Ctrl+Z e Ctrl+Shift+Z, mas não Ctrl+Y. Adicionado Ctrl+Y ao mesmo histórico, preservando os atalhos existentes e as guardas de edição nativa de campos/texto e de confirmação em andamento. O gate `validate-012-personalizer-accessibility.mjs` passou em 1440 e 390 px com a sequência excluir → Ctrl+Z → Ctrl+Y → Ctrl+Z → Ctrl+Shift+Z e contagens alternadas de uma/duas camadas. Saída em `.local/012-redo-accessibility.log`; sintaxe JS e `git diff --check` aprovados.

Validação manual: altere a composição, clique fora do campo de texto, pressione Ctrl+Z para desfazer e Ctrl+Y para refazer. Ctrl+Shift+Z continua refazendo a mesma alteração.
