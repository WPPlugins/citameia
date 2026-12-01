=== CítameIA ===
Contributors: gizmo13, freemius
Tags: seo, geo, aeo, schema, llms.txt
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.64.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Optimize your WordPress site so AI engines (ChatGPT, Gemini, Perplexity, Google AI Overviews) find you and cite you.

== Description ==

CítameIA automates the technical GEO (Generative Engine Optimization) and AEO (Answer Engine Optimization) tasks that agencies usually charge a lot for:

* Automatically generates schema.org markup (Organization/LocalBusiness, WebSite, Article, Product) across your site.
* `[citameia_faq]` shortcode to create FAQs that display on screen AND generate FAQPage schema.
* Generates and serves an llms.txt file with your business information in a format AI engines can read directly.
* Generates an llms-full.txt file: the full text of your pages already converted to Markdown, so an AI model can read your whole site in one request instead of crawling page by page through HTML, menus, scripts and cookie notices. Includes price, availability and SKU for WooCommerce products, with a size cap that puts your most important pages first.
* Audit panel with a "citability score" and an actionable checklist.
* Content citability analyzer: paste text or a URL and get a score on 3 signals AI engines look for (direct answers, scannable structure, right length for the content type), with concrete suggestions to fix each one. Optionally compare your results against a competitor tested with the same question.
* IndexNow (opt-in): notifies Bing and other participating search engines the moment you publish or update a page, instead of waiting for them to crawl it. Since ChatGPT's web search relies largely on Bing's index, this shortens the time between publishing and being findable by AI search. Detects Yoast SEO Premium, Rank Math, SEOPress and other IndexNow plugins and pauses itself to avoid double submissions.
* Compatible with WooCommerce (automatic Product schema, plus a "Products most visited via AI" report for Pro users showing which of your products AI engines are actually sending customers to).
* Free version included. CítameIA Pro adds AI bot monitoring with history, classified by intent (live demand from people asking an AI right now, AI search indexing, and model training) with automatic diagnostics (including real human visits referred by ChatGPT, Perplexity, Gemini, or Claude, and which products they visited on WooCommerce stores), an IndexNow history that confirms when Bingbot actually visited each notified page, automatic reports (PDF, weekly email, verified-score badge) with a redesigned layout, score trend history, and full AI mention testing breakdown.

**Note on language:** the plugin's admin interface (buttons, screens, messages) is currently in Spanish. This description is in English for reach, but Spanish is the plugin's source language for now — English translation via the WordPress.org community translation project is planned for a future release.

= Why GEO/AEO matters =

Search is changing. More people ask ChatGPT, Gemini, Perplexity, or Google AI Overviews directly instead of clicking through ten blue links. If your site isn't structured in a way these engines can parse and trust, you simply don't get mentioned — no matter how good your traditional SEO is. CítameIA closes that gap without requiring you to hire an agency or write a single line of code.

== Installation ==

1. Upload the `citameia` folder to `/wp-content/plugins/`.
2. Activate the plugin from the WordPress "Plugins" menu.
3. Go to "CítameIA" > "Business data" and fill in your information.
4. Go to "CítameIA" > "llms.txt" and click "Generate / update now".
5. Add the `[citameia_faq]` shortcode with `[citameia_faq_item]` to your key pages, or use the FAQ builder screen. (The old `[geo_faq]` / `[geo_faq_item]` names still work too, kept for backward compatibility.)
6. Check your score under "CítameIA" > "Panel".

== Frequently Asked Questions ==

= Is CítameIA free? =

Yes. The free version includes business data and schema.org generation, unlimited FAQ groups, schema validation, llms.txt, your current citability score, a content citability analyzer (paste text or a URL), Open Graph/Twitter Card tags, an external-presence checklist, and manual AI mention testing with 4 fixed questions plus an optional competitor comparison. CítameIA Pro adds AI bot monitoring with history (including real human visits referred by ChatGPT, Perplexity, Gemini, or Claude, and which WooCommerce products they visited), automatic reports (PDF, weekly email, badge), score history, and the full AI mention testing breakdown.

= What is the "citability score"? =

