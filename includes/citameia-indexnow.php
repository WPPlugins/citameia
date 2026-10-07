<?php

/**
 * =========================================================
 * INDEXNOW
 * =========================================================
 * Avisa a los buscadores que participan en IndexNow (Bing, Yandex,
 * Naver, Seznam, Yep) en cuanto se publica o actualiza una página, en
 * vez de esperar a que la rastreen por su cuenta. Google no participa
 * en el protocolo, así que para Google no cambia nada.
 *
 * Cómo funciona, en corto:
 * 1. Al activar la función se genera una llave aleatoria, y el plugin
 *    la sirve en /{llave}.txt sin escribir ningún archivo en el
 *    servidor (se responde desde PHP, igual que el llms.txt virtual).
 * 2. Al publicar/actualizar contenido público, la URL se agrega a una
 *    cola y se programa un envío en segundo plano (WP-Cron) un minuto
 *    después, para juntar en un solo lote los guardados seguidos y no
 *    frenar al editor esperando la respuesta de un servicio externo.
 * 3. El envío va a api.indexnow.org, que lo comparte con el resto de
 *    buscadores del protocolo.
 *
 * Es opt-in (apagado por defecto): WordPress.org pide que un plugin no
 * contacte servicios externos sin que la persona lo decida, y así se
 * documenta también en "External services" del readme.
 *
 * Reparto Free/Pro:
 * - Free: envío automático, estado de la llave, detección de conflictos
 *   con otros plugins que ya usan IndexNow, aviso de prueba.
 * - Pro: historial de avisos con verificación (cuánto tardó Bingbot en
 *   llegar después del aviso) y "avisar de todo el sitio".
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
define( 'CITAMEIA_INDEXNOW_OPTION', 'citameia_indexnow' );
define( 'CITAMEIA_INDEXNOW_COLA_OPTION', 'citameia_indexnow_cola' );
define( 'CITAMEIA_INDEXNOW_HISTORIAL_OPTION', 'citameia_indexnow_historial' );
define( 'CITAMEIA_INDEXNOW_ENDPOINT', 'https://api.indexnow.org/indexnow' );
define( 'CITAMEIA_INDEXNOW_HISTORIAL_MAX', 50 );
define( 'CITAMEIA_INDEXNOW_MAX_URLS', 10000 );
// Límite del protocolo por petición.
/**
 * Configuración con valores por defecto. Se guarda con autoload porque
 * se consulta en cada petición (para servir la llave), y es un arreglo
 * de unos cuantos bytes.
 */
function citameia_indexnow_get_config() {
    $defaults = array(
        'activo'           => false,
        'llave'            => '',
        'forzar'           => false,
        'llave_ok'         => null,
        'llave_revisada'   => 0,
        'pausa_hasta'      => 0,
        'reintentos'       => 0,
        'ultimo_envio'     => 0,
        'ultimo_codigo'    => 0,
        'total_enviadas'   => 0,
        'esperando_visita' => false,
        'ultimo_sitio'     => 0,
    );
    $config = get_option( CITAMEIA_INDEXNOW_OPTION, array() );
    return wp_parse_args( ( is_array( $config ) ? $config : array() ), $defaults );
}

function citameia_indexnow_save_config(  $config  ) {
    update_option( CITAMEIA_INDEXNOW_OPTION, $config, true );
}

function citameia_indexnow_generar_llave() {
    // 32 caracteres [a-z0-9]: dentro de lo que pide el protocolo (8-128,
    // letras, números y guiones).
    return strtolower( wp_generate_password( 32, false, false ) );
}

function citameia_indexnow_url_llave(  $llave  ) {
    return home_url( '/' . $llave . '.txt' );
}

function citameia_indexnow_host() {
    return (string) wp_parse_url( home_url(), PHP_URL_HOST );
}

/**
 * Sirve el archivo de la llave. Se engancha muy temprano en 'init' y
 * compara solo la ruta pedida contra la ruta exacta de la llave, así
 * que para cualquier otra petición el costo es una comparación de texto.
 */
add_action( 'init', 'citameia_indexnow_maybe_serve_key', 1 );
function citameia_indexnow_maybe_serve_key() {
    if ( is_admin() || empty( $_SERVER['REQUEST_URI'] ) ) {
        return;
    }
    $config = citameia_indexnow_get_config();
    if ( empty( $config['llave'] ) ) {
        return;
    }
    $ruta_pedida = wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
    $ruta_llave = wp_parse_url( citameia_indexnow_url_llave( $config['llave'] ), PHP_URL_PATH );
    if ( empty( $ruta_pedida ) || $ruta_pedida !== $ruta_llave ) {
        return;
    }
    status_header( 200 );
    header( 'Content-Type: text/plain; charset=utf-8' );
    header( 'X-Robots-Tag: noindex' );
    echo esc_html( $config['llave'] );
    exit;
}

