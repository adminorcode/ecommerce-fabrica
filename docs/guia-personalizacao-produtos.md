# Guia — cadastro de produtos personalizáveis

Público: quem cadastra produtos na loja. Nenhuma etapa de publicação exige alteração de código.

A personalização vive no `petshop-core`, com editor 2D dedicado. Todo produto personalizável é **variável** e vendido por pacote (seção 4.1). O lançamento cobre bandana e adesivo; uma superfície por produto. A forma vem da máscara cadastrada.

## 1. O que a loja já faz

Num produto variável habilitado, com pacotes, o cliente clica em **Personalizar produto**, monta a arte, escolhe o pacote e informa os tamanhos. A loja grava a personalização, liga essa arte ao item do carrinho e, depois, ao item do pedido. Duas artes do mesmo produto permanecem em linhas distintas.

```text
Produto WooCommerce
    └── Botão "Personalizar produto"
          └── Editor dedicado /personalize/editor/{id}/
                ├── Mockup (só na prévia)
                ├── Máscara e área em mm/DPI
                └── Texto e imagem do cliente
                      └── Revisar arte → Adicionar ao carrinho
                            └── Prévia + PNG de produção
                                  └── Carrinho e Checkout Blocks
                                        └── Pedido HPOS
                                              └── WooCommerce → Personalizações
```

O arquivo de produção já sai no tamanho calculado por `milímetros ÷ 25,4 × DPI`. O mockup não entra nesse PNG. A fila, o download protegido e o snapshot do pedido já existem. A operação da fila está em `docs/operacao-personalizacoes.md`.

## 2. Uma superfície

Cada produto tem uma área de impressão. A forma dessa área é a máscara cadastrada nele. Sem molde fixo: bandana, adesivo ou outro produto usam a própria máscara.

| Peça | Papel | Onde está |
| --- | --- | --- |
| Mockup | Foto de apresentação. Aparece atrás da arte na prévia e no editor. | Campo **Mockup base**, hoje. |
| Máscara | PNG com transparência. O contorno opaco é a forma impressa. | Campo **Máscara de recorte**, hoje. |
| Área de impressão | Largura, altura e DPI da peça acabada. | Campos de mm e DPI, hoje. |
| Linha de corte | Contorno por onde o material é cortado. É guia visual e não entra no arquivo. | Guia do contorno da máscara. |
| Sangria | Faixa de arte além da linha de corte, para a tolerância do corte. Entra no PNG de produção. | Medida em mm na mesma aba. |
| Margem de segurança | Faixa interna onde texto e detalhe importante devem ficar. É guia visual e não entra no arquivo. | Medida em mm na mesma aba. |

Sem máscara, a linha de corte é o retângulo da largura × altura. Com máscara, a linha de corte é o contorno dessa PNG, alinhado ao retângulo acabado. A máscara não substitui milímetros nem DPI: a medida física continua nos campos de área.

A prévia mostra o mockup e a arte recortada pela forma. O PNG de produção leva só a arte. Guias de corte, sangria e segurança ficam de fora dos dois arquivos.

## 3. Corte, sangria e margem

Linha de corte, sangria e margem de segurança ficam na aba **Personalização** do produto. Há uma superfície por produto.

Regras:

- Largura e altura são a medida acabada, de linha de corte a linha de corte.
- A sangria soma milímetros para fora, nos dois eixos. O PNG de produção mede `(largura + 2 × sangria) × (altura + 2 × sangria)`.
- A margem de segurança recua milímetros para dentro da linha de corte. O editor avisa quando o texto atravessa essa margem. O arquivo não desenha a margem.
- A forma irregular é a máscara. A sangria acompanha o contorno para fora; a margem acompanha o contorno para dentro. No retângulo sem máscara, as duas faixas seguem os lados do retângulo.
- O pedido guarda sangria, margem, máscara e mm/DPI usados na compra. Alterar o produto depois não muda o arquivo daquele pedido.
- Sangria acima de 25 mm, ou margem que não deixa área interna, tira o botão **Personalizar produto** e mostra o motivo na aba.
- Sangria 0 e margem 0 mantêm o PNG do tamanho acabado.

