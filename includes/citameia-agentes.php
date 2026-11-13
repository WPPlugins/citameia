<?php

/**
 * =========================================================
 * LISTO PARA AGENTES
 * =========================================================
 * El resto del plugin prepara el sitio para la IA que *lee*:
 * rastreadores que descargan el HTML, extraen datos y citan. Para eso
 * sirven el schema, el llms.txt y los encabezados limpios.
 *
 * Esta pantalla prepara el sitio para la IA que *actúa*. Agentes como
 * Muse (Meta) abren el sitio en un navegador de verdad e intentan
 * completar una tarea: encontrar un precio, llenar un formulario,
 * apartar un producto. No leen el JSON-LD — el schema no aparece en el
 * árbol de accesibilidad del navegador — sino la página como la lee un
 * lector de pantalla.
 *
 * De ahí sale el principio de todo este archivo: lo que le estorba a un
 * agente es casi lo mismo que le estorba a una persona ciega. Por eso
 * las ocho revisiones de abajo son reglas de accesibilidad conocidas y
 * deterministas: una etiqueta existe o no existe. No hay umbral que
 * calibrar ni juicio de por medio, a diferencia del diagnóstico de
 * contenido, que sí depende de interpretar un texto.
 *
 * Dónde arreglamos, y por qué importa:
 * Los arreglos de este archivo cambian el HTML *en el servidor*, antes
 * de mandarlo. Nunca parchamos el DOM con JavaScript en el navegador.
 * Esa diferencia es la que separa esto de los "overlays" de
 * accesibilidad: un parche de JavaScript no le sirve a un agente que no
 * ejecuta scripts, y además tapa el problema en vez de resolverlo.
 *
 * Dos permanencias distintas, y el usuario debe poder distinguirlas:
 * - El texto alternativo se escribe en la biblioteca de medios. Queda
 *   para siempre, incluso si se desinstala CítameIA.
 * - Los demás arreglos son filtros al armar la página. Son reversibles
 *   y desaparecen al desactivar el plugin.
 *
 * Reparto Free/Pro:
 * - Free: las ocho revisiones completas, en todas las páginas, con el
 *   detalle de cada hallazgo, más el arreglo de 10 imágenes para que la
 *   persona compruebe que funciona antes de decidir.
 * - Pro: el resto de los arreglos, la revisión asistida de botones y el
 *   reanálisis automático semanal.
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
define( 'CITAMEIA_AGENTES_OPTION', 'citameia_agentes_resultado' );
define( 'CITAMEIA_AGENTES_NOMBRES_OPTION', 'citameia_agentes_nombres' );
define( 'CITAMEIA_AGENTES_AJUSTES_OPTION', 'citameia_agentes_ajustes' );
define( 'CITAMEIA_AGENTES_MAX_PAGINAS', 7 );
define( 'CITAMEIA_AGENTES_LIMITE_GRATIS', 10 );
/**
 * Palabras de enlace que no dicen nada por sí solas. Un agente que ve
 * veinte "ver más" en una página no tiene con qué elegir.
 */
function citameia_agentes_enlaces_vagos() {
    return array(
        'ver más',
        'ver mas',
        'leer más',
        'leer mas',
        'más',
        'mas',
        'clic aquí',
        'click aquí',
        'clic aqui',
        'click aqui',
        'aquí',
        'aqui',
        'continuar leyendo',
        'seguir leyendo',
        'saber más',
        'saber mas',
        'detalles',
        'ver detalles',
        'más información',
        'mas informacion',
        'read more',
        'more',
        'click here',
        'here',
        'learn more',
        'details'
    );
}

/**
 * Palabras que delatan que un bloque plegado esconde algo que el agente
 * necesita para completar una compra.
 */
function citameia_agentes_palabras_criticas() {
    return array(
        'envío',
        'envio',
        'envíos',
        'envios',
        'entrega',
        'paquetería',
        'paqueteria',
        'devolución',
        'devolucion',
        'devoluciones',
        'reembolso',
        'garantía',
        'garantia',
        'precio',
        'costo',
        'tarifa',
        'pago',
        'horario',
        'disponibilidad'
    );
}

/**
 * Tipos de <input> que no necesitan etiqueta: o no reciben texto del
 * usuario, o su propio valor ya es su nombre.
 */
function citameia_agentes_inputs_sin_etiqueta() {
    return array(
        'hidden',
        'submit',
        'button',
        'reset',
        'image'
    );
}

/* =========================================================
 * AJUSTES
 * ========================================================= */
function citameia_agentes_get_ajustes() {
    $def = array(
        'aplicar_nombres' => 1,
        'reanalisis'      => 0,
    );
    $g = get_option( CITAMEIA_AGENTES_AJUSTES_OPTION, array() );
    if ( !is_array( $g ) ) {
        $g = array();
    }
    return wp_parse_args( $g, $def );
}

function citameia_agentes_save_ajustes(  $ajustes  ) {
    update_option( CITAMEIA_AGENTES_AJUSTES_OPTION, $ajustes, false );
}

/* =========================================================
 * UTILIDADES DE DOM
 * ========================================================= */
/**
 * Escapa un texto para usarlo como literal dentro de una expresión
 * XPath. XPath 1.0 no tiene escapes, así que un valor con comillas de
 * los dos tipos hay que partirlo con concat().
 */
function citameia_agentes_xpath_literal(  $valor  ) {
    if ( false === strpos( $valor, "'" ) ) {
        return "'" . $valor . "'";
    }
    if ( false === strpos( $valor, '"' ) ) {
        return '"' . $valor . '"';
    }
    $partes = explode( "'", $valor );
    $out = array();
    foreach ( $partes as $i => $p ) {
        if ( $i > 0 ) {
            $out[] = '"\'"';
        }
        if ( '' !== $p ) {
            $out[] = "'" . $p . "'";
        }
    }
    return 'concat(' . implode( ',', $out ) . ')';
}

/**
 * Convierte HTML en un DOMDocument sin que los warnings de HTML mal
 * formado ensucien el log: casi ningún tema de WordPress produce HTML
 * perfectamente válido y eso no nos impide analizarlo.
 */
function citameia_agentes_cargar_dom(  $html  ) {
    if ( !class_exists( 'DOMDocument' ) || '' === trim( (string) $html ) ) {
        return null;
    }
    $doc = new DOMDocument();
    $antes = libxml_use_internal_errors( true );
    // El prefijo de codificación evita que DOMDocument adivine mal y
    // rompa los acentos, que en un sitio en español está en todas partes.
    $ok = $doc->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
    libxml_clear_errors();
    libxml_use_internal_errors( $antes );
    return ( $ok ? $doc : null );
}

function citameia_agentes_texto(  $nodo  ) {
    $t = ( isset( $nodo->textContent ) ? $nodo->textContent : '' );
    $t = str_replace( " ", ' ', $t );
    return trim( preg_replace( '/\\s+/u', ' ', $t ) );
}