/**
 * Revisa que la llave responda de verdad desde afuera (un plugin de
 * caché, una regla del servidor o un redirect pueden impedirlo). Es la
 * misma revisión que harán los buscadores, así que si falla aquí
 * también les fallaría a ellos.
 */
function citameia_indexnow_verificar_llave() {
    $config = citameia_indexnow_get_config();
    if ( empty( $config['llave'] ) ) {
        return false;
    }
    $respuesta = wp_remote_get( citameia_indexnow_url_llave( $config['llave'] ), array(
        'timeout'     => 10,
        'redirection' => 2,
    ) );
    $ok = !is_wp_error( $respuesta ) && 200 === (int) wp_remote_retrieve_response_code( $respuesta ) && trim( wp_remote_retrieve_body( $respuesta ) ) === $config['llave'];
    $config = citameia_indexnow_get_config();
    $config['llave_ok'] = $ok;
    $config['llave_revisada'] = time();
    citameia_indexnow_save_config( $config );
    return $ok;
}

/**
 * Otros plugins que ya mandan avisos de IndexNow. Si hay alguno, CítameIA
 * se pausa para no enviar cada URL dos veces (salvo que la persona lo
 * fuerce). Solo se reportan los que tienen IndexNow activo de verdad
 * cuando eso se puede saber (Rank Math, SEOPress); Yoast SEO Premium lo
 * activa siempre, sin opción para apagarlo.
 */
function citameia_indexnow_detectar_conflictos() {
    $nombres = array();
    if ( defined( 'WPSEO_PREMIUM_VERSION' ) || defined( 'WPSEO_PREMIUM_FILE' ) ) {
        $nombres[] = 'Yoast SEO Premium';
    }
    if ( class_exists( '\\RankMath\\Helper' ) && is_callable( array('\\RankMath\\Helper', 'is_module_active') ) ) {
        if ( \RankMath\Helper::is_module_active( 'instant-indexing' ) ) {
            $nombres[] = 'Rank Math (Instant Indexing)';
        }
    }
    if ( defined( 'SEOPRESS_VERSION' ) ) {
        $seopress = get_option( 'seopress_instant_indexing_option_name' );
        if ( is_array( $seopress ) && !empty( $seopress['seopress_instant_indexing_automate_submission'] ) ) {
            $nombres[] = 'SEOPress';
        }
    }
    $activos = (array) get_option( 'active_plugins', array() );
    if ( is_multisite() ) {
        $activos = array_merge( $activos, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
    }
    $conocidos = array(
        'aioseo-index-now' => 'All in One SEO (IndexNow)',
        'indexnow'         => 'IndexNow (Microsoft Bing)',
    );
    foreach ( $activos as $ruta_plugin ) {
        $carpeta = strtolower( strtok( (string) $ruta_plugin, '/' ) );
        if ( 'citameia' === $carpeta ) {
            continue;
        }
        if ( false !== strpos( $carpeta, 'indexnow' ) || false !== strpos( $carpeta, 'index-now' ) ) {
            $nombres[] = ( isset( $conocidos[$carpeta] ) ? $conocidos[$carpeta] : $carpeta );
        }
    }
    return array_values( array_unique( $nombres ) );
}

/**
 * Motivo por el que no se puede enviar ahora mismo, o '' si sí se puede.
 * Separado en códigos para que la pantalla explique cada caso.
 */
function citameia_indexnow_motivo_bloqueo() {
    $config = citameia_indexnow_get_config();
    if ( !$config['activo'] || empty( $config['llave'] ) ) {
        return 'inactivo';
    }
    if ( '0' === (string) get_option( 'blog_public' ) ) {
        return 'sitio_privado';
    }
    if ( !$config['forzar'] && !empty( citameia_indexnow_detectar_conflictos() ) ) {
        return 'conflicto';
    }
    if ( (int) $config['pausa_hasta'] > time() ) {
        return 'pausa';
    }
    return '';
}

/**
 * URL que se debe avisar para un post, o '' si no aplica: tipos no
 * públicos, protegidos con contraseña, marcados como noindex en Yoast o
 * Rank Math, o páginas de utilidad (carrito, checkout, wishlist...) que
 * no le sirven a un buscador.
 */
function citameia_indexnow_url_de_post(  $post  ) {
    $post = get_post( $post );
    if ( !$post || 'publish' !== $post->post_status ) {
        return '';
    }
    if ( 'attachment' === $post->post_type || !is_post_type_viewable( $post->post_type ) ) {
        return '';
    }
    if ( !empty( $post->post_password ) ) {
        return '';
    }
    if ( '1' === (string) get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true ) ) {
        return '';
    }
    $rank_math_robots = get_post_meta( $post->ID, 'rank_math_robots', true );
    if ( is_array( $rank_math_robots ) && in_array( 'noindex', $rank_math_robots, true ) ) {
        return '';
    }
    if ( function_exists( 'citameia_slugs_paginas_de_utilidad' ) && 'page' === $post->post_type && in_array( $post->post_name, citameia_slugs_paginas_de_utilidad(), true ) ) {
        return '';
    }
    $url = get_permalink( $post );
    if ( !$url || wp_parse_url( $url, PHP_URL_HOST ) !== citameia_indexnow_host() ) {
        return '';
    }
    return $url;
}

