<?php
/**
 * =========================================================
 * LISTO PARA AGENTES — PANTALLAS
 * =========================================================
 * Las tres vistas de la función viven aquí para que el archivo del
 * motor de reglas se quede solo con lógica:
 *  1. El resultado: calificación y las ocho revisiones.
 *  2. El detalle de una revisión: dónde está cada hallazgo.
 *  3. La revisión asistida de botones: la única pantalla donde el
 *     plugin propone y la persona aprueba.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Colores del estado de cada revisión. Texto oscuro sobre fondo claro
 * para que el contraste aguante, y el estado nunca se comunica solo con
 * color: siempre lleva su palabra al lado.
 */
function citameia_agentes_estilo_estado( $estado ) {
	$mapa = array(
		'falla' => array( __( 'Falla', 'citameia' ), '#A3271B', '#FDECEA' ),
		'aviso' => array( __( 'Aviso', 'citameia' ), '#8A5A00', '#FDF4E3' ),
		'bien'  => array( __( 'Bien', 'citameia' ), '#146B4F', '#E7F5EF' ),
	);
	return isset( $mapa[ $estado ] ) ? $mapa[ $estado ] : $mapa['bien'];
}

/**
 * Una revisión que vale 8 puntos o más y encontró algo es falla; menos
 * de 8, aviso; sin hallazgos, bien.
 */
function citameia_agentes_estado_regla( $regla, $hallazgos ) {
	if ( empty( $hallazgos ) ) {
		return 'bien';
	}
	return ( (int) $regla['puntos'] >= 8 ) ? 'falla' : 'aviso';
}

function citameia_agentes_url_revision( $id ) {
	return admin_url( 'admin.php?page=citameia-agentes&revision=' . rawurlencode( $id ) );
}

/**
 * Enrutador de la pantalla. Todo cuelga del mismo slug para no sumar
 * entradas al menú por cada vista.
 */