/**
 * Calcula el nombre accesible de un elemento, que es lo que un agente
 * (y un lector de pantalla) realmente "ve" de un botón o un enlace.
 * Sigue el orden de prioridad del estándar, simplificado a los casos
 * que de verdad aparecen en temas de WordPress.
 */
function citameia_agentes_nombre_accesible(  $el, $xpath  ) {
    if ( !$el instanceof DOMElement ) {
        return '';
    }
    $aria = trim( $el->getAttribute( 'aria-label' ) );
    if ( '' !== $aria ) {
        return $aria;
    }
    $by = trim( $el->getAttribute( 'aria-labelledby' ) );
    if ( '' !== $by && $xpath instanceof DOMXPath ) {
        $trozos = array();
        foreach ( preg_split( '/\\s+/', $by ) as $ref_id ) {
            if ( '' === $ref_id ) {
                continue;
            }
            $n = $xpath->query( '//*[@id=' . citameia_agentes_xpath_literal( $ref_id ) . ']' );
            if ( $n && $n->length ) {
                $trozos[] = citameia_agentes_texto( $n->item( 0 ) );
            }
        }
        $junto = trim( implode( ' ', array_filter( $trozos ) ) );
        if ( '' !== $junto ) {
            return $junto;
        }
    }
    $texto = citameia_agentes_texto( $el );
    if ( '' !== $texto ) {
        return $texto;
    }
    // Un icono puede traer su nombre en el alt de una imagen...
    foreach ( $el->getElementsByTagName( 'img' ) as $img ) {
        $alt = trim( $img->getAttribute( 'alt' ) );
        if ( '' !== $alt ) {
            return $alt;
        }
    }
    // ...o en el <title> de un SVG.
    foreach ( $el->getElementsByTagName( 'svg' ) as $svg ) {
        foreach ( $svg->getElementsByTagName( 'title' ) as $t ) {
            $tt = citameia_agentes_texto( $t );
            if ( '' !== $tt ) {
                return $tt;
            }
        }
    }
    $title = trim( $el->getAttribute( 'title' ) );
    if ( '' !== $title ) {
        return $title;
    }
    return '';
}

/**
 * ¿Este campo de formulario tiene nombre? Un placeholder NO cuenta:
 * desaparece al escribir y el estándar no lo trata como etiqueta.
 */
function citameia_agentes_campo_tiene_etiqueta(  $el, $xpath  ) {
    if ( '' !== trim( $el->getAttribute( 'aria-label' ) ) ) {
        return true;
    }
    if ( '' !== trim( $el->getAttribute( 'aria-labelledby' ) ) ) {
        return true;
    }
    if ( '' !== trim( $el->getAttribute( 'title' ) ) ) {
        return true;
    }
    $id = trim( $el->getAttribute( 'id' ) );
    if ( '' !== $id && $xpath instanceof DOMXPath ) {
        $lab = $xpath->query( '//label[@for=' . citameia_agentes_xpath_literal( $id ) . ']' );
        if ( $lab && $lab->length ) {
            return true;
        }
    }
    // <label>Nombre <input></label> también vale.
    $p = $el->parentNode;
    $saltos = 0;
    while ( $p instanceof DOMElement && $saltos < 6 ) {
        if ( 'label' === strtolower( $p->nodeName ) ) {
            return true;
        }
        $p = $p->parentNode;
        $saltos++;
    }
    return false;
}

/**
 * Un selector corto y legible para que la persona encuentre el elemento
 * en su tema. No pretende ser un selector CSS válido y único: pretende
 * que alguien lo lea y sepa de qué elemento hablamos.
 */
function citameia_agentes_selector(  $el  ) {
    if ( !$el instanceof DOMElement ) {
        return '';
    }
    $sel = strtolower( $el->nodeName );
    $id = trim( $el->getAttribute( 'id' ) );
    if ( '' !== $id ) {
        return $sel . '#' . $id;
    }
    $clases = trim( $el->getAttribute( 'class' ) );
    if ( '' !== $clases ) {
        $lista = preg_split( '/\\s+/', $clases );
        $lista = array_slice( array_filter( $lista ), 0, 2 );
        if ( $lista ) {
            return $sel . '.' . implode( '.', $lista );
        }
    }
    // Sin id ni clase, al menos di dónde vive.
    $p = $el->parentNode;
    if ( $p instanceof DOMElement ) {
        $pc = trim( $p->getAttribute( 'class' ) );
        if ( '' !== $pc ) {
            $pl = preg_split( '/\\s+/', $pc );
            return '.' . $pl[0] . ' > ' . $sel;
        }
        return strtolower( $p->nodeName ) . ' > ' . $sel;
    }
    return $sel;
}

/* =========================================================
 * QUÉ PÁGINAS REVISAMOS
 * ========================================================= */
/**
 * Elige una muestra representativa: la portada, una entrada, una página
 * normal, y si hay tienda, la tienda y una ficha de producto. Los
 * problemas de este tipo casi siempre viven en el encabezado, el pie y
 * las plantillas, así que con pocas páginas se ven casi todos.
 */
function citameia_agentes_urls_a_revisar() {
    $urls = array();
    $urls[home_url( '/' )] = __( 'Portada', 'citameia' );
    if ( function_exists( 'wc_get_page_id' ) ) {
        $shop = wc_get_page_id( 'shop' );
        if ( $shop > 0 ) {
            $urls[get_permalink( $shop )] = __( 'Tienda', 'citameia' );
        }
        $productos = get_posts( array(
            'post_type'        => 'product',
            'posts_per_page'   => 1,
            'post_status'      => 'publish',
            'suppress_filters' => false,
            'fields'           => 'ids',
        ) );
        if ( $productos ) {
            $urls[get_permalink( $productos[0] )] = __( 'Ficha de producto', 'citameia' );
        }
        $cart = wc_get_page_id( 'cart' );
        if ( $cart > 0 ) {
            $urls[get_permalink( $cart )] = __( 'Carrito', 'citameia' );
        }
    }
    $entradas = get_posts( array(
        'posts_per_page'   => 1,
        'post_status'      => 'publish',
        'suppress_filters' => false,
        'fields'           => 'ids',
    ) );
    if ( $entradas ) {
        $urls[get_permalink( $entradas[0] )] = __( 'Una entrada', 'citameia' );
    }
    // Una página de contacto, que es donde casi siempre está el
    // formulario que más importa que un agente pueda llenar.
    $contacto = get_posts( array(
        'post_type'        => 'page',
        'posts_per_page'   => 1,
        'post_status'      => 'publish',
        's'                => 'contacto',
        'suppress_filters' => false,
        'fields'           => 'ids',
    ) );
    if ( $contacto ) {
        $urls[get_permalink( $contacto[0] )] = __( 'Contacto', 'citameia' );
    }
    $paginas = get_posts( array(
        'post_type'        => 'page',
        'posts_per_page'   => 2,
        'post_status'      => 'publish',
        'suppress_filters' => false,
        'fields'           => 'ids',
    ) );
    foreach ( $paginas as $pid ) {
        $u = get_permalink( $pid );
        if ( !isset( $urls[$u] ) ) {
            $urls[$u] = get_the_title( $pid );
        }
    }
    $urls = array_filter( $urls, function ( $k ) {
        return !empty( $k );
    }, ARRAY_FILTER_USE_KEY );
    return array_slice(
        $urls,
        0,
        CITAMEIA_AGENTES_MAX_PAGINAS,
        true
    );
}

