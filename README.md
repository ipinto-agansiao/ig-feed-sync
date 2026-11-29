# IG Feed Sync

Grelha de publicações do Instagram alimentada pelo n8n e pelo Apify. O plugin não faz pedidos para fora do site: é o n8n que envia as publicações para a REST API.

## Atualizações (GitHub)

Os sites recebem as versões novas a partir das releases do repositório público definido em `IGFS_UPDATE_REPO`, no `ig-feed-sync.php`. Não é preciso nenhum plugin extra: a biblioteca Plugin Update Checker vem dentro de `lib/`.

Para publicar uma versão nova:

1. Subir o número da versão no `ig-feed-sync.php`, em dois sítios: no cabeçalho `Version:` e na constante `IGFS_VERSION` (ex.: `1.3.0`).
2. Fazer commit e push para o GitHub.
3. No GitHub, ir a **Releases > Draft a new release**:
   - criar a tag `v1.3.0`;
   - carregar em **Publish release**.

   A Action `.github/workflows/release.yml` gera `ig-feed-sync.zip` e junta-o à release.
4. Nos sites, a atualização aparece em **Plugins**, com o botão **Atualizar agora**. Com as atualizações automáticas ativas nesse plugin, os sites atualizam-se sozinhos.

## n8n: um só workflow para todos os clientes

Instalação, feita uma única vez:

1. No n8n, importar `n8n/ig-feed-sync.json`.
2. Criar a credencial **Header Auth** "Apify":
   - Name: `Authorization`;
   - Value: `Bearer <token do Apify>`.

   Atribuir esta credencial aos 6 nós `Apify: …` (perfil, iniciar posts, ver estado, resultados, extras e extras (intropix)).
3. No nó **Sincronizar cada cliente**, escolher este mesmo workflow na lista "Workflow".
4. Ativar o workflow. Por defeito corre de 12 em 12 horas.

Como funciona:

- O nó **Clientes** tem a lista dos sites.
- O workflow chama-se a si próprio uma vez por cliente, um cliente de cada vez.
- Se um cliente falhar, passa ao seguinte. O erro fica nas execuções do n8n.

## Avisos de erro

- **No WordPress:** se o Instagram não devolver uma conta (porque não existe, é privada ou tem restrição de idade), aparece um aviso vermelho no painel. As definições mostram, para cada conta, a foto, o nome e os seguidores que o Instagram devolveu. Assim dá para confirmar que é a conta certa: um nome mal escrito pode corresponder a outra pessoa.
- **No n8n:** a execução dessa conta fica vermelha, com o erro do Instagram.
- **Por email (Brevo):** importar `n8n/ig-feed-sync-avisos.json` como um workflow à parte. No nó "Enviar email (Brevo)":
  1. escolher a credencial **Header Auth** do Brevo (Name `api-key`, Value com a chave da API);
  2. no JSON, trocar `REMETENTE@dominio.pt` por um remetente validado no Brevo e `DESTINO@dominio.pt` pelo email que recebe os avisos;
  3. guardar.

  Depois, no workflow "IG Feed Sync", ir a **⋯ > Settings > Error workflow** e escolher "IG Feed Sync - Avisos". Não é preciso ativar o workflow de avisos.

## Juntar um cliente

1. Copiar a pasta `ig-feed-sync` para `wp-content/plugins/` e ativar o plugin.
2. Em **Definições > IG Feed Sync**, preencher:
   - a conta do Instagram;
   - a data de "Importar desde";
   - a opção "Ativa".
3. Copiar a chave da mesma página.
4. No nó **Clientes** do n8n, acrescentar uma linha:
   `{ site: 'https://site.pt', key: 'CHAVE', active: true },`
5. Executar o workflow uma vez à mão (**Execute workflow**) para a primeira importação.
6. Pôr o shortcode no tema ou numa página.

Cada site guarda a data da última publicação recebida. Os pedidos seguintes só trazem o que é novo: o actor normal recebe a data e hora exatas (`since_at`, 1 s depois da última publicação), por isso não volta a cobrar publicações já importadas. O actor intropix só aceita o dia (`since`) e repete as publicações desse dia até haver uma mais recente.

**Publicações fixadas:** a grelha mostra primeiro as publicações fixadas no perfil, pela ordem do Instagram (no máximo 3), e depois as restantes por data, como no perfil.