add_action(
    'transition_post_status',
    'citameia_indexnow_on_transition',
    20,
    3
);
function citameia_indexnow_on_transition(  $new_status, $old_status, $post  ) {
    if ( 'publish' !== $new_status ) {
        return;
    }
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
        return;
    }
    // En pausa (tras un 429) sí se encola: la cola espera sola a que
    // termine la pausa, y así no se pierde la página publicada mientras.
    $motivo = citameia_indexnow_motivo_bloqueo();
    if ( '' !== $motivo && 'pausa' !== $motivo ) {
        return;
    }
    $url = citameia_indexnow_url_de_post( $post );
    if ( '' !== $url ) {
        citameia_indexnow_encolar( array($url) );
    }
}

function citameia_indexnow_encolar(  $urls, $retraso = 60  ) {
    $cola = get_option( CITAMEIA_INDEXNOW_COLA_OPTION, array() );
    if ( !is_array( $cola ) ) {
        $cola = array();
    }
    foreach ( $urls as $url ) {
        $cola[$url] = time();
        // La URL como clave evita duplicados en la cola.
    }
    if ( count( $cola ) > CITAMEIA_INDEXNOW_MAX_URLS ) {
        $cola = array_slice(
            $cola,
            -CITAMEIA_INDEXNOW_MAX_URLS,
            null,
            true
        );
    }
    update_option( CITAMEIA_INDEXNOW_COLA_OPTION, $cola, false );
    if ( !wp_next_scheduled( 'citameia_indexnow_procesar' ) ) {
        wp_schedule_single_event( time() + max( 30, (int) $retraso ), 'citameia_indexnow_procesar' );
    }
}

/**
 * URLs avisadas con éxito hace menos de $segundos, para no reenviar la
 * misma página cuando se guarda varias veces seguidas.
 */
function citameia_indexnow_urls_recientes(  $segundos  ) {
    $recientes = array();
    foreach ( citameia_indexnow_get_historial() as $entrada ) {
        if ( !empty( $entrada['url'] ) && citameia_indexnow_codigo_exitoso( $entrada['codigo'] ) && time() - (int) $entrada['fecha'] < $segundos ) {
            $recientes[] = $entrada['url'];
        }
    }
    return $recientes;
}

add_action( 'citameia_indexnow_procesar', 'citameia_indexnow_procesar_cola' );
function citameia_indexnow_procesar_cola() {
    $cola = get_option( CITAMEIA_INDEXNOW_COLA_OPTION, array() );
    if ( empty( $cola ) || !is_array( $cola ) ) {
        return;
    }
    $motivo = citameia_indexnow_motivo_bloqueo();
    if ( 'pausa' === $motivo ) {
        $config = citameia_indexnow_get_config();
        wp_schedule_single_event( (int) $config['pausa_hasta'] + 60, 'citameia_indexnow_procesar' );
        return;
    }
    if ( '' !== $motivo ) {
        // Se apagó la función, hay conflicto o el sitio es privado: la cola
        // ya no aplica.
        delete_option( CITAMEIA_INDEXNOW_COLA_OPTION );
        return;
    }
    delete_option( CITAMEIA_INDEXNOW_COLA_OPTION );
    $urls = array_values( array_diff( array_keys( $cola ), citameia_indexnow_urls_recientes( 10 * MINUTE_IN_SECONDS ) ) );
    if ( empty( $urls ) ) {
        return;
    }
    $resultado = citameia_indexnow_enviar( $urls, 'auto' );
    $config = citameia_indexnow_get_config();
    if ( 429 === $resultado['codigo'] ) {
        citameia_indexnow_encolar( $urls, (int) $config['pausa_hasta'] - time() + 60 );
    } elseif ( 0 === $resultado['codigo'] && (int) $config['reintentos'] < 3 ) {
        // Error de red: se reintenta hasta 3 veces, cada 15 minutos.
        $config['reintentos']++;
        citameia_indexnow_save_config( $config );
        citameia_indexnow_encolar( $urls, 15 * MINUTE_IN_SECONDS );
    }
}

function citameia_indexnow_codigo_exitoso(  $codigo  ) {
    return in_array( (int) $codigo, array(200, 202), true );
}

/**
 * Envía un lote de URLs y lo registra en el historial. $origen es
 * 'auto' (al publicar), 'prueba' (botón de prueba) o 'sitio' (Pro).
 */
