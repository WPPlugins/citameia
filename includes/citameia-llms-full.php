<?php
/**
 * llms-full.txt — el contenido completo del sitio, en texto, para la IA.
 *
 * El llms.txt que ya genera el plugin es un índice: dice qué hay y
 * dónde. Este archivo es lo otro: el contenido entero, ya convertido a
 * Markdown, para que un modelo no tenga que ir página por página
 * descargando HTML con menús, scripts y avisos de cookies.
 *
 * Los dos conviven: el índice para orientarse, el completo para leer.
 *
 * @package CitameIA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tope de tamaño del archivo, en bytes.
 *
 * Sin tope, un sitio con mil entradas genera decenas de megas que nadie
 * va a descargar y que además pueden tumbar la petición por memoria. Un
 * mega es de sobra para que un modelo entienda un negocio, y es el orden
 * de magnitud que usan los demás generadores.
 *
 * Se puede subir o bajar con el filtro, para quien sepa lo que hace.
 */
function citameia_llms_full_tope_bytes() {
	return (int) apply_filters( 'citameia_llms_full_tope_bytes', 1048576 );
}

/**
 * Convierte el HTML de una entrada a Markdown.
 *
 * Se recorre el árbol del documento en vez de pasar expresiones
 * regulares sobre el texto. Con regex, un atributo que contenga un ">"
 * o una etiqueta anidada rompen el resultado en silencio, y aquí el
 * contenido es de cualquiera: lo que haya escrito el dueño del sitio con
 * el editor de bloques, con Elementor o pegado desde Word.
 *
 * Lo que no sabemos representar se degrada a su texto, nunca se pierde.
 *
 * @param string $html Contenido en HTML.
 * @return string Texto en Markdown.
 */
function citameia_llms_full_html_a_markdown( $html ) {
	$html = (string) $html;
	if ( '' === trim( $html ) ) {
		return '';
	}

	// Fuera lo que nunca aporta: scripts, estilos y comentarios.
	$html = preg_replace( '#<(script|style|noscript)\b[^>]*>.*?</\1>#is', '', $html );
	$html = preg_replace( '#<!--.*?-->#s', '', $html );

	// Y fuera los shortcodes que llegaron sin resolver. El contenido pasa
	// por the_content, que ejecuta do_shortcode, pero eso solo resuelve los
	// que estén registrados en ese momento: los de un constructor visual
	// como WPBakery a menudo no lo están cuando se genera el archivo, y
	// entonces el "[vc_row]" o el "[product_grid build_query=...]" acaban
	// publicados tal cual, como si fueran texto que alguien quiso escribir.
	// strip_shortcodes() tampoco los toca, por la misma razón.
	//
	// Los bloques de código se guardan aparte mientras tanto: ahí un
	// "$datos[clave]" es contenido, no un shortcode, y borrarlo
	// cambiaría el sentido de lo que el autor quiso enseñar.
	$guardados = array();
	$html      = preg_replace_callback(
		'#<(pre|code)\b[^>]*>.*?</\1>#is',
		function ( $m ) use ( &$guardados ) {
			$marca              = '<!--citameia-codigo-' . count( $guardados ) . '-->';
			$guardados[ $marca ] = $m[0];
			return $marca;
		},
		$html
	);
	// Las señas que distinguen un shortcode de una acotación en prosa están
	// en citameia_llms_quitar_shortcodes(), compartida con las
	// descripciones del llms.txt para que las dos no se separen con el
	// tiempo.
	$html = citameia_llms_quitar_shortcodes( $html );
	if ( ! empty( $guardados ) ) {
		$html = strtr( $html, $guardados );
	}

	if ( ! class_exists( 'DOMDocument' ) ) {
		// Sin DOMDocument no hay forma segura de recorrer el árbol, así
		// que al menos se entrega el texto limpio en vez de nada.
		return trim( wp_strip_all_tags( $html ) );
	}

	$doc = new DOMDocument();
	$previo = libxml_use_internal_errors( true );
	// El HTML de un post es un fragmento, no un documento: sin el envoltorio
	// y la cabecera de codificación, DOMDocument rompe los acentos.
	$doc->loadHTML(
		'<?xml encoding="utf-8" ?><!DOCTYPE html><html><body>' . $html . '</body></html>',
		LIBXML_NOERROR | LIBXML_NOWARNING
	);
	libxml_clear_errors();
	libxml_use_internal_errors( $previo );

	$cuerpo = $doc->getElementsByTagName( 'body' )->item( 0 );
	if ( ! $cuerpo ) {
		return trim( wp_strip_all_tags( $html ) );
	}

	$texto = citameia_llms_full_nodo_a_markdown( $cuerpo );

	// Primero se limpian los espacios al final de cada línea y luego se
	// colapsan los saltos. Al revés no funciona: una línea "vacía" que
	// en realidad trae dos espacios rompe la racha de saltos y el
	// colapso no la ve, que es como se acaban colando tres y cuatro
	// líneas en blanco seguidas.
	$texto = preg_replace( '/[ \t]+$/m', '', $texto );
	$texto = preg_replace( "/\n{3,}/", "\n\n", $texto );

	return trim( $texto );
}

/**
 * Quita los shortcodes que llegaron sin resolver.
 *
 * El contenido pasa por the_content, que ejecuta do_shortcode, pero eso
 * solo resuelve los que estén registrados en ese momento. Los de un
 * constructor visual como WPBakery a menudo no lo están cuando se genera
 * el archivo, y entonces el "[vc_row]" o el "[product_grid
 * build_query=...]" acaban publicados tal cual. strip_shortcodes() tampoco
 * los toca, por la misma razón.
 *
 * Se piden señas de ser un shortcode y no una acotación en prosa: o el
 * nombre lleva guion bajo o guion medio, o trae atributos con un signo
 * igual. Así "[sic]", "[1]", "[nota al pie]" y "[N. del T.: …]" se quedan
 * donde el autor los puso, que en un sitio de una editorial son contenido
 * y no basura técnica.
 *
 * @param string $texto Texto o HTML.
 * @return string
 */