- A lista vem do pedido ao perfil que o n8n já faz (`latestPosts`, campo `isPinned`), por isso não tem custo extra no Apify. É substituída em cada execução: quando uma publicação deixa de estar fixada, volta ao seu lugar pela data.
- Se uma publicação fixada for mais antiga do que "Importar desde", o site pede-a ao n8n como publicação extra e é importada uma só vez.
- Com o actor intropix, o perfil não é pedido: a lista guardada não muda.
- A opção `skipPinnedPosts` do Apify não está ligada: se uma publicação nova for fixada antes de o n8n correr, deixaria de ser importada.

Os nós "WP: guardar publicação" e "WP: guardar extra" repetem o pedido até 3 vezes, com 5 s de intervalo, e esperam 2 s entre publicações. Isto evita os `503` de alojamentos partilhados, porque cada publicação descarrega e converte imagens. Para ir buscar publicações mais antigas, muda a data de "Importar desde" e guarda. A execução seguinte volta a pedir a partir dessa data e as publicações que já existem não são duplicadas.

## Cabeçalho

Por cima da grelha aparece a foto e o nome da conta. Para o esconder, desligar Definições > IG Feed Sync > Cabeçalho (ligado por defeito). No shortcode, `header="1"` ou `header="0"` muda só essa grelha.

## Lightbox e imagens

- **Lightbox:** ao clicar numa publicação, abre uma janela no próprio site, com a imagem ou o carrossel completo, a legenda, a data e o botão "Ver no Instagram".
  - **Computador:** setas laterais para mudar de publicação, setas e pontos na imagem para o carrossel, e setas do teclado. O Esc fecha a janela.
  - **Telemóvel:** barra por baixo da imagem com os pontos do carrossel ao centro e as setas de publicação dos lados, que funcionam também nos vídeos (o iframe não deixa deslizar). O carrossel passa-se a deslizar.
  - **Botão "Ver no Instagram":** por defeito só aparece nos vídeos. A opção "Mostrar também nas fotos" está em Definições > IG Feed Sync > Imagens.
  - Ctrl ou Cmd + clique abre a publicação no Instagram.
  - Liga-se e desliga-se em Definições > IG Feed Sync > Imagens > Lightbox. No shortcode, `lightbox="1"` ou `lightbox="0"` muda só essa grelha.
- **Vídeos:** abrem no embed do Instagram (iframe), com o botão "Ver no Instagram" para o caso de não abrirem (por exemplo, em contas com restrição de idade).
  - O embed coloca cookies da Meta, por isso só carrega com consentimento de marketing no Complianz. Sem consentimento, mostra a capa e o botão.
  - Num site sem Complianz, o tema pode definir `window.igfsConsent = function () { return true/false; }`.
- **Imagens:** são convertidas para WebP (ou JPEG, se o servidor não suportar WebP), com um máximo de 1080 px e qualidade 80. Cada imagem gera só os tamanhos `thumbnail` e `medium_large`, cerca de 60 KB no total. O tamanho máximo (480 a 2160 px) e a qualidade (50 a 95) mudam-se em Definições > IG Feed Sync > Imagens e valem para as imagens importadas a partir daí.
- **Carrosséis:** guardam até 10 imagens.

## Traduções e sites multilingues

**Textos do plugin (gettext):** as strings de origem estão em inglês, com o text domain `ig-feed-sync`. O plugin inclui `languages/ig-feed-sync-pt_PT` (completo) e `-es_ES` (só os textos da grelha e da lightbox). Para outra língua, traduzir `languages/ig-feed-sync.pot` com o Loco Translate ou o Poedit; os ficheiros em `wp-content/languages/plugins/` têm prioridade sobre os do plugin.

**WPML e Polylang:**

- As publicações não se traduzem (`wpml-config.xml`): a grelha mostra as mesmas em todas as línguas.
- As legendas aparecem em **Tradução de strings** (WPML) ou **Idiomas > Traduções** (Polylang), no grupo `ig-feed-sync`, na primeira vez que a grelha é vista. Cada uma chama-se `caption <ID>`. Se a legenda mudar, a tradução tem de ser revista.
- O texto do botão das definições (`igfs_btn_text`) também aparece lá, como texto de administração.
- Os atributos `title` e `button` do shortcode escrevem-se na página de cada língua.