A 0-100 score summarizing how ready your site is for AI engines (ChatGPT, Gemini, Perplexity, Google AI Overviews) to understand, mention, and correctly cite it. It's calculated from technical checks (schema.org, llms.txt, structured FAQs) and external signals (presence on other sites, business-data consistency).

= Does it work alongside Yoast SEO or Rank Math? =

Yes. CítameIA detects if Yoast SEO, Rank Math, or Google for WooCommerce are already generating their own schema.org markup, and avoids duplicating it so you never end up with conflicting structured data on the same page.

= Is it compatible with WooCommerce? =

Yes, it automatically generates Product schema for your WooCommerce products.

= Does CítameIA send my site's data anywhere? =

CítameIA uses the Freemius SDK for Pro license management and aggregated, anonymous usage analytics. The first time you activate the plugin, you're explicitly asked whether you consent to sharing that data — you can use the free version without opting in.

If you turn on IndexNow (off by default), the URLs of the pages you publish or update are sent to the IndexNow API. See "External services" below.

= Does IndexNow help with Google? =

No. Google doesn't participate in IndexNow, so nothing changes for Google (your sitemap still covers it). IndexNow reaches Bing, Yandex, Naver, Seznam and Yep. Notifying a search engine also doesn't guarantee an AI will cite you — it only gets your page read sooner.

= What happens if I cancel my Pro license? =

Your data and settings are not deleted. Pro-only features (AI bot monitoring, automatic reports, score history, and the full AI mention testing breakdown) lock again, but everything in the free version — including unlimited FAQ groups — keeps working normally.

== External services ==

This plugin connects to the IndexNow API (https://api.indexnow.org/indexnow) only if you turn on the IndexNow feature under "CítameIA" > "IndexNow". It is off by default.

* What it's used for: notifying participating search engines (Microsoft Bing, Yandex, Naver, Seznam.cz, Yep) that a page on your site was published or updated, so they can crawl it sooner.
* What is sent and when: each time you publish or update public content (and when you press "Send test notification" or, in Pro, "Notify the whole site"), the plugin sends the page URL(s), your site's host name, and a random verification key generated by the plugin. No visitor, customer, or personal data is sent.
* The same key is served by your own site at /{key}.txt so search engines can verify ownership.
* This service is provided by IndexNow.org: terms of use https://www.indexnow.org/terms. The API endpoint is operated by Microsoft Bing: privacy statement https://privacy.microsoft.com/privacystatement

== Screenshots ==

1. Main panel: citability score, trend, and category checklist.
2. Reports: downloadable PDF, automatic weekly email, and verified-score badge.
3. AI bot monitoring: real activity over the last 30 days, by engine.
4. External presence: checklist of trust signals outside your own site.
5. AI mention testing: fixed test questions and result logging.
6. Plans screen: comparison between CítameIA Free and Pro.

== Changelog ==

= 1.64.0 =
* Importante: el llms-full.txt se generaba ejecutando cada página con la
  sesión de quien le daba al botón, casi siempre un administrador. En un
  sitio con área de clientes, panel de socios o cualquier página que
  cambie según quién la mira, eso escribía los datos de esa persona en un
  archivo público de la raíz del sitio. Ahora la generación corre sin
  sesión, que es lo que ve un bot y lo único que debe acabar ahí. Si tu
  sitio tiene páginas de ese tipo, regenera el archivo y revísalo.
* Las páginas publicadas que no entran al archivo ya no se saltan en
  silencio. Si el contenido de una página sale vacío, el panel la nombra
  y explica por qué suele pasar: el texto no está en el editor, sino en
  la plantilla del tema o en un shortcode. Antes, una página de contacto
  podía llevar meses fuera del archivo sin que nadie se enterara.

= 1.63.2 =
* Los shortcodes de un constructor visual guardan su configuración entera
  dentro del propio shortcode, y uno solo puede pasar de mil quinientos
  caracteres. El filtro de la versión anterior se rendía antes de llegar
  al final y los dejaba publicados enteros.
* El precio de una oferta salía repetido cuatro veces en las páginas que
  muestran una rejilla de productos: "$260.00 El precio original era:
  $260.00.$220.00El precio actual es: $220.00." El arreglo anterior solo
  alcanzaba a la ficha del producto, no a esas rejillas.
* La causa era el texto que WooCommerce reserva para lectores de
  pantalla. En una página ese texto es correcto y necesario; en un
  archivo de texto plano no hay dos canales y lo único que hace es
  duplicar, así que ya no entra. Lo mismo con las clases equivalentes de
  otros marcos (sr-only, visually-hidden).
* El tachado se convierte a Markdown. En una tienda eso es lo que
  distingue un descuento de un rango: ahora dice "~~$260.00~~ $220.00"
  en vez de dos cifras seguidas sin explicación.

= 1.63.1 =
* El precio de los productos salía con el símbolo de moneda sin
  decodificar y con el texto que WooCommerce reserva para lectores de
  pantalla, así que una oferta aparecía como "&#36;300.00 El precio
  original era: &#036;300.00.&#36;280.00El precio actual es:". Ahora dice
  "$280.00 (antes $300.00)".
* Los shortcodes que llegan sin resolver ya no se publican. El contenido
  pasa por do_shortcode, pero eso solo ejecuta los que estén registrados
  en ese momento: los de un constructor visual como WPBakery a menudo no
  lo están al generar el archivo, y el "[vc_row]" o el "[product_grid
  build_query=...]" acababan en el archivo como si fueran texto.