function citameia_llms_quitar_shortcodes( $texto ) {
	// El tope de los atributos es alto a propósito: un constructor visual
	// guarda ahí su configuración entera codificada, y uno solo de esos
	// shortcodes puede pasar de mil quinientos caracteres. Con un tope
	// corto la expresión no casaba y el shortcode acababa publicado tal
	// cual. La clase niega el corchete de cierre, así que la búsqueda se
	// detiene en el primero que aparezca por largo que sea el tope.
	$texto = preg_replace( '/\[\/?[a-zA-Z][\w]*[_-][\w-]*(?:\s[^\]]{0,8000})?\]/', ' ', (string) $texto );
	return preg_replace( '/\[\/?[a-zA-Z][\w-]*\s[^\]]{0,8000}=[^\]]{0,8000}\]/', ' ', $texto );
}

/**
 * El precio de un producto, en texto plano y legible.
 *
 * get_price_html() de WooCommerce devuelve HTML pensado para una página, y
 * trae dos cosas que no sirven en un archivo de texto:
 *
 * - El símbolo de moneda como entidad (&#36;). wp_strip_all_tags() quita
 *   las etiquetas pero no decodifica entidades, así que el archivo acababa
 *   publicando "&#36;280.00" en vez de "$280.00".
 * - El texto que WooCommerce pone solo para lectores de pantalla ("El
 *   precio original era: …", "El precio actual es: …"), que al quitar las
 *   etiquetas se pegaba al resto y dejaba el precio repetido tres veces en
 *   una misma línea.
 *
 * Aquí se quita ese texto antes de nada, se decodifican las entidades, y
 * si el producto está en oferta se dice de la forma en que lo diría una
 * persona en vez de dejar dos cifras seguidas sin explicación.
 *
 * @param WC_Product $producto Producto.
 * @return string
 */
function citameia_llms_full_precio_legible( $producto ) {
	$plano = function ( $html ) {
		// El texto para lectores de pantalla repite el precio con una
		// frase delante; fuera antes de quitar las etiquetas.
		$html = preg_replace( '#<span[^>]*class="[^"]*screen-reader-text[^"]*"[^>]*>.*?</span>#is', ' ', (string) $html );
		$txt  = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		// El espacio duro del símbolo de moneda cuenta como espacio.
		$txt = str_replace( "\xc2\xa0", ' ', $txt );
		return trim( preg_replace( '/\s+/u', ' ', $txt ) );
	};

	$html = $producto->get_price_html();

	// En oferta, get_price_html() trae el precio viejo en <del> y el nuevo
	// en <ins>. Decirlo con palabras evita dos cifras seguidas que un
	// modelo podría leer como un rango.
	if ( preg_match( '#<del\b[^>]*>(.*?)</del>#is', $html, $viejo )
		&& preg_match( '#<ins\b[^>]*>(.*?)</ins>#is', $html, $nuevo ) ) {
		$antes  = $plano( $viejo[1] );
		$ahora  = $plano( $nuevo[1] );
		if ( '' !== $antes && '' !== $ahora ) {
			/* translators: 1: precio actual, 2: precio anterior */
			return sprintf( __( '%1$s (antes %2$s)', 'citameia' ), $ahora, $antes );
		}
	}

	return $plano( $html );
}

/**
 * El idioma del sitio, reducido a su subetiqueta principal: de "es-MX"
 * devuelve "es".
 *
 * @return string
 */
function citameia_llms_full_idioma_sitio() {
	static $idioma = null;
	if ( null !== $idioma ) {
		return $idioma;
	}
	$loc    = strtolower( str_replace( '_', '-', (string) get_bloginfo( 'language' ) ) );
	$guion  = strpos( $loc, '-' );
	$idioma = false === $guion ? $loc : substr( $loc, 0, $guion );
	return $idioma;
}

/**
 * Subetiqueta principal del atributo lang de un elemento, o cadena vacía.
 *
 * @param DOMNode $nodo Nodo.
 * @return string
 */
function citameia_llms_full_lang_de( $nodo ) {
	if ( ! $nodo instanceof DOMElement || ! $nodo->hasAttribute( 'lang' ) ) {
		return '';
	}
	$lang  = strtolower( trim( str_replace( '_', '-', $nodo->getAttribute( 'lang' ) ) ) );
	$guion = strpos( $lang, '-' );
	return false === $guion ? $lang : substr( $lang, 0, $guion );
}

/**
 * El idioma de un elemento, contando el de sus hijos cuando él no lo
 * declara.
 *
 * Hace falta porque las páginas bilingües no siempre marcan el envoltorio.
 * Un caso real, de una lista de pasos publicada en los dos idiomas:
 *
 *     <ul><li lang="es">…</li><li lang="es">…</li></ul>
 *     <ul><li lang="en">…</li><li lang="en">…</li></ul>
 *
 * Los <li> ingleses solo tienen hermanos ingleses, así que mirando solo a
 * los hermanos nunca se descubre que son la traducción: el que tiene al
 * lado la versión española es el <ul>, y el <ul> no lleva marca. Dándole
 * al <ul> el idioma que comparten todos sus hijos, la comparación vuelve
 * a funcionar en el nivel donde las dos versiones sí son hermanas.
 *
 * Se exige unanimidad a propósito. Un contenedor donde conviven idiomas
 * distintos no es "de" ninguno, y adivinarle uno acabaría borrando
 * contenido legítimo.
 *
 * @param DOMNode $nodo  Nodo.
 * @param int     $hondo Profundidad ya recorrida, para no irse al fondo
 *                       del documento en páginas muy anidadas.
 * @return string
 */
function citameia_llms_full_lang_efectivo( $nodo, $hondo = 0 ) {
	$propio = citameia_llms_full_lang_de( $nodo );
	if ( '' !== $propio ) {
		return $propio;
	}
	if ( $hondo >= 3 || ! $nodo instanceof DOMElement ) {
		return '';
	}

	$comun = null;
	foreach ( $nodo->childNodes as $hijo ) {
		if ( XML_TEXT_NODE === $hijo->nodeType ) {
			// Texto suelto con letras significa que el contenedor tiene
			// algo propio, no solo la traducción de sus hijos.
			if ( '' !== trim( $hijo->nodeValue ) ) {
				return '';
			}
			continue;
		}
		if ( XML_ELEMENT_NODE !== $hijo->nodeType ) {
			continue;
		}
		$suyo = citameia_llms_full_lang_efectivo( $hijo, $hondo + 1 );
		if ( '' === $suyo ) {
			return '';
		}
		if ( null === $comun ) {
			$comun = $suyo;
		} elseif ( $comun !== $suyo ) {
			return '';
		}
	}

	return null === $comun ? '' : $comun;
}