**TranslatePress:** desde a 1.13.0, nas línguas que não são a de origem, as legendas (na lightbox e no `alt` das imagens), o texto do botão e os textos da lightbox são traduzidos pelo TranslatePress, linha a linha, com a tradução automática do site (se estiver ligada). As traduções ficam no dicionário do TranslatePress e podem ser revistas no editor ou na tabela `trp_dictionary_*`. Os dados da lightbox vão com `data-no-translation`: antes, o TranslatePress traduzia o JSON inteiro como uma só frase e a tradução automática estragava-o (a lightbox deixava de abrir).

## Várias contas no mesmo site

1. Em **Definições > IG Feed Sync > Outras contas**, escrever uma conta por linha, com o nome e a data de início:
   `outraconta 2026-06-01`
2. No nó **Clientes** do n8n, acrescentar uma linha para essa conta, com o mesmo site e a mesma chave:
   `{ site: 'https://site.pt', key: 'CHAVE', account: 'outraconta', active: true },`
3. Mostrar a grelha dessa conta com `[igfs_feed account="outraconta" ...]`. Sem `account`, a grelha mostra a conta principal.

Regras:

- Cada conta tem a sua data de última publicação e o seu perfil.
- A "Imagem do perfil" das definições e as "Publicações extra" só se aplicam à conta principal.
- Uma publicação pode pertencer a várias contas do site (ex.: partilhada entre duas contas). Se o n8n a receber de outra conta, o plugin junta essa conta à mesma entrada, sem duplicar a publicação nem as imagens. Aparece na grelha de cada conta.
- Na caixa "Instagram" do editor marcam-se as contas da publicação. Sem nenhuma marcada, fica na conta principal.
- A lista de publicações tem a coluna "Conta" e um filtro por conta. Nas definições, cada conta mostra quantas publicações tem.

## Contas com restrição de idade (actor intropix)

O actor normal do Apify não lê contas com restrição de idade. Para essas contas, acrescentar `actor: 'intropix'` à linha do cliente, no nó **Clientes**:

`{ site: 'https://site.pt', key: 'CHAVE', account: 'conta', actor: 'intropix', active: true },`

- O workflow usa então o actor `intropix/instagram-posts-reels-scraper` e converte o resultado para o mesmo formato. O plugin não muda.
- O perfil (nome, seguidores e foto) vem das próprias publicações e só é atualizado quando há publicações novas. Este actor não devolve o número de publicações, por isso o cabeçalho não o mostra.
- O preço é por publicação, um pouco acima do actor normal. Usar só nas contas que precisam.

## Colaborações e publicações com restrição de idade

- **Colaborações sem restrição:** colar o link em **Publicações extra**, nas definições do plugin. O n8n importa-a na execução seguinte.
- **Publicações extra com restrição de idade** (incluindo as fixadas mais antigas do que "Importar desde"): o Apify normal responde `restricted_page`. O workflow junta essas e pede-as uma vez ao actor intropix (`postUrls`), que as consegue ler. Depois de guardadas, deixam de ser pedidas.
- **Publicações com restrição de idade que não vêm como extra:** se o intropix também falhar, adicioná-las à mão em **Instagram > Adicionar**:
  1. Pôr um título.
  2. Escolher a imagem de destaque.
  3. Na caixa "Instagram", colar o link e escolher o tipo.
  4. Acertar a data e publicar.

  A publicação fica com o shortcode do Instagram. Por isso o n8n não a duplica e deixa de a pedir em "Publicações extra".

## Apagar publicações e recomeçar

- **Apagar algumas:** em Instagram, selecionar as publicações e escolher a ação em massa "Apagar com imagens". A publicação e as imagens dela (capa e carrossel) são apagadas. Volta na próxima importação se estiver dentro das datas ou em Publicações extra.
- **Esconder para sempre:** "Mover para o lixo". As publicações no lixo não voltam a ser importadas.
- Apagar definitivamente (pelo lixo ou pela ação em massa) apaga sempre as imagens carregadas para a publicação. As imagens da biblioteca ligadas a outros conteúdos não são tocadas.
- **Apagar tudo e recomeçar** (Definições > IG Feed Sync): apaga todas as publicações, incluindo as do lixo, as imagens, as fotos de perfil e o estado de cada conta (data da última publicação, fixadas). As definições e a chave ficam. A próxima execução do n8n importa tudo desde a data inicial de cada conta.