* Para quitarlos se piden señas de ser un shortcode y no una acotación:
  el nombre con guion bajo, o atributos con un signo igual. Así "[sic]",
  "[1]", "[nota al pie]" y "[N. del T.: ...]" se quedan donde el autor
  los puso, y lo que va dentro de un bloque de código tampoco se toca.
* Las descripciones del llms.txt también decodifican las entidades, por
  la misma razón que el precio.

= 1.63.0 =
* Las entradas del llms.txt ahora llevan descripción: "- [Título](URL):
  de qué va esta página". Antes solo iban título y URL, así que un modelo
  leía "Soporte" y tenía que abrir la página para saber si le servía. Con
  la descripción puede decidir antes de pedirla, que es para lo que
  existe un índice.
* No se inventa ninguna: se toma lo que ya escribiste, por orden — el
  extracto de la entrada (en los productos de WooCommerce, la descripción
  corta), si no la meta descripción de Yoast, Rank Math o SEOPress, y si
  no la primera frase del primer párrafo. Si no hay nada de eso, la
  entrada se queda con título y URL en vez de rellenarse con texto
  genérico.
* Las variables sin resolver de los plugins de SEO (%%title%%) no se
  publican, los shortcodes de otros plugins se quitan, y el corte respeta
  los decimales: "1.5 kg" no parte la frase.

= 1.62.1 =
* En páginas bilingües, la versión en el otro idioma se descartaba solo
  cuando estaba justo al lado de la del idioma del sitio. No bastaba:
  es común publicar cada idioma en su propia lista o en su propio
  bloque, y entonces los elementos ingleses solo tienen hermanos
  ingleses y no hay con qué compararlos.
* Ahora un contenedor sin marca de idioma hereda el de sus hijos cuando
  todos coinciden, así que la comparación ocurre en el nivel donde las
  dos versiones sí son hermanas. Se exige unanimidad: un contenedor con
  idiomas mezclados no es de ninguno y no se toca.

= 1.62.0 =
* Nuevo: puedes elegir qué páginas no entran al llms-full.txt. La lista
  está dentro de la sección del archivo completo, y el mismo botón de
  generar guarda lo que marques.
* Lo que excluyas sigue apareciendo en el llms.txt: el índice dice qué
  hay y dónde, y eso vale para cualquier página. Lo que no aporta es
  volcar su texto en el archivo completo.
* Para qué sirve: un aviso de privacidad o unas condiciones de uso se
  llevan buena parte del tope de tamaño y nadie los va a citar. Y una
  página que en realidad es una herramienta o un formulario solo aporta
  las etiquetas de sus campos y sus mensajes vacíos — un modelo que la
  lea no aprende qué hace, sino un revoltijo de estados que en pantalla
  nunca se ven a la vez.
* La primera vez vienen sugeridas la página de privacidad y, si usas
  WooCommerce, la de términos, tomadas de lo que ya tienes configurado.
  Son solo una sugerencia: en cuanto generes, manda lo que elijas.