/**
 * ¿Es este elemento la versión en otro idioma de algo que ya está en el
 * idioma del sitio?
 *
 * Muchas páginas bilingües publican las dos versiones de cada frase una
 * junto a la otra y esconden la que no toca desde la hoja de estilos:
 *
 *     <h2>
 *       <span lang="es">¿En qué te podemos ayudar?</span>
 *       <span lang="en">How can we help?</span>
 *     </h2>
 *
 * Leído del marcado, eso sale pegado — "¿En qué te podemos ayudar?How can
 * we help?" — y así es como le llega al modelo. No sirve mirar si el
 * elemento está oculto, porque la ocultación vive en el CSS y aquí solo
 * tenemos el árbol del documento.
 *
 * La condición es deliberadamente estrecha: hace falta que haya un
 * hermano en el idioma del sitio. Un elemento en otro idioma que esté
 * solo no se toca, porque entonces no es una traducción repetida sino
 * contenido de verdad: una cita, un término, el título de un libro.
 *
 * @param DOMNode $nodo Nodo a juzgar.
 * @return bool
 */
function citameia_llms_full_es_traduccion_repetida( $nodo ) {
	$sitio = citameia_llms_full_idioma_sitio();
	$lang  = citameia_llms_full_lang_efectivo( $nodo );
	if ( '' === $lang || $lang === $sitio ) {
		return false;
	}

	$padre = $nodo->parentNode;
	if ( ! $padre instanceof DOMNode ) {
		return false;
	}

	foreach ( $padre->childNodes as $hermano ) {
		if ( $hermano === $nodo ) {
			continue;
		}
		if ( citameia_llms_full_lang_efectivo( $hermano ) === $sitio ) {
			return true;
		}
	}

	return false;
}

/**
 * Recorre un nodo y devuelve su equivalente en Markdown.
 *
 * @param DOMNode $nodo Nodo a convertir.
 * @return string
 */
function citameia_llms_full_nodo_a_markdown( $nodo ) {
	if ( XML_TEXT_NODE === $nodo->nodeType ) {
		// Los saltos de línea dentro del HTML no son saltos de párrafo:
		// el navegador los pinta como un espacio y aquí igual.
		return preg_replace( '/\s+/u', ' ', $nodo->nodeValue );
	}

	if ( XML_ELEMENT_NODE !== $nodo->nodeType ) {
		return '';
	}

	/**
	 * Permite desactivar el descarte de traducciones repetidas, para un
	 * sitio donde las dos versiones sí tengan que salir en el archivo.
	 *
	 * @param bool    $descartar Si se descartan.
	 * @param DOMNode $nodo      Nodo en cuestión.
	 */
	if ( apply_filters( 'citameia_llms_full_descartar_traducciones', true, $nodo )
		&& citameia_llms_full_es_traduccion_repetida( $nodo ) ) {
		return '';
	}

	// El texto que solo leen los lectores de pantalla repite en palabras
	// algo que al lado ya está escrito. En una página eso es correcto y
	// necesario; en un archivo de texto plano no hay dos canales, así que
	// lo único que hace es duplicar. El precio de una oferta de WooCommerce
	// salía cuatro veces en la misma línea por esto: "$260.00 El precio
	// original era: $260.00.$220.00El precio actual es: $220.00."
	if ( $nodo instanceof DOMElement && $nodo->hasAttribute( 'class' ) ) {
		$clases = ' ' . preg_replace( '/\s+/', ' ', $nodo->getAttribute( 'class' ) ) . ' ';
		foreach ( array( ' screen-reader-text ', ' sr-only ', ' visually-hidden ' ) as $oculta ) {
			if ( false !== strpos( $clases, $oculta ) ) {
				return '';
			}
		}
	}

	$etiqueta = strtolower( $nodo->nodeName );

	// Los hijos, ya convertidos, que es lo que casi todas las etiquetas
	// necesitan para armar su propia salida.
	$dentro = '';
	foreach ( $nodo->childNodes as $hijo ) {
		$dentro .= citameia_llms_full_nodo_a_markdown( $hijo );
	}

	switch ( $etiqueta ) {
		case 'h1':
		case 'h2':
		case 'h3':
		case 'h4':
		case 'h5':
		case 'h6':
			// Todos bajan un nivel: el H1 del archivo es el título de la
			// página, así que un H1 del contenido tiene que ser H2 para
			// que la jerarquía siga teniendo sentido al leerla de corrido.
			$nivel = min( 6, (int) substr( $etiqueta, 1 ) + 1 );
			$t     = trim( $dentro );
			return '' === $t ? '' : "\n\n" . str_repeat( '#', $nivel ) . ' ' . $t . "\n\n";

		case 'p':
			$t = trim( $dentro );
			return '' === $t ? '' : "\n\n" . $t . "\n\n";

		case 'br':
			return "\n";

		case 'hr':
			return "\n\n---\n\n";

		case 'strong':
		case 'b':
			$t = trim( $dentro );
			return '' === $t ? '' : '**' . $t . '**';

		// Tachado. Importa sobre todo en las tiendas: WooCommerce marca
		// así el precio anterior de una oferta, y sin esto quedaban dos
		// cifras seguidas — "$260.00 $220.00" — que se pueden leer como un
		// rango de precios en vez de como un descuento.
		case 'del':
		case 's':
		case 'strike':
			$t = trim( $dentro );
			return '' === $t ? '' : '~~' . $t . '~~';

		case 'em':
		case 'i':
			$t = trim( $dentro );
			return '' === $t ? '' : '*' . $t . '*';

		case 'code':
			$t = trim( $dentro );
			return '' === $t ? '' : '`' . $t . '`';

		case 'pre':
			$t = trim( $nodo->textContent );
			return '' === $t ? '' : "\n\n```\n" . $t . "\n```\n\n";

		case 'blockquote':
			$t = trim( $dentro );
			if ( '' === $t ) {
				return '';
			}
			$t = preg_replace( "/^/m", '> ', $t );
			return "\n\n" . $t . "\n\n";

		case 'a':
			$href = $nodo->getAttribute( 'href' );
			$t    = trim( $dentro );
			if ( '' === $t ) {
				return '';
			}
			// Un enlace vacío, a "#" o a javascript: no es un destino;
			// se deja solo el texto para no ensuciar el archivo.
			if ( '' === $href || '#' === $href[0] || 0 === stripos( $href, 'javascript:' ) ) {
				return $t;
			}
			return '[' . $t . '](' . $href . ')';

		case 'img':
			// La imagen no se puede leer, pero su texto alternativo sí
			// dice qué hay ahí, que es justo lo que le falta al modelo.
			$alt = trim( $nodo->getAttribute( 'alt' ) );
			return '' === $alt ? '' : '![' . $alt . ']';

		case 'ul':
		case 'ol':
			$lineas   = array();
			$numerada = ( 'ol' === $etiqueta );
			$n        = 1;
			foreach ( $nodo->childNodes as $hijo ) {
				if ( XML_ELEMENT_NODE !== $hijo->nodeType || 'li' !== strtolower( $hijo->nodeName ) ) {
					continue;
				}
				$item = trim( citameia_llms_full_nodo_a_markdown( $hijo ) );
				if ( '' === $item ) {
					continue;
				}
				// Una lista dentro de otra se sangra, para que no se lea
				// como si todo estuviera al mismo nivel.
				$item      = preg_replace( "/\n/", "\n  ", $item );
				$lineas[]  = ( $numerada ? $n . '. ' : '- ' ) . $item;
				$n++;
			}
			return empty( $lineas ) ? '' : "\n\n" . implode( "\n", $lineas ) . "\n\n";

		case 'li':
			return trim( $dentro );

		case 'table':
			// Una tabla en Markdown necesita que todas las filas tengan
			// el mismo número de celdas, y el HTML real casi nunca lo
			// cumple (colspan, celdas vacías, encabezados a media tabla).
			// Se entrega fila por fila, que se lee bien y nunca se rompe.
			$filas = array();
			foreach ( $nodo->getElementsByTagName( 'tr' ) as $tr ) {
				$celdas = array();
				foreach ( $tr->childNodes as $celda ) {
					if ( XML_ELEMENT_NODE !== $celda->nodeType ) {
						continue;
					}
					$nombre = strtolower( $celda->nodeName );
					if ( 'td' !== $nombre && 'th' !== $nombre ) {
						continue;
					}
					$v = trim( preg_replace( '/\s+/u', ' ', $celda->textContent ) );
					if ( '' !== $v ) {
						$celdas[] = $v;
					}
				}
				if ( ! empty( $celdas ) ) {
					$filas[] = '- ' . implode( ' · ', $celdas );
				}
			}
			return empty( $filas ) ? '' : "\n\n" . implode( "\n", $filas ) . "\n\n";

		case 'tr':
		case 'td':
		case 'th':
		case 'thead':
		case 'tbody':
			// Ya los trató el caso 'table'; sueltos no deberían llegar.
			return $dentro;

		case 'div':
		case 'section':
		case 'article':
		case 'main':
		case 'figure':
		case 'figcaption':
			$t = trim( $dentro );
			return '' === $t ? '' : "\n\n" . $t . "\n\n";

		case 'nav':
		case 'aside':
		case 'header':
		case 'footer':
		case 'form':
		case 'button':
		case 'select':
		case 'input':
		case 'textarea':
			// Navegación y formularios no son contenido: son los muebles
			// de la página. Justo el ruido del que este archivo libera
			// al modelo, así que fuera.
			return '';

		default:
			return $dentro;
	}
}