function citameia_indexnow_enviar(  $urls, $origen = 'auto'  ) {
    $config = citameia_indexnow_get_config();
    $urls = array_slice( array_values( array_unique( $urls ) ), 0, CITAMEIA_INDEXNOW_MAX_URLS );
    $respuesta = wp_remote_post( CITAMEIA_INDEXNOW_ENDPOINT, array(
        'timeout' => 15,
        'headers' => array(
            'Content-Type' => 'application/json; charset=utf-8',
        ),
        'body'    => wp_json_encode( array(
            'host'        => citameia_indexnow_host(),
            'key'         => $config['llave'],
            'keyLocation' => citameia_indexnow_url_llave( $config['llave'] ),
            'urlList'     => $urls,
        ) ),
    ) );
    $codigo = ( is_wp_error( $respuesta ) ? 0 : (int) wp_remote_retrieve_response_code( $respuesta ) );
    $config = citameia_indexnow_get_config();
    $config['ultimo_envio'] = time();
    $config['ultimo_codigo'] = $codigo;
    if ( citameia_indexnow_codigo_exitoso( $codigo ) ) {
        $config['total_enviadas'] = (int) $config['total_enviadas'] + count( $urls );
        $config['reintentos'] = 0;
        $config['llave_ok'] = true;
        $config['esperando_visita'] = true;
    } elseif ( 403 === $codigo ) {
        $config['llave_ok'] = false;
    } elseif ( 429 === $codigo ) {
        $config['pausa_hasta'] = time() + HOUR_IN_SECONDS;
    }
    citameia_indexnow_save_config( $config );
    citameia_indexnow_registrar( $urls, $codigo, $origen );
    return array(
        'codigo'  => $codigo,
        'mensaje' => citameia_indexnow_describir_codigo( $codigo ),
    );
}

function citameia_indexnow_describir_codigo(  $codigo  ) {
    switch ( (int) $codigo ) {
        case 200:
            return __( 'Aceptado', 'citameia' );
        case 202:
            return __( 'Aceptado (validando la llave)', 'citameia' );
        case 400:
            return __( 'Petición con formato inválido', 'citameia' );
        case 403:
            return __( 'La llave no se pudo validar', 'citameia' );
        case 422:
            return __( 'Las URLs no coinciden con el dominio o la llave', 'citameia' );
        case 429:
            return __( 'Demasiados avisos seguidos; se reintenta en una hora', 'citameia' );
        case 0:
            return __( 'Sin conexión con el servicio', 'citameia' );
        default:
            /* translators: %d: código de respuesta HTTP */
            return sprintf( __( 'Respuesta inesperada (%d)', 'citameia' ), (int) $codigo );
    }
}

function citameia_indexnow_get_historial() {
    $historial = get_option( CITAMEIA_INDEXNOW_HISTORIAL_OPTION, array() );
    return ( is_array( $historial ) ? $historial : array() );
}

/**
 * Historial acotado a las últimas 50 entradas, sin tabla nueva en la
 * base de datos. Lotes chicos se guardan URL por URL (para poder
 * verificar la visita de cada una); un aviso de todo el sitio se guarda
 * como una sola entrada con el total.
 */
function citameia_indexnow_registrar(  $urls, $codigo, $origen  ) {
    $historial = citameia_indexnow_get_historial();
    $ahora = time();
    if ( 'sitio' === $origen || count( $urls ) > 20 ) {
        $historial[] = array(
            'fecha'    => $ahora,
            'url'      => '',
            'cantidad' => count( $urls ),
            'codigo'   => (int) $codigo,
            'origen'   => $origen,
            'visita'   => 0,
        );
    } else {
        foreach ( $urls as $url ) {
            $historial[] = array(
                'fecha'    => $ahora,
                'url'      => $url,
                'cantidad' => 1,
                'codigo'   => (int) $codigo,
                'origen'   => $origen,
                'visita'   => 0,
            );
        }
    }
    $historial = array_slice( $historial, -CITAMEIA_INDEXNOW_HISTORIAL_MAX );
    update_option( CITAMEIA_INDEXNOW_HISTORIAL_OPTION, $historial, false );
}

/**
 * =========================================================
 * ACCIONES DEL ADMIN (Free)
 * =========================================================
 */
function citameia_indexnow_redirect(  $args  ) {
    wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=citameia-indexnow' ) ) );
    exit;
}

add_action( 'admin_post_citameia_indexnow_guardar', 'citameia_indexnow_handle_guardar' );
function citameia_indexnow_handle_guardar() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'No autorizado', 'citameia' ) );
    }
    check_admin_referer( 'citameia_indexnow_guardar' );
    $config = citameia_indexnow_get_config();
    $config['activo'] = !empty( $_POST['citameia_indexnow_activo'] );
    $config['forzar'] = !empty( $_POST['citameia_indexnow_forzar'] );
    $recien_activado = $config['activo'] && empty( $config['llave'] );
    if ( $recien_activado ) {
        $config['llave'] = citameia_indexnow_generar_llave();
        $config['llave_ok'] = null;
    }
    if ( !$config['activo'] ) {
        wp_clear_scheduled_hook( 'citameia_indexnow_procesar' );
        delete_option( CITAMEIA_INDEXNOW_COLA_OPTION );
    }
    citameia_indexnow_save_config( $config );
    if ( $config['activo'] ) {
        citameia_indexnow_verificar_llave();
    }
    citameia_indexnow_redirect( array(
        'guardado' => 1,
    ) );
}