= 1.61.4 =
* Importante. Las páginas y entradas protegidas con contraseña salían en
  el llms.txt y, desde la 1.61.0, con su texto completo en el
  llms-full.txt. Los dos son archivos públicos en la raíz del sitio, así
  que contenido que habías decidido proteger quedaba legible para
  cualquiera y servido a los rastreadores de IA. En WordPress una entrada
  protegida tiene estado "publicada" — lo que la protege es su campo de
  contraseña, que se comprueba al pintarla, no al consultarla — y por eso
  pasaba los filtros. Ya no entran en ninguno de los dos archivos.
* Si tienes páginas protegidas, vuelve a generar los dos archivos para
  que salgan de ellos.
* Las entradas privadas nunca estuvieron afectadas: ésas sí quedaban
  fuera.

= 1.61.3 =
* En páginas bilingües que publican las dos versiones de cada frase y
  esconden una desde la hoja de estilos, el llms-full.txt salía con los
  dos idiomas pegados: "¿En qué te podemos ayudar?How can we help?". El
  marcado trae las dos y el archivo se armaba del marcado, así que lo
  que leía un modelo eran frases dobles.
* Ahora, cuando un elemento viene marcado con lang en otro idioma y
  tiene al lado su equivalente en el idioma del sitio, se queda solo el
  del sitio. La condición es estrecha a propósito: un texto en otro
  idioma que esté solo no se toca, porque entonces no es una traducción
  repetida sino contenido real — una cita, un término técnico, el título
  de un libro.

= 1.61.2 =
* Los acentos del llms.txt y del llms-full.txt le llegaban rotos a quien
  leyera los archivos. El contenido siempre estuvo bien; lo que faltaba
  era que el servidor declarara la codificación: entrega los .txt sin
  decir que están en UTF-8, y entonces quien los lee supone otra cosa y
  parte cada acento en dos caracteres. No es cosmético, porque varias
  librerías muy usadas para descargar páginas hacen justo eso. Ahora el
  plugin añade esa regla al .htaccess él solo al generar los archivos, y
  la retira si lo desactivas. En servidores nginx, donde no hay
  .htaccess, muestra el fragmento equivalente para que lo pegues.
* La pantalla de llms.txt numeraba sus secciones 1, 2, 4, 3, 5.
* El aviso de "Archivo físico generado" salía pegado al lado del título
  de su sección en vez de debajo.

= 1.61.1 =
* Los avisos del llms-full.txt salían al principio de la pantalla,
  pegados al primer encabezado, como si hablaran del llms.txt. Ahora
  van dentro de su propia sección.
* Cuando el archivo de la raíz lo puso otro plugin, la pantalla decía
  "Archivo generado" con las cifras de la última generación nuestra.
  Ahora avisa de que lo publicado no es lo que genera CítameIA.

= 1.61.0 =
* Nuevo: archivo llms-full.txt, con el texto completo de tus páginas ya
  convertido a Markdown. El llms.txt es el índice (qué hay y dónde);
  este es el contenido, para que un modelo no tenga que ir página por
  página descargando HTML con menús, scripts y avisos de cookies.
* Se genera desde la pantalla de llms.txt, igual que el otro, y queda
  en la raíz del sitio. Si el hosting no deja escribir ahí, la URL
  sigue respondiendo con la versión dinámica.
* Tiene un tope de tamaño (1 MB) para que un sitio con cientos de
  entradas no genere un archivo inservible. Cuando no cabe todo, entra
  lo más importante primero (páginas, productos más vendidos, entradas
  recientes), se corta entre entradas y el propio archivo avisa.
* En productos de WooCommerce incluye precio, disponibilidad y SKU.
* Si ya hay un llms-full.txt en la raíz que puso otro plugin, no se
  pisa: se avisa y hay que confirmar el reemplazo.

= 1.60.0 =
* El plugin ahora se muestra en inglés en TODOS los idiomas ingleses, no
  solo en English (United States). Antes, un sitio en English (UK),
  (Australia), (Canadá), (Sudáfrica) o cualquier otra variante no
  encontraba el archivo de traducción y se quedaba con las cadenas
  originales en español. Si instalaste CítameIA y te apareció en
  español, era esto.