/* =========================================================
 * LAS OCHO REVISIONES
 * ========================================================= */
/**
 * Registro de reglas. Cada una declara cuánto vale y qué tipo de acción
 * ofrece, que es lo que decide el botón que ve la persona:
 *  - 'auto'    → lo hace el plugin solo
 *  - 'revisar' → lo propone y la persona aprueba caso por caso
 *  - 'guia'    → no se puede automatizar
 */
function citameia_agentes_reglas() {
    return array(
        'campos'      => array(
            'titulo' => __( 'Campos de formulario sin etiqueta', 'citameia' ),
            'puntos' => 12,
            'accion' => 'auto',
            'porque' => __( 'Un campo sin etiqueta le llega al agente como «cuadro de texto» y nada más. El texto gris de adentro es un placeholder: se borra al escribir y no cuenta como nombre.', 'citameia' ),
        ),
        'alt'         => array(
            'titulo' => __( 'Imágenes sin texto alternativo', 'citameia' ),
            'puntos' => 10,
            'accion' => 'auto',
            'porque' => __( 'Lo que la imagen comunica se pierde por completo: la foto del producto, un plano, una etiqueta, un detalle que no está escrito en ningún otro lado.', 'citameia' ),
        ),
        'botones'     => array(
            'titulo' => __( 'Botones sin nombre accesible', 'citameia' ),
            'puntos' => 8,
            'accion' => 'revisar',
            'porque' => __( 'El agente ve «botón» sin saber qué hace, así que no lo presiona. Un carrito o un buscador quedan fuera de su alcance.', 'citameia' ),
        ),
        'acordeon'    => array(
            'titulo' => __( 'Dato crítico en acordeón cerrado', 'citameia' ),
            'puntos' => 5,
            'accion' => 'revisar',
            'porque' => __( 'Lo que está dentro de un bloque plegado existe en el HTML, pero el agente no lo abre ni lo considera parte de la página.', 'citameia' ),
        ),
        'enlaces'     => array(
            'titulo' => __( 'Enlaces sin texto descriptivo', 'citameia' ),
            'puntos' => 4,
            'accion' => 'auto',
            'porque' => __( 'Entre veinte enlaces que dicen «ver más» el agente no tiene con qué elegir a cuál entrar.', 'citameia' ),
        ),
        'precio_img'  => array(
            'titulo' => __( 'Precio solo dentro de una imagen', 'citameia' ),
            'puntos' => 3,
            'accion' => 'guia',
            'porque' => __( 'Un precio dibujado en un banner no se puede leer ni comparar ni cotizar. Hay que escribirlo como texto.', 'citameia' ),
        ),
        'encabezados' => array(
            'titulo' => __( 'Estructura de encabezados', 'citameia' ),
            'puntos' => 3,
            'accion' => 'guia',
            'porque' => __( 'Sin un h1 claro y sin niveles ordenados, el agente no arma el índice de la página y no sabe qué es principal.', 'citameia' ),
        ),
        'existencias' => array(
            'titulo' => __( 'Existencias solo con color', 'citameia' ),
            'puntos' => 5,
            'accion' => 'auto',
            'porque' => __( 'Si «agotado» se comunica solo con un botón gris, el agente cree que hay y promete lo que no existe.', 'citameia' ),
        ),
    );
}

/**
 * Analiza un documento y devuelve los hallazgos de cada regla.
 * Devuelve siempre el arreglo completo de reglas, con su lista de
 * hallazgos (vacía si todo bien).
 */
function citameia_agentes_revisar_documento(  $doc, $url, $nombre_pagina  ) {
    $out = array();
    foreach ( array_keys( citameia_agentes_reglas() ) as $id ) {
        $out[$id] = array();
    }
    if ( !$doc ) {
        return $out;
    }
    $xpath = new DOMXPath($doc);
    $ctx = array(
        'url'    => $url,
        'pagina' => $nombre_pagina,
    );
    $out['campos'] = citameia_agentes_r_campos( $xpath, $ctx );
    $out['alt'] = citameia_agentes_r_alt( $xpath, $ctx );
    $out['botones'] = citameia_agentes_r_botones( $xpath, $ctx );
    $out['acordeon'] = citameia_agentes_r_acordeon( $xpath, $ctx );
    $out['enlaces'] = citameia_agentes_r_enlaces( $xpath, $ctx );
    $out['precio_img'] = citameia_agentes_r_precio_img( $xpath, $ctx );
    $out['encabezados'] = citameia_agentes_r_encabezados( $xpath, $ctx );
    $out['existencias'] = citameia_agentes_r_existencias( $xpath, $ctx );
    return $out;
}

function citameia_agentes_r_campos(  $xpath, $ctx  ) {
    $hall = array();
    $saltar = citameia_agentes_inputs_sin_etiqueta();
    $nodos = $xpath->query( '//input | //select | //textarea' );
    if ( !$nodos ) {
        return $hall;
    }
    foreach ( $nodos as $el ) {
        $tipo = strtolower( trim( $el->getAttribute( 'type' ) ) );
        if ( 'input' === strtolower( $el->nodeName ) && in_array( $tipo, $saltar, true ) ) {
            continue;
        }
        if ( $el->hasAttribute( 'disabled' ) ) {
            continue;
        }
        if ( citameia_agentes_campo_tiene_etiqueta( $el, $xpath ) ) {
            continue;
        }
        $hall[] = array(
            'pagina'     => $ctx['pagina'],
            'url'        => $ctx['url'],
            'selector'   => citameia_agentes_selector( $el ),
            'detalle'    => trim( $el->getAttribute( 'placeholder' ) ),
            'sugerencia' => trim( $el->getAttribute( 'placeholder' ) ),
            'origen'     => citameia_agentes_origen_campo( $el ),
        );
        if ( count( $hall ) >= 60 ) {
            break;
        }
    }
    return $hall;
}

/**
 * De dónde salió este campo. Saberlo es la diferencia entre que la
 * persona lo arregle o se rinda: si no le decimos que viene de Contact
 * Form 7, va a buscar en el tema y no va a encontrar nada.
 */