### Exemplo fechado

Bandana **M**, conforme guia fornecido pelo lojista em 2026-11-11: triângulo com base horizontal em cima e ponta central para baixo, área acabada **274,7 × 137,4 mm**, 150 DPI. Exemplo com sangria 3 mm e margem de segurança 5 mm.

| Medida | Valor |
| --- | --- |
| Linha de corte | Contorno triangular da máscara, dentro de 274,7 × 137,4 mm |
| Margem de segurança | 5 mm para dentro desse contorno |
| Sangria | 3 mm para fora desse contorno |
| Arquivo de produção | 280,7 × 143,4 mm → 1658 × 847 px |

Conta por eixo: `(274,7 + 2 × 3) ÷ 25,4 × 150 = 1658` e `(137,4 + 2 × 3) ÷ 25,4 × 150 = 847`, com arredondamento final. Os 3 mm e os 5 mm ilustram a conta. No produto, a loja grava a sangria e a margem que a confecção informar.

Com sangria 0, a mesma bandana gera **1622 × 811 px**. O exemplo quadrado antigo de 280 × 280 mm → 1689 × 1689 px com sangria continua como regressão matemática; não representa a bandana M.

## 4. Habilitar a personalização

1. Acesse **Produtos → Todos os produtos** e edite o produto.
2. Em **Dados do produto**, abra a aba **Personalização**.
3. Marque **Habilitar personalização**.
4. Preencha os campos e clique em **Atualizar**.

| Campo | O que faz | Regra |
| --- | --- | --- |
| Instrução para o cliente | Texto exibido acima do editor | Frase curta, por exemplo “Escreva o nome do pet com até 12 letras”. |
| Mockup base | Fundo do editor e da prévia | Foto do produto. Vazio usa a imagem principal do produto. |
| Máscara de recorte | Forma da área | PNG com transparência. Vazio: a forma é o retângulo da largura × altura. Onde a máscara é transparente, a arte sai cortada do arquivo final. |
| Largura / Altura imprimível (mm) | Medida acabada da área | Meça a peça que o cliente recebe, não a foto inteira do mockup. |
| DPI alvo | Resolução do PNG de produção | 150 para tecido, 300 para adesivo. Aceita 72 a 600. |
| Sangria (mm) | Faixa além da linha de corte | Entra no PNG, somada dos dois lados. De 0 a 25. Zero mantém o arquivo no tamanho acabado. |
| Margem de segurança (mm) | Faixa interna da linha de corte | Só guia. O editor avisa se o texto sair dela e ainda deixa confirmar. |
| Permitir texto | Libera caixas de texto | Ligado por padrão. |
| Permitir imagem do cliente | Libera uploads JPEG/PNG/WebP | Várias imagens, dentro dos limites técnicos globais. |
| Orientação da observação | Texto abaixo do campo **Tamanhos e observações**, na revisão | Explique como informar os tamanhos. O provisionamento grava “Informe os tamanhos e quantas peças de cada um. Exemplo: 5 P e 5 M.”. |

Abaixo da margem o painel mostra o tamanho do PNG, já com a sangria. Sem sangria, a bandana M aparece como `1622 × 811 px`. Com 3 mm de sangria, passa a `1658 × 847 px`.

### Valores de referência

Medidas aproximadas do guia de tamanhos fornecido pelo lojista. A amostra atual usa M. Os outros tamanhos são referência de cadastro, sem variações criadas neste ciclo.

| Bandana | Largura da base | Altura até a ponta |
| --- | --- | --- |
| P | 208,4 mm | 106,1 mm |
| M | 274,7 mm | 137,4 mm |
| G | 353,5 mm | 176,8 mm |
| GG | 424,2 mm | 212,1 mm |