* Para los idiomas que no son español ni inglés, el plugin ahora usa el
  inglés en lugar de caer al español. Si algún día existe una traducción
  propia para ese idioma, se respeta esa.
* Traducidas al inglés las 161 cadenas de la pestaña "Listo para
  agentes", que se habían quedado fuera en la 1.59.0. La traducción al
  inglés vuelve a estar completa.

= 1.59.2 =
* Corregido: el botón de arreglar el texto alternativo no escribía nada
  en tiendas donde las imágenes se suben a la biblioteca y después se
  asignan como imagen destacada. En ese caso la imagen no tiene
  post_parent y el plugin se quedaba sin de dónde sacar el texto, así
  que las saltaba todas. Ahora busca también por imagen destacada y por
  galería de producto, y usa la leyenda o la descripción del adjunto si
  alguien ya las escribió.
* El arreglo ahora empieza por las imágenes que el diagnóstico encontró
  en tus páginas, que son las que bajan la calificación, y después barre
  el resto de la biblioteca. Antes miraba solo la biblioteca, así que
  podía reportar un hallazgo en el HTML y no tener nada que arreglar.
* Los nombres de archivo con guiones se convierten en texto legible:
  "mar-adentro-portada" queda como "Mar adentro portada".
* Cuando no se puede escribir un texto, ahora se explica cuál fue el
  motivo de cada caso: si la imagen viene del tema y no de la
  biblioteca, o si no se encontró usada en ninguna entrada ni producto.
* Corregida la posición de los avisos en la pantalla.

= 1.59.1 =
* Nueva pestaña "Listo para agentes". El resto del plugin prepara tu
  sitio para la IA que lee (rastreadores que extraen datos y te citan);
  esta pantalla lo prepara para la IA que actúa: agentes como Muse, de
  Meta, que abren tu sitio en un navegador real e intentan completar una
  tarea. Esos agentes no leen el JSON-LD, porque el schema no aparece en
  el árbol de accesibilidad del navegador: leen la página como la lee un
  lector de pantalla.
* Ocho revisiones sobre el HTML de tus propias páginas: campos de
  formulario sin etiqueta, imágenes sin texto alternativo, botones de
  icono sin nombre accesible, datos críticos dentro de acordeones
  cerrados, enlaces tipo "ver más", precios que solo existen dentro de
  una imagen, estructura de encabezados y disponibilidad comunicada solo
  con color. Son reglas deterministas: una etiqueta existe o no existe.
* El diagnóstico completo es gratis, con el detalle de cada hallazgo y
  el elemento exacto. La versión gratuita además escribe el texto
  alternativo de 10 imágenes en tu biblioteca de medios.
* Pro arregla el resto: texto alternativo sin límite, etiquetas en los
  campos de Contact Form 7 y del checkout de WooCommerce, enlaces de
  "seguir leyendo" con el título de la entrada, disponibilidad siempre
  con texto, revisión asistida para nombrar los botones de icono, y
  reanálisis semanal.
* Todos los arreglos cambian el HTML en el servidor, nunca con
  JavaScript en el navegador: un parche en el navegador no le sirve a un
  agente que no ejecuta scripts.
* El SDK de Freemius se mantiene en su última versión.

= 1.58.0 =
* Nueva pestaña "IndexNow" (gratis, opcional y apagada por defecto): al
  publicar o actualizar una entrada, página o producto, avisa a Bing y
  al resto de buscadores de IndexNow en ese momento, en segundo plano
  (WP-Cron) para no frenar al editor. La llave se genera sola y se sirve
  en /{llave}.txt sin escribir archivos en el servidor, con revisión de
  que responda desde afuera. Excluye borradores, contenido privado o con
  contraseña, páginas noindex (Yoast/Rank Math) y páginas de utilidad.
  Detecta Yoast SEO Premium, Rank Math (Instant Indexing), SEOPress y
  plugins de IndexNow, y se pausa para no duplicar avisos (con opción de
  forzar). Si IndexNow responde 429, se pausa una hora y reintenta solo.
  No envía nada si el sitio tiene activado "Disuadir a los motores de
  búsqueda".
* Pro: historial de avisos con verificación (cuánto tardó Bingbot en
  visitar cada página después del aviso) y botón "Avisar de todo el
  sitio" (una vez al día).