function citameia_agentes_origen_campo(  $el  ) {
    $nombre = strtolower( trim( $el->getAttribute( 'name' ) ) );
    $clase = strtolower( trim( $el->getAttribute( 'class' ) ) );
    // Muchos campos no traen ninguna marca propia: la pista está en el
    // formulario que los contiene. Sin esto le diríamos a la persona que
    // el campo viene de su tema, y se iría a buscar donde no está.
    $contenedor = '';
    $p = $el->parentNode;
    $saltos = 0;
    while ( $p instanceof DOMElement && $saltos < 8 ) {
        $contenedor .= ' ' . strtolower( trim( $p->getAttribute( 'class' ) ) );
        $contenedor .= ' ' . strtolower( trim( $p->getAttribute( 'id' ) ) );
        if ( 'form' === strtolower( $p->nodeName ) ) {
            break;
        }
        $p = $p->parentNode;
        $saltos++;
    }
    $todo = $clase . ' ' . $contenedor;
    if ( false !== strpos( $todo, 'wpcf7' ) || false !== strpos( $nombre, 'your-' ) ) {
        return 'cf7';
    }
    if ( 0 === strpos( $nombre, 'billing_' ) || 0 === strpos( $nombre, 'shipping_' ) || false !== strpos( $todo, 'woocommerce' ) || false !== strpos( $todo, 'checkout' ) ) {
        return 'woo';
    }
    if ( false !== strpos( $todo, 'wpforms' ) ) {
        return 'wpforms';
    }
    if ( 's' === $nombre || 'search' === strtolower( trim( $el->getAttribute( 'type' ) ) ) || false !== strpos( $contenedor, 'search' ) ) {
        return 'buscador';
    }
    return 'tema';
}

function citameia_agentes_r_alt(  $xpath, $ctx  ) {
    $hall = array();
    $nodos = $xpath->query( '//img' );
    if ( !$nodos ) {
        return $hall;
    }
    foreach ( $nodos as $el ) {
        // Una imagen decorativa marcada como tal está bien así.
        if ( 'true' === strtolower( trim( $el->getAttribute( 'aria-hidden' ) ) ) ) {
            continue;
        }
        if ( $el->hasAttribute( 'alt' ) && '' !== trim( $el->getAttribute( 'alt' ) ) ) {
            continue;
        }
        // alt="" explícito = decorativa a propósito. Se respeta.
        if ( $el->hasAttribute( 'alt' ) && '' === trim( $el->getAttribute( 'alt' ) ) ) {
            continue;
        }
        $src = trim( $el->getAttribute( 'src' ) );
        if ( '' === $src ) {
            $src = trim( $el->getAttribute( 'data-src' ) );
        }
        $hall[] = array(
            'pagina'   => $ctx['pagina'],
            'url'      => $ctx['url'],
            'selector' => citameia_agentes_selector( $el ),
            'detalle'  => wp_basename( wp_parse_url( $src, PHP_URL_PATH ) ),
            'src'      => $src,
        );
        if ( count( $hall ) >= 80 ) {
            break;
        }
    }
    return $hall;
}

function citameia_agentes_r_botones(  $xpath, $ctx  ) {
    $hall = array();
    $nodos = $xpath->query( '//button | //a[@role="button"] | //a[not(normalize-space(text()))]' );
    if ( !$nodos ) {
        return $hall;
    }
    foreach ( $nodos as $el ) {
        if ( 'true' === strtolower( trim( $el->getAttribute( 'aria-hidden' ) ) ) ) {
            continue;
        }
        $nombre = citameia_agentes_nombre_accesible( $el, $xpath );
        if ( '' !== $nombre ) {
            continue;
        }
        // Un <a> sin texto pero sin href tampoco es un control real.
        if ( 'a' === strtolower( $el->nodeName ) && '' === trim( $el->getAttribute( 'href' ) ) ) {
            continue;
        }
        $deduccion = citameia_agentes_deducir_nombre( $el );
        $hall[] = array(
            'pagina'     => $ctx['pagina'],
            'url'        => $ctx['url'],
            'selector'   => citameia_agentes_selector( $el ),
            'sugerencia' => $deduccion['nombre'],
            'confianza'  => $deduccion['confianza'],
            'porque'     => $deduccion['porque'],
        );
        if ( count( $hall ) >= 30 ) {
            break;
        }
    }
    return $hall;
}

/**
 * Deduce para qué sirve un botón que solo tiene un icono, a partir de
 * sus clases, de a dónde apunta y de lo que tiene alrededor.
 *
 * Esta es la única parte del archivo que adivina, y por eso devuelve
 * siempre su nivel de confianza: la pantalla de revisión lo enseña tal
 * cual y deja que la persona corrija. Un nombre mal puesto es peor que
 * ninguno, porque el agente actúa con seguridad sobre algo falso.
 */
function citameia_agentes_deducir_nombre(  $el  ) {
    $clase = strtolower( trim( $el->getAttribute( 'class' ) ) );
    $href = strtolower( trim( $el->getAttribute( 'href' ) ) );
    $data = strtolower( trim( $el->getAttribute( 'data-target' ) . ' ' . $el->getAttribute( 'data-toggle' ) ) );
    $todo = $clase . ' ' . $href . ' ' . $data;
    // Dentro del botón puede haber un <svg> o <i> con clase propia.
    foreach ( array(
        'i',
        'span',
        'svg',
        'use'
    ) as $tag ) {
        foreach ( $el->getElementsByTagName( $tag ) as $hijo ) {
            $todo .= ' ' . strtolower( trim( $hijo->getAttribute( 'class' ) ) );
            $todo .= ' ' . strtolower( trim( $hijo->getAttribute( 'xlink:href' ) ) );
        }
    }
    $mapa = array(
        array(array(
            'cart',
            'carrito',
            'basket',
            'bag',
            'shopping'
        ), __( 'Ver carrito', 'citameia' ), 'alta'),
        array(array(
            'search',
            'buscar',
            'lupa',
            'magnif'
        ), __( 'Buscar en el sitio', 'citameia' ), 'alta'),
        array(array(
            'menu',
            'hamburger',
            'navbar-toggle',
            'nav-toggle'
        ), __( 'Abrir el menú', 'citameia' ), 'media'),
        array(array(
            'close',
            'cerrar',
            'dismiss',
            'times'
        ), __( 'Cerrar', 'citameia' ), 'media'),
        array(array(
            'account',
            'cuenta',
            'user',
            'login',
            'mi-cuenta'
        ), __( 'Mi cuenta', 'citameia' ), 'alta'),
        array(array(
            'wishlist',
            'favorit',
            'heart',
            'deseos'
        ), __( 'Lista de deseos', 'citameia' ), 'media'),
        array(array('prev', 'anterior', 'left'), __( 'Anterior', 'citameia' ), 'media'),
        array(array('next', 'siguiente', 'right'), __( 'Siguiente', 'citameia' ), 'media'),
        array(array('play'), __( 'Reproducir', 'citameia' ), 'media'),
        array(array('whatsapp'), __( 'Escribir por WhatsApp', 'citameia' ), 'alta'),
        array(array('facebook'), __( 'Ir a Facebook', 'citameia' ), 'alta'),
        array(array('instagram'), __( 'Ir a Instagram', 'citameia' ), 'alta')
    );
    foreach ( $mapa as $fila ) {
        list( $pistas, $nombre, $confianza ) = $fila;
        foreach ( $pistas as $pista ) {
            if ( false !== strpos( $todo, $pista ) ) {
                /* translators: %s: la pista encontrada en el HTML, por ejemplo una clase CSS */
                $porque = sprintf( __( 'Encontramos «%s» en sus clases o en su enlace.', 'citameia' ), $pista );
                return array(
                    'nombre'    => $nombre,
                    'confianza' => $confianza,
                    'porque'    => $porque,
                );
            }
        }
    }
    return array(
        'nombre'    => '',
        'confianza' => 'nada',
        'porque'    => __( 'No tiene clase, título ni enlace de dónde deducir qué hace.', 'citameia' ),
    );
}

