<?php
/**
 * Pantalla de ajustes: Apariencia > Modo claro.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', function () {
	add_theme_page(
		__( 'Modo claro · Elemental', 'elemental-modo-claro' ),
		__( 'Modo claro', 'elemental-modo-claro' ),
		'manage_options',
		'ea-modo-claro',
		'ea_tema_pantalla'
	);
} );

/** Enlace "Ajustes" en la lista de plugins. */
add_filter( 'plugin_action_links_' . plugin_basename( EA_TEMA_DIR . 'elemental-modo-claro.php' ), function ( $enlaces ) {
	array_unshift( $enlaces, '<a href="' . esc_url( admin_url( 'themes.php?page=ea-modo-claro' ) ) . '">' . esc_html__( 'Ajustes', 'elemental-modo-claro' ) . '</a>' );
	return $enlaces;
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'appearance_page_ea-modo-claro' !== $hook ) {
		return;
	}
	$editor = wp_enqueue_code_editor(
		array(
			'type'       => 'text/css',
			'codemirror' => array( 'lineWrapping' => true, 'indentUnit' => 2, 'tabSize' => 2 ),
		)
	);
	wp_enqueue_style( 'ea-tema-admin', EA_TEMA_URL . 'assets/admin.css', array(), EA_TEMA_VERSION );
	wp_enqueue_script( 'ea-tema-admin', EA_TEMA_URL . 'assets/admin.js', array( 'jquery' ), EA_TEMA_VERSION, true );
	wp_add_inline_script( 'ea-tema-admin', 'window.EA_TEMA_EDITOR=' . wp_json_encode( $editor ? $editor : null ) . ';', 'before' );
} );

/** Restaurar los bloques Global y Header de fábrica (conserva los demás ajustes). */
add_action( 'admin_post_ea_tema_restaurar', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'elemental-modo-claro' ) );
	}
	check_admin_referer( 'ea_tema_restaurar' );
	$ajustes            = ea_tema_ajustes();
	$ajustes['bloques'] = ea_tema_bloques_predeterminados();
	update_option( EA_TEMA_OPCION, $ajustes );
	wp_safe_redirect( admin_url( 'themes.php?page=ea-modo-claro&ea-restaurado=1' ) );
	exit;
} );