/**
 * Arma el texto de una entrada para el archivo.
 *
 * @param WP_Post $post Entrada, página o producto.
 * @return string Bloque en Markdown, o cadena vacía si no hay nada que decir.
 */
function citameia_llms_full_bloque( $post ) {
	// Segunda barrera, por si una entrada llegó por el filtro
	// citameia_llms_full_entradas en vez de por la selección de arriba.
	// Publicar el texto de una página protegida es un fallo que no se nota
	// hasta que ya está en la raíz del sitio, así que se comprueba dos veces.
	if ( ! citameia_llms_entrada_publicable( $post ) ) {
		return '';
	}

	$titulo = get_the_title( $post->ID );
	if ( '' === trim( (string) $titulo ) ) {
		$titulo = ucwords( str_replace( array( '-', '_' ), ' ', $post->post_name ) );
	}

	// El contenido pasa por the_content para que los bloques y los
	// shortcodes se expandan: sin eso, una página hecha con bloques
	// reutilizables o con [geo_faq] saldría medio vacía.
	$html = apply_filters( 'the_content', $post->post_content );
	$md   = citameia_llms_full_html_a_markdown( $html );

	$lineas   = array();
	$lineas[] = '# ' . $titulo;
	$lineas[] = '';
	$lineas[] = 'URL: ' . get_permalink( $post->ID );

	// En un producto, el precio y la disponibilidad son justo lo que se
	// le pregunta a la IA, y viven fuera del contenido.
	if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
		$producto = wc_get_product( $post->ID );
		if ( $producto ) {
			$precio = citameia_llms_full_precio_legible( $producto );
			if ( '' !== $precio ) {
				$lineas[] = __( 'Precio:', 'citameia' ) . ' ' . $precio;
			}
			$lineas[] = __( 'Disponibilidad:', 'citameia' ) . ' ' . (
				$producto->is_in_stock()
					? __( 'en existencia', 'citameia' )
					: __( 'agotado', 'citameia' )
			);
			$sku = $producto->get_sku();
			if ( '' !== trim( (string) $sku ) ) {
				$lineas[] = 'SKU: ' . $sku;
			}
		}
	}

	if ( '' === $md ) {
		// Sin cuerpo, el extracto es mejor que nada: una página hecha
		// solo con un constructor visual puede no dejar nada en
		// post_content y aun así tener un extracto útil.
		$extracto = trim( wp_strip_all_tags( get_the_excerpt( $post->ID ) ) );
		if ( '' === $extracto ) {
			return '';
		}
		$md = $extracto;
	}

	$lineas[] = '';
	$lineas[] = $md;

	return implode( "\n", $lineas );
}