function citameia_agentes_r_acordeon(  $xpath, $ctx  ) {
    $hall = array();
    $criticas = citameia_agentes_palabras_criticas();
    $nodos = $xpath->query( '//details[not(@open)]' );
    if ( !$nodos ) {
        return $hall;
    }
    foreach ( $nodos as $el ) {
        $texto = mb_strtolower( citameia_agentes_texto( $el ), 'UTF-8' );
        if ( '' === $texto ) {
            continue;
        }
        foreach ( $criticas as $palabra ) {
            if ( false !== mb_strpos(
                $texto,
                $palabra,
                0,
                'UTF-8'
            ) ) {
                $hall[] = array(
                    'pagina'   => $ctx['pagina'],
                    'url'      => $ctx['url'],
                    'selector' => citameia_agentes_selector( $el ),
                    'detalle'  => $palabra,
                    'extracto' => mb_substr(
                        citameia_agentes_texto( $el ),
                        0,
                        120,
                        'UTF-8'
                    ),
                );
                break;
            }
        }
        if ( count( $hall ) >= 20 ) {
            break;
        }
    }
    return $hall;
}

function citameia_agentes_r_enlaces(  $xpath, $ctx  ) {
    $hall = array();
    $vagos = citameia_agentes_enlaces_vagos();
    $nodos = $xpath->query( '//a[@href]' );
    if ( !$nodos ) {
        return $hall;
    }
    foreach ( $nodos as $el ) {
        if ( '' !== trim( $el->getAttribute( 'aria-label' ) ) ) {
            continue;
        }
        $texto = mb_strtolower( citameia_agentes_texto( $el ), 'UTF-8' );
        $texto = trim( $texto, " \t\n\r\x00\v.:→»>" );
        if ( '' === $texto ) {
            continue;
        }
        if ( !in_array( $texto, $vagos, true ) ) {
            continue;
        }
        $hall[] = array(
            'pagina'   => $ctx['pagina'],
            'url'      => $ctx['url'],
            'selector' => citameia_agentes_selector( $el ),
            'detalle'  => citameia_agentes_texto( $el ),
            'destino'  => trim( $el->getAttribute( 'href' ) ),
        );
        if ( count( $hall ) >= 40 ) {
            break;
        }
    }
    return $hall;
}

function citameia_agentes_r_precio_img(  $xpath, $ctx  ) {
    $hall = array();
    $nodos = $xpath->query( '//img' );
    if ( !$nodos ) {
        return $hall;
    }
    // Señales de que la imagen trae un precio dibujado: lo dice su
    // nombre de archivo o su alt. No podemos leer dentro del JPEG.
    $pistas = array(
        'precio',
        'price',
        'oferta',
        'descuento',
        'promo',
        'rebaja',
        'sale',
        '$'
    );
    foreach ( $nodos as $el ) {
        $campo = strtolower( $el->getAttribute( 'alt' ) . ' ' . $el->getAttribute( 'src' ) . ' ' . $el->getAttribute( 'title' ) );
        foreach ( $pistas as $p ) {
            if ( false !== strpos( $campo, $p ) ) {
                $hall[] = array(
                    'pagina'   => $ctx['pagina'],
                    'url'      => $ctx['url'],
                    'selector' => citameia_agentes_selector( $el ),
                    'detalle'  => wp_basename( wp_parse_url( trim( $el->getAttribute( 'src' ) ), PHP_URL_PATH ) ),
                );
                break;
            }
        }
        if ( count( $hall ) >= 20 ) {
            break;
        }
    }
    return $hall;
}

function citameia_agentes_r_encabezados(  $xpath, $ctx  ) {
    $hall = array();
    $h1 = $xpath->query( '//h1' );
    $n1 = ( $h1 ? $h1->length : 0 );
    if ( 0 === $n1 ) {
        $hall[] = array(
            'pagina'   => $ctx['pagina'],
            'url'      => $ctx['url'],
            'selector' => 'h1',
            'detalle'  => __( 'La página no tiene ningún h1.', 'citameia' ),
        );
    } elseif ( $n1 > 1 ) {
        $hall[] = array(
            'pagina'   => $ctx['pagina'],
            'url'      => $ctx['url'],
            'selector' => 'h1',
            'detalle'  => sprintf( __( 'La página tiene %d encabezados h1; debería tener uno solo.', 'citameia' ), $n1 ),
        );
    }
    // Saltos de nivel: de h2 a h4 sin h3 en medio.
    $todos = $xpath->query( '//h1 | //h2 | //h3 | //h4 | //h5 | //h6' );
    if ( $todos && $todos->length ) {
        $previo = 0;
        foreach ( $todos as $h ) {
            $nivel = (int) substr( strtolower( $h->nodeName ), 1 );
            if ( $previo > 0 && $nivel > $previo + 1 ) {
                $hall[] = array(
                    'pagina'   => $ctx['pagina'],
                    'url'      => $ctx['url'],
                    'selector' => strtolower( $h->nodeName ),
                    'detalle'  => sprintf( __( 'Salta de h%1$d a h%2$d sin pasar por el nivel de en medio.', 'citameia' ), $previo, $nivel ),
                    'extracto' => mb_substr(
                        citameia_agentes_texto( $h ),
                        0,
                        80,
                        'UTF-8'
                    ),
                );
                if ( count( $hall ) >= 10 ) {
                    break;
                }
            }
            $previo = $nivel;
        }
    }
    return $hall;
}

function citameia_agentes_r_existencias(  $xpath, $ctx  ) {
    $hall = array();
    if ( !function_exists( 'wc_get_page_id' ) ) {
        return $hall;
    }
    // Buscamos el contenedor de disponibilidad de WooCommerce y vemos
    // si de verdad dice algo, o solo cambia de color.
    $nodos = $xpath->query( '//*[contains(concat(" ", normalize-space(@class), " "), " stock ")]' );
    if ( !$nodos ) {
        return $hall;
    }
    foreach ( $nodos as $el ) {
        $texto = citameia_agentes_texto( $el );
        if ( '' !== $texto ) {
            continue;
        }
        $hall[] = array(
            'pagina'   => $ctx['pagina'],
            'url'      => $ctx['url'],
            'selector' => citameia_agentes_selector( $el ),
            'detalle'  => __( 'El contenedor de disponibilidad no tiene texto.', 'citameia' ),
        );
        if ( count( $hall ) >= 20 ) {
            break;
        }
    }
    return $hall;
}

/* =========================================================
 * CORRER EL ANÁLISIS
 * ========================================================= */