/** HTML de una tarjeta de bloque. $i puede ser un número o el marcador __i__ de la plantilla. */
function ea_tema_html_bloque( $i, $bloque ) {
	$base   = EA_TEMA_OPCION . '[bloques][' . $i . ']';
	$nombre = isset( $bloque['nombre'] ) ? $bloque['nombre'] : '';
	$activo = ! empty( $bloque['activo'] );
	$css    = isset( $bloque['css'] ) ? $bloque['css'] : '';
	ob_start();
	?>
	<div class="ea-bloque<?php echo $activo ? '' : ' is-inactivo'; ?>">
		<div class="ea-bloque__cabeza">
			<button type="button" class="ea-plegar button-link" aria-expanded="true" title="<?php esc_attr_e( 'Plegar / desplegar', 'elemental-modo-claro' ); ?>"><span class="dashicons dashicons-arrow-down-alt2"></span></button>
			<input type="text" class="ea-bloque__nombre regular-text" name="<?php echo esc_attr( $base ); ?>[nombre]" value="<?php echo esc_attr( $nombre ); ?>" placeholder="<?php esc_attr_e( 'Nombre del bloque (ej. Sección hero)', 'elemental-modo-claro' ); ?>">
			<label class="ea-bloque__activo">
				<input type="checkbox" name="<?php echo esc_attr( $base ); ?>[activo]" value="1" <?php checked( $activo ); ?>>
				<?php esc_html_e( 'Activo', 'elemental-modo-claro' ); ?>
			</label>
			<span class="ea-bloque__acciones">
				<button type="button" class="button ea-subir" title="<?php esc_attr_e( 'Subir', 'elemental-modo-claro' ); ?>"><span class="dashicons dashicons-arrow-up-alt"></span></button>
				<button type="button" class="button ea-bajar" title="<?php esc_attr_e( 'Bajar', 'elemental-modo-claro' ); ?>"><span class="dashicons dashicons-arrow-down-alt"></span></button>
				<button type="button" class="button ea-quitar" title="<?php esc_attr_e( 'Quitar bloque', 'elemental-modo-claro' ); ?>"><span class="dashicons dashicons-trash"></span></button>
			</span>
		</div>
		<div class="ea-bloque__cuerpo">
			<textarea class="ea-css large-text code" rows="14" name="<?php echo esc_attr( $base ); ?>[css]" spellcheck="false"><?php echo esc_textarea( $css ); ?></textarea>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/** Pantalla de ajustes. */
function ea_tema_pantalla() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$a     = ea_tema_ajustes();
	$campo = EA_TEMA_OPCION;
	$inicio = home_url( '/' );
	?>
	<div class="wrap ea-tema-admin">
		<h1><?php esc_html_e( 'Modo claro · Elemental', 'elemental-modo-claro' ); ?></h1>
		<p class="ea-intro"><?php esc_html_e( 'El plugin pone el modo en la etiqueta <html> antes de pintar la página y lo recuerda en todas las URLs. Cada sección hecha con un widget HTML de Elementor se convierte sola a su versión clara: los fondos negros y azul oscuro pasan a claros, los textos blancos a azul tinta y los colores de marca (púrpura, azul brillante, verde, amarillo, naranja, rojo) se conservan. No hace falta crear un bloque por sección.', 'elemental-modo-claro' ); ?></p>

		<?php settings_errors(); ?>

		<?php if ( isset( $_GET['ea-restaurado'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Se restauraron los bloques Global y Header de fábrica.', 'elemental-modo-claro' ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="options.php" id="ea-form">
			<?php settings_fields( 'ea_tema_grupo' ); ?>

			<h2 class="title"><?php esc_html_e( 'General', 'elemental-modo-claro' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Modo claro', 'elemental-modo-claro' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $campo ); ?>[activo]" value="1" <?php checked( ! empty( $a['activo'] ) ); ?>> <?php esc_html_e( 'Activado (si lo desactivas, el sitio queda siempre oscuro y se ocultan los switches)', 'elemental-modo-claro' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Modo al entrar por primera vez', 'elemental-modo-claro' ); ?></th>
					<td>
						<fieldset>
							<?php
							$modos = array(
								'dark'   => __( 'Oscuro (identidad principal)', 'elemental-modo-claro' ),
								'light'  => __( 'Claro', 'elemental-modo-claro' ),
								'system' => __( 'Según el dispositivo del visitante', 'elemental-modo-claro' ),
							);
							foreach ( $modos as $valor => $texto ) :
								?>
								<label><input type="radio" name="<?php echo esc_attr( $campo ); ?>[modo_inicial]" value="<?php echo esc_attr( $valor ); ?>" <?php checked( $a['modo_inicial'], $valor ); ?>> <?php echo esc_html( $texto ); ?></label><br>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Cuando el visitante toca el switch, se respeta su elección en las siguientes visitas.', 'elemental-modo-claro' ); ?></p>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ea-duracion"><?php esc_html_e( 'Fundido al cambiar', 'elemental-modo-claro' ); ?></label></th>
					<td>
						<input type="number" id="ea-duracion" class="small-text" min="0" max="2000" step="50" name="<?php echo esc_attr( $campo ); ?>[duracion]" value="<?php echo esc_attr( $a['duracion'] ); ?>"> ms
						<p class="description"><?php esc_html_e( '300 ms recomendado. 0 = cambio instantáneo.', 'elemental-modo-claro' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Vista previa', 'elemental-modo-claro' ); ?></th>
					<td>
						<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( add_query_arg( 'ea-tema', 'light', $inicio ) ); ?>"><?php esc_html_e( 'Ver sitio en claro', 'elemental-modo-claro' ); ?></a>
						<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( add_query_arg( 'ea-tema', 'dark', $inicio ) ); ?>"><?php esc_html_e( 'Ver sitio en oscuro', 'elemental-modo-claro' ); ?></a>
						<p class="description"><?php esc_html_e( 'Agregar ?ea-tema=light a cualquier URL la muestra en claro sin guardar la preferencia.', 'elemental-modo-claro' ); ?></p>
					</td>
				</tr>
			</table>

			<h2 class="title"><?php esc_html_e( 'Conversión automática', 'elemental-modo-claro' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Convertir secciones', 'elemental-modo-claro' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $campo ); ?>[auto]" value="1" <?php checked( ! empty( $a['auto'] ) ); ?>> <?php esc_html_e( 'Convertir automáticamente todos los widgets HTML de Elementor (páginas actuales y futuras)', 'elemental-modo-claro' ); ?></label>
						<p class="description"><?php esc_html_e( 'El modo oscuro no cambia en nada. El resultado se guarda en caché y se regenera solo cuando editas el código de un bloque.', 'elemental-modo-claro' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ea-tinta"><?php esc_html_e( 'Color de los textos', 'elemental-modo-claro' ); ?></label></th>
					<td>
						<input type="color" id="ea-tinta" name="<?php echo esc_attr( $campo ); ?>[tinta]" value="<?php echo esc_attr( $a['tinta'] ); ?>">
						<p class="description"><?php esc_html_e( 'Los textos blancos pasan a este color (conservan su transparencia). Recomendado: #0B1035.', 'elemental-modo-claro' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ea-claro"><?php esc_html_e( 'Color de los fondos', 'elemental-modo-claro' ); ?></label></th>
					<td>
						<input type="color" id="ea-claro" name="<?php echo esc_attr( $campo ); ?>[claro]" value="<?php echo esc_attr( $a['claro'] ); ?>">
						<p class="description"><?php esc_html_e( 'Los fondos negros pasan a este color; los azul oscuro, a un tinte azul muy claro.', 'elemental-modo-claro' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ea-brillo"><?php esc_html_e( 'Intensidad de resplandores', 'elemental-modo-claro' ); ?></label></th>
					<td>
						<input type="number" id="ea-brillo" class="small-text" min="0" max="100" step="5" name="<?php echo esc_attr( $campo ); ?>[brillo]" value="<?php echo esc_attr( $a['brillo'] ); ?>"> %
						<p class="description"><?php esc_html_e( 'Qué tanto se conservan los brillos de color en claro. 50 % = sombras suaves; 100 % = igual que en oscuro.', 'elemental-modo-claro' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Colores vivos', 'elemental-modo-claro' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $campo ); ?>[vivos]" value="1" <?php checked( ! empty( $a['vivos'] ) ); ?>> <?php esc_html_e( 'Títulos con degradado y palabras resaltadas en versión viva (flúor)', 'elemental-modo-claro' ); ?></label>
						<p class="description"><?php esc_html_e( 'Saturación al máximo, amarillos llevados a naranja (oscurecidos se ven café) y mezcla del degradado en HSL con un brillo suave. Reemplaza los degradados claros que traiga cada sección.', 'elemental-modo-claro' ); ?></p>
						<br>
						<label><input type="checkbox" name="<?php echo esc_attr( $campo ); ?>[azul]" value="1" <?php checked( ! empty( $a['azul'] ) ); ?>> <?php esc_html_e( 'Cambiar los morados por azul en modo claro', 'elemental-modo-claro' ); ?></label>
						<p class="description"><?php esc_html_e( 'En claro la identidad es blanco + azul: los morados pasan al azul de marca y los resplandores morados a un azul claro suave.', 'elemental-modo-claro' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ea-oscuras"><?php esc_html_e( 'Bloques que se quedan oscuros', 'elemental-modo-claro' ); ?></label></th>
					<td>
						<input type="text" id="ea-oscuras" class="regular-text code" name="<?php echo esc_attr( $campo ); ?>[oscuras]" value="<?php echo esc_attr( $a['oscuras'] ); ?>">
						<p class="description"><?php esc_html_e( 'Clase principal del bloque, separadas por comas (ef-root = footer). También puedes poner data-ea-oscuro en cualquier elemento para dejarlo oscuro.', 'elemental-modo-claro' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ea-manuales"><?php esc_html_e( 'Bloques con CSS claro propio', 'elemental-modo-claro' ); ?></label></th>
					<td>
						<input type="text" id="ea-manuales" class="regular-text code" name="<?php echo esc_attr( $campo ); ?>[manuales]" value="<?php echo esc_attr( $a['manuales'] ); ?>">
						<p class="description"><?php esc_html_e( 'No se convierten: usan su bloque de ajuste fino (ea-root = header, diseñado a mano). Agregar data-ea-claro="no" dentro de un bloque tiene el mismo efecto.', 'elemental-modo-claro' ); ?></p>
					</td>
				</tr>
			</table>

			<h2 class="title"><?php esc_html_e( 'Ajustes finos (opcional)', 'elemental-modo-claro' ); ?></h2>
			<p class="description ea-ayuda">
				<?php esc_html_e( 'Solo para corregir algo puntual que la conversión automática no resuelva como quieres, o para bloques diseñados a mano (como el Header). Empieza cada regla con', 'elemental-modo-claro' ); ?>
				<code>html[data-theme="light"]</code>
				<?php esc_html_e( 'para que solo afecte al modo claro. "Global (página)" pone blanco el fondo general de la página.', 'elemental-modo-claro' ); ?>
			</p>

			<div id="ea-bloques">
				<?php
				foreach ( array_values( (array) $a['bloques'] ) as $i => $bloque ) {
					echo ea_tema_html_bloque( $i, $bloque ); // phpcs:ignore WordPress.Security.EscapeOutput -- escapado dentro.
				}
				?>
			</div>

			<p><button type="button" class="button" id="ea-agregar"><span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e( 'Agregar bloque', 'elemental-modo-claro' ); ?></button></p>

			<?php submit_button( __( 'Guardar cambios', 'elemental-modo-claro' ) ); ?>
		</form>

		<script type="text/template" id="ea-tpl-bloque"><?php echo ea_tema_html_bloque( '__i__', array( 'nombre' => '', 'activo' => 1, 'css' => '' ) ); // phpcs:ignore ?></script>

		<hr>
		<h2 class="title"><?php esc_html_e( 'Cómo poner un switch', 'elemental-modo-claro' ); ?></h2>
		<p><?php esc_html_e( 'Cualquier botón con el atributo data-ea-tema alterna el modo. El header de Elemental ya trae dos (escritorio y móvil). Ejemplo mínimo:', 'elemental-modo-claro' ); ?></p>
		<pre class="ea-pre"><code>&lt;button type="button" role="switch" aria-checked="false" aria-label="Modo claro" data-ea-tema&gt;Modo claro&lt;/button&gt;</code></pre>

		<h2 class="title"><?php esc_html_e( 'Restaurar', 'elemental-modo-claro' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Esto reemplaza TODOS los bloques por los de fábrica (Global y Header). ¿Continuar?', 'elemental-modo-claro' ) ); ?>');">
			<input type="hidden" name="action" value="ea_tema_restaurar">
			<?php wp_nonce_field( 'ea_tema_restaurar' ); ?>
			<button type="submit" class="button button-secondary"><?php esc_html_e( 'Restaurar bloques de fábrica', 'elemental-modo-claro' ); ?></button>
		</form>
	</div>
	<?php
}