* Pro: Monitoreo de IA ahora clasifica las visitas de bots por intención
  (demanda en vivo, índice de búsqueda, entrenamiento), con barra de
  proporción, etiqueta por bot y diagnósticos automáticos (páginas con
  demanda en vivo, índice en cero con posible bloqueo). La clasificación
  se aplica también al historial existente. Los grupos aparecen además
  en Reportes, el PDF y el correo semanal.
* Pro: se detectan 9 bots más en el monitoreo (Claude-SearchBot,
  Claude-User, Perplexity-User, MistralAI-User, DuckAssistBot,
  Meta-ExternalFetcher, Applebot, Amazonbot, Bytespider). No se agregan
  al chequeo de robots.txt del score, para no restar puntos a quien
  bloquee alguno por decisión propia.
* readme: nueva sección "External services" que documenta IndexNow.

= 1.57.0 =
* La sección "Productos" del llms.txt ahora prioriza los productos
  más vendidos (WooCommerce ya lleva ese conteo automáticamente), en
  vez de solo los primeros 20 en orden alfabético — que en tiendas
  grandes no tenían ninguna relación con qué tan importante es cada
  producto. Si hay menos de 20 con ventas registradas, se completa
  con el resto en orden alfabético.

= 1.56.0 =
* Nuevo: en llms.txt, ahora puedes agregar enlaces a mano (URL +
  título opcional) para cualquier página que el contenido automático
  no incluya — una página externa, o algo que no sea post, página, ni
  producto. Aparecen en su propia sección "Enlaces adicionales", con
  opción de quitarlos cuando quieras.

= 1.55.0 =
* Arreglo importante: el llms.txt nunca incluía productos de
  WooCommerce — ni "Páginas principales" ni "Contenido reciente"
  los traían, sin importar cuál producto fuera. Ahora hay una
  sección nueva "Productos" que sí los incluye.