/**
 * Las entradas que entran al archivo, en orden de importancia.
 *
 * @return WP_Post[]
 */
function citameia_llms_full_entradas() {
	$excluidos = function_exists( 'citameia_slugs_paginas_de_utilidad' )
		? citameia_slugs_paginas_de_utilidad()
		: array();

	$excluidas = citameia_llms_full_excluidas();

	$entradas = array();
	$vistos   = array();

	$agregar = function( $lista ) use ( &$entradas, &$vistos, $excluidos, $excluidas ) {
		foreach ( (array) $lista as $p ) {
			if ( isset( $vistos[ $p->ID ] ) || in_array( $p->post_name, $excluidos, true ) ) {
				continue;
			}
			// Una página protegida con contraseña tiene estado 'publish', así
			// que llega hasta aquí: sin esta comprobación su texto acabaría
			// publicado entero en la raíz del sitio.
			if ( ! citameia_llms_entrada_publicable( $p ) ) {
				continue;
			}
			if ( in_array( (int) $p->ID, $excluidas, true ) ) {
				continue;
			}
			$vistos[ $p->ID ] = true;
			$entradas[]       = $p;
		}
	};

	// Primero las páginas: son las que describen el negocio.
	$agregar( get_pages( array( 'sort_column' => 'menu_order' ) ) );

	// Productos antes que entradas: en una tienda, es lo que se pregunta.
	if ( class_exists( 'WooCommerce' ) ) {
		$agregar( get_posts( array(
			'post_type'   => 'product',
			'post_status' => 'publish',
			'numberposts' => 200,
			'meta_key'    => 'total_sales', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- corre bajo demanda desde el admin, nunca en una visita.
			'orderby'     => 'meta_value_num',
			'order'       => 'DESC',
		) ) );
	}

	$agregar( get_posts( array(
		'post_type'   => 'post',
		'post_status' => 'publish',
		'numberposts' => 200,
		'orderby'     => 'date',
		'order'       => 'DESC',
	) ) );

	/**
	 * Permite cambiar qué entra al llms-full.txt y en qué orden.
	 *
	 * @param WP_Post[] $entradas Entradas seleccionadas.
	 */
	return apply_filters( 'citameia_llms_full_entradas', $entradas );
}

/**
 * Construye el archivo completo.
 *
 * @return string
 */
function citameia_llms_full_build() {
	// El archivo se genera desde el panel, o sea con la sesión de quien le
	// da al botón, normalmente el administrador. Y las páginas se dibujan
	// con esa sesión: un panel de cliente, un área de socios o cualquier
	// página que cambie según quién la mira devuelve los datos de esa
	// persona, y acaban escritos en un archivo público de la raíz del
	// sitio. Pasó de verdad: un panel con los códigos de un usuario, sus
	// destinos y sus estadísticas, publicados para que los leyera
	// cualquiera.
	//
	// El llms-full.txt tiene que contener lo que ve un visitante sin
	// sesión, que es exactamente lo que ve un bot. Así que se genera sin
	// usuario y se restaura al terminar.
	$usuario_previo = get_current_user_id();
	wp_set_current_user( 0 );
	try {
		return citameia_llms_full_build_sin_sesion();
	} finally {
		wp_set_current_user( $usuario_previo );
	}
}

/**
 * El armado en sí. No se llama directo: pasa por
 * citameia_llms_full_build(), que es quien quita la sesión.
 *
 * @return string
 */
function citameia_llms_full_build_sin_sesion() {
	$s    = function_exists( 'geo_radar_get_settings' ) ? geo_radar_get_settings() : array();
	$tope = citameia_llms_full_tope_bytes();

	$cabecera   = array();
	$cabecera[] = '# ' . ( ! empty( $s['business_name'] ) ? $s['business_name'] : get_bloginfo( 'name' ) );
	$cabecera[] = '';

	$resumen = '';
	if ( ! empty( $s['llms_intro'] ) ) {
		$resumen = $s['llms_intro'];
	} elseif ( ! empty( $s['description'] ) ) {
		$resumen = $s['description'];
	}
	if ( '' !== $resumen ) {
		$cabecera[] = '> ' . str_replace( "\n", ' ', $resumen );
		$cabecera[] = '';
	}

	$cabecera[] = sprintf(
		/* translators: %s: la URL del archivo llms.txt del sitio. */
		__( 'Este archivo contiene el texto completo de las páginas públicas de este sitio, para que los sistemas de IA puedan leerlo sin recorrer el sitio entero. El índice resumido está en %s.', 'citameia' ),
		home_url( '/llms.txt' )
	);
	$cabecera[] = '';

	// Datos de contacto arriba del todo: es lo primero que se le pregunta
	// a la IA sobre un negocio, y así no depende de que alguna página los
	// repita en su contenido.
	$contacto = array();
	if ( ! empty( $s['street'] ) || ! empty( $s['city'] ) ) {
		$contacto[] = '- ' . __( 'Dirección:', 'citameia' ) . ' ' . trim( $s['street'] . ', ' . $s['city'] . ', ' . $s['state'] . ' ' . $s['zip'], " ,\t\n\r\0\x0B" );
	}
	if ( ! empty( $s['phone'] ) ) {
		$contacto[] = '- ' . __( 'Teléfono:', 'citameia' ) . ' ' . $s['phone'];
	}
	if ( ! empty( $s['email'] ) ) {
		$contacto[] = '- ' . __( 'Correo:', 'citameia' ) . ' ' . $s['email'];
	}
	if ( ! empty( $s['opening_hours'] ) ) {
		$contacto[] = '- ' . __( 'Horario:', 'citameia' ) . ' ' . str_replace( "\n", ' / ', $s['opening_hours'] );
	}
	if ( ! empty( $contacto ) ) {
		$cabecera[] = '## ' . __( 'Información del negocio', 'citameia' );
		$cabecera   = array_merge( $cabecera, $contacto );
		$cabecera[] = '';
	}

	$salida = implode( "\n", $cabecera );
	$bytes  = strlen( $salida );
	$puestas = 0;
	$cortado = false;

	$vacias = array();

	foreach ( citameia_llms_full_entradas() as $post ) {
		$bloque = citameia_llms_full_bloque( $post );
		if ( '' === $bloque ) {
			// Antes se saltaba en silencio. Una página publicada que no
			// aparece en el archivo y de la que nadie avisa es peor que
			// un error: el dueño cree que su página de contacto está
			// adentro y no lo está. Casi siempre es que el contenido no
			// vive en el editor, sino en la plantilla del tema o en un
			// shortcode que no devuelve nada fuera de su contexto.
			$titulo   = trim( wp_strip_all_tags( get_the_title( $post ) ) );
			$vacias[] = '' !== $titulo ? $titulo : get_permalink( $post->ID );
			continue;
		}

		$trozo = "\n---\n\n" . $bloque . "\n";
		$largo = strlen( $trozo );

		// Se corta entre entradas, nunca a media frase: media página suelta
		// confunde más al modelo que no tenerla.
		if ( $bytes + $largo > $tope ) {
			$cortado = true;
			break;
		}

		$salida  .= $trozo;
		$bytes   += $largo;
		$puestas++;
	}

	if ( $cortado ) {
		$salida .= "\n---\n\n" . sprintf(
			/* translators: %s: la URL del archivo llms.txt del sitio. */
			__( 'Hay más contenido publicado del que cabe en este archivo. El índice completo de páginas está en %s.', 'citameia' ),
			home_url( '/llms.txt' )
		) . "\n";
	}

	update_option( 'citameia_llms_full_stats', array(
		'entradas' => $puestas,
		'bytes'    => strlen( $salida ),
		'cortado'  => $cortado,
		'vacias'   => array_slice( $vacias, 0, 25 ),
		'fecha'    => time(),
	), false );

	return $salida;
}

