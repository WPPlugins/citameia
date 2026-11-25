<?php
/**
 * =========================================================
 * CHARSET DE LOS ARCHIVOS DE TEXTO
 * =========================================================
 *
 * El llms.txt y el llms-full.txt se escriben como archivos físicos en la
 * raíz del sitio, así que quien los sirve es el servidor web, no WordPress.
 * Apache entrega los .txt como "text/plain" a secas, sin declarar charset.
 * Cuando no hay charset en la cabecera, el cliente tiene que adivinarlo, y
 * la regla histórica para text/* es asumir ISO-8859-1: los acentos se
 * parten en dos caracteres y el archivo llega roto.
 *
 * Esto no es cosmético. Librerías muy usadas para descargar páginas
 * (requests de Python, entre otras) aplican esa regla al pie de la letra,
 * de modo que el archivo cuyo único propósito es que un modelo lo lea
 * limpio puede estar llegándole con la acentuación destrozada.
 *
 * La versión dinámica (la que sirve el rewrite cuando no se pudo escribir
 * el archivo) nunca tuvo el problema: ahí la cabecera la manda PHP y lleva
 * charset. El problema aparece justo cuando el archivo sí se generó.
 *
 * Lo que hace este módulo: añadir al .htaccess un bloque propio, marcado y
 * reversible, que declara el charset de esos dos archivos. Se escribe con
 * insert_with_markers(), la misma función con la que el propio WordPress
 * mantiene sus reglas de enlaces permanentes, de modo que respeta todo lo
 * demás que haya en el archivo y se puede quitar sin tocar nada ajeno.
 *
 * Dónde no se mete:
 *
 * - En servidores que no leen .htaccess (nginx), no intenta escribir nada:
 *   enseña el fragmento equivalente para que lo pegue quien administre el
 *   servidor. Escribir un .htaccess ahí no haría daño, pero tampoco nada,
 *   y dejaría un archivo huérfano en la raíz.
 * - Si el archivo no se deja escribir por permisos, tampoco insiste:
 *   muestra el fragmento para pegarlo a mano.
 *
 * Las dos directivas van cada una dentro de su <IfModule>. Si el módulo no
 * está cargado, Apache ignora el bloque en lugar de responder un error 500.
 * Se ponen las dos a propósito: ForceType funciona con mod_mime, que está
 * en cualquier instalación, y Header gana incluso cuando el servidor trae
 * un AddDefaultCharset puesto más arriba.
 *
 * @package CitameIA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Marca del bloque dentro del .htaccess. */
define( 'CITAMEIA_CHARSET_MARCA', 'CitameIA charset' );

/**
 * Qué servidor web tenemos debajo.
 *
 * Se apoya en las variables que el propio WordPress calcula en
 * wp-includes/vars.php en cada carga, en vez de volver a interpretar
 * SERVER_SOFTWARE por nuestra cuenta.
 *
 * @return string 'apache', 'nginx', 'iis' u 'otro'.
 */
function citameia_charset_servidor() {
	// LiteSpeed se anuncia aparte pero lee .htaccess igual que Apache.
	if ( ! empty( $GLOBALS['is_apache'] ) || ! empty( $GLOBALS['is_litespeed'] ) ) {
		return 'apache';
	}
	if ( ! empty( $GLOBALS['is_nginx'] ) ) {
		return 'nginx';
	}
	if ( ! empty( $GLOBALS['is_IIS'] ) || ! empty( $GLOBALS['is_iis7'] ) ) {
		return 'iis';
	}
	return 'otro';
}

/**
 * Ruta del .htaccess de la raíz.
 *
 * @return string
 */
function citameia_charset_ruta() {
	return trailingslashit( ABSPATH ) . '.htaccess';
}

/**
 * Las líneas del bloque, sin las marcas de inicio y fin: ésas las pone
 * insert_with_markers().
 *
 * @return array
 */
function citameia_charset_reglas() {
	$reglas = array(
		'<IfModule mod_mime.c>',
		'<FilesMatch "^llms(-full)?\.txt$">',
		'ForceType "text/plain; charset=UTF-8"',
		'</FilesMatch>',
		'</IfModule>',
		'<IfModule mod_headers.c>',
		'<FilesMatch "^llms(-full)?\.txt$">',
		'Header set Content-Type "text/plain; charset=UTF-8"',
		'</FilesMatch>',
		'</IfModule>',
	);

	/**
	 * Permite cambiar las reglas del charset.
	 *
	 * Pensado para hostings con configuraciones poco comunes, donde quizá
	 * haga falta otra directiva. Devolver un arreglo vacío desactiva la
	 * escritura por completo.
	 *
	 * @param array $reglas Líneas del bloque.
	 */
	return apply_filters( 'citameia_charset_reglas', $reglas );
}