A largura é aproximadamente duas vezes a altura. Preserve os valores do guia, inclusive a pequena diferença de proporção do P. A máscara deve preencher o retângulo dessas medidas com a base no topo e a ponta no centro inferior; não use um triângulo alto inscrito em área quadrada.

| Produto | Área acabada | DPI | Arquivo de hoje |
| --- | --- | --- | --- |
| Bandana M | 274,7 × 137,4 mm | 150 | 1622 × 811 px |
| Adesivo | 100 × 100 mm | 300 | 1181 × 1181 px |

Fórmula de hoje: `pixels = milímetros ÷ 25,4 × DPI`.

As medidas da bandana vêm do guia; DPI, sangria, margem e tolerâncias ainda precisam de calibração com a produção. O adesivo permanece uma amostra técnica.

## 5. Trocar mockup ou máscara

Abra a aba **Personalização**, use **Selecionar imagem** e escolha outro arquivo na Biblioteca de mídia. O texto alternativo é editado na Biblioteca de mídia. Pedido já fechado conserva o snapshot da configuração da compra.

### 4.1 Pacotes (unidades × valor)

O produto personalizável é vendido por pacote. Cada pacote é uma variação do WooCommerce, por exemplo 10 unidades por R$ 50 e 20 unidades por R$ 80.

1. Em **Produtos → Atributos**, use o atributo **Pacote**. Cadastre um termo por pacote, como “10 unidades” e “20 unidades”. A ordem dos termos é a ordem no editor.
2. No produto, em **Dados do produto**, escolha **Produto variável**.
3. Na aba **Atributos**, adicione **Pacote**, selecione os termos e marque **Usado para variações**.
4. Na aba **Variações**, gere as variações. Em cada uma, preencha preço, estoque e SKU.
5. Clique em **Atualizar**.

Regras:

- Só aparecem no editor os pacotes publicados, com preço e em estoque.
- Produto simples com personalização habilitada não abre o editor. A aba **Personalização** mostra o aviso em vermelho até existir pelo menos um pacote.
- No editor, a quantidade é o número de pacotes. O total é o preço do pacote × a quantidade.
- A arte é única, na medida cadastrada no produto. Os tamanhos das peças vão no campo **Tamanhos e observações**, obrigatório, com 3 a 500 caracteres.
- A observação aparece no carrinho, no checkout, na confirmação, nos e-mails, em **Minha conta**, no pedido do admin, na fila de produção e no `resumo.txt` do ZIP.
- Na vitrine, o card mostra só **Personalizar**, sem os botões de variação. A página do produto troca o formulário de variações pelo botão do editor.

## 6. Produto sem personalização

Com **Habilitar personalização** desmarcado, ou com largura, altura ou DPI inválidos, o produto segue o fluxo comum: sem botão extra e sem editor.

## 7. Página `/personalize/`

- Editada em **Páginas → Personalize**, com blocos Gutenberg.
- Título, introdução, imagens e CTAs são blocos comuns.
- A vitrine é o bloco **Produtos personalizáveis** (`petshop/personalizable-products`). Ela lista produtos publicados, compráveis e com personalização habilitada. No painel lateral, ajuste **Quantidade de produtos** e **Colunas**.
- A migração troca só o texto provisório “Personalização em preparação”. Página já editada permanece como o cliente deixou.

## 8. O que o cliente vê