/**
 * Descarga cada página del propio sitio y le pasa las ocho reglas.
 *
 * Leemos el HTML que manda el servidor, no el árbol de accesibilidad
 * final del navegador. Para la mayoría de los sitios WordPress son casi
 * lo mismo porque el HTML llega armado; en sitios muy cargados de
 * JavaScript llega vacío, y en ese caso lo decimos en vez de inventar
 * una calificación.
 */
function citameia_agentes_analizar() {
    $urls = citameia_agentes_urls_a_revisar();
    $reglas = citameia_agentes_reglas();
    $hallazgos = array();
    foreach ( array_keys( $reglas ) as $id ) {
        $hallazgos[$id] = array();
    }
    $revisadas = 0;
    $vacias = 0;
    $errores = array();
    foreach ( $urls as $url => $nombre ) {
        $resp = wp_remote_get( $url, array(
            'timeout'    => 20,
            'sslverify'  => false,
            'user-agent' => 'CitameIA-AgentReady/' . CITAMEIA_VERSION . '; ' . home_url( '/' ),
            'headers'    => array(
                'Accept' => 'text/html',
            ),
        ) );
        if ( is_wp_error( $resp ) ) {
            $errores[] = array(
                'url'    => $url,
                'motivo' => $resp->get_error_message(),
            );
            continue;
        }
        $codigo = (int) wp_remote_retrieve_response_code( $resp );
        if ( $codigo < 200 || $codigo >= 400 ) {
            /* translators: %d: código HTTP devuelto */
            $errores[] = array(
                'url'    => $url,
                'motivo' => sprintf( __( 'El servidor respondió %d.', 'citameia' ), $codigo ),
            );
            continue;
        }
        $html = wp_remote_retrieve_body( $resp );
        // Sitio armado con JavaScript: el HTML viene casi vacío.
        $solo_texto = trim( wp_strip_all_tags( $html ) );
        if ( mb_strlen( $solo_texto, 'UTF-8' ) < 300 ) {
            $vacias++;
            continue;
        }
        $doc = citameia_agentes_cargar_dom( $html );
        if ( !$doc ) {
            $errores[] = array(
                'url'    => $url,
                'motivo' => __( 'No pudimos interpretar el HTML.', 'citameia' ),
            );
            continue;
        }
        $revisadas++;
        $por_pagina = citameia_agentes_revisar_documento( $doc, $url, $nombre );
        foreach ( $por_pagina as $id => $lista ) {
            if ( $lista ) {
                $hallazgos[$id] = array_merge( $hallazgos[$id], $lista );
            }
        }
    }
    // Los hallazgos del encabezado y el pie se repiten en cada página.
    // Contarlos una vez por página infla el número y confunde.
    foreach ( array('botones', 'campos', 'enlaces') as $id ) {
        $hallazgos[$id] = citameia_agentes_quitar_repetidos( $hallazgos[$id] );
    }
    $resultado = array(
        'cuando'    => time(),
        'revisadas' => $revisadas,
        'vacias'    => $vacias,
        'errores'   => $errores,
        'hallazgos' => $hallazgos,
    );
    $resultado['calificacion'] = citameia_agentes_calificacion( $resultado );
    update_option( CITAMEIA_AGENTES_OPTION, $resultado, false );
    return $resultado;
}

/**
 * Un botón del encabezado aparece en las siete páginas. Es un solo
 * problema, no siete.
 */
function citameia_agentes_quitar_repetidos(  $lista  ) {
    $vistos = array();
    $out = array();
    foreach ( $lista as $h ) {
        $clave = $h['selector'] . '|' . (( isset( $h['detalle'] ) ? $h['detalle'] : '' ));
        if ( isset( $vistos[$clave] ) ) {
            $out[$vistos[$clave]]['repetido'] = true;
            continue;
        }
        $vistos[$clave] = count( $out );
        $out[] = $h;
    }
    return $out;
}

/**
 * La calificación: 100 menos los puntos de cada regla que encontró algo.
 * Es binario por regla, igual que lo que ve la persona en pantalla, para
 * que el número y la lista nunca se contradigan.
 */
function citameia_agentes_calificacion(  $resultado  ) {
    if ( empty( $resultado['revisadas'] ) ) {
        return 0;
    }
    $score = 100;
    foreach ( citameia_agentes_reglas() as $id => $regla ) {
        if ( !empty( $resultado['hallazgos'][$id] ) ) {
            $score -= (int) $regla['puntos'];
        }
    }
    return max( 0, min( 100, $score ) );
}

function citameia_agentes_get_resultado() {
    $r = get_option( CITAMEIA_AGENTES_OPTION, array() );
    return ( is_array( $r ) && !empty( $r['cuando'] ) ? $r : null );
}

/**
 * Cuánto subiría la calificación si se aplicaran los arreglos
 * automáticos. Es la cifra que convierte: el usuario ve lo que gana.
 */
function citameia_agentes_potencial(  $resultado  ) {
    $score = ( isset( $resultado['calificacion'] ) ? (int) $resultado['calificacion'] : 0 );
    $reglas = citameia_agentes_reglas();
    foreach ( $reglas as $id => $regla ) {
        if ( 'auto' === $regla['accion'] && !empty( $resultado['hallazgos'][$id] ) ) {
            $score += (int) $regla['puntos'];
        }
    }
    return max( 0, min( 100, $score ) );
}

function citameia_agentes_cuantos_auto(  $resultado  ) {
    $n = 0;
    foreach ( citameia_agentes_reglas() as $id => $regla ) {
        if ( 'auto' === $regla['accion'] && !empty( $resultado['hallazgos'][$id] ) ) {
            $n++;
        }
    }
    return $n;
}

/* =========================================================
 * ARREGLO: TEXTO ALTERNATIVO
 * =========================================================
 * Este es el único arreglo permanente del archivo: escribe en la
 * biblioteca de medios, así que sobrevive a la desinstalación del
 * plugin. Por eso también es el que se ofrece en la versión gratuita,
 * con tope: para que la persona compruebe que funciona de verdad antes
 * de decidir si paga.
 */
/**
 * Adjuntos publicados sin texto alternativo, empezando por los que son
 * imagen destacada de algo, que son los que más se ven.
 */
function citameia_agentes_adjuntos_sin_alt(  $limite  ) {
    $ids = get_posts( array(
        'post_type'        => 'attachment',
        'post_mime_type'   => 'image',
        'post_status'      => 'inherit',
        'posts_per_page'   => (int) $limite,
        'fields'           => 'ids',
        'suppress_filters' => false,
        'meta_query'       => array(
            'relation' => 'OR',
            array(
                'key'     => '_wp_attachment_image_alt',
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key'     => '_wp_attachment_image_alt',
                'value'   => '',
                'compare' => '=',
            ),
        ),
    ) );
    return ( $ids ? $ids : array() );
}