/**
 * El bloque entero como texto, con sus marcas, para enseñárselo a quien
 * tenga que pegarlo a mano.
 *
 * @return string
 */
function citameia_charset_fragmento_apache() {
	$reglas = citameia_charset_reglas();
	if ( empty( $reglas ) ) {
		return '';
	}
	return '# BEGIN ' . CITAMEIA_CHARSET_MARCA . "\n"
		. implode( "\n", $reglas ) . "\n"
		. '# END ' . CITAMEIA_CHARSET_MARCA;
}

/**
 * El equivalente para nginx, que no lee .htaccess y hay que tocarlo en la
 * configuración del servidor.
 *
 * Basta con "charset utf-8" porque text/plain ya viene en la lista por
 * defecto de charset_types.
 *
 * @return string
 */
function citameia_charset_fragmento_nginx() {
	return "location ~ ^/llms(-full)?\.txt$ {\n    charset utf-8;\n}";
}

/**
 * El contenido del .htaccess, o cadena vacía si no se puede leer.
 *
 * @return string
 */
function citameia_charset_leer() {
	$ruta = citameia_charset_ruta();
	if ( ! file_exists( $ruta ) || ! is_readable( $ruta ) ) {
		return '';
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lectura de un archivo local propio para comprobar si ya está nuestro bloque; WP_Filesystem exigiría credenciales de FTP en una comprobación que corre al dibujar la pantalla.
	$contenido = @file_get_contents( $ruta );
	return false === $contenido ? '' : $contenido;
}

/**
 * ¿Está ya nuestro bloque, y sirve de algo?
 *
 * No basta con que estén las marcas. insert_with_markers() de WordPress,
 * cuando se le pasa un arreglo vacío, deja las marcas puestas y solo
 * borra las directivas de en medio. Un bloque así no declara ningún
 * charset, y darlo por bueno dejaría al sitio con los acentos rotos y sin
 * forma de arreglarlo desde el panel. Por eso se exige que dentro haya al
 * menos una línea que no sea comentario ni esté en blanco.
 *
 * @return bool
 */
function citameia_charset_ya_puesto() {
	$contenido = citameia_charset_leer();
	if ( '' === $contenido ) {
		return false;
	}

	$inicio = '# BEGIN ' . CITAMEIA_CHARSET_MARCA;
	$fin    = '# END ' . CITAMEIA_CHARSET_MARCA;
	$desde  = strpos( $contenido, $inicio );
	if ( false === $desde ) {
		return false;
	}
	$hasta = strpos( $contenido, $fin, $desde );
	if ( false === $hasta ) {
		return false;
	}

	$dentro = substr( $contenido, $desde + strlen( $inicio ), $hasta - $desde - strlen( $inicio ) );
	foreach ( preg_split( "/\r\n|\n|\r/", $dentro ) as $linea ) {
		$linea = trim( $linea );
		if ( '' !== $linea && '#' !== substr( $linea, 0, 1 ) ) {
			return true;
		}
	}
	return false;
}

/**
 * ¿Podemos escribir el .htaccess?
 *
 * Si el archivo existe tiene que ser escribible; si no existe, lo que
 * importa es que lo sea la carpeta, porque habría que crearlo.
 *
 * @return bool
 */
function citameia_charset_se_puede_escribir() {
	$ruta = citameia_charset_ruta();
	return file_exists( $ruta ) ? is_writable( $ruta ) : is_writable( ABSPATH );
}

/**
 * Pone el bloque en el .htaccess si hace falta y se puede.
 *
 * Es idempotente: insert_with_markers() reemplaza el bloque si ya estaba,
 * así que llamarla de más no duplica nada.
 *
 * @return string 'puesto', 'ya-estaba', 'sin-permisos', 'no-aplica' o 'desactivado'.
 */
function citameia_charset_asegurar() {
	if ( 'apache' !== citameia_charset_servidor() ) {
		return 'no-aplica';
	}

	$reglas = citameia_charset_reglas();
	if ( empty( $reglas ) ) {
		return 'desactivado';
	}

	if ( citameia_charset_ya_puesto() ) {
		return 'ya-estaba';
	}

	if ( ! citameia_charset_se_puede_escribir() ) {
		return 'sin-permisos';
	}

	if ( ! function_exists( 'insert_with_markers' ) ) {
		require_once ABSPATH . 'wp-admin/includes/misc.php';
	}

	$ok = insert_with_markers( citameia_charset_ruta(), CITAMEIA_CHARSET_MARCA, $reglas );

	return $ok ? 'puesto' : 'sin-permisos';
}

/**
 * Quita el bloque. Se llama al desactivar el plugin: si alguien lo apaga,
 * no tiene por qué quedarse con reglas nuestras en su servidor.
 *
 * @return void
 */
function citameia_charset_quitar() {
	$contenido = citameia_charset_leer();
	if ( '' === $contenido || ! citameia_charset_se_puede_escribir() ) {
		return;
	}

	$inicio = '# BEGIN ' . CITAMEIA_CHARSET_MARCA;
	$fin    = '# END ' . CITAMEIA_CHARSET_MARCA;

	if ( false === strpos( $contenido, $inicio ) ) {
		return;
	}

	// Se borra a mano, línea por línea, en vez de con insert_with_markers()
	// y un arreglo vacío: esa función deja las marcas puestas y solo quita
	// las directivas, así que el usuario se quedaría con un bloque huérfano
	// nuestro en su archivo después de desactivar el plugin.
	$salida = array();
	$dentro = false;
	foreach ( preg_split( "/\r\n|\n|\r/", $contenido ) as $linea ) {
		$limpia = trim( $linea );
		if ( ! $dentro && 0 === strpos( $limpia, $inicio ) ) {
			$dentro = true;
			continue;
		}
		if ( $dentro ) {
			if ( 0 === strpos( $limpia, $fin ) ) {
				$dentro = false;
			}
			continue;
		}
		$salida[] = $linea;
	}

	// Donde estaba el bloque queda un hueco; se deja una sola línea en
	// blanco para no ir acumulando espacio en cada ciclo de activar y
	// desactivar.
	$texto = implode( "\n", $salida );
	$texto = preg_replace( "/\n{3,}/", "\n\n", $texto );
	$texto = rtrim( $texto ) . "\n";

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- se reescribe el .htaccess de la raíz para retirar nuestro propio bloque al desactivar; WP_Filesystem pediría credenciales de FTP en un hook de desactivación, donde no hay nadie a quien pedírselas.
	@file_put_contents( citameia_charset_ruta(), $texto );
}

/**
 * ¿Hay algún archivo físico servido por el servidor web?
 *
 * Mientras no exista ninguno no hay nada que arreglar: la versión dinámica
 * ya manda el charset por su cuenta.
 *
 * @return bool
 */
function citameia_charset_hay_archivos() {
	$raiz = trailingslashit( ABSPATH );
	return file_exists( $raiz . 'llms.txt' ) || file_exists( $raiz . 'llms-full.txt' );
}

/**
 * Aviso para la pantalla de llms.txt.
 *
 * Solo habla cuando hay algo que hacer. Si el bloque quedó puesto, el
 * usuario no tiene por qué enterarse de que existe.
 *
 * @return void
 */
function citameia_charset_render_aviso() {
	if ( ! citameia_charset_hay_archivos() ) {
		return;
	}

	$servidor = citameia_charset_servidor();

	if ( 'apache' === $servidor ) {
		if ( citameia_charset_ya_puesto() ) {
			return;
		}
		$fragmento = citameia_charset_fragmento_apache();
		$donde     = __( 'al final de tu archivo .htaccess, después de la línea «# END WordPress»', 'citameia' );
	} elseif ( 'nginx' === $servidor ) {
		$fragmento = citameia_charset_fragmento_nginx();
		$donde     = __( 'en la configuración de tu servidor nginx, dentro del bloque de este sitio', 'citameia' );
	} else {
		return;
	}

	if ( '' === $fragmento ) {
		return;
	}
	?>
	<div class="notice notice-warning inline" style="margin:12px 0;">
		<p style="margin:8px 0;">
			<strong><?php esc_html_e( 'Falta declarar la codificación del archivo.', 'citameia' ); ?></strong>
			<?php esc_html_e( 'Tu servidor entrega los archivos .txt sin decir que están en UTF-8, y quien los lee acaba viendo los acentos rotos. El contenido está bien; lo que falta es que el servidor lo declare. Pega esto', 'citameia' ); ?>
			<?php echo esc_html( $donde ); ?>:
		</p>
		<pre style="background:#f6f7f7;padding:12px;overflow:auto;margin:8px 0;"><?php echo esc_html( $fragmento ); ?></pre>
	</div>
	<?php
}