= 1.54.0 =
* Nuevo: "Visibilidad IA" — un panel nuevo dentro de la pantalla de
  edición de cada producto de WooCommerce, que junta el score de
  Citabilidad (con un botón "Analizar este producto" que pre-rellena
  su URL), las visitas humanas reales referidas por IA a ese producto
  específico (Pro), y el resumen de tus pruebas manuales de Menciones
  vinculadas a ese producto (gratis, con el nuevo campo "¿Sobre qué
  producto es esta pregunta?").

= 1.53.0 =
* Rediseño (Pro): el correo semanal automático ahora usa el mismo
  lenguaje visual que el reporte PDF — score en su propio círculo,
  métricas en tarjetas de color, bots en chips, productos en tarjetas
  con foto — construido con tablas HTML compatibles con Outlook y
  Gmail, sin depender de la imagen del pastel (que se veía mal en
  varios programas de correo).

= 1.52.1 =
* Arreglo: el botón "Imprimir / Guardar como PDF" del reporte
  quedaba pegado a la esquina de la pantalla en vez de alinearse con
  el contenido. Ahora está alineado al margen derecho del reporte.

= 1.52.0 =
* Rediseño (Pro): el reporte PDF imprimible tiene una nueva apariencia
  — score destacado arriba en su propia tarjeta, métricas con tarjetas
  de color, productos con foto en tarjetas con sombra, y un checklist
  con iconos redondos en vez de solo texto plano.

= 1.51.0 =
* Nuevo (Pro, requiere WooCommerce): "Productos más visitados por IA"
  también aparece ahora en la pantalla de Reportes, en el reporte PDF
  imprimible, y en el correo semanal automático — con foto de cada
  producto, no solo el nombre.
* Mejora: en Monitoreo de IA, "Productos más visitados por IA" ahora
  muestra los 3 primeros con foto en tarjetas, y el resto en una lista
  simple debajo.

= 1.50.0 =
* Nuevo (Pro, requiere WooCommerce): dentro de "Visitas humanas
  referidas por IA", nueva tabla "Productos más visitados por IA" —
  qué productos de tu tienda está recomendando la IA de verdad, no
  solo tráfico genérico.
* Nuevo (gratis): en "Menciones", ahora puedes anotar si la IA también
  mencionó a un competidor en la misma respuesta. Con eso, aparece una
  nueva sección "Tú vs. tu competencia" comparando qué tan seguido
  apareces tú contra qué tan seguido aparece cada competidor, en las
  mismas preguntas.

= 1.49.2 =
* Arreglo: si una página no tiene título (queda vacío en WordPress),
  "Páginas principales" en llms.txt generaba un link roto sin texto
  visible ("- []()"). Ahora usa un texto de respaldo legible derivado
  del link cuando el título está vacío.

= 1.49.1 =
* Arreglo: "Links que no combinan con su título" marcaba falsamente
  páginas como "Preguntas frecuentes" (link /faq/) — FAQ es un
  acrónimo reconocido, no una señal de contenido mal etiquetado.
* Arreglo: ese mismo chequeo, y "Páginas principales" en llms.txt,
  ahora también excluyen la página del comparador de YITH WooCommerce
  Compare — mismo criterio que ya aplicaba a wishlist.

= 1.49.0 =
* Nuevo (gratis): "Salud para agentes" ahora también detecta páginas y
  posts cuyo link no comparte ninguna palabra con su título — señal
  típica de contenido que viene de una plantilla o demo (por ejemplo,
  de un tema de tienda) y nunca se le actualizó el link al ponerle su
  título real. Aparece como "Links que no combinan con su título",
  con acceso directo para editar cada uno.

= 1.48.0 =
* Arreglo: "Páginas principales" en llms.txt ahora también excluye la
  página de wishlist si tienes instalado YITH WooCommerce Wishlist o
  TI WooCommerce Wishlist — el mismo criterio que ya aplicaba a
  carrito, checkout y cuenta.

= 1.47.0 =
* Arreglo: "Páginas principales" en llms.txt ya no incluye las páginas de utilidad de WooCommerce (carrito, checkout, mi cuenta, tienda) ni "Sample Page" — ninguna le aporta nada a una IA tratando de entender el negocio.
* Arreglo: el resumen del negocio en llms.txt ahora usa el formato blockquote (`>`) que pide el estándar, justo después del título.
* Arreglo: el chequeo de "llms.txt" en Salud para agentes marcaba
  incorrectamente el sitio como sin llms.txt cuando el hosting no
  permite escribir el archivo físico en la raíz del sitio, aunque el
  rewrite de respaldo del plugin ya lo estuviera sirviendo bien.
  Ahora, si no encuentra el archivo físico, confirma con una petición
  real a la URL pública antes de reportar el problema.

= 1.46.0 =
* Nuevo (Pro): "Visitas humanas referidas por IA" dentro de Monitoreo de IA — detecta cuando alguien llega desde un link que le dio ChatGPT, Perplexity, Gemini o Claude, con desglose por plataforma. Incluye un aviso honesto: es un estimado, no el total real, porque varias plataformas no siempre comparten ese dato.
* Nuevo (gratis): la pestaña "Citabilidad" ahora acepta una URL además de pegar texto — trae el contenido de la página automáticamente y lo analiza igual.
* Rediseño (gratis): "Tipo de contenido" en Citabilidad pasó de un menú desplegable a tarjetas seleccionables, con la descripción de cada opción siempre visible en vez de tener que elegir primero para verla.
* Mejora (gratis): las sugerencias de Citabilidad ahora son tarjetas expandibles, con explicación de por qué importa cada una y una lista concreta de pasos ("Cómo corregirlo").

= 1.45.0 =
* Nuevo: aviso amable pidiendo una reseña, que aparece solo en las pantallas del plugin después de 14 días de uso — con un botón directo a WordPress.org y otro para ocultarlo para siempre.
* Corregido: link del shortcode desactualizado en la descripción del plugin.

= 1.44.0 =
* Nuevo (gratis): pestaña "Citabilidad" dentro de "Pruebas en IA" — pega el texto de una página (o cópialo de tu editor) y recibe un score sobre 3 señales calculadas al instante, sin IA: respuesta directa, estructura escaneable, y longitud adecuada según el tipo de contenido. Incluye sugerencias concretas según qué falló.
* Nuevo (gratis): pestaña "Salud para agentes" dentro de "Pruebas en IA" — analiza tu contenido publicado (posts, páginas, y productos si usas WooCommerce) buscando imágenes sin texto alt o sin dimensiones declaradas (causa típica de un CLS alto), y confirma si tienes llms.txt. Los mismos criterios que usa Google en su categoría "Navegación con agentes" de PageSpeed Insights.
* "Pruebas en IA" ahora tiene navegación por pestañas (Menciones, Citabilidad, Salud para agentes) en vez de ser una sola pantalla.

= 1.43.0 =
* Nuevo (gratis): cada ítem del checklist de "Presencia externa" ahora trae una guía "¿Cómo lo consigo?" desplegable, con pasos concretos — no solo un checkbox y una frase de "por qué importa". Cubre los 7 casos (Google Business Profile, reseñas, LinkedIn para negocios digitales, redes sociales, directorios, consistencia NAP, y menciones externas).

= 1.42.1 - 1.42.10 =
* Cerrado el cumplimiento con WordPress.org al 100%: las 5 áreas Pro (Monitoreo de IA, Reportes, Historial del score, FAQ, Pruebas en IA) quedaron envueltas en is__premium_only(), verificado directo contra el zip real descargado de Freemius, no solo con Plugin Check.
* Eliminado el límite de "1 FAQ gratis" (calificaba como "usage quota", prohibido) — FAQ ilimitadas para todos. Nuevo (Pro): "Sugerir preguntas automáticamente".
* Overlay Checkout de Freemius integrado en la pantalla de planes, con la misma protección is__premium_only() para no exponer código externo en el build gratis.
* Encontrado y corregido un patrón no documentado: el proceso de build de Freemius reformatea arrays y llamadas largas, lo que puede desalinear comentarios "translators:" y phpcs:ignore de su línea objetivo — corregido en todos los casos detectados.
* Corregido: Plugin URI y Author URI con el mismo valor (motivo de rechazo automático en el primer envío).

= 1.41.5 =
* Cerrado el ciclo de correcciones del WordPress.org Plugin Check (versiones 1.41.1-1.41.5): missing translator comments, nonce checks sin wp_unslash(), wp_redirect() → wp_safe_redirect(), SQL sin preparar, y un bug real propio (27 comentarios "translators:" que habían quedado fuera del bloque <?php ?>, corregido y verificado). Quedan 2 advertencias conocidas sin suprimir ($product de WooCommerce, $geo_radar_faq_items) — falsos positivos verificados; el sniff no respeta comentarios de exención en esta herramienta.

= 1.41.0 =
* New: real Freemius SDK integration for Pro licensing and checkout.
* The "Get CítameIA Pro" button now uses the real Freemius checkout URL.
* Added Freemius's free/premium auto-deactivation safeguard to prevent conflicts if both versions are ever active at once.

= 1.40.0 =
* New: Plans screen (CítameIA Pro) showing free vs. Pro features side by side, with a monthly/annual pricing toggle.

= 1.39.0 =
* New: free/Pro split. AI bot monitoring, automatic reports, score history, unlimited FAQ groups, and the full AI mention testing breakdown are now Pro features. Everything else remains free.

= 1.38.2 =
* Fixed: the WordPress admin sidebar menu was not being translated to English; now all 10 entries switch correctly.

= 1.33.0 =
* New: Reports screen (PDF report, weekly email, shareable score badge, report history).
* New: AI bot monitoring with automatic exclusion of vulnerability-scanner traffic.
* New: competitor comparison table on the landing page.

= 1.19.0 =
* Major build-out: sub-dimension scoring, external presence checklist, "mentioned vs. cited with a link" distinction in AI mention testing, weekly automatic score snapshots.

= 1.13.0 =
* New core check: scans your robots.txt for GPTBot, ClaudeBot, PerplexityBot, Google-Extended, and other known AI crawlers being blocked.

= 1.9.0 =
* New "AI Mention Testing" screen: generates suggested blind questions based on your business data, with buttons to copy them and open ChatGPT/Gemini/Perplexity/Google directly. No paid APIs or API keys — an honest, manual log of real tests.

= 1.0.0 =
* Initial release: automatic schema, FAQ with schema, llms.txt, citability audit.

== Upgrade Notice ==
