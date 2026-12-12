# Plano 046 — Galeria do produto em tela cheia ao clicar

**Status:** Concluído — gates PHP e browser aprovados em 2026-12-12.  
**Data:** 2026-12-12  
**Branch:** `046-lightbox-galeria-produto`  
**Dependências:** nenhuma.  
**Origem:** pedido do usuário em 2026-12-12: ao clicar na foto do produto, abrir um carrossel com as fotos do produto.  
**ClickUp:** [1dfqjx6z2ty](https://app.clickup.com/t/1dfqjx6z2ty) — in progress

## Por quê

Na página do produto, clicar na foto não amplia nada, e o comprador não consegue ver detalhes da estampa nem passar pelas fotos em tamanho grande. Com esta mudança, o clique abre as fotos do produto em tela cheia, com navegação entre elas.

## Alcance

Global: a galeria de toda página de produto WooCommerce (`/produto/{slug}/`), produto simples e variável.

## Fora de escopo

- **Desligar o recurso pelo Personalizar.** O comportamento é da loja, não conteúdo. O tema fixa a opção "Lightbox" do Blocksy como ligada, e o interruptor do Personalizar deixa de ter efeito.
- **Visualização rápida (quick view) e cards da vitrine.** O Blocksy não abre o lightbox fora da página do produto.
- **Vídeos na galeria.** A loja não usa vídeo de produto.
- **Visual próprio do lightbox.** Usa o PhotoSwipe do WooCommerce com os ajustes de cor do tema descritos nos critérios.

## Critérios de aceite

1. **Clique na foto.** Quando o comprador clica na foto principal da galeria, as fotos do produto abrem em tela cheia, começando pela foto clicada.
2. **Botão de ampliar.** A galeria mostra um botão de ampliar sobre a foto, com nome acessível "Ampliar imagem" e área de toque de pelo menos 44 × 44 px. Ativá-lo por clique ou teclado abre a mesma tela cheia, na foto visível.
3. **Navegação.** Com mais de uma foto, a tela cheia tem setas "Anterior" e "Próxima", contador "N / T", deslize por toque e setas do teclado. A ordem é a da galeria do produto (imagem do produto e depois a galeria).
4. **Fechar.** Os botões de fechar, a tecla Esc e o toque fora da imagem fecham a tela cheia, e a página volta à mesma posição de rolagem.
5. **Imagem em alta.** A tela cheia carrega o arquivo original da Biblioteca de mídia, não a miniatura da página.
6. **Produto com uma foto.** Abre em tela cheia sem setas.
7. **Produto sem foto.** Com a imagem padrão do WooCommerce (placeholder), o clique não abre a tela cheia e o botão de ampliar não aparece.
8. **Troca de variação.** Em produto variável, depois de escolher uma variação com imagem própria, o clique abre a tela cheia com a imagem da variação.
9. **Favoritar.** O botão de favoritos sobre a galeria continua funcionando e não abre a tela cheia; o botão de ampliar não fica sob ele.
10. **Larguras.** Em 390, 768, 1024 e 1440 px, a tela cheia ocupa a janela, sem rolagem horizontal, e os controles têm área de toque de pelo menos 44 × 44 px.

## Inventário editorial

| Rota | Item | Onde edita |
| --- | --- | --- |
| `/produto/{slug}/` | Fotos da galeria, ordem e texto alternativo | Produtos > Editar produto > Imagem do produto e Galeria do produto (Biblioteca de mídia) |
| `/produto/{slug}/` | Imagem da variação | Produtos > Editar produto > Variações > imagem da variação |
| `/produto/{slug}/` | Rótulos "Ampliar imagem", "Fechar (Esc)", "Anterior", "Próxima", "Tela cheia" e "Ampliar/reduzir" | Texto funcional traduzível (WooCommerce, Blocksy e `petshop-theme`) |

Nenhum texto comercial nem caminho de imagem fica em código.

## Validação

- **Gate browser** `scripts/validate-046-product-lightbox-browser.mjs`, em 390, 768, 1024 e 1440 px. As amostras vêm de `scripts/setup-046-lightbox-samples.php`, que escolhe entre os produtos publicados um com galeria de 2+ fotos, um simples com 1 foto, um variável com imagem própria na variação e um sem foto. Cobre os critérios 1–10, inclusive o primeiro clique antes de o Blocksy carregar a galeria, Enter e Espaço no gatilho e arraste do carrossel sem abrir a tela cheia.
- **Gate PHP** `scripts/validate-046-product-lightbox.php`: theme mod ligado pelo filtro, valor `no` salvo no Personalizar sem efeito (e restaurado depois), `wc-product-gallery-lightbox` declarado, script e CSS do tema presentes.
- **Persistência:** a ordem da galeria é invertida no produto e a tela cheia passa a abrir na nova primeira foto; depois a ordem original volta.

## Contexto técnico

- O tema pai Blocksy só declara `wc-product-gallery-lightbox` e só renderiza o gatilho `.woocommerce-product-gallery__trigger` quando o theme mod `has_product_single_lightbox` vale `yes` (padrão `no`). O filtro `theme_mod_has_product_single_lightbox` no `functions.php` do tema filho fixa `yes`. Funciona igual na homologação e na HostGator, sem migração de banco.
- Com o gatilho presente, o Blocksy abre o PhotoSwipe só por ele. `assets/js/product-lightbox.js` repassa ao gatilho o clique na foto (ignora arraste de mais de 10 px), dá o nome acessível "Ampliar imagem" e aceita Espaço.
- O Blocksy carrega o módulo da galeria sob demanda (mouseover, toque ou focus no contêiner) e repete o clique original depois de carregar. O script espera o gatilho ficar pronto (até 3 s), trava contra duas instâncias do PhotoSwipe e repassa ao contêiner o focus do gatilho, para o teclado funcionar no primeiro uso.
- `style.css`: gatilho de 44 px abaixo do favoritar (que sobe para `z-index: 10`), cursor de zoom e fundo do PhotoSwipe opaco (o Blocksy força `.7`). Versão do tema 0.6.55.

## Checklist

- [x] Plano e ticket ClickUp.
- [x] Filtro do lightbox no tema filho.
- [x] Botão de ampliar com nome acessível, 44 px e sem conflito com favoritos.
- [x] Gate PHP.
- [x] Gate browser nas 4 larguras com amostra fora do produto principal.
- [x] Persistência da ordem da galeria.
- [x] Registro em `Plans/STATUS.md` e `scripts/run-gates.mjs`.

## Evidências

- 2026-12-12: gate PHP 046 e gate browser 046 aprovados em 390, 768, 1024 e 1440 px (amostras 1486, 12, 820 e 65). Capturas em `.local/evidence/046/`.
- 2026-12-12: persistência validada no produto 1486 (ordem invertida e restaurada).
- 2026-12-12: `node scripts/run-gates.mjs --changed --browser` aprovou 046, 014, 031, 032, 035 e 037. O gate 039 (carrinho) falhou uma vez em "Store API quantity=1 após o CEP" e passou isolado em seguida; as mudanças deste plano só valem na página de produto (CSS em `.single-product`, script carregado só em `is_product()`), e a instabilidade de frete/carrinho segue no plano 041.
