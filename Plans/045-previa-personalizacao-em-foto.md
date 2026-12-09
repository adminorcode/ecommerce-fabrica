# Plano 045 — Prévia da personalização em foto

**Status:** Em validação — implementação e gates locais aprovados em 2026-12-09; falta a validação manual na homologação com uma foto de referência e seu recorte.  
**Data:** 2026-12-07  
**Branch sugerida:** `045-previa-personalizacao-em-foto`  
**Dependências:** [012-personalizador-produtos-e-fila-producao.md](./012-personalizador-produtos-e-fila-producao.md) (editor v2, máscara, arte de produção e pacotes).  
**Origem:** pedido do lojista em 2026-12-07, com fotos de referência de pets usando bandanas estampadas (lulu, golden e shih-tzu). Decidido em 2026-12-07: a foto pode ter a peça estampada; o lojista envia o recorte da peça sem fundo e a arte do comprador cobre a peça inteira. A prévia em foto é um carrossel na etapa final "Revisar arte", com várias fotos por produto.  
**ClickUp:** [1dfqjx6yb17](https://app.clickup.com/t/1dfqjx6yb17) — in progress

## Por quê

A prévia do editor mostra a arte num desenho plano, sem o produto em uso, e o comprador não vê como a bandana ou o adesivo vão ficar. Com esta mudança, a arte do comprador aparece aplicada numa foto real do produto em uso, cadastrada pelo lojista.

## Alcance

A etapa "Revisar arte" do editor `/personalize/editor/{id}/` de todo produto personalizável com fotos de prévia cadastradas, mais o painel de personalização do produto no wp-admin.

## Fora de escopo

- **Deformação que acompanha dobras ou curvatura do tecido.** A deformação é afim, por 3 pontos. Malha ou mapa de deslocamento ficam para depois do aceite deste plano.
- **Pelo, queixo ou objetos sobre a peça.** Nas referências, a bandana fica por cima do pelo. Não há camada de oclusão sobre a arte.
- **Recorte automático da peça.** O lojista gera o PNG sem fundo fora do WordPress e envia pela Biblioteca de mídia.
- **Luz e sombra da foto sobre a arte.** A peça da foto é estampada, e multiplicar traria a estampa antiga para a prévia. A arte aparece opaca dentro do recorte.
- **Miniaturas do carrinho, do pedido, do e-mail e da fila de produção.** Continuam usando a prévia plana atual, que é a prova do que será impresso.
- **Arquivo de produção.** Formato, tamanho, DPI e conteúdo não mudam.
- **Prévia em foto durante a edição.** O palco do editor continua plano; a foto aparece só no carrossel da revisão.
- **Mais de 6 fotos por produto.** O painel aceita até 6.

## Premissas

- **Correspondência dos pontos:** pontos de ancoragem da arte e da foto.
  - **Padrão:** os 3 pontos marcados na foto correspondem ao canto superior esquerdo, ao canto superior direito e ao centro da borda inferior da área de corte da arte.
  - **Motivo:** esses pontos descrevem a bandana triangular e o quadrado que envolve o adesivo redondo, sem configuração por formato.
- **Arte maior que o recorte:** como cobrir toda a peça.
  - **Padrão:** a arte deformada é recortada pelo PNG da peça. A área que a arte não alcança dentro do recorte é preenchida com a cor de fundo da arte, ou branco quando a arte não tem fundo.
  - **Motivo:** nenhum pedaço da estampa antiga aparece na prévia.

## Critérios de aceite

1. **Cadastro das fotos.** O painel de personalização do produto tem a lista "Fotos de prévia", com até 6 itens. Cada item recebe da Biblioteca de mídia uma foto e um "Recorte da peça" (PNG com fundo transparente, do mesmo tamanho da foto). O painel mostra o recorte sobre a foto e pede 3 cliques: ponta superior esquerda, ponta superior direita e ponta inferior.
2. **Pontos e ordem.** Enquanto a foto está no painel, os 3 pontos ficam visíveis, com número, e podem ser arrastados. Os itens têm botões "Subir", "Descer" e "Remover". Ao salvar o produto, a ordem e os pontos são gravados, com os pontos em percentuais da foto e 2 casas decimais.
3. **Cadastro incompleto.** Se um item for salvo com foto sem recorte, recorte sem foto, recorte que não seja PNG com transparência, recorte com tamanho diferente da foto, menos de 3 pontos ou pontos alinhados numa reta, o wp-admin mostra um aviso que nomeia o item e o problema (por exemplo "Foto 2: marque os 3 pontos da peça"). Esse item fica fora do carrossel, e os itens válidos continuam aparecendo.
4. **Carrossel na revisão.** Quando o comprador clica em "Revisar arte" num produto com pelo menos 1 foto válida, a revisão mostra um carrossel. O primeiro slide é a prévia plana atual, e os seguintes são as fotos válidas, na ordem do painel, cada uma com a arte aplicada.
5. **Montagem de cada foto.** A arte deformada pelos 3 pontos da foto aparece opaca dentro do recorte da peça e cobre toda a estampa original. Fora do recorte, a foto fica inalterada pixel a pixel.
6. **Navegação.** O carrossel tem botões "Anterior" e "Próxima", indicadores com o número do slide, deslize por toque e setas do teclado quando focado. O slide ativo é anunciado como "Prévia N de T".
7. **Tempo de montagem.** O primeiro slide aparece junto com a revisão, como hoje. Cada foto aparece em no máximo 1 s após a abertura da revisão e, enquanto monta, mostra um indicador de carregamento com o tamanho final reservado, sem deslocar o layout.
8. **Produto sem foto.** Sem foto válida, a revisão mostra só a prévia plana, como hoje, sem carrossel, setas nem indicadores.
9. **Arte de produção inalterada.** O arquivo de produção, a prévia plana gravada no pedido e o hash do snapshot são idênticos com e sem fotos de prévia, para o mesmo design.
10. **Substituição e texto alternativo.** O lojista troca uma foto ou um recorte e edita o texto alternativo da foto na Biblioteca de mídia. O slide usa esse texto alternativo e preserva os pontos em percentual.
11. **Falha ao carregar a foto.** Se uma foto ou um recorte não carregam (arquivo removido ou erro de rede), esse slide sai do carrossel, o status anuncia "Uma prévia em foto ficou indisponível" e os demais slides e a compra continuam funcionando.
12. **Larguras de tela.** Em 390, 768, 1024 e 1440 px, o carrossel cabe na revisão sem rolagem horizontal da página, e os controles têm nome acessível e área de toque mínima de 44 × 44 px.

## Inventário editorial

| Rota | Item | Onde edita |
| --- | --- | --- |
| Editor `/personalize/editor/{id}/`, revisão | Fotos de prévia (até 6) e seus textos alternativos | Produto > Personalização > Fotos de prévia (Biblioteca de mídia) |
| Editor, revisão | Recorte da peça de cada foto (PNG sem fundo) | Produto > Personalização > Fotos de prévia > Recorte da peça (Biblioteca de mídia) |
| Editor, revisão | Pontos da peça e ordem das fotos | Produto > Personalização > Fotos de prévia, clicando na foto e com Subir/Descer |
| Editor, revisão | Botões "Anterior" e "Próxima", rótulo "Prévia N de T" e status "Uma prévia em foto ficou indisponível" | Texto funcional traduzível (`petshop-core`) |
| wp-admin produto | Rótulos dos campos, botões Subir/Descer/Remover, instruções dos 3 cliques e avisos de cadastro incompleto | Texto funcional traduzível (`petshop-core`) |

Nenhum texto comercial ou caminho de imagem fica fixo em PHP, CSS ou JS.

## Validação

- **Baseline:** `node scripts/validate-012-personalizer-browser.mjs` e `validate-012-editor-contract.php` passam antes da mudança.
- **Critérios 1, 2, 3 e 10:**
  - novo teste PHP de `ProductSettings` (foto e recorte válidos, recorte ausente, recorte sem transparência, tamanhos diferentes, pontos ausentes e pontos alinhados);
  - teste de navegador no wp-admin que cadastra 2 fotos, marca, arrasta e salva os pontos, inverte a ordem, troca uma foto e confere que ordem e percentuais foram preservados.
- **Critérios 4 a 8, 11 e 12:** novo `scripts/validate-045-photo-preview-browser.mjs`.
  - Bandana de QA com 2 fotos procedurais estampadas e seus recortes, sendo a segunda com recorte removido para o critério 11, e adesivo de QA sem foto, este como amostra fora do exemplo principal.
  - Verifica ordem dos slides, composição (nenhum pixel da estampa original dentro do recorte e pixel inalterado fora dele), navegação por botão, toque e teclado, anúncio "Prévia N de T", tempo de montagem, foto removida e matriz 390/768/1024/1440.
- **Critério 9:** o smoke de pedido compara o hash da arte de produção e da prévia plana do mesmo design com e sem foto cadastrada.
- **Fechamento:** `node scripts/run-gates.mjs --changed --browser` e validação manual na homologação com uma das 3 fotos de referência e seu recorte.

## Contexto técnico

- **Campos novos** em `ProductSettings`, com `META_PREVIEW_PHOTOS`: JSON ordenado de até 6 itens `{photoId, cutoutId, points: [[x,y],[x,y],[x,y]]}`, com pontos em percentual. O painel fica em `WooCommerce/ProductConfiguration.php`.
- **Configuração do editor:** `EditorSurface.php` passa `photos: [{url, cutoutUrl, alt, width, height, points}]` só com os itens válidos.
- **Composição em `editor-v2.js`,** ao abrir a revisão, num canvas separado do fabric para cada foto:
  1. reaproveitar a arte plana exportada para a revisão;
  2. aplicar `setTransform` afim a partir dos 3 pares de pontos;
  3. preencher o fundo e recortar pelo PNG da peça (`destination-in`);
  4. desenhar o resultado sobre a foto.
- **Sem dados novos no pedido:** nada muda no snapshot, na fila, nos downloads e no `resumo.txt`.

## Execução (2026-12-09)

- **Branch:** `045-previa-personalizacao-em-foto`.
- **Código:** `Domain/PreviewPhotoSet.php` (normalização e validação), `ProductSettings` (`META_PREVIEW_PHOTOS`, avisos e `photos` no payload), `ProductConfiguration` (painel, gravação e aviso no topo do produto), `assets/js/personalization-admin.js` (lista, 3 cliques, arraste e setas), `editor-v2.js` e `templates/personalizer.php` (carrossel e composição afim), `personalizer.css` do tema.
- **Escolhas desta execução:**
  - o seletor de recorte da Biblioteca de mídia lista só PNG;
  - as fotos começam a carregar na abertura do editor, para o carrossel ficar pronto em menos de 1 s depois de "Revisar arte";
  - a revisão passou a ocupar a largura total (até 1200 px), para o espaço reservado de cada foto não mudar quando ela termina de carregar;
  - os slides navegam em ciclo (após o último volta ao primeiro).
- **Gates locais aprovados** (`node scripts/run-gates.mjs --changed --browser`, exit 0):
  - `tests/PreviewPhotoSetTest.php` (10 testes);
  - `scripts/validate-045-photo-preview.php` (avisos nomeados, só itens válidos no editor, snapshot do pedido igual com e sem fotos);
  - `scripts/validate-045-photo-preview-browser.mjs` (critérios 4 a 9, 11 e 12, com composição pixel a pixel e matriz 390/768/1024/1440);
  - `scripts/validate-045-photo-admin-browser.mjs` (critérios 1, 2, 3 e 10);
  - suíte 012 completa (contrato, smoke de pedido e navegadores) sem regressão.
- **Pendente para concluir:** deploy na homologação e validação manual com uma das 3 fotos de referência e o recorte da bandana.