1. Na página do produto aparecem a instrução e o botão **Personalizar produto**.
2. Abre uma página dedicada. Há texto multilinha, fontes locais (Nunito Sans e Kalam), tamanho, negrito/itálico, alinhamento e cor livre. Várias imagens e textos podem ser selecionados, ordenados, bloqueados, duplicados e excluídos pelo painel Camadas. Zoom/pan não alteram a impressão. O histórico preserva também imagens removidas.
3. Revisar arte envia os originais e gera prévia recortada e PNG com sangria. A revisão mostra produto, pacote, número de pacotes e total, além do campo obrigatório **Tamanhos e observações**: Voltar à edição ou Adicionar ao carrinho. Qualquer mudança exige nova revisão. Avisos de resolução e margem não bloqueiam por si só; resolução é recalculada conforme a escala física da imagem.
4. A prévia segue no carrinho, no checkout, no e-mail e em **Minha conta → Pedidos**.
5. Artes diferentes do mesmo produto não se juntam na mesma linha.

As guias não saem na prévia nem no PNG.

## 9. Limites de arquivo

- Formatos aceitos do cliente: JPEG, PNG e WebP. SVG é recusado.
- Tamanho e megapixels máximos ficam em **WooCommerce → Configurações → Produtos → Personalizações**.
- A resolução efetiva de cada imagem é comparada ao tamanho físico ocupado e ao DPI; ampliar ou reduzir a imagem atualiza o aviso antes da confirmação.

## 10. Checklist antes de publicar

- [ ] Mockup mostra o produto e o lugar da impressão.
- [ ] Máscara, quando usada, tem o contorno real da peça e transparência fora da forma.
- [ ] Largura, altura e DPI são a medida acabada conferida com a produção.
- [ ] Sangria e margem de segurança gravadas com os milímetros da confecção. Zero é medida válida.
- [ ] Fontes e cores existem no processo de impressão.
- [ ] Instrução comercial revisada.
- [ ] Produto variável com o atributo **Pacote**, cada variação com preço e estoque.
- [ ] Orientação da observação revisada.
- [ ] Teste: personalizar, escolher o pacote, informar os tamanhos, adicionar ao carrinho e conferir a prévia e a observação no checkout.
- [ ] O PNG na fila mede a área acabada mais a sangria dos dois lados, sem mockup e sem guias.
- [ ] Texto de prova permanece dentro da margem de segurança.


## 11. Rascunho e limites técnicos do editor v2

O rascunho usa IndexedDB, vinculado à sessão/conta atual e ao produto, sem arquivos no localStorage. Recarregar a página restaura a composição e os originais locais. A retenção de rascunhos define sua expiração (7 dias por padrão); mudar configuração física ou mídia do produto invalida a recuperação antiga, com aviso. Não existe projeto salvo na conta. Se o navegador não permitir armazenamento, o editor informa que a página deve permanecer aberta.

Em **WooCommerce → Configurações → Produtos → Personalizações**: upload 8 MB por arquivo, 40 MP por imagem/produção, documento 512 KB e total de imagens 64 MB por arte, como padrões. O navegador também limita a soma de pixels decodificados ao dobro do orçamento por imagem. Não há limite comercial de quantidade de textos/imagens. O limite de segurança de uploads do servidor é 20 requisições por hora por identidade.

Mockup e máscara devem ocupar coordenadas coerentes: a área de produção ocupa os 76% centrais do canvas, preservando a proporção física; a área acabada desconta a sangria. Use mockup preparado para esse posicionamento. Em peças não quadradas, como a bandana, o editor mostra só a faixa do canvas em volta da área de produção (1,4 × a medida dela). Por isso, a parte do mockup acima e abaixo da peça não aparece durante a edição. A prévia de revisão e os arquivos de produção continuam usando o canvas quadrado inteiro. As amostras locais possuem ilustrações planas triangular/circular, não fotografias. Substitua pela mídia real da peça na aba Personalização; alt na Biblioteca de mídia.

O seed não sobrescreve produtos existentes. O provisionamento dos mockups v2 só substitui o PNG técnico original com hash intacto; qualquer mídia editada pelo cliente é preservada.

Selecionar uma imagem ou texto no canvas mantém as ferramentas recolhidas. Use **Editar seleção** para abrir as propriedades do objeto; fechar esse painel preserva a seleção e a visualização.