## Shortcode

```
[igfs_feed layout="cards" num="7" featured="tall"]
[igfs_feed layout="highlight" num="9" cols="4" title="#conta" button="Ver mais no Instagram"]
```

Todos os atributos (os valores são exemplos):

```
[igfs_feed account="outraconta" layout="cards" num="7" cols="4" featured="tall" ratio="4/5" width="1200" bg="#f5f1ec" btn_bg="#0a1a6e" btn_color="#ffffff" title="@outraconta" button="Ver no Instagram" header="1" lightbox="1"]
```

- `cards`: cabeçalho com foto, publicações e seguidores, e um cabeçalho pequeno em cada cartão.
- `highlight`: imagens quadradas, com a primeira em 2x2.
- `featured="tall"`: a primeira publicação ocupa uma coluna mais larga e tem a altura de 2 linhas. A imagem fica quadrada e alinhada ao topo. As outras colunas têm 2 publicações cada. Com 4 colunas, usar `num="7"`. Esta opção precisa de uma proporção numérica (não funciona com `ratio="auto"`).
- `featured="1"`: a primeira publicação ocupa 2x2. Com 4 colunas, usar `num="9"`. `featured="0"` desliga o destaque.
- `ratio`: proporção das imagens. Por defeito é `1` (quadrado); `4/5` é a proporção vertical do Instagram. Com `auto`, cada imagem mantém a proporção original.
- `width`: largura máxima da grelha, em px. Sem este atributo, a grelha ocupa a largura toda.
- `bg`: cor de fundo dos cartões no layout `cards`, em hexadecimal (ex.: `bg="#f5f1ec"`). Sem este atributo, o fundo é branco. Um valor que não seja uma cor hex é ignorado.
- Imagem do perfil: pode ser escolhida em Definições > IG Feed Sync. Se não for escolhida nenhuma, é usada a foto do Instagram, atualizada de 7 em 7 dias.
- **Botão "Ver no Instagram":** configura-se em Definições > IG Feed Sync. Tem texto, cor de fundo, cor do texto, estilo (cheio ou só contorno), cantos arredondados e maiúsculas.
  - O texto e as cores definidos aparecem em todas as grelhas.
  - No shortcode, `btn_bg="#..."` muda a cor de fundo do botão e `btn_color="#..."` a cor do texto, só nessa grelha. Um valor que não seja uma cor hex é ignorado e fica a cor das definições.
  - No shortcode, `button="..."` muda o texto e `button=""` esconde o botão.
- Para outros ajustes no CSS do tema, há estas variáveis em `.igfs`: `--igfs-card`, `--igfs-muted` e `--igfs-gap`.

### Slider (`slider="1"`)

```
[igfs_feed layout="cards" num="9" cols="3" slider="1"]
```

- As publicações ficam numa só linha horizontal, com setas nas pontas e pontos por baixo (como no Instagram). As setas avançam uma publicação de cada vez e desaparecem no início e no fim.
- `cols` diz quantas se veem de cada vez no computador (a partir de 768 px). No telemóvel aparece sempre 1.
- O Swiper e o `assets/slider.js` só são carregados nas páginas com `slider="1"`.
- **Swiper do site:** se o site já regista um script com o nome `swiper` (Elementor e muitos temas), o plugin usa esse e não carrega o seu. Se não, usa o Swiper 11.2.10 que vem no plugin (`assets/swiper/`, licença MIT, sem CDN). Testado com as versões 5.4.5, 8.4.7, 11.2.10 e 14.4.0.
- Se o tema registar o Swiper com outro nome, indicar esse nome com o filtro `igfs_swiper_handle` (o nome tem de estar registado, senão o plugin usa o seu):
  ```php
  add_filter( 'igfs_swiper_handle', fn() => 'meu-swiper' );
  ```
  Com `fn() => 'igfs-swiper'`, o plugin usa sempre o seu Swiper.