add_action( 'admin_post_citameia_indexnow_verificar', 'citameia_indexnow_handle_verificar' );
function citameia_indexnow_handle_verificar() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'No autorizado', 'citameia' ) );
    }
    check_admin_referer( 'citameia_indexnow_verificar' );
    $ok = citameia_indexnow_verificar_llave();
    citameia_indexnow_redirect( array(
        'llave' => ( $ok ? 'ok' : 'fallo' ),
    ) );
}

add_action( 'admin_post_citameia_indexnow_regenerar', 'citameia_indexnow_handle_regenerar' );
function citameia_indexnow_handle_regenerar() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'No autorizado', 'citameia' ) );
    }
    check_admin_referer( 'citameia_indexnow_regenerar' );
    $config = citameia_indexnow_get_config();
    $config['llave'] = citameia_indexnow_generar_llave();
    $config['llave_ok'] = null;
    citameia_indexnow_save_config( $config );
    $ok = citameia_indexnow_verificar_llave();
    citameia_indexnow_redirect( array(
        'llave' => ( $ok ? 'nueva' : 'fallo' ),
    ) );
}

add_action( 'admin_post_citameia_indexnow_prueba', 'citameia_indexnow_handle_prueba' );
function citameia_indexnow_handle_prueba() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'No autorizado', 'citameia' ) );
    }
    check_admin_referer( 'citameia_indexnow_prueba' );
    if ( '' !== citameia_indexnow_motivo_bloqueo() ) {
        citameia_indexnow_redirect( array(
            'prueba' => 'bloqueado',
        ) );
    }
    $inicio = home_url( '/' );
    if ( in_array( $inicio, citameia_indexnow_urls_recientes( 10 * MINUTE_IN_SECONDS ), true ) ) {
        citameia_indexnow_redirect( array(
            'prueba' => 'reciente',
        ) );
    }
    $resultado = citameia_indexnow_enviar( array($inicio), 'prueba' );
    citameia_indexnow_redirect( array(
        'prueba' => ( citameia_indexnow_codigo_exitoso( $resultado['codigo'] ) ? 'ok' : (string) $resultado['codigo'] ),
    ) );
}

/**
 * =========================================================
 * PANTALLA
 * =========================================================
 */