function citameia_render_agentes_page() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- solo se lee qué vista mostrar; no se procesa ni se guarda nada.
	$revision = isset( $_GET['revision'] ) ? sanitize_key( wp_unslash( $_GET['revision'] ) ) : '';
	$revisar  = isset( $_GET['revisar'] ) ? sanitize_key( wp_unslash( $_GET['revisar'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	if ( '' !== $revisar ) {
		citameia_agentes_vista_revisar( $revisar );
		return;
	}
	if ( '' !== $revision ) {
		citameia_agentes_vista_detalle( $revision );
		return;
	}
	citameia_agentes_vista_principal();
}

/* =========================================================
 * VISTA 1 — RESULTADO
 * ========================================================= */

function citameia_agentes_vista_principal() {
	$resultado = citameia_agentes_get_resultado();
	$reglas    = citameia_agentes_reglas();
	$es_pro    = citameia_is_pro();
	$ajustes   = citameia_agentes_get_ajustes();

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- avisos tras un redirect propio.
	$aviso_analizado = isset( $_GET['analizado'] );
	$aviso_paginas   = isset( $_GET['paginas'] ) ? absint( $_GET['paginas'] ) : 0;
	$aviso_alt       = isset( $_GET['alt'] ) ? absint( $_GET['alt'] ) : -1;
	$aviso_sinnom    = isset( $_GET['sinnom'] ) ? absint( $_GET['sinnom'] ) : 0;
	$aviso_fuera     = isset( $_GET['fuera'] ) ? absint( $_GET['fuera'] ) : 0;
	$aviso_nombres   = isset( $_GET['nombres'] ) ? absint( $_GET['nombres'] ) : -1;
	$aviso_guardado  = isset( $_GET['guardado'] );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	?>
	<div class="wrap geo-radar-wrap">
		<?php citameia_render_admin_header( 'citameia-agentes' ); ?>

		<p class="citameia-page-intro"><?php esc_html_e( 'Las otras pantallas preparan tu sitio para la IA que lee: buscadores y rastreadores que extraen datos y te citan. Esta lo prepara para la IA que actúa. Agentes como Muse, de Meta, abren tu sitio en un navegador de verdad e intentan completar una tarea: encontrar un precio, llenar un formulario, apartar un producto. No leen tu schema; leen la página como la lee un lector de pantalla. Por eso lo que les estorba es casi lo mismo que le estorba a una persona ciega.', 'citameia' ); ?></p>

		<?php if ( $aviso_analizado ) : ?>
			<div class="notice notice-success inline" style="padding:12px 14px;"><p style="margin:0;"><?php
				/* translators: %d: cuántas páginas se revisaron */
				printf( esc_html__( 'Análisis terminado: %d páginas revisadas.', 'citameia' ), (int) $aviso_paginas );
			?></p></div>
		<?php endif; ?>

		<?php if ( $aviso_alt >= 0 ) : ?>
			<div class="notice inline <?php echo ( $aviso_alt > 0 ) ? 'notice-success' : 'notice-warning'; ?>" style="padding:12px 14px;">
				<p style="margin:0 0 6px;">
					<?php if ( $aviso_alt > 0 ) : ?>
						<strong><?php
							printf(
								/* translators: %d: cuántas imágenes recibieron texto alternativo */
								esc_html( _n( 'Listo: se escribió el texto alternativo de %d imagen.', 'Listo: se escribió el texto alternativo de %d imágenes.', (int) $aviso_alt, 'citameia' ) ),
								(int) $aviso_alt
							);
						?></strong>
						<?php esc_html_e( 'Quedó guardado en tu biblioteca de medios, así que te permanece aunque desinstales el plugin.', 'citameia' ); ?>
					<?php else : ?>
						<strong><?php esc_html_e( 'No se pudo escribir ningún texto alternativo.', 'citameia' ); ?></strong>
					<?php endif; ?>
				</p>

				<?php if ( $aviso_fuera > 0 ) : ?>
					<p style="margin:0 0 6px;"><?php
						printf(
							/* translators: %d: cuántas imágenes no están en la biblioteca */
							esc_html( _n( '%d imagen no está en tu biblioteca de medios: viene de tu tema o de un plugin, y su texto alternativo hay que ponerlo ahí.', '%d imágenes no están en tu biblioteca de medios: vienen de tu tema o de un plugin, y su texto alternativo hay que ponerlo ahí.', (int) $aviso_fuera, 'citameia' ) ),
							(int) $aviso_fuera
						);
					?></p>
				<?php endif; ?>

				<?php if ( $aviso_sinnom > 0 ) : ?>
					<p style="margin:0 0 6px;"><?php
						printf(
							/* translators: %d: cuántas imágenes no tienen de dónde deducir el texto */
							esc_html( _n( 'A %d imagen no pudimos ponerle texto porque no la encontramos usada en ninguna entrada ni producto, y su nombre de archivo no describe nada (solo números, o un IMG_4821). Inventarle un texto sería peor que dejarla sin él.', 'A %d imágenes no pudimos ponerles texto porque no las encontramos usadas en ninguna entrada ni producto, y su nombre de archivo no describe nada (solo números, o un IMG_4821). Inventarles un texto sería peor que dejarlas sin él.', (int) $aviso_sinnom, 'citameia' ) ),
							(int) $aviso_sinnom
						);
					?></p>
					<p style="margin:0;">
						<a href="<?php echo esc_url( admin_url( 'upload.php?mode=list' ) ); ?>"><?php esc_html_e( 'Abrir la biblioteca de medios para escribirlos a mano', 'citameia' ); ?></a>
						<span style="color:#646970;"> — <?php esc_html_e( 'si las asignas como imagen destacada de su producto, la próxima vez las podemos nombrar solas.', 'citameia' ); ?></span>
					</p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( $aviso_nombres >= 0 ) : ?>
			<div class="notice notice-success inline" style="padding:12px 14px;"><p style="margin:0;"><?php
				/* translators: %d: cuántos nombres de botón se aplicaron */
				printf( esc_html__( 'Se aplicaron %d nombres de botón.', 'citameia' ), (int) $aviso_nombres );
			?></p></div>
		<?php endif; ?>

		<?php if ( $aviso_guardado ) : ?>
			<div class="notice notice-success inline" style="padding:12px 14px;"><p style="margin:0;"><?php esc_html_e( 'Ajustes guardados.', 'citameia' ); ?></p></div>
		<?php endif; ?>

		<?php if ( ! $resultado ) : ?>

			<div class="citameia-step-card">
				<div class="citameia-step-head"><span class="citameia-step-num">1</span><h2><?php esc_html_e( 'Todavía no hemos revisado tu sitio', 'citameia' ); ?></h2></div>
				<p><?php esc_html_e( 'El análisis abre unas cuantas páginas tuyas —la portada, una entrada, la tienda si tienes— y revisa ocho cosas que deciden si un agente puede completar una tarea en tu sitio o se queda a medias. Tarda menos de un minuto y no cambia nada.', 'citameia' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'citameia_agentes_analizar' ); ?>
					<input type="hidden" name="action" value="citameia_agentes_analizar">
					<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Analizar mi sitio', 'citameia' ); ?></button>
				</form>
			</div>

		<?php else : ?>

			<?php
			$score      = (int) $resultado['calificacion'];
			$potencial  = citameia_agentes_potencial( $resultado );
			$cuantos    = citameia_agentes_cuantos_auto( $resultado );
			$con_fallas = 0;
			foreach ( $reglas as $rid => $r ) {
				if ( ! empty( $resultado['hallazgos'][ $rid ] ) ) {
					$con_fallas++;
				}
			}
			$color = $score >= 80 ? '#1E7A4C' : ( $score >= 50 ? '#C9922B' : '#B3261E' );
			$deg   = (int) round( ( $score / 100 ) * 360 );
			?>

			<div class="citameia-step-card">
				<div style="display:flex;flex-wrap:wrap;gap:26px;align-items:center;">

					<div style="flex:0 0 auto;width:132px;height:132px;border-radius:50%;
						background:conic-gradient(<?php echo esc_attr( $color ); ?> <?php echo (int) $deg; ?>deg,#E8E8E9 0deg);
						display:flex;align-items:center;justify-content:center;">
						<div style="width:104px;height:104px;border-radius:50%;background:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;">
							<strong style="font-size:34px;line-height:1;"><?php echo (int) $score; ?></strong>
							<span style="font-size:12px;color:#646970;"><?php esc_html_e( 'de 100', 'citameia' ); ?></span>
						</div>
					</div>

					<div style="flex:999 1 380px;min-width:0;">
						<p style="margin:0 0 8px;font-size:17px;font-weight:600;line-height:1.4;">
							<?php echo esc_html( citameia_agentes_veredicto( $resultado ) ); ?>
						</p>
						<p style="margin:0 0 14px;font-size:13px;color:#646970;">
							<?php
							printf(
								/* translators: %1$d: páginas revisadas, %2$d: revisiones con hallazgos, %3$d: total de revisiones */
								esc_html__( '%1$d páginas revisadas · %2$d de %3$d revisiones con hallazgos', 'citameia' ),
								(int) $resultado['revisadas'],
								(int) $con_fallas,
								count( $reglas )
							);
							?>
							<?php if ( ! empty( $resultado['cuando'] ) ) : ?>
								· <?php echo esc_html( human_time_diff( (int) $resultado['cuando'] ) ); ?> <?php esc_html_e( 'atrás', 'citameia' ); ?>
							<?php endif; ?>
						</p>

						<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
								<?php wp_nonce_field( 'citameia_agentes_analizar' ); ?>
								<input type="hidden" name="action" value="citameia_agentes_analizar">
								<button type="submit" class="button"><?php esc_html_e( 'Volver a analizar', 'citameia' ); ?></button>
							</form>

							<?php if ( $cuantos > 0 && ! empty( $resultado['hallazgos']['alt'] ) ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
									<?php wp_nonce_field( 'citameia_agentes_alt' ); ?>
									<input type="hidden" name="action" value="citameia_agentes_alt">
									<button type="submit" class="button button-primary"><?php
										echo $es_pro
											? esc_html__( 'Arreglar el texto alternativo', 'citameia' )
											: sprintf(
												/* translators: %d: cuántas imágenes arregla la versión gratuita */
												esc_html__( 'Arreglar %d imágenes', 'citameia' ),
												(int) CITAMEIA_AGENTES_LIMITE_GRATIS
											);
									?></button>
								</form>
							<?php endif; ?>
						</div>
					</div>

					<?php if ( $potencial > $score ) : ?>
						<div style="flex:0 0 auto;padding-left:24px;border-left:1px solid #E8E8E9;">
							<div style="font-size:32px;font-weight:600;color:<?php echo $es_pro ? '#146B4F' : '#8C8F94'; ?>;line-height:1.1;"><?php echo (int) $potencial; ?></div>
							<div style="font-size:12px;color:#646970;max-width:140px;line-height:1.45;margin-top:4px;">
								<?php echo $es_pro
									? esc_html__( 'después de los arreglos automáticos', 'citameia' )
									: esc_html__( 'alcanzable con Pro', 'citameia' ); ?>
							</div>
						</div>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( ! empty( $resultado['vacias'] ) ) : ?>
				<div class="notice notice-warning inline" style="padding:12px 14px;"><p style="margin:0;"><?php
					/* translators: %d: cuántas páginas llegaron vacías */
					printf( esc_html__( '%d de tus páginas llegaron prácticamente vacías: su contenido se arma con JavaScript en el navegador. No podemos revisarlas desde el servidor, y eso ya es un hallazgo por sí solo, porque cualquier rastreador que no ejecute scripts tampoco ve nada ahí.', 'citameia' ), (int) $resultado['vacias'] );
				?></p></div>
			<?php endif; ?>

			<?php if ( ! empty( $resultado['errores'] ) ) : ?>
				<div class="notice notice-error inline" style="padding:12px 14px;">
					<p style="margin:0 0 6px;"><strong><?php esc_html_e( 'No pudimos abrir algunas páginas de tu propio sitio:', 'citameia' ); ?></strong></p>
					<ul style="margin:0 0 6px 18px;list-style:disc;">
						<?php foreach ( array_slice( $resultado['errores'], 0, 4 ) as $e ) : ?>
							<li><code><?php echo esc_html( $e['url'] ); ?></code> — <?php echo esc_html( $e['motivo'] ); ?></li>
						<?php endforeach; ?>
					</ul>
					<p style="margin:0;font-size:12.5px;color:#646970;"><?php esc_html_e( 'Suele ser que el servidor no se deja llamar a sí mismo. Pregúntale a tu hosting por las peticiones loopback.', 'citameia' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( $es_pro ) : ?>
				<div class="citameia-step-card">
					<div class="citameia-step-head"><span class="citameia-step-num">?</span><h2><?php esc_html_e( 'Los tres tipos de acción', 'citameia' ); ?></h2></div>
					<p><strong><?php esc_html_e( 'Arreglar', 'citameia' ); ?></strong> — <?php esc_html_e( 'lo hace el plugin solo, al instante.', 'citameia' ); ?></p>
					<p><strong><?php esc_html_e( 'Revisar y arreglar', 'citameia' ); ?></strong> — <?php esc_html_e( 'te muestra los casos y apruebas uno por uno, porque ahí el plugin deduce y puede equivocarse.', 'citameia' ); ?></p>
					<p><strong><?php esc_html_e( 'Cómo arreglarlo', 'citameia' ); ?></strong> — <?php esc_html_e( 'no se puede automatizar sin riesgo; te decimos exactamente qué cambiar.', 'citameia' ); ?></p>
				</div>
			<?php else : ?>
				<div class="citameia-step-card">
					<div class="citameia-step-head"><span class="citameia-step-num">?</span><h2><?php esc_html_e( 'El diagnóstico completo es gratis', 'citameia' ); ?></h2></div>
					<p><?php
						printf(
							/* translators: %d: cuántas imágenes arregla la versión gratuita */
							esc_html__( 'Las ocho revisiones, todas tus páginas y el detalle de cada hallazgo con el elemento exacto los ves sin pagar nada. Gratis también escribe el texto alternativo de %d imágenes, para que compruebes que funciona antes de decidir. Los demás arreglos y el reanálisis semanal son de Pro.', 'citameia' ),
							(int) CITAMEIA_AGENTES_LIMITE_GRATIS
						);
					?></p>
				</div>
			<?php endif; ?>

			<h2 style="margin:22px 0 10px;font-size:16px;"><?php
				/* translators: %d: número total de revisiones */
				printf( esc_html__( 'Las %d revisiones', 'citameia' ), count( $reglas ) );
			?></h2>

			<div style="background:#fff;border:1px solid #DCDCDE;border-radius:4px;overflow:hidden;">
				<?php foreach ( $reglas as $rid => $regla ) : ?>
					<?php
					$hall   = isset( $resultado['hallazgos'][ $rid ] ) ? $resultado['hallazgos'][ $rid ] : array();
					$estado = citameia_agentes_estado_regla( $regla, $hall );
					list( $etiqueta, $fg, $bg ) = citameia_agentes_estilo_estado( $estado );
					?>
					<div style="display:flex;flex-wrap:wrap;gap:16px;align-items:center;padding:16px 18px;border-bottom:1px solid #F0F0F1;">
						<span style="flex:0 0 72px;text-align:center;font-size:11px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:<?php echo esc_attr( $fg ); ?>;background:<?php echo esc_attr( $bg ); ?>;border-radius:3px;padding:5px 8px;"><?php echo esc_html( $etiqueta ); ?></span>

						<span style="flex:999 1 340px;min-width:0;">
							<strong style="display:block;font-size:14px;margin-bottom:3px;"><?php echo esc_html( $regla['titulo'] ); ?></strong>
							<span style="display:block;font-size:13px;color:#646970;line-height:1.5;">
								<?php if ( $hall ) : ?>
									<?php
									printf(
										/* translators: %d: cuántos hallazgos tiene esta revisión */
										esc_html( _n( '%d caso.', '%d casos.', count( $hall ), 'citameia' ) ),
										count( $hall )
									);
									?>
									<?php echo esc_html( $regla['porque'] ); ?>
								<?php else : ?>
									<?php esc_html_e( 'Sin problemas en las páginas que revisamos.', 'citameia' ); ?>
								<?php endif; ?>
							</span>
						</span>

						<span style="flex:0 0 70px;text-align:right;font-size:13px;font-weight:600;color:#146B4F;">
							<?php if ( $hall ) : ?>
								<?php
								/* translators: %d: puntos que vale esta revisión */
								printf( esc_html__( '+%d pts', 'citameia' ), (int) $regla['puntos'] );
								?>
							<?php endif; ?>
						</span>

						<span style="flex:0 0 auto;min-width:150px;text-align:right;">
							<?php citameia_agentes_boton_accion( $rid, $regla, $hall, $es_pro ); ?>
						</span>
					</div>
				<?php endforeach; ?>
			</div>

			<?php if ( ! $es_pro ) : ?>
				<?php
				$faltan = citameia_agentes_potencial( $resultado ) - (int) $resultado['calificacion'];
				if ( $faltan > 0 ) {
					citameia_render_pro_lock_inline(
						sprintf(
							/* translators: %d: puntos que se ganan con Pro */
							__( 'Te faltan %d puntos a un clic', 'citameia' ),
							(int) $faltan
						),
						__( 'Pro arregla los campos de formulario, el resto de las imágenes y los enlaces sin texto, te deja revisar y nombrar los botones de icono, y reanaliza cada semana para avisarte si tu calificación baja.', 'citameia' )
					);
				}
				?>
			<?php endif; ?>

			<?php citameia_agentes_bloque_ajustes( $ajustes, $es_pro ); ?>

		<?php endif; ?>

		<div class="citameia-step-card">
			<div class="citameia-step-head"><span class="citameia-step-num">?</span><h2><?php esc_html_e( 'Qué no podemos ver, y dónde arreglamos', 'citameia' ); ?></h2></div>
			<p><?php esc_html_e( 'Leemos el HTML que manda tu servidor, no el árbol de accesibilidad final del navegador. En la mayoría de los sitios WordPress son casi lo mismo. En sitios armados con mucho JavaScript el HTML llega vacío, y entonces te lo decimos en vez de inventar una calificación.', 'citameia' ); ?></p>
			<p><?php esc_html_e( 'Todos los arreglos cambian el HTML en el servidor, antes de mandarlo. Nunca parchamos la página con JavaScript en el navegador: un parche así no le sirve a un agente que no ejecuta scripts, y tapa el problema en vez de resolverlo.', 'citameia' ); ?></p>
			<p><?php esc_html_e( 'Ojo con la diferencia de permanencia: el texto alternativo se escribe en tu biblioteca de medios y te queda para siempre, aunque desinstales CítameIA. Los demás arreglos son filtros al armar la página, así que se van si desactivas el plugin.', 'citameia' ); ?></p>
		</div>
	</div>
	<?php
}

/**
 * El botón que corresponde a cada revisión, según su tipo de acción y
 * según si la licencia es Pro. En gratis mostramos el candado, nunca una
 * pantalla rota.
 */
function citameia_agentes_boton_accion( $rid, $regla, $hall, $es_pro ) {
	if ( empty( $hall ) ) {
		return;
	}

	if ( 'guia' === $regla['accion'] ) {
		printf(
			'<a href="%s" class="button">%s</a>',
			esc_url( citameia_agentes_url_revision( $rid ) ),
			esc_html__( 'Cómo arreglarlo', 'citameia' )
		);
		return;
	}

	// Lo único que gratis puede arreglar es el texto alternativo.
	if ( ! $es_pro && 'alt' !== $rid ) {
		printf(
			'<a href="%s" class="button" style="color:#646970;">%s</a>',
			esc_url( admin_url( 'admin.php?page=citameia-pro' ) ),
			esc_html__( '🔒 Pro', 'citameia' )
		);
		return;
	}

	if ( 'revisar' === $regla['accion'] ) {
		printf(
			'<a href="%s" class="button">%s</a>',
			esc_url( admin_url( 'admin.php?page=citameia-agentes&revisar=' . rawurlencode( $rid ) ) ),
			esc_html__( 'Revisar y arreglar', 'citameia' )
		);
		return;
	}

	if ( 'alt' === $rid ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;display:inline;">
			<?php wp_nonce_field( 'citameia_agentes_alt' ); ?>
			<input type="hidden" name="action" value="citameia_agentes_alt">
			<button type="submit" class="button button-primary"><?php
				echo $es_pro
					? esc_html__( 'Arreglar', 'citameia' )
					: sprintf(
						/* translators: %d: cuántas imágenes arregla la versión gratuita */
						esc_html__( 'Arreglar %d', 'citameia' ),
						(int) CITAMEIA_AGENTES_LIMITE_GRATIS
					);
			?></button>
		</form>
		<?php
		return;
	}

	// Campos, enlaces y existencias se arreglan con filtros que ya están
	// activos en Pro: no hay nada que apretar, solo que confirmar.
	printf(
		'<a href="%s" class="button">%s</a>',
		esc_url( citameia_agentes_url_revision( $rid ) ),
		esc_html__( 'Ver el detalle', 'citameia' )
	);
}

function citameia_agentes_veredicto( $resultado ) {
	$h = $resultado['hallazgos'];

	if ( ! empty( $h['campos'] ) && ! empty( $h['botones'] ) ) {
		return sprintf(
			/* translators: %1$d: campos sin etiqueta, %2$d: botones sin nombre */
			__( 'Un agente puede recorrer tu sitio, pero no puede llenar %1$d campos de tus formularios ni saber qué hacen %2$d de tus botones.', 'citameia' ),
			count( $h['campos'] ),
			count( $h['botones'] )
		);
	}
	if ( ! empty( $h['campos'] ) ) {
		return sprintf(
			/* translators: %d: campos sin etiqueta */
			__( 'Un agente puede recorrer tu sitio, pero se atora en tus formularios: %d campos no dicen qué va en ellos.', 'citameia' ),
			count( $h['campos'] )
		);
	}
	if ( ! empty( $h['botones'] ) ) {
		return sprintf(
			/* translators: %d: botones sin nombre */
			__( 'Un agente puede leer tu sitio, pero %d de tus botones no dicen qué hacen, así que no los presiona.', 'citameia' ),
			count( $h['botones'] )
		);
	}
	if ( ! empty( $h['alt'] ) ) {
		return sprintf(
			/* translators: %d: imágenes sin texto alternativo */
			__( 'Tu sitio se deja usar, pero %d imágenes no dicen qué muestran y esa información se pierde.', 'citameia' ),
			count( $h['alt'] )
		);
	}
	if ( (int) $resultado['calificacion'] >= 90 ) {
		return __( 'Tu sitio está listo: un agente puede recorrerlo y completar una tarea sin atorarse.', 'citameia' );
	}
	return __( 'Tu sitio se deja usar, pero quedan detalles que le estorban a un agente.', 'citameia' );
}

function citameia_agentes_bloque_ajustes( $ajustes, $es_pro ) {
	?>
	<div class="citameia-step-card">
		<div class="citameia-step-head"><span class="citameia-step-num">⚙</span><h2><?php esc_html_e( 'Ajustes', 'citameia' ); ?></h2></div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'citameia_agentes_ajustes' ); ?>
			<input type="hidden" name="action" value="citameia_agentes_ajustes">

			<p>
				<label>
					<input type="checkbox" name="aplicar_nombres" value="1" <?php checked( ! empty( $ajustes['aplicar_nombres'] ) ); ?> <?php disabled( ! $es_pro ); ?>>
					<?php esc_html_e( 'Aplicar los nombres de botón que aprobé', 'citameia' ); ?>
				</label>
				<br>
				<span class="description" style="margin-left:24px;"><?php esc_html_e( 'Para nombrar un botón del tema hay que revisar el HTML ya armado antes de mandarlo, y eso cuesta un poco en cada visita. Solo se enciende si aprobaste algún nombre; si no has aprobado ninguno, esta casilla no hace nada. Apágala si notas el sitio más lento.', 'citameia' ); ?></span>
			</p>

			<p>
				<label>
					<input type="checkbox" name="reanalisis" value="1" <?php checked( ! empty( $ajustes['reanalisis'] ) ); ?> <?php disabled( ! $es_pro ); ?>>
					<?php esc_html_e( 'Reanalizar cada semana y avisarme si la calificación baja', 'citameia' ); ?>
				</label>
				<?php if ( ! $es_pro ) : ?>
					<span style="color:#646970;"><?php esc_html_e( '(Pro)', 'citameia' ); ?></span>
				<?php endif; ?>
			</p>

			<?php if ( $es_pro ) : ?>
				<button type="submit" class="button"><?php esc_html_e( 'Guardar ajustes', 'citameia' ); ?></button>
			<?php endif; ?>
		</form>
	</div>
	<?php
}

/* =========================================================
 * VISTA 2 — DETALLE DE UNA REVISIÓN
 * ========================================================= */

function citameia_agentes_vista_detalle( $rid ) {
	$reglas    = citameia_agentes_reglas();
	$resultado = citameia_agentes_get_resultado();

	if ( ! isset( $reglas[ $rid ] ) || ! $resultado ) {
		citameia_agentes_vista_principal();
		return;
	}

	$regla = $reglas[ $rid ];
	$hall  = isset( $resultado['hallazgos'][ $rid ] ) ? $resultado['hallazgos'][ $rid ] : array();
	?>
	<div class="wrap geo-radar-wrap">
		<?php citameia_render_admin_header( 'citameia-agentes' ); ?>

		<p style="margin:0 0 12px;">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=citameia-agentes' ) ); ?>">&larr; <?php esc_html_e( 'Listo para agentes', 'citameia' ); ?></a>
		</p>

		<h2 style="margin:0 0 4px;font-size:21px;font-weight:400;"><?php echo esc_html( $regla['titulo'] ); ?></h2>
		<p style="margin:0 0 20px;font-size:13px;color:#646970;">
			<?php
			printf(
				/* translators: %1$d: número de casos, %2$d: puntos que vale la revisión */
				esc_html( _n( '%1$d caso · vale %2$d puntos', '%1$d casos · vale %2$d puntos', count( $hall ), 'citameia' ) ),
				count( $hall ),
				(int) $regla['puntos']
			);
			?>
		</p>

		<div class="citameia-step-card">
			<div class="citameia-step-head"><span class="citameia-step-num">?</span><h2><?php esc_html_e( 'Por qué le estorba a un agente', 'citameia' ); ?></h2></div>
			<p><?php echo esc_html( $regla['porque'] ); ?></p>
			<?php citameia_agentes_como_arreglar( $rid ); ?>
		</div>

		<?php if ( ! $hall ) : ?>
			<div class="notice notice-success inline" style="padding:12px 14px;"><p style="margin:0;"><?php esc_html_e( 'Sin hallazgos en esta revisión.', 'citameia' ); ?></p></div>
		<?php else : ?>
			<h3 style="margin:22px 0 10px;font-size:15px;"><?php esc_html_e( 'Dónde están', 'citameia' ); ?></h3>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col" style="width:22%;"><?php esc_html_e( 'Página', 'citameia' ); ?></th>
						<th scope="col" style="width:30%;"><?php esc_html_e( 'Elemento', 'citameia' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Detalle', 'citameia' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( array_slice( $hall, 0, 100 ) as $h ) : ?>
						<tr>
							<td>
								<?php echo esc_html( isset( $h['pagina'] ) ? $h['pagina'] : '' ); ?>
								<?php if ( ! empty( $h['repetido'] ) ) : ?>
									<br><span style="font-size:11.5px;color:#646970;"><?php esc_html_e( 'y en otras páginas', 'citameia' ); ?></span>
								<?php endif; ?>
								<?php if ( ! empty( $h['url'] ) ) : ?>
									<br><a href="<?php echo esc_url( $h['url'] ); ?>" target="_blank" rel="noopener" style="font-size:11.5px;"><?php esc_html_e( 'abrir', 'citameia' ); ?></a>
								<?php endif; ?>
							</td>
							<td><code style="font-size:12px;"><?php echo esc_html( isset( $h['selector'] ) ? $h['selector'] : '' ); ?></code>
								<?php if ( ! empty( $h['origen'] ) ) : ?>
									<br><span style="font-size:11.5px;color:#646970;"><?php echo esc_html( citameia_agentes_nombre_origen( $h['origen'] ) ); ?></span>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( ! empty( $h['detalle'] ) ) : ?>
									<?php echo esc_html( $h['detalle'] ); ?>
								<?php else : ?>
									<span style="color:#646970;">—</span>
								<?php endif; ?>
								<?php if ( ! empty( $h['extracto'] ) ) : ?>
									<br><span style="font-size:12px;color:#646970;">«<?php echo esc_html( $h['extracto'] ); ?>»</span>
								<?php endif; ?>
								<?php if ( ! empty( $h['destino'] ) ) : ?>
									<br><span style="font-size:12px;color:#646970;"><?php esc_html_e( 'apunta a', 'citameia' ); ?> <?php echo esc_html( $h['destino'] ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( count( $hall ) > 100 ) : ?>
				<p style="font-size:12.5px;color:#646970;"><?php esc_html_e( 'Mostramos los primeros 100.', 'citameia' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php
}

function citameia_agentes_nombre_origen( $origen ) {
	$mapa = array(
		'cf7'       => __( 'viene de Contact Form 7', 'citameia' ),
		'woo'       => __( 'viene de WooCommerce', 'citameia' ),
		'wpforms'   => __( 'viene de WPForms', 'citameia' ),
		'buscador'  => __( 'es el buscador del sitio', 'citameia' ),
		'tema'      => __( 'viene de tu tema', 'citameia' ),
	);
	return isset( $mapa[ $origen ] ) ? $mapa[ $origen ] : '';
}

/**
 * La instrucción concreta de cada revisión. Decir "arréglalo" no sirve;
 * hay que decir qué se escribe y dónde.
 */
function citameia_agentes_como_arreglar( $rid ) {
	switch ( $rid ) {
		case 'campos':
			?>
			<p><?php esc_html_e( 'Cada campo necesita un nombre que no se borre al escribir. Lo correcto es una etiqueta amarrada al campo por su id:', 'citameia' ); ?></p>
			<pre style="background:#F6F7F7;border:1px solid #DCDCDE;padding:10px;overflow:auto;font-size:12px;">&lt;label for="nombre"&gt;Tu nombre&lt;/label&gt;
&lt;input type="text" id="nombre"&gt;</pre>
			<p><?php esc_html_e( 'Si no quieres que la etiqueta se vea, un aria-label también cuenta. Fíjate en la columna del elemento: un campo que viene de Contact Form 7 o de WooCommerce se arregla en el formulario, no en el tema. Con Pro, CítameIA copia el placeholder al aria-label de esos dos automáticamente.', 'citameia' ); ?></p>
			<?php
			break;

		case 'alt':
			?>
			<p><?php esc_html_e( 'El texto alternativo se escribe en la biblioteca de medios, no en el tema, y describe lo que la imagen comunica. No «foto-1.jpg», sino algo como «Silla de madera de nogal, vista de frente».', 'citameia' ); ?></p>
			<p><?php esc_html_e( 'CítameIA lo puede escribir por ti tomando el nombre del producto o de la entrada donde está usada la imagen. Si el archivo se llama IMG_4821 y no está usado en ningún lado, lo salta a propósito: un texto inventado es peor que ninguno.', 'citameia' ); ?></p>
			<?php
			break;

		case 'botones':
			?>
			<p><?php esc_html_e( 'Un botón que solo tiene un icono necesita un aria-label que diga qué hace:', 'citameia' ); ?></p>
			<pre style="background:#F6F7F7;border:1px solid #DCDCDE;padding:10px;overflow:auto;font-size:12px;">&lt;button aria-label="Ver carrito"&gt;&lt;svg …&gt;&lt;/svg&gt;&lt;/button&gt;</pre>
			<p><?php esc_html_e( 'CítameIA puede deducir el nombre de la clase del icono y de a dónde apunta, pero se puede equivocar, así que te los propone y tú apruebas uno por uno.', 'citameia' ); ?></p>
			<?php
			break;

		case 'acordeon':
			?>
			<p><?php esc_html_e( 'Lo que vive dentro de un bloque plegado existe en el HTML, pero el agente lo trata como escondido y no lo toma en cuenta. Si ahí está tu política de envíos o tu horario, sácalo del acordeón o deja el bloque abierto por defecto con el atributo open.', 'citameia' ); ?></p>
			<p><?php esc_html_e( 'No lo hacemos solos porque cambia cómo se ve tu página, y esa decisión es tuya.', 'citameia' ); ?></p>
			<?php
			break;

		case 'enlaces':
			?>
			<p><?php esc_html_e( 'El texto del enlace debe decir a dónde lleva. En vez de «ver más», que diga «ver más sobre tal cosa». Si no quieres cambiar lo que se ve, un aria-label con el título completo resuelve igual.', 'citameia' ); ?></p>
			<p><?php esc_html_e( 'Con Pro, CítameIA le pone el título de la entrada a los enlaces de «seguir leyendo» que genera WordPress. Los que imprime tu tema en archivos o carruseles sí hay que tocarlos en el tema.', 'citameia' ); ?></p>
			<?php
			break;

		case 'precio_img':
			?>
			<p><?php esc_html_e( 'Un precio dibujado dentro de una imagen no se puede leer, comparar ni cotizar. Esto no lo puede arreglar ningún plugin: hay que escribir el precio como texto en la página, junto al banner o en lugar de él.', 'citameia' ); ?></p>
			<p><?php esc_html_e( 'Si el banner es de una promoción, lo más simple es poner el precio y la vigencia como texto debajo de la imagen.', 'citameia' ); ?></p>
			<?php
			break;

		case 'encabezados':
			?>
			<p><?php esc_html_e( 'Cada página necesita un h1 y solo uno, y los niveles no deben saltarse: después de un h2 viene un h3, no un h4. Así el agente arma el índice de la página y sabe qué es principal y qué es secundario.', 'citameia' ); ?></p>
			<p><?php esc_html_e( 'No lo cambiamos solos porque los niveles de encabezado están amarrados al diseño de tu tema y moverlos puede romper cómo se ve.', 'citameia' ); ?></p>
			<?php
			break;

		case 'existencias':
			?>
			<p><?php esc_html_e( 'Si «agotado» se comunica solo con un botón gris o con color, el agente cree que hay existencia. Tiene que haber texto.', 'citameia' ); ?></p>
			<p><?php esc_html_e( 'Con Pro, CítameIA se asegura de que la disponibilidad de WooCommerce siempre diga «Disponible» o «Agotado» aunque tu tema haya quitado el texto.', 'citameia' ); ?></p>
			<?php
			break;
	}
}

/* =========================================================
 * VISTA 3 — REVISAR Y ARREGLAR
 * ========================================================= */

function citameia_agentes_vista_revisar( $rid ) {
	$reglas    = citameia_agentes_reglas();
	$resultado = citameia_agentes_get_resultado();

	if ( 'botones' !== $rid || ! $resultado || ! citameia_is_pro() ) {
		citameia_agentes_vista_detalle( $rid );
		return;
	}

	$regla     = $reglas['botones'];
	$hall      = isset( $resultado['hallazgos']['botones'] ) ? $resultado['hallazgos']['botones'] : array();
	$guardados = get_option( CITAMEIA_AGENTES_NOMBRES_OPTION, array() );
	$guardados = is_array( $guardados ) ? $guardados : array();

	$con_nombre = 0;
	foreach ( $hall as $h ) {
		if ( ! empty( $h['sugerencia'] ) ) {
			$con_nombre++;
		}
	}
	?>
	<div class="wrap geo-radar-wrap">
		<?php citameia_render_admin_header( 'citameia-agentes' ); ?>

		<p style="margin:0 0 12px;">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=citameia-agentes' ) ); ?>">&larr; <?php esc_html_e( 'Listo para agentes', 'citameia' ); ?></a>
		</p>

		<h2 style="margin:0 0 4px;font-size:21px;font-weight:400;"><?php echo esc_html( $regla['titulo'] ); ?></h2>
		<p style="margin:0 0 20px;font-size:13px;color:#646970;">
			<?php
			printf(
				/* translators: %1$d: número de botones, %2$d: puntos que vale */
				esc_html( _n( '%1$d botón · vale %2$d puntos', '%1$d botones · vale %2$d puntos', count( $hall ), 'citameia' ) ),
				count( $hall ),
				(int) $regla['puntos']
			);
			?>
		</p>

		<div class="citameia-step-card">
			<div class="citameia-step-head"><span class="citameia-step-num">!</span><h2><?php esc_html_e( 'Por qué esto necesita tu visto bueno', 'citameia' ); ?></h2></div>
			<p><?php esc_html_e( 'Un botón que solo tiene un icono no dice en ninguna parte qué hace. Nosotros lo deducimos de su clase, de a dónde apunta y de lo que tiene alrededor, y podemos equivocarnos. Un nombre mal puesto es peor que ninguno, porque el agente actúa con confianza sobre algo falso.', 'citameia' ); ?></p>
			<p><?php esc_html_e( 'Por eso aquí decides tú: revisa cada nombre, corrígelo si hace falta y aplica solo los que estén bien.', 'citameia' ); ?></p>
		</div>

		<?php if ( ! $hall ) : ?>
			<div class="notice notice-success inline" style="padding:12px 14px;"><p style="margin:0;"><?php esc_html_e( 'Todos tus botones tienen nombre. Nada que revisar.', 'citameia' ); ?></p></div>
		<?php else : ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'citameia_agentes_nombres' ); ?>
				<input type="hidden" name="action" value="citameia_agentes_nombres">

				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col" style="width:42px;"><span class="screen-reader-text"><?php esc_html_e( 'Aplicar', 'citameia' ); ?></span></th>
							<th scope="col" style="width:30%;"><?php esc_html_e( 'Dónde está', 'citameia' ); ?></th>
							<th scope="col"><?php esc_html_e( 'De dónde lo dedujimos', 'citameia' ); ?></th>
							<th scope="col" style="width:28%;"><?php esc_html_e( 'Nombre que le pondremos', 'citameia' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $hall as $i => $h ) : ?>
							<?php
							$sel      = isset( $h['selector'] ) ? $h['selector'] : '';
							$valor    = isset( $guardados[ $sel ] ) ? $guardados[ $sel ] : ( isset( $h['sugerencia'] ) ? $h['sugerencia'] : '' );
							$conf     = isset( $h['confianza'] ) ? $h['confianza'] : 'nada';
							$marcado  = ( '' !== $valor );
							$etiqueta = array(
								'alta'  => array( __( 'Deducción segura', 'citameia' ), '#146B4F', '#E7F5EF' ),
								'media' => array( __( 'Deducción probable', 'citameia' ), '#8A5A00', '#FDF4E3' ),
								'nada'  => array( __( 'No pudimos deducirlo', 'citameia' ), '#A3271B', '#FDECEA' ),
							);
							$e = isset( $etiqueta[ $conf ] ) ? $etiqueta[ $conf ] : $etiqueta['nada'];
							?>
							<tr>
								<td>
									<input type="checkbox" name="aplicar[]" value="<?php echo (int) $i; ?>" <?php checked( $marcado ); ?>
										id="citameia-aplicar-<?php echo (int) $i; ?>">
									<label for="citameia-aplicar-<?php echo (int) $i; ?>" class="screen-reader-text"><?php
										/* translators: %s: selector del botón */
										printf( esc_html__( 'Aplicar el nombre a %s', 'citameia' ), esc_html( $sel ) );
									?></label>
								</td>
								<td>
									<strong style="display:block;font-size:13px;"><?php echo esc_html( isset( $h['pagina'] ) ? $h['pagina'] : '' ); ?></strong>
									<code style="font-size:12px;"><?php echo esc_html( $sel ); ?></code>
									<input type="hidden" name="selector[<?php echo (int) $i; ?>]" value="<?php echo esc_attr( $sel ); ?>">
									<?php if ( ! empty( $h['repetido'] ) ) : ?>
										<br><span style="font-size:11.5px;color:#646970;"><?php esc_html_e( 'aparece en varias páginas', 'citameia' ); ?></span>
									<?php endif; ?>
								</td>
								<td style="font-size:13px;color:#50575E;"><?php echo esc_html( isset( $h['porque'] ) ? $h['porque'] : '' ); ?></td>
								<td>
									<label for="citameia-nombre-<?php echo (int) $i; ?>" class="screen-reader-text"><?php esc_html_e( 'Nombre accesible del botón', 'citameia' ); ?></label>
									<input type="text" class="regular-text" style="width:100%;"
										id="citameia-nombre-<?php echo (int) $i; ?>"
										name="nombre[<?php echo (int) $i; ?>]"
										value="<?php echo esc_attr( $valor ); ?>"
										placeholder="<?php esc_attr_e( 'Escribe qué hace este botón', 'citameia' ); ?>">
									<br>
									<span style="display:inline-block;margin-top:6px;font-size:11px;font-weight:700;letter-spacing:.03em;text-transform:uppercase;color:<?php echo esc_attr( $e[1] ); ?>;background:<?php echo esc_attr( $e[2] ); ?>;border-radius:3px;padding:3px 7px;"><?php echo esc_html( $e[0] ); ?></span>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<p style="margin-top:16px;">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Aplicar los nombres seleccionados', 'citameia' ); ?></button>
					<span class="description" style="margin-left:10px;">
						<?php
						printf(
							/* translators: %1$d: cuántos tienen nombre propuesto, %2$d: total de botones */
							esc_html__( '%1$d de %2$d traen nombre propuesto. Los que están vacíos se quedan pendientes hasta que escribas uno.', 'citameia' ),
							(int) $con_nombre,
							count( $hall )
						);
						?>
					</span>
				</p>
			</form>

			<div class="citameia-step-card">
				<div class="citameia-step-head"><span class="citameia-step-num">?</span><h2><?php esc_html_e( 'Cómo se guarda esto', 'citameia' ); ?></h2></div>
				<p><?php esc_html_e( 'Estos nombres se agregan al HTML cuando tu servidor arma la página, no con JavaScript en el navegador. Eso importa: un agente que no ejecuta scripts los ve igual.', 'citameia' ); ?></p>
				<p><?php esc_html_e( 'Se guardan como ajuste de CítameIA, así que los puedes cambiar cuando quieras y desaparecen si desactivas el plugin. A diferencia del texto alternativo de las imágenes, que sí queda escrito en tu biblioteca de medios para siempre.', 'citameia' ); ?></p>
			</div>

		<?php endif; ?>
	</div>
	<?php
}