/* ─── La ruta pública ─────────────────────────────────────────── */

add_action( 'init', 'citameia_llms_full_rewrite' );
function citameia_llms_full_rewrite() {
	add_rewrite_rule( '^llms-full\.txt$', 'index.php?citameia_llms_full=1', 'top' );
}

add_filter( 'query_vars', function( $vars ) {
	$vars[] = 'citameia_llms_full';
	return $vars;
} );

add_action( 'template_redirect', 'citameia_llms_full_servir' );
/**
 * Sirve el archivo si no se pudo escribir en disco.
 *
 * Es la misma red de seguridad que tiene el llms.txt: en hostings donde
 * la raíz no es escribible, el archivo igual responde.
 */
function citameia_llms_full_servir() {
	if ( '1' !== get_query_var( 'citameia_llms_full' ) ) {
		return;
	}
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- respuesta text/plain, no HTML: el navegador nunca la interpreta como marcado.
	echo citameia_llms_full_build();
	exit;
}

/* ─── Escribir el archivo ─────────────────────────────────────── */

/**
 * Si el archivo de la raíz lo puso otro plugin, no se toca.
 *
 * Dos plugins de GEO en el mismo sitio es un caso real, y pisarle el
 * archivo al otro en silencio deja al usuario sin saber por qué cambió.
 *
 * @return bool
 */
function citameia_llms_full_es_ajeno() {
	$ruta = trailingslashit( ABSPATH ) . 'llms-full.txt';
	if ( ! file_exists( $ruta ) ) {
		return false;
	}
	return ! get_option( 'citameia_llms_full_nuestro', false );
}