/**
 * Encuentra la entrada o el producto donde se usa esta imagen.
 *
 * wp_get_post_parent_id() no basta: solo devuelve algo cuando la imagen
 * se subió desde el editor de esa entrada. Si alguien sube las fotos a
 * la biblioteca y después las asigna como imagen destacada —que es como
 * trabaja casi cualquier tienda— el post_parent se queda en 0 y la
 * imagen parece huérfana aunque esté en uso.
 *
 * Por eso buscamos en tres lados, de más barato a más caro.
 */
function citameia_agentes_donde_se_usa(  $attachment_id  ) {
    $attachment_id = (int) $attachment_id;
    if ( $attachment_id <= 0 ) {
        return 0;
    }
    // 1) El padre directo, si lo hay.
    $padre = wp_get_post_parent_id( $attachment_id );
    if ( $padre ) {
        return (int) $padre;
    }
    $estados = array(
        'publish',
        'draft',
        'pending',
        'private'
    );
    // 2) Imagen destacada de alguna entrada o producto.
    $destacada = get_posts( array(
        'post_type'        => 'any',
        'post_status'      => $estados,
        'posts_per_page'   => 1,
        'fields'           => 'ids',
        'suppress_filters' => false,
        'no_found_rows'    => true,
        'meta_key'         => '_thumbnail_id',
        'meta_value'       => (string) $attachment_id,
    ) );
    if ( $destacada ) {
        return (int) $destacada[0];
    }
    // 3) Galería de un producto de WooCommerce. El meta es una lista
    // separada por comas, así que el LIKE puede dar falsos positivos
    // (el 12 dentro del 123) y hay que confirmarlo abriendo la lista.
    if ( function_exists( 'wc_get_page_id' ) ) {
        $candidatos = get_posts( array(
            'post_type'        => 'product',
            'post_status'      => $estados,
            'posts_per_page'   => 5,
            'fields'           => 'ids',
            'suppress_filters' => false,
            'no_found_rows'    => true,
            'meta_query'       => array(array(
                'key'     => '_product_image_gallery',
                'value'   => (string) $attachment_id,
                'compare' => 'LIKE',
            )),
        ) );
        foreach ( $candidatos as $pid ) {
            $lista = array_map( 'absint', explode( ',', (string) get_post_meta( $pid, '_product_image_gallery', true ) ) );
            if ( in_array( $attachment_id, $lista, true ) ) {
                return (int) $pid;
            }
        }
    }
    return 0;
}

/**
 * Convierte un título de archivo en algo legible: "mar-adentro-portada"
 * pasa a "Mar adentro portada". Un alt con guiones se lee raro tanto
 * para un agente como para un lector de pantalla.
 */
function citameia_agentes_humanizar(  $texto  ) {
    $texto = str_replace( array('-', '_'), ' ', (string) $texto );
    $texto = preg_replace( '/\\s+/u', ' ', $texto );
    $texto = trim( $texto );
    if ( '' === $texto ) {
        return '';
    }
    // Mayúscula inicial respetando acentos.
    return ( function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr(
        $texto,
        0,
        1,
        'UTF-8'
    ), 'UTF-8' ) . mb_substr(
        $texto,
        1,
        null,
        'UTF-8'
    ) : ucfirst( $texto ) );
}

/**
 * Inventa un alt razonable para un adjunto. En orden: la entrada o el
 * producto donde se usa, su descripción o leyenda si las tiene, y al
 * final su propio título de archivo si dice algo.
 *
 * Devuelve '' cuando no hay de dónde sacarlo, y entonces NO escribimos
 * nada: un alt que diga "9786079752330" es peor que no tener alt.
 */
function citameia_agentes_alt_sugerido(  $attachment_id  ) {
    $usado_en = citameia_agentes_donde_se_usa( $attachment_id );
    if ( $usado_en ) {
        $titulo_padre = trim( (string) get_the_title( $usado_en ) );
        if ( '' !== $titulo_padre ) {
            if ( 'product' === get_post_type( $usado_en ) ) {
                /* translators: %s: nombre del producto */
                return sprintf( __( 'Foto de %s', 'citameia' ), $titulo_padre );
            }
            return $titulo_padre;
        }
    }
    // La leyenda o la descripción que alguien ya escribió a mano valen
    // más que cualquier cosa que nosotros deduzcamos.
    $adjunto = get_post( $attachment_id );
    if ( $adjunto ) {
        $leyenda = trim( (string) $adjunto->post_excerpt );
        if ( '' !== $leyenda && preg_match( '/\\p{L}{3,}/u', $leyenda ) ) {
            return wp_trim_words( wp_strip_all_tags( $leyenda ), 20, '' );
        }
        $desc = trim( (string) $adjunto->post_content );
        if ( '' !== $desc && preg_match( '/\\p{L}{3,}/u', $desc ) ) {
            return wp_trim_words( wp_strip_all_tags( $desc ), 20, '' );
        }
    }
    $titulo = trim( (string) get_the_title( $attachment_id ) );
    // Nombres que no dicen nada: IMG_1234, DSC00021, captura-de-pantalla...
    if ( '' === $titulo || preg_match( '/^(img|dsc|dscn|p|pxl|photo|foto|image|imagen|captura|screenshot|whatsapp)[\\s_\\-]*[0-9]/i', $titulo ) ) {
        return '';
    }
    // Un título que es puro número (un ISBN, por ejemplo) no sirve.
    if ( !preg_match( '/\\p{L}{3,}/u', $titulo ) ) {
        return '';
    }
    return citameia_agentes_humanizar( $titulo );
}

/**
 * Resuelve la URL de una imagen del HTML a su adjunto en la biblioteca.
 * attachment_url_to_postid() no reconoce las variantes redimensionadas
 * (-300x200), así que hay que quitarles el sufijo primero.
 */
function citameia_agentes_resolver_adjunto(  $src  ) {
    $src = trim( (string) $src );
    if ( '' === $src ) {
        return 0;
    }
    if ( 0 === strpos( $src, '//' ) ) {
        $src = (( is_ssl() ? 'https:' : 'http:' )) . $src;
    } elseif ( 0 === strpos( $src, '/' ) ) {
        $src = home_url( $src );
    }
    $id = attachment_url_to_postid( $src );
    if ( $id ) {
        return (int) $id;
    }
    // Quitar el sufijo de tamaño: portada-300x200.jpg -> portada.jpg
    $sin_tamano = preg_replace( '/-\\d+x\\d+(\\.[A-Za-z0-9]+)$/', '$1', $src );
    if ( $sin_tamano !== $src ) {
        $id = attachment_url_to_postid( $sin_tamano );
        if ( $id ) {
            return (int) $id;
        }
    }
    return 0;
}

/**
 * Escribe el alt de hasta $limite imágenes.
 *
 * Va en dos pasadas y el orden importa. Primero las imágenes que el
 * diagnóstico encontró en el HTML, porque esas son las que están
 * bajando la calificación: arreglar otras de la biblioteca no mueve el
 * número y deja a la persona pensando que no sirvió. Después, si queda
 * cupo, barre el resto de la biblioteca.
 *
 * Devuelve un desglose, no un solo número, para poder decir con
 * precisión por qué una imagen no se tocó.
 */