function citameia_render_indexnow_page() {
    $config = citameia_indexnow_get_config();
    $conflictos = citameia_indexnow_detectar_conflictos();
    $motivo = citameia_indexnow_motivo_bloqueo();
    $sitio_priv = '0' === (string) get_option( 'blog_public' );
    $cola = get_option( CITAMEIA_INDEXNOW_COLA_OPTION, array() );
    $en_cola = ( is_array( $cola ) ? count( $cola ) : 0 );
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- solo lectura de parámetros de aviso tras un redirect; no se procesa ni guarda nada.
    $aviso_guardado = isset( $_GET['guardado'] );
    $aviso_llave = ( isset( $_GET['llave'] ) ? sanitize_key( wp_unslash( $_GET['llave'] ) ) : '' );
    $aviso_prueba = ( isset( $_GET['prueba'] ) ? sanitize_key( wp_unslash( $_GET['prueba'] ) ) : '' );
    $aviso_sitio = ( isset( $_GET['sitio'] ) ? sanitize_key( wp_unslash( $_GET['sitio'] ) ) : '' );
    $aviso_cantidad = ( isset( $_GET['cantidad'] ) ? absint( $_GET['cantidad'] ) : 0 );
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    ?>
	<div class="wrap geo-radar-wrap">
		<?php 
    citameia_render_admin_header( 'citameia-indexnow' );
    ?>
		<p class="citameia-page-intro"><?php 
    esc_html_e( 'Los buscadores pasan a revisar tu sitio cuando les toca, a veces días o semanas después de que publicas algo. IndexNow les avisa en el momento. Importa para la IA porque ChatGPT, cuando busca en internet, se apoya en buena parte en el índice de Bing: si Bing se entera antes de tu página nueva, la IA también puede encontrarla antes.', 'citameia' );
    ?></p>

		<?php 
    if ( $aviso_guardado ) {
        ?>
			<div class="notice notice-success" style="padding:12px 14px;"><p style="margin:0;"><?php 
        esc_html_e( 'Configuración guardada.', 'citameia' );
        ?></p></div>
		<?php 
    }
    ?>
		<?php 
    if ( 'ok' === $aviso_llave || 'nueva' === $aviso_llave ) {
        ?>
			<div class="notice notice-success" style="padding:12px 14px;"><p style="margin:0;"><?php 
        echo ( 'nueva' === $aviso_llave ? esc_html__( 'Llave nueva generada y verificada.', 'citameia' ) : esc_html__( 'La llave responde correctamente.', 'citameia' ) );
        ?></p></div>
		<?php 
    } elseif ( 'fallo' === $aviso_llave ) {
        ?>
			<div class="notice notice-error" style="padding:12px 14px;"><p style="margin:0;"><?php 
        esc_html_e( 'La llave no respondió desde afuera. Revisa la sección "Llave" más abajo.', 'citameia' );
        ?></p></div>
		<?php 
    }
    ?>
		<?php 
    if ( 'ok' === $aviso_prueba ) {
        ?>
			<div class="notice notice-success" style="padding:12px 14px;"><p style="margin:0;"><?php 
        esc_html_e( 'Aviso de prueba enviado: IndexNow aceptó tu página de inicio.', 'citameia' );
        ?></p></div>
		<?php 
    } elseif ( 'reciente' === $aviso_prueba ) {
        ?>
			<div class="notice notice-info" style="padding:12px 14px;"><p style="margin:0;"><?php 
        esc_html_e( 'Ya avisaste de tu página de inicio hace menos de 10 minutos. Espera un poco antes de repetirlo.', 'citameia' );
        ?></p></div>
		<?php 
    } elseif ( '' !== $aviso_prueba ) {
        ?>
			<div class="notice notice-error" style="padding:12px 14px;"><p style="margin:0;"><?php 
        if ( 'bloqueado' === $aviso_prueba ) {
            esc_html_e( 'No se envió el aviso: revisa los mensajes de esta pantalla.', 'citameia' );
        } else {
            /* translators: %s: descripción del error devuelto por IndexNow */
            printf( esc_html__( 'El aviso de prueba no se aceptó: %s.', 'citameia' ), esc_html( citameia_indexnow_describir_codigo( (int) $aviso_prueba ) ) );
        }
        ?></p></div>
		<?php 
    }
    ?>
		<?php 
    if ( 'ok' === $aviso_sitio ) {
        ?>
			<div class="notice notice-success" style="padding:12px 14px;"><p style="margin:0;"><?php 
        /* translators: %s: número de URLs avisadas */
        printf( esc_html__( 'Listo: se avisó de %s URLs de tu sitio.', 'citameia' ), esc_html( number_format_i18n( $aviso_cantidad ) ) );
        ?></p></div>
		<?php 
    } elseif ( 'reciente' === $aviso_sitio ) {
        ?>
			<div class="notice notice-info" style="padding:12px 14px;"><p style="margin:0;"><?php 
        esc_html_e( 'Ya avisaste de todo el sitio en las últimas 24 horas.', 'citameia' );
        ?></p></div>
		<?php 
    } elseif ( '' !== $aviso_sitio ) {
        ?>
			<div class="notice notice-error" style="padding:12px 14px;"><p style="margin:0;"><?php 
        if ( 'bloqueado' === $aviso_sitio ) {
            esc_html_e( 'No se envió el aviso: revisa los mensajes de esta pantalla.', 'citameia' );
        } else {
            /* translators: %s: descripción del error devuelto por IndexNow */
            printf( esc_html__( 'El aviso no se aceptó: %s.', 'citameia' ), esc_html( citameia_indexnow_describir_codigo( (int) $aviso_sitio ) ) );
        }
        ?></p></div>
		<?php 
    }
    ?>

		<?php 
    if ( $sitio_priv ) {
        ?>
			<div class="notice notice-warning" style="padding:12px 14px;"><p style="margin:0;"><?php 
        esc_html_e( 'Tu sitio tiene activado "Disuadir a los motores de búsqueda de indexar este sitio" (Ajustes → Lectura). Mientras siga así, CítameIA no manda avisos de IndexNow: sería pedirles que vengan a algo que les estás pidiendo no indexar.', 'citameia' );
        ?></p></div>
		<?php 
    }
    ?>

		<?php 
    if ( !empty( $conflictos ) ) {
        ?>
			<div class="notice notice-warning" style="padding:12px 14px;">
				<p style="margin:0;">
					<?php 
        /* translators: %s: nombres de los plugins que ya usan IndexNow */
        printf( esc_html__( 'Ya hay IndexNow activo en este sitio con: %s.', 'citameia' ), '<strong>' . esc_html( implode( ', ', $conflictos ) ) . '</strong>' );
        ?>
					<?php 
        if ( $config['forzar'] ) {
            ?>
						<?php 
            esc_html_e( 'Elegiste enviar avisos de todas formas, así que cada página se avisará dos veces.', 'citameia' );
            ?>
					<?php 
        } else {
            ?>
						<?php 
            esc_html_e( 'CítameIA pausa sus avisos para no mandar cada página dos veces. Tu sitio ya está avisando; no necesitas hacer nada.', 'citameia' );
            ?>
					<?php 
        }
        ?>
				</p>
			</div>
		<?php 
    }
    ?>

		<div class="citameia-step-card">
			<div class="citameia-step-head"><span class="citameia-step-num">1</span><h2><?php 
    esc_html_e( 'Avisos automáticos', 'citameia' );
    ?></h2></div>
			<form method="post" action="<?php 
    echo esc_url( admin_url( 'admin-post.php' ) );
    ?>">
				<?php 
    wp_nonce_field( 'citameia_indexnow_guardar' );
    ?>
				<input type="hidden" name="action" value="citameia_indexnow_guardar">
				<p>
					<label>
						<input type="checkbox" name="citameia_indexnow_activo" value="1" <?php 
    checked( $config['activo'] );
    ?>>
						<strong><?php 
    esc_html_e( 'Avisar a los buscadores cada vez que publique o actualice una página', 'citameia' );
    ?></strong>
					</label>
				</p>
				<?php 
    if ( !empty( $conflictos ) ) {
        ?>
					<p>
						<label>
							<input type="checkbox" name="citameia_indexnow_forzar" value="1" <?php 
        checked( $config['forzar'] );
        ?>>
							<?php 
        esc_html_e( 'Enviar avisos aunque otro plugin ya lo haga (no recomendado)', 'citameia' );
        ?>
						</label>
					</p>
				<?php 
    } elseif ( $config['forzar'] ) {
        ?>
					<input type="hidden" name="citameia_indexnow_forzar" value="1">
				<?php 
    }
    ?>
				<p class="description"><?php 
    esc_html_e( 'Solo se avisa de contenido público: entradas, páginas y productos publicados. Se excluyen borradores, contenido privado o con contraseña, páginas marcadas como noindex en Yoast o Rank Math, y páginas de utilidad como carrito o checkout.', 'citameia' );
    ?></p>
				<p class="description"><?php 
    esc_html_e( 'Qué se envía: solo la dirección (URL) de cada página, junto con tu dominio y la llave de abajo, al servicio api.indexnow.org, que la comparte con Bing, Yandex, Naver, Seznam y Yep. No se envía ningún dato de tus visitantes ni de tus clientes. Google no participa en IndexNow.', 'citameia' );
    ?> <a href="https://www.indexnow.org/terms" target="_blank" rel="noopener"><?php 
    esc_html_e( 'Términos de IndexNow', 'citameia' );
    ?></a></p>
				<p><button type="submit" class="button button-primary"><?php 
    esc_html_e( 'Guardar', 'citameia' );
    ?></button></p>
			</form>
		</div>

		<?php 
    if ( !empty( $config['llave'] ) ) {
        ?>
			<div class="citameia-step-card">
				<div class="citameia-step-head"><span class="citameia-step-num">2</span><h2><?php 
        esc_html_e( 'Estado', 'citameia' );
        ?></h2></div>
				<div class="geo-radar-kpi-grid">
					<div class="geo-radar-kpi-card">
						<?php 
        if ( true === $config['llave_ok'] ) {
            ?>
							<div class="geo-radar-kpi-num" style="color:#1E7A4C;font-size:20px;">✓ <?php 
            esc_html_e( 'Verificada', 'citameia' );
            ?></div>
						<?php 
        } elseif ( false === $config['llave_ok'] ) {
            ?>
							<div class="geo-radar-kpi-num" style="color:#B3261E;font-size:20px;">✕ <?php 
            esc_html_e( 'No responde', 'citameia' );
            ?></div>
						<?php 
        } else {
            ?>
							<div class="geo-radar-kpi-num" style="font-size:20px;"><?php 
            esc_html_e( 'Sin revisar', 'citameia' );
            ?></div>
						<?php 
        }
        ?>
						<div class="geo-radar-kpi-label"><?php 
        esc_html_e( 'Llave', 'citameia' );
        ?></div>
					</div>
					<div class="geo-radar-kpi-card">
						<div class="geo-radar-kpi-num"><?php 
        echo esc_html( number_format_i18n( (int) $config['total_enviadas'] ) );
        ?></div>
						<div class="geo-radar-kpi-label"><?php 
        esc_html_e( 'Páginas avisadas en total', 'citameia' );
        ?></div>
					</div>
					<div class="geo-radar-kpi-card">
						<div class="geo-radar-kpi-num" style="font-size:20px;">
							<?php 
        if ( empty( $config['ultimo_envio'] ) ) {
            esc_html_e( 'Aún no', 'citameia' );
        } else {
            /* translators: %s: tiempo transcurrido, ej. "2 horas" */
            printf( esc_html__( 'Hace %s', 'citameia' ), esc_html( human_time_diff( (int) $config['ultimo_envio'], time() ) ) );
        }
        ?>
						</div>
						<div class="geo-radar-kpi-label">
							<?php 
        if ( empty( $config['ultimo_envio'] ) ) {
            esc_html_e( 'Último aviso', 'citameia' );
        } else {
            /* translators: %s: resultado del último aviso, ej. "Aceptado" */
            printf( esc_html__( 'Último aviso: %s', 'citameia' ), esc_html( citameia_indexnow_describir_codigo( $config['ultimo_codigo'] ) ) );
        }
        ?>
						</div>
					</div>
				</div>

				<?php 
        if ( 'pausa' === $motivo ) {
            ?>
					<p class="description" style="color:#8A6529;">
						<?php 
            /* translators: %s: tiempo que falta para reanudar los avisos */
            printf( esc_html__( 'IndexNow pidió bajar el ritmo. Los avisos pendientes se reanudan solos en %s.', 'citameia' ), esc_html( human_time_diff( time(), (int) $config['pausa_hasta'] ) ) );
            ?>
					</p>
				<?php 
        }
        ?>
				<?php 
        if ( $en_cola > 0 ) {
            ?>
					<p class="description">
						<?php 
            /* translators: %s: número de páginas en espera de ser avisadas */
            printf( esc_html__( '%s página(s) en espera de avisarse. Se mandan en segundo plano, normalmente en un par de minutos.', 'citameia' ), esc_html( number_format_i18n( $en_cola ) ) );
            ?>
					</p>
				<?php 
        }
        ?>

				<p class="description" style="margin-top:14px;">
					<?php 
        esc_html_e( 'Tu llave:', 'citameia' );
        ?>
					<a href="<?php 
        echo esc_url( citameia_indexnow_url_llave( $config['llave'] ) );
        ?>" target="_blank" rel="noopener"><code><?php 
        echo esc_html( citameia_indexnow_url_llave( $config['llave'] ) );
        ?></code></a>
				</p>
				<?php 
        if ( false === $config['llave_ok'] ) {
            ?>
					<div class="notice notice-error inline" style="padding:12px 14px;">
						<p style="margin:0;"><?php 
            esc_html_e( 'Los buscadores necesitan poder abrir ese enlace y ver la llave. Si no responde, lo más común es un plugin de caché o de seguridad bloqueando archivos .txt, o una regla del hosting. Ábrelo en una ventana privada: si ves una página de error en vez de la llave, purga la caché y vuelve a revisar.', 'citameia' );
            ?></p>
					</div>
				<?php 
        }
        ?>

				<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;">
					<form method="post" action="<?php 
        echo esc_url( admin_url( 'admin-post.php' ) );
        ?>">
						<?php 
        wp_nonce_field( 'citameia_indexnow_verificar' );
        ?>
						<input type="hidden" name="action" value="citameia_indexnow_verificar">
						<button type="submit" class="button button-secondary"><?php 
        esc_html_e( 'Volver a revisar la llave', 'citameia' );
        ?></button>
					</form>
					<?php 
        if ( $config['activo'] ) {
            ?>
						<form method="post" action="<?php 
            echo esc_url( admin_url( 'admin-post.php' ) );
            ?>">
							<?php 
            wp_nonce_field( 'citameia_indexnow_prueba' );
            ?>
							<input type="hidden" name="action" value="citameia_indexnow_prueba">
							<button type="submit" class="button button-secondary" <?php 
            disabled( '' !== $motivo );
            ?>><?php 
            esc_html_e( 'Enviar aviso de prueba (página de inicio)', 'citameia' );
            ?></button>
						</form>
					<?php 
        }
        ?>
					<form method="post" action="<?php 
        echo esc_url( admin_url( 'admin-post.php' ) );
        ?>" onsubmit="return confirm('<?php 
        echo esc_js( __( '¿Generar una llave nueva? La anterior deja de funcionar.', 'citameia' ) );
        ?>');">
						<?php 
        wp_nonce_field( 'citameia_indexnow_regenerar' );
        ?>
						<input type="hidden" name="action" value="citameia_indexnow_regenerar">
						<button type="submit" class="button-link" style="margin-top:4px;"><?php 
        esc_html_e( 'Generar llave nueva', 'citameia' );
        ?></button>
					</form>
				</div>
			</div>

			<?php 
        if ( citameia_is_pro() ) {
            ?>
				<?php 
            // This IF block is stripped entirely from the free version by Freemius.
            ?>
				<?php 
            ?>
			<?php 
        } else {
            ?>
				<?php 
            citameia_render_pro_lock_inline( __( 'Historial con verificación', 'citameia' ), __( 'Ve cada aviso enviado y cuánto tardó Bingbot en llegar a esa página después, además de avisar de todo tu sitio de una sola vez.', 'citameia' ) );
            ?>
			<?php 
        }
        ?>
		<?php 
    }
    ?>

		<div class="citameia-step-card">
			<div class="citameia-step-head"><span class="citameia-step-num">?</span><h2><?php 
    esc_html_e( 'Lo que IndexNow sí y no hace', 'citameia' );
    ?></h2></div>
			<p><?php 
    esc_html_e( 'Sí: acorta el tiempo entre que publicas algo y que Bing (y con él, la búsqueda de ChatGPT y Copilot) lo lee.', 'citameia' );
    ?></p>
			<p><?php 
    esc_html_e( 'No: Google no participa en IndexNow, así que para Google no cambia nada; ahí sigue contando tu sitemap. Y avisar no garantiza que una IA te cite: solo hace que te lean antes. Que te recomienden depende de tu contenido, que es lo que cubre el resto de CítameIA.', 'citameia' );
    ?></p>
		</div>
	</div>
	<?php 
}