add_action( 'admin_post_citameia_generar_llms_full', 'citameia_llms_full_generar' );
function citameia_llms_full_generar() {
	if ( ! current_user_can( 'manage_options' )
		|| ! isset( $_POST['citameia_llms_full_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['citameia_llms_full_nonce'] ) ), 'citameia_generar_llms_full' ) ) {
		wp_die( esc_html__( 'No autorizado', 'citameia' ) );
	}

	$forzar = ! empty( $_POST['citameia_llms_full_forzar'] );

	// Las páginas excluidas se guardan antes de construir, para que lo que
	// se genere ya refleje lo que el usuario acaba de marcar. Se guarda
	// siempre, incluso vacío: un arreglo vacío es una decisión ("no quiero
	// excluir nada") y tiene que poder sustituir a las sugerencias.
	$excluidas = isset( $_POST['citameia_llms_full_excluidas'] )
		? array_map( 'absint', (array) wp_unslash( $_POST['citameia_llms_full_excluidas'] ) )
		: array();
	update_option( CITAMEIA_LLMS_FULL_EXCLUIDAS_OPTION, array_values( array_filter( $excluidas ) ), false );

	if ( citameia_llms_full_es_ajeno() && ! $forzar ) {
		wp_safe_redirect( add_query_arg(
			array( 'page' => 'citameia-llms', 'full' => 'ajeno' ),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	$contenido = citameia_llms_full_build();
	$ruta      = trailingslashit( ABSPATH ) . 'llms-full.txt';
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, PluginCheck.CodeAnalysis.WriteFile.ABSPATHDetected -- llms-full.txt tiene que vivir en la raíz del sitio, igual que robots.txt y llms.txt; wp_upload_dir() no queda en la raíz. Si falla por permisos, la regla de reescritura lo sigue sirviendo.
	$escrito = @file_put_contents( $ruta, $contenido );

	if ( false !== $escrito ) {
		update_option( 'citameia_llms_full_nuestro', true, false );
		// Igual que con el llms.txt: a partir de aquí lo sirve el servidor
		// web, que entrega los .txt sin declarar la codificación.
		if ( function_exists( 'citameia_charset_asegurar' ) ) {
			citameia_charset_asegurar();
		}
	}

	wp_safe_redirect( add_query_arg(
		array( 'page' => 'citameia-llms', 'full' => ( false !== $escrito ? 'ok' : 'error' ) ),
		admin_url( 'admin.php' )
	) );
	exit;
}

/* ─── Páginas excluidas ───────────────────────────────────────── */

/** Opción donde se guardan los IDs excluidos. */
define( 'CITAMEIA_LLMS_FULL_EXCLUIDAS_OPTION', 'citameia_llms_full_excluidas' );

/**
 * Páginas que el usuario decidió dejar fuera del texto completo.
 *
 * Siguen apareciendo en el llms.txt: el índice anuncia qué hay y dónde, y
 * eso vale también para un aviso de privacidad o para una herramienta.
 * Lo que no tiene sentido es volcar su texto en el archivo completo,
 * porque nadie va a citar unas condiciones de uso, y porque una página
 * que en realidad es una aplicación solo aporta las etiquetas de sus
 * campos y sus mensajes vacíos.
 *
 * La primera vez, antes de que el usuario guarde nada, se sugieren las
 * dos que el propio WordPress ya tiene identificadas: la de privacidad y,
 * si hay WooCommerce, la de términos. Son suposiciones, y por eso se ven
 * marcadas en la pantalla: en cuanto guarda, manda lo que él eligió.
 *
 * @return int[]
 */
function citameia_llms_full_excluidas() {
	$guardado = get_option( CITAMEIA_LLMS_FULL_EXCLUIDAS_OPTION, null );

	if ( null === $guardado ) {
		$sugeridas = array();
		$privacidad = (int) get_option( 'wp_page_for_privacy_policy' );
		if ( $privacidad > 0 ) {
			$sugeridas[] = $privacidad;
		}
		$terminos = (int) get_option( 'woocommerce_terms_page_id' );
		if ( $terminos > 0 ) {
			$sugeridas[] = $terminos;
		}
		return $sugeridas;
	}

	return array_values( array_filter( array_map( 'intval', (array) $guardado ) ) );
}

/**
 * Las páginas entre las que se puede elegir, ordenadas como el sitio las
 * ordena. Solo páginas: una entrada o un producto es justo el contenido
 * que se quiere dentro, y llenar la lista con cientos de ellos haría la
 * pantalla inservible.
 *
 * @return WP_Post[]
 */
function citameia_llms_full_paginas_elegibles() {
	$paginas = get_pages( array( 'sort_column' => 'menu_order,post_title' ) );
	if ( function_exists( 'citameia_llms_solo_publicables' ) ) {
		$paginas = citameia_llms_solo_publicables( $paginas );
	}
	return $paginas;
}

/**
 * ¿Está publicado el archivo?
 *
 * @return bool
 */
function citameia_llms_full_existe() {
	return file_exists( trailingslashit( ABSPATH ) . 'llms-full.txt' );
}

/* ─── La tarjeta del admin ────────────────────────────────────── */

/**
 * Dibuja la sección del llms-full.txt dentro de la pantalla de llms.txt.
 *
 * Van juntos a propósito: son el mismo estándar, uno es el índice y el
 * otro el contenido, y separarlos en dos pestañas obligaría al usuario a
 * entender la diferencia antes de poder usarlos.
 */
function citameia_llms_full_render_tarjeta() {
	$existe = citameia_llms_full_existe();
	$ajeno  = citameia_llms_full_es_ajeno();
	$stats  = get_option( 'citameia_llms_full_stats', array() );

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo lectura: decide qué aviso mostrar después del redirect, y se sanitiza en la misma línea.
	$aviso = isset( $_GET['full'] ) ? sanitize_text_field( wp_unslash( $_GET['full'] ) ) : '';
	?>
	<div class="citameia-step-card">
		<div class="citameia-step-head">
			<span class="citameia-step-num">5</span>
			<h2><?php esc_html_e( 'Contenido completo (llms-full.txt)', 'citameia' ); ?></h2>
		</div>

		<?php
		/*
		 * Los avisos van aquí dentro y con la clase "inline". Sin ella,
		 * WordPress se los lleva al principio de la pantalla, donde
		 * quedan pegados al primer encabezado y parece que hablan del
		 * llms.txt y no de este archivo.
		 */
		?>
		<?php if ( 'ok' === $aviso ) : ?>
			<div class="notice notice-success inline" style="margin:12px 0;"><p><?php esc_html_e( 'Archivo llms-full.txt generado correctamente en la raíz del sitio.', 'citameia' ); ?></p></div>
		<?php elseif ( 'error' === $aviso ) : ?>
			<div class="notice notice-error inline" style="margin:12px 0;"><p><?php
				/* translators: %s: la URL donde se sigue sirviendo el archivo llms-full.txt, en formato código */
				printf( esc_html__( 'No se pudo escribir el llms-full.txt (permisos del hosting). Se sigue sirviendo la versión dinámica en %s.', 'citameia' ), '<code>' . esc_html( home_url( '/llms-full.txt' ) ) . '</code>' );
			?></p></div>
		<?php elseif ( 'ajeno' === $aviso ) : ?>
			<div class="notice notice-warning inline" style="margin:12px 0;"><p><?php esc_html_e( 'Ya hay un llms-full.txt en la raíz que no generó CítameIA. No se tocó. Si quieres reemplazarlo, marca la casilla de abajo y vuelve a generarlo.', 'citameia' ); ?></p></div>
		<?php endif; ?>

		<p class="description">
			<?php
			printf(
				/* translators: 1: nombre del archivo llms.txt, 2: nombre del archivo llms-full.txt, ambos en formato código */
				esc_html__( 'El %1$s de arriba es el índice: dice qué hay y dónde. El %2$s es lo otro, el texto completo de tus páginas ya convertido a Markdown, para que un modelo no tenga que ir página por página descargando HTML con menús, scripts y avisos de cookies.', 'citameia' ),
				'<code>llms.txt</code>',
				'<code>llms-full.txt</code>'
			);
			?>
		</p>

		<?php if ( $ajeno ) : ?>
			<div class="notice notice-warning inline" style="padding:12px 14px;margin:12px 0;">
				<p style="margin:0;">
					<strong><?php esc_html_e( 'El archivo de la raíz lo puso otro plugin.', 'citameia' ); ?></strong>
					<?php esc_html_e( 'Lo que hay publicado ahora mismo no es lo que genera CítameIA.', 'citameia' ); ?>
					<a href="<?php echo esc_url( home_url( '/llms-full.txt' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Verlo', 'citameia' ); ?></a>
				</p>
			</div>
		<?php elseif ( $existe ) : ?>
			<div class="notice notice-success inline" style="padding:12px 14px;margin:12px 0;">
				<p style="margin:0;">
					<strong><?php esc_html_e( 'Archivo generado.', 'citameia' ); ?></strong>
					<a href="<?php echo esc_url( home_url( '/llms-full.txt' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Verlo', 'citameia' ); ?></a>
					<?php if ( ! empty( $stats['entradas'] ) ) : ?>
						<br>
						<?php
						printf(
							/* translators: 1: número de páginas incluidas; 2: tamaño del archivo, p. ej. "312 KB". */
							esc_html( _n( '%1$d página incluida, %2$s.', '%1$d páginas incluidas, %2$s.', (int) $stats['entradas'], 'citameia' ) ),
							(int) $stats['entradas'],
							esc_html( size_format( (int) $stats['bytes'] ) )
						);
						?>
						<?php if ( ! empty( $stats['cortado'] ) ) : ?>
							<br><em><?php esc_html_e( 'Había más contenido del que cabe en el tope de tamaño, así que se incluyó lo más importante primero: páginas, luego productos más vendidos, luego las entradas más recientes.', 'citameia' ); ?></em>
						<?php endif; ?>
					<?php endif; ?>
				</p>
			</div>
			<?php if ( ! empty( $stats['vacias'] ) ) : ?>
				<?php
				// Una página publicada que no entró y de la que nadie avisa
				// es peor que un error a la vista: el dueño da por hecho que
				// su página de contacto está en el archivo cuando no lo está.
				?>
				<div class="notice notice-warning inline" style="padding:12px 14px;margin:12px 0;">
					<p style="margin:0 0 6px;">
						<strong>
						<?php
						printf(
							/* translators: %d: número de páginas que quedaron fuera. */
							esc_html( _n( 'Una página publicada no entró al archivo.', '%d páginas publicadas no entraron al archivo.', count( $stats['vacias'] ), 'citameia' ) ),
							(int) count( $stats['vacias'] )
						);
						?>
						</strong>
					</p>
					<p style="margin:0 0 6px;"><?php echo esc_html( implode( ', ', $stats['vacias'] ) ); ?></p>
					<p style="margin:0;"><?php esc_html_e( 'Su contenido salió vacío. Suele pasar cuando lo que se ve en la página no está escrito en el editor, sino que lo dibuja la plantilla del tema o un shortcode. Si son páginas que importan —contacto, servicios, preguntas frecuentes—, conviene pasar ese texto al editor para que un modelo pueda leerlo.', 'citameia' ); ?></p>
				</div>
			<?php endif; ?>
		<?php else : ?>
			<div class="notice notice-warning inline" style="padding:12px 14px;margin:12px 0;">
				<p style="margin:0;">
					<strong><?php esc_html_e( 'Aún no generado como archivo físico.', 'citameia' ); ?></strong>
					<?php
					printf(
						/* translators: %s: enlace a la URL dinámica del llms-full.txt */
						esc_html__( 'Ya responde dinámicamente en %s, pero conviene generarlo como archivo real.', 'citameia' ),
						'<a href="' . esc_url( home_url( '/llms-full.txt' ) ) . '" target="_blank" rel="noopener">' . esc_html( home_url( '/llms-full.txt' ) ) . '</a>'
					);
					?>
				</p>
			</div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="citameia_generar_llms_full">
			<?php wp_nonce_field( 'citameia_generar_llms_full', 'citameia_llms_full_nonce' ); ?>

			<?php
			$paginas    = citameia_llms_full_paginas_elegibles();
			$excluidas  = citameia_llms_full_excluidas();
			$sin_guardar = ( null === get_option( CITAMEIA_LLMS_FULL_EXCLUIDAS_OPTION, null ) );
			?>
			<?php if ( ! empty( $paginas ) ) : ?>
				<details style="margin:16px 0;border:1px solid #dcdcde;border-radius:6px;padding:10px 14px;">
					<summary style="cursor:pointer;font-weight:600;">
						<?php
						printf(
							/* translators: %d: cuántas páginas están excluidas ahora mismo */
							esc_html( _n( 'Páginas que no entran al texto completo (%d)', 'Páginas que no entran al texto completo (%d)', count( $excluidas ), 'citameia' ) ),
							count( $excluidas )
						);
						?>
					</summary>
					<p class="description" style="margin:10px 0;">
						<?php esc_html_e( 'Lo que marques sale del llms-full.txt, pero sigue apareciendo en el llms.txt de arriba: el índice dice qué hay y dónde, y eso vale para cualquier página. Suele convenir marcar el aviso de privacidad, los términos y cualquier página que en realidad sea una herramienta o un formulario — de ésas solo se copiarían las etiquetas de sus campos.', 'citameia' ); ?>
					</p>
					<?php if ( $sin_guardar && ! empty( $excluidas ) ) : ?>
						<p class="description" style="margin:10px 0;">
							<em><?php esc_html_e( 'Las que ves marcadas son una sugerencia, tomada de lo que ya tienes configurado en WordPress. En cuanto generes, manda lo que elijas aquí.', 'citameia' ); ?></em>
						</p>
					<?php endif; ?>
					<div style="max-height:260px;overflow:auto;padding:4px 0;">
						<?php foreach ( $paginas as $pagina ) : ?>
							<label style="display:block;padding:3px 0;">
								<input type="checkbox" name="citameia_llms_full_excluidas[]" value="<?php echo esc_attr( $pagina->ID ); ?>"
									<?php checked( in_array( (int) $pagina->ID, $excluidas, true ) ); ?>>
								<?php echo esc_html( $pagina->post_title ); ?>
							</label>
						<?php endforeach; ?>
					</div>
				</details>
			<?php endif; ?>

			<?php if ( $ajeno ) : ?>
				<p style="margin:12px 0;">
					<label>
						<input type="checkbox" name="citameia_llms_full_forzar" value="1">
						<?php esc_html_e( 'Reemplazar el llms-full.txt que ya está en la raíz (lo puso otro plugin o se subió a mano).', 'citameia' ); ?>
					</label>
				</p>
			<?php endif; ?>

			<div class="btn-row" style="margin-top:16px;">
				<?php submit_button( __( 'Generar / actualizar llms-full.txt', 'citameia' ), 'secondary', 'submit', false ); ?>
			</div>
		</form>
	</div>
	<?php
}
