# Plano 045 — Prévia da personalização em foto

**Status:** Pendente  
**Data:** 2026-12-07  
**Branch sugerida:** `045-previa-personalizacao-em-foto`  
**Dependências:** [012-personalizador-produtos-e-fila-producao.md](./012-personalizador-produtos-e-fila-producao.md) (editor v2, máscara, arte de produção e pacotes).  
**Origem:** pedido do lojista em 2026-12-07, com uma foto de referência de um lulu usando uma bandana estampada.  
**ClickUp:** [1dfqjx6yb17](https://app.clickup.com/t/1dfqjx6yb17) — Open

## Por quê

A prévia do editor mostra a arte num desenho plano, sem o produto em uso, e o comprador não vê como a bandana ou o adesivo vão ficar. Com esta mudança, a arte do comprador aparece aplicada numa foto real do produto em uso, cadastrada pelo lojista.

## Alcance

O editor `/personalize/editor/{id}/` e a revisão "Revisar arte" de todo produto personalizável que tenha uma foto de prévia cadastrada, mais o painel de personalização do produto no wp-admin.

## Fora de escopo

- **Deformação que acompanha dobras ou curvatura do tecido.** A deformação é afim, por 3 pontos. Malha ou mapa de deslocamento ficam para depois do aceite deste plano.
- **Pelo, queixo ou objetos sobre a peça.** A arte é recortada só pela máscara do produto deformada, sem máscara de oclusão própria da foto.
- **Miniaturas do carrinho, do pedido, do e-mail e da fila de produção.** Continuam usando a prévia plana atual, que é a prova do que será impresso.
- **Arquivo de produção.** Formato, tamanho, DPI e conteúdo não mudam.
- **Mais de uma foto por produto e troca de foto pelo comprador.** É uma foto por produto.
- **Remover a estampa de uma foto já impressa.** O lojista envia uma foto com a peça lisa e clara.

## Premissas

- **Correspondência dos pontos:** pontos de ancoragem da arte e da foto.
  - **Padrão:** os 3 pontos marcados na foto correspondem ao canto superior esquerdo, ao canto superior direito e ao centro da borda inferior da área de corte da arte.
  - **Motivo:** esses pontos descrevem a bandana triangular e o quadrado que envolve o adesivo redondo, sem configuração por formato.
- **Luz e sombra:** realismo sem um arquivo extra.
  - **Padrão:** a própria foto é aplicada sobre a arte em modo multiplicar, dentro da área da máscara.
  - **Motivo:** a peça lisa e clara da foto mantém luz e dobras visíveis.

## Critérios de aceite

1. **Cadastro da foto.** Quando o lojista escolhe uma imagem da Biblioteca de mídia no campo "Foto de prévia" do painel de personalização do produto, o painel mostra a foto e pede 3 cliques: ponta superior esquerda, ponta superior direita e ponta inferior.
2. **Ajuste e gravação dos pontos.** Enquanto a foto está no painel, os 3 pontos ficam visíveis, com número, e podem ser arrastados. Ao salvar o produto, as posições são gravadas em percentuais da foto, com 2 casas decimais.
3. **Cadastro incompleto.** Se o produto for salvo com a foto e menos de 3 pontos, ou com pontos alinhados numa reta, o wp-admin mostra o aviso "Marque os 3 pontos da peça na foto" e o editor não oferece a prévia em foto para esse produto.
4. **Botão de prévia.** Quando o produto tem foto e 3 pontos válidos, o editor mostra o botão "Ver na foto". Ao clicar, o palco troca para a foto com a arte atual aplicada. "Voltar ao editor" retorna ao palco plano, com seleção e histórico intactos.
5. **Montagem da prévia.** A arte deformada pelos 3 pontos aparece recortada pela máscara do produto, deformada da mesma forma, com a foto multiplicada por cima. Fora da máscara, a foto fica inalterada.
6. **Atualização.** Enquanto a prévia em foto está aberta, cada nova alteração de texto ou imagem atualiza a composição em no máximo 300 ms.
7. **Revisão.** A revisão "Revisar arte" mostra lado a lado a prévia plana e a prévia em foto quando o produto tem foto válida, e só a prévia plana quando não tem.
8. **Produto sem foto.** Sem foto de prévia, o editor e a revisão funcionam como hoje, sem botão nem espaço vazio.
9. **Arte de produção inalterada.** O arquivo de produção, a prévia plana gravada no pedido e o hash do snapshot são idênticos com e sem foto de prévia, para o mesmo design.
10. **Substituição e texto alternativo.** O lojista troca a foto e edita o texto alternativo na Biblioteca de mídia. A prévia usa esse texto alternativo e preserva os pontos em percentual.
11. **Falha ao carregar a foto.** Se a foto não carrega (arquivo removido ou erro de rede), o botão "Ver na foto" some, o status anuncia "Prévia em foto indisponível" e o restante do editor continua funcionando.
12. **Larguras de tela.** Em 390, 768, 1024 e 1440 px, a prévia em foto cabe no palco sem rolagem horizontal, e o botão é alcançável por teclado e tem nome acessível.

## Inventário editorial

| Rota | Item | Onde edita |
| --- | --- | --- |
| Editor `/personalize/editor/{id}/` | Foto de prévia e seu texto alternativo | Produto > Personalização > Foto de prévia (Biblioteca de mídia) |
| Editor | Pontos da peça na foto | Produto > Personalização, clicando na foto |
| Editor | Botões "Ver na foto" e "Voltar ao editor" e status "Prévia em foto indisponível" | Texto funcional traduzível (`petshop-core`) |
| wp-admin produto | Rótulos do campo, instruções dos 3 cliques e aviso de pontos | Texto funcional traduzível (`petshop-core`) |

Nenhum texto comercial ou caminho de imagem fica fixo em PHP, CSS ou JS.

## Validação

- **Baseline:** `node scripts/validate-012-personalizer-browser.mjs` e `validate-012-editor-contract.php` passam antes da mudança.
- **Critérios 1, 2, 3 e 10:**
  - novo teste PHP de `ProductSettings` (foto, pontos válidos, pontos ausentes e pontos alinhados);
  - teste de navegador no wp-admin que marca, arrasta e salva os pontos, troca a foto e confere que os percentuais foram preservados.
- **Critérios 4 a 8, 11 e 12:** novo `scripts/validate-045-photo-preview-browser.mjs`.
  - Bandana de QA com foto procedural e adesivo de QA sem foto, este como amostra fora do exemplo principal.
  - Verifica botão, composição (pixel da arte dentro da máscara e pixel inalterado fora dela), tempo de atualização, revisão lado a lado, foto removida e matriz 390/768/1024/1440.
- **Critério 9:** o smoke de pedido compara o hash da arte de produção e da prévia plana do mesmo design com e sem foto cadastrada.
- **Fechamento:** `node scripts/run-gates.mjs --changed --browser` e validação manual na homologação com a foto real enviada pelo lojista.

## Contexto técnico

- **Campos novos** em `ProductSettings`, com `META_PHOTO_ID` e `META_PHOTO_POINTS`. Os pontos são gravados como JSON `[[x,y],[x,y],[x,y]]` em percentual. O painel fica em `WooCommerce/ProductConfiguration.php`.
- **Configuração do editor:** `EditorSurface.php` passa `photo {url, alt, width, height, points}` só quando o cadastro é válido.
- **Composição em `editor-v2.js`,** num canvas separado do fabric:
  1. exportar a arte plana atual;
  2. aplicar `setTransform` afim a partir dos 3 pares de pontos;
  3. recortar pela máscara deformada (`destination-in`);
  4. desenhar a foto com `multiply` dentro da máscara.
- **Sem dados novos no pedido:** nada muda no snapshot, na fila, nos downloads e no `resumo.txt`.