function citameia_agentes_arreglar_alt(  $limite  ) {
    $limite = max( 0, (int) $limite );
    $res = array(
        'hechas'     => 0,
        'sin_nombre' => 0,
        'fuera'      => 0,
        'ejemplos'   => array(),
    );
    if ( 0 === $limite ) {
        return $res;
    }
    $ya_vistas = array();
    // --- Pasada 1: lo que el diagnóstico vio en el HTML ---
    $resultado = citameia_agentes_get_resultado();
    $hallazgos = ( $resultado && !empty( $resultado['hallazgos']['alt'] ) ? $resultado['hallazgos']['alt'] : array() );
    foreach ( $hallazgos as $h ) {
        if ( $res['hechas'] >= $limite ) {
            break;
        }
        $src = ( isset( $h['src'] ) ? $h['src'] : '' );
        if ( '' === $src ) {
            continue;
        }
        $id = citameia_agentes_resolver_adjunto( $src );
        if ( !$id ) {
            $res['fuera']++;
            if ( count( $res['ejemplos'] ) < 3 && !empty( $h['detalle'] ) ) {
                $res['ejemplos'][] = $h['detalle'];
            }
            continue;
        }
        if ( isset( $ya_vistas[$id] ) ) {
            continue;
        }
        $ya_vistas[$id] = true;
        $alt = citameia_agentes_alt_sugerido( $id );
        if ( '' === $alt ) {
            $res['sin_nombre']++;
            continue;
        }
        update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
        $res['hechas']++;
    }
    // --- Pasada 2: el resto de la biblioteca ---
    if ( $res['hechas'] < $limite ) {
        $faltan = $limite - $res['hechas'];
        // Pedimos de más porque algunas se van a saltar.
        foreach ( citameia_agentes_adjuntos_sin_alt( $faltan * 4 ) as $id ) {
            if ( $res['hechas'] >= $limite ) {
                break;
            }
            if ( isset( $ya_vistas[$id] ) ) {
                continue;
            }
            $ya_vistas[$id] = true;
            $alt = citameia_agentes_alt_sugerido( $id );
            if ( '' === $alt ) {
                $res['sin_nombre']++;
                continue;
            }
            update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
            $res['hechas']++;
        }
    }
    return $res;
}

/**
 * Cuántas imágenes de la biblioteca siguen sin alt y sin posibilidad de
 * deducirlo. Sirve para decirle a la persona qué le queda por hacer a
 * mano en vez de dejarla con un contador en cero sin explicación.
 */
function citameia_agentes_alt_pendientes_a_mano(  $tope = 200  ) {
    $pendientes = array();
    foreach ( citameia_agentes_adjuntos_sin_alt( (int) $tope ) as $id ) {
        if ( '' === citameia_agentes_alt_sugerido( $id ) ) {
            $pendientes[] = $id;
        }
    }
    return $pendientes;
}

/* =========================================================
 * ACCIONES DEL ADMIN
 * ========================================================= */
function citameia_agentes_redirect(  $args = array()  ) {
    $url = add_query_arg( array_merge( array(
        'page' => 'citameia-agentes',
    ), $args ), admin_url( 'admin.php' ) );
    wp_safe_redirect( $url );
    exit;
}

add_action( 'admin_post_citameia_agentes_analizar', 'citameia_agentes_handle_analizar' );
function citameia_agentes_handle_analizar() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sin permiso.', 'citameia' ) );
    }
    check_admin_referer( 'citameia_agentes_analizar' );
    $r = citameia_agentes_analizar();
    citameia_agentes_redirect( array(
        'analizado' => 1,
        'paginas'   => (int) $r['revisadas'],
    ) );
}

add_action( 'admin_post_citameia_agentes_alt', 'citameia_agentes_handle_alt' );
function citameia_agentes_handle_alt() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sin permiso.', 'citameia' ) );
    }
    check_admin_referer( 'citameia_agentes_alt' );
    $limite = ( citameia_is_pro() ? 500 : CITAMEIA_AGENTES_LIMITE_GRATIS );
    // Lee los hallazgos guardados, así que tiene que correr antes de
    // volver a analizar.
    $res = citameia_agentes_arreglar_alt( $limite );
    // Volver a medir para que la calificación refleje el cambio.
    citameia_agentes_analizar();
    citameia_agentes_redirect( array(
        'alt'    => (int) $res['hechas'],
        'sinnom' => (int) $res['sin_nombre'],
        'fuera'  => (int) $res['fuera'],
    ) );
}

add_action( 'admin_post_citameia_agentes_nombres', 'citameia_agentes_handle_nombres' );
function citameia_agentes_handle_nombres() {
    if ( !current_user_can( 'manage_options' ) || !citameia_is_pro() ) {
        wp_die( esc_html__( 'Sin permiso.', 'citameia' ) );
    }
    check_admin_referer( 'citameia_agentes_nombres' );
    $sel_raw = ( isset( $_POST['selector'] ) ? (array) wp_unslash( $_POST['selector'] ) : array() );
    $nom_raw = ( isset( $_POST['nombre'] ) ? (array) wp_unslash( $_POST['nombre'] ) : array() );
    $marcado = ( isset( $_POST['aplicar'] ) ? (array) wp_unslash( $_POST['aplicar'] ) : array() );
    $nombres = array();
    $n = 0;
    foreach ( $sel_raw as $i => $sel ) {
        $sel = sanitize_text_field( $sel );
        if ( '' === $sel || !in_array( (string) $i, array_map( 'strval', $marcado ), true ) ) {
            continue;
        }
        $nombre = ( isset( $nom_raw[$i] ) ? sanitize_text_field( $nom_raw[$i] ) : '' );
        if ( '' === $nombre ) {
            continue;
        }
        $nombres[$sel] = $nombre;
        $n++;
    }
    update_option( CITAMEIA_AGENTES_NOMBRES_OPTION, $nombres, false );
    citameia_agentes_analizar();
    citameia_agentes_redirect( array(
        'nombres' => $n,
    ) );
}

add_action( 'admin_post_citameia_agentes_ajustes', 'citameia_agentes_handle_ajustes' );
function citameia_agentes_handle_ajustes() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Sin permiso.', 'citameia' ) );
    }
    check_admin_referer( 'citameia_agentes_ajustes' );
    $ajustes = citameia_agentes_get_ajustes();
    $ajustes['aplicar_nombres'] = ( isset( $_POST['aplicar_nombres'] ) ? 1 : 0 );
    $ajustes['reanalisis'] = ( isset( $_POST['reanalisis'] ) ? 1 : 0 );
    citameia_agentes_save_ajustes( $ajustes );
    if ( citameia_is_pro() && function_exists( 'citameia_agentes_programar_cron' ) ) {
        citameia_agentes_programar_cron( (bool) $ajustes['reanalisis'] );
    }
    citameia_agentes_redirect( array(
        'guardado' => 1,
    ) );
}

/* =========================================================
 * PANTALLAS
 * ========================================================= */
require_once CITAMEIA_PATH . 'includes/citameia-agentes-ui.php';