- Se o tema meter o Swiper dentro do seu próprio JS, sem o registar no WordPress, o plugin não o vê e carrega o seu.
- O CSS do Swiper não é carregado: as regras base que o slider precisa estão no `feed.css`, limitadas a `.igfs__slider`. Por isso, o CSS do Swiper do site (de qualquer versão) não muda o slider.
- Com `slider="1"`, o atributo `featured` é ignorado. A lightbox funciona como na grelha.

**Mudar o aspeto no tema.** Não editar o `feed.css` do plugin, porque as atualizações substituem-no. Pôr as regras no CSS do tema:

- Cores e tamanhos: mudar estas variáveis em `.igfs__slider` (valores por defeito entre parênteses):
  - `--igfs-arrow-bg` (`rgba(255,255,255,.9)`): fundo da seta.
  - `--igfs-arrow-color` (`#262626`): cor do chevron.
  - `--igfs-arrow-size` (`36px`): largura e altura da seta.
  - `--igfs-arrow-radius` (`50%`): cantos da seta; `0` deixa-a quadrada.
  - `--igfs-dot` (`#a8a8a8`): cor dos pontos.
  - `--igfs-dot-active` (`#0095f6`): cor do ponto ativo.
  - `--igfs-dot-size` (`7px`): tamanho dos pontos.
- Estrutura do HTML:
  ```
  .igfs__slider
    .swiper > ul.igfs__grid.swiper-wrapper > li.igfs__item.swiper-slide
    button.igfs__arrow.igfs__arrow--prev
    button.igfs__arrow.igfs__arrow--next
    .igfs__dots > .swiper-pagination-bullet (.swiper-pagination-bullet-active)
  ```
- Formato das setas: o chevron é desenhado no `.igfs__arrow::after` (uma borda rodada). Para usar um ícone próprio, esconder o `::after` e pôr o ícone como `background` da seta. A posição muda-se com `left` em `.igfs__arrow--prev` e `right` em `.igfs__arrow--next` (ex.: `left: -50px` põe a seta fora das imagens). A seta desligada tem a classe `.igfs__arrow--off`.
- Formato dos pontos: as regras do plugin são muito específicas, porque têm de ganhar ao CSS do Swiper que o site possa ter. Para mudar mais do que as variáveis permitem, usar pelo menos este seletor: `.igfs .igfs__dots .swiper-pagination-bullet.swiper-pagination-bullet { … }`. O ponto ativo leva também `.swiper-pagination-bullet-active`. O Swiper encolhe os pontos das pontas com `transform: scale()`, por isso não usar `transform` nos pontos.

## Desligar ou cortar o acesso

- No n8n: pôr `active: false` na linha do cliente, no nó **Clientes**.
- No WordPress: desligar a opção "Ativa". Os pedidos de escrita passam a devolver 403.
- Se a chave for exposta, usar "Gerar chave nova" e atualizar a credencial no n8n.

## REST API (`/wp-json/igfs/v1`, header `X-IGFS-Key`)

| Rota | Método | O que faz |
|---|---|---|
| `/state` | GET | Devolve `enabled`, `username` e `since`. Regista a hora do pedido. |
| `/profile` | POST | Recebe `username`, `full_name`, `followers`, `posts_count` e `avatar_url`. |
| `/posts` | POST | Recebe `shortcode`, `url`, `caption`, `type` (`Image`, `Video` ou `Sidecar`), `timestamp` e `image_url`. |

Regras:

- `since` é o dia da última publicação guardada, ou a data inicial se ainda não houver nenhuma.
- As publicações repetidas são atualizadas pelo `shortcode`. As que estão no lixo não voltam.
- As imagens só são aceites da CDN do Instagram (`cdninstagram.com` e `fbcdn.net`). O filtro `igfs_image_hosts` permite mudar esta lista.
- Dos carrosséis guardam-se até 10 imagens. Dos vídeos guarda-se a miniatura e o vídeo abre no embed do Instagram.
- O workflow envia as publicações das mais antigas para as mais recentes. Se falhar a meio, a execução seguinte retoma sem deixar buracos.

## Sites com Basic Auth (staging)

O n8n não passa a Basic Auth do servidor. Para que chegue ao plugin, abrir só o caminho do plugin no `.htaccess`, por exemplo:
`SetEnvIf Request_URI "^/wp-json/igfs/" <variável de exceção>`.
O plugin continua protegido pela chave.
