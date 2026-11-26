<?php
/**
 * Plugin Name:       Elemental · Modo claro
 * Description:       Modo claro / oscuro para el sitio de Elemental Advisor. Convierte automáticamente cada sección a su versión clara conservando los colores de marca, recuerda la elección del visitante en todas las URLs y permite ajustes finos (Apariencia > Modo claro).
 * Version:           1.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Seomos
 * License:           GPL-2.0-or-later
 * Text Domain:       elemental-modo-claro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EA_TEMA_VERSION', '1.2.0' );
define( 'EA_TEMA_DIR', plugin_dir_path( __FILE__ ) );
define( 'EA_TEMA_URL', plugin_dir_url( __FILE__ ) );
define( 'EA_TEMA_OPCION', 'ea_tema_ajustes' );

/* -------------------------------------------------------------------------
 * Ajustes
 * ---------------------------------------------------------------------- */

/** Valores por defecto. */
function ea_tema_defaults() {
	return array(
		'activo'       => 1,      // 1 = el switch funciona; 0 = sitio siempre oscuro y switches ocultos.
		'modo_inicial' => 'dark', // dark | light | system (modo del dispositivo).
		'duracion'     => 300,    // Fundido al cambiar, en milisegundos (0 = instantáneo).
		'auto'         => 1,      // Conversión automática de los widgets HTML de Elementor.
		'tinta'        => '#0B1035', // Color de los textos que en oscuro son blancos.
		'claro'        => '#FFFFFF', // Color de los fondos que en oscuro son negros.
		'brillo'       => 50,     // Intensidad de resplandores y sombras de color en claro (%).
		'vivos'        => 1,      // Títulos con degradado / palabras resaltadas en versión viva (flúor).
		'azul'         => 1,      // Morados -> azul de marca en modo claro.
		'oscuras'      => 'ef-root', // Clases de bloques que se quedan oscuros en modo claro.
		'manuales'     => 'ea-root', // Clases de bloques con CSS claro propio (no se convierten).
		'bloques'      => array(),
	);
}

/** Convierte "ef-root, .otra\nmas" en ['ef-root','otra','mas']. */
function ea_tema_lista_clases( $texto ) {
	$out = array();
	foreach ( preg_split( '/[\s,]+/', (string) $texto, -1, PREG_SPLIT_NO_EMPTY ) as $c ) {
		$c = preg_replace( '/[^A-Za-z0-9_-]/', '', ltrim( $c, '.' ) );
		if ( '' !== $c ) {
			$out[] = $c;
		}
	}
	return array_values( array_unique( $out ) );
}

/** Bloques que trae el plugin de fábrica (archivos en /defaults). */
function ea_tema_bloques_predeterminados() {
	$bloques = array();
	foreach ( array( 'global' => 'Global (página)', 'header' => 'Header' ) as $archivo => $nombre ) {
		$ruta      = EA_TEMA_DIR . 'defaults/' . $archivo . '.css';
		$bloques[] = array(
			'nombre' => $nombre,
			'activo' => 1,
			'css'    => is_readable( $ruta ) ? (string) file_get_contents( $ruta ) : '',
		);
	}
	return $bloques;
}

/** Ajustes guardados mezclados con los valores por defecto. */
function ea_tema_ajustes() {
	$guardado = get_option( EA_TEMA_OPCION, array() );
	return wp_parse_args( is_array( $guardado ) ? $guardado : array(), ea_tema_defaults() );
}

/** Quita cualquier intento de cerrar la etiqueta <style> o abrir HTML dentro del CSS. */
function ea_tema_limpiar_css( $css ) {
	$css = str_replace( array( "\r\n", "\r" ), "\n", (string) $css );
	return preg_replace( '#<\s*/?\s*(style|script)\b[^>]*>?#i', '', $css );
}

/** Limpia lo que llega del formulario de ajustes. */
function ea_tema_sanitizar( $entrada ) {
	$entrada = is_array( $entrada ) ? $entrada : array();
	$salida  = ea_tema_defaults();

	$salida['activo']       = empty( $entrada['activo'] ) ? 0 : 1;
	$modo                   = isset( $entrada['modo_inicial'] ) ? (string) $entrada['modo_inicial'] : 'dark';
	$salida['modo_inicial'] = in_array( $modo, array( 'dark', 'light', 'system' ), true ) ? $modo : 'dark';
	$duracion               = isset( $entrada['duracion'] ) ? absint( $entrada['duracion'] ) : 300;
	$salida['duracion']     = min( 2000, $duracion );

	$salida['auto']     = empty( $entrada['auto'] ) ? 0 : 1;
	$tinta              = isset( $entrada['tinta'] ) ? sanitize_hex_color( $entrada['tinta'] ) : '';
	$salida['tinta']    = $tinta ? $tinta : '#0B1035';
	$claro              = isset( $entrada['claro'] ) ? sanitize_hex_color( $entrada['claro'] ) : '';
	$salida['claro']    = $claro ? $claro : '#FFFFFF';
	$salida['brillo']   = isset( $entrada['brillo'] ) ? min( 100, absint( $entrada['brillo'] ) ) : 50;
	$salida['vivos']    = empty( $entrada['vivos'] ) ? 0 : 1;
	$salida['azul']     = empty( $entrada['azul'] ) ? 0 : 1;
	$salida['oscuras']  = implode( ', ', ea_tema_lista_clases( isset( $entrada['oscuras'] ) ? $entrada['oscuras'] : '' ) );
	$salida['manuales'] = implode( ', ', ea_tema_lista_clases( isset( $entrada['manuales'] ) ? $entrada['manuales'] : '' ) );

	if ( ! empty( $entrada['bloques'] ) && is_array( $entrada['bloques'] ) ) {
		foreach ( $entrada['bloques'] as $bloque ) {
			if ( ! is_array( $bloque ) ) {
				continue;
			}
			$nombre = isset( $bloque['nombre'] ) ? sanitize_text_field( $bloque['nombre'] ) : '';
			$css    = isset( $bloque['css'] ) ? ea_tema_limpiar_css( $bloque['css'] ) : '';
			if ( '' === $nombre && '' === trim( $css ) ) {
				continue; // Bloque vacío: se descarta.
			}
			$salida['bloques'][] = array(
				'nombre' => '' !== $nombre ? $nombre : __( 'Bloque sin nombre', 'elemental-modo-claro' ),
				'activo' => empty( $bloque['activo'] ) ? 0 : 1,
				'css'    => $css,
			);
		}
	}
	return $salida;
}

add_action( 'admin_init', function () {
	register_setting(
		'ea_tema_grupo',
		EA_TEMA_OPCION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'ea_tema_sanitizar',
			'default'           => ea_tema_defaults(),
		)
	);
} );

/** Al activar por primera vez: carga los bloques Global y Header. */
register_activation_hook( __FILE__, function () {
	if ( false === get_option( EA_TEMA_OPCION ) ) {
		$ajustes            = ea_tema_defaults();
		$ajustes['bloques'] = ea_tema_bloques_predeterminados();
		add_option( EA_TEMA_OPCION, $ajustes );
	}
} );

/* -------------------------------------------------------------------------
 * Front: script en el <head> + CSS claro
 * ---------------------------------------------------------------------- */

/** Script que fija el modo antes de pintar y maneja los switches [data-ea-tema]. */
function ea_tema_imprimir_script() {
	$ajustes = ea_tema_ajustes();
	$config  = array(
		'activo'   => ! empty( $ajustes['activo'] ),
		'inicial'  => $ajustes['modo_inicial'],
		'duracion' => (int) $ajustes['duracion'],
		'clave'    => 'ea-tema',
	);
	$ruta = EA_TEMA_DIR . 'assets/tema.js';
	$js   = 'window.EA_TEMA_CONFIG=' . wp_json_encode( $config ) . ";\n" . ( is_readable( $ruta ) ? file_get_contents( $ruta ) : '' );
	wp_print_inline_script_tag( $js, array( 'id' => 'ea-tema-init' ) );
}
add_action( 'wp_head', 'ea_tema_imprimir_script', 0 );

/** CSS base + bloques activos. Se imprime después de los estilos del tema y de Elementor. */
function ea_tema_imprimir_css() {
	$ajustes = ea_tema_ajustes();
	$duracion = (int) $ajustes['duracion'];

	// color-scheme decide qué color devuelve light-dark() en los bloques convertidos.
	$css  = "html:not([data-theme=\"light\"]){color-scheme:dark}\nhtml[data-theme=\"light\"]{color-scheme:light}\n";
	$css .= '::view-transition-old(root),::view-transition-new(root){animation-duration:' . $duracion . "ms}\n";
	$css .= "@media (prefers-reduced-motion: reduce){::view-transition-old(root),::view-transition-new(root){animation:none}}\n";

	if ( empty( $ajustes['activo'] ) ) {
		$css .= "[data-ea-tema]{display:none!important}\n";
	} else {
		// Bloques o elementos que se quedan oscuros en modo claro.
		$oscuros = array( 'html[data-theme="light"] [data-ea-oscuro]' );
		foreach ( ea_tema_lista_clases( $ajustes['oscuras'] ) as $clase ) {
			$oscuros[] = 'html[data-theme="light"] .' . $clase;
		}
		$css .= implode( ',', $oscuros ) . "{color-scheme:dark}\n";
		foreach ( (array) $ajustes['bloques'] as $bloque ) {
			if ( empty( $bloque['activo'] ) || '' === trim( (string) $bloque['css'] ) ) {
				continue;
			}
			$css .= "\n/* ===== " . str_replace( '*/', '', $bloque['nombre'] ) . " ===== */\n" . $bloque['css'] . "\n";
		}
	}

	echo "<style id=\"ea-tema-claro\">\n" . ea_tema_limpiar_css( $css ) . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- CSS ya limpiado.
}
add_action( 'wp_head', 'ea_tema_imprimir_css', 100 );

/* -------------------------------------------------------------------------
 * Conversión automática de los widgets HTML de Elementor
 * ---------------------------------------------------------------------- */

require_once EA_TEMA_DIR . 'includes/class-ea-tema-convertidor.php';

/**
 * Convierte un bloque HTML (sus <style> y colores SVG) para que tenga versión clara.
 * Devuelve el mismo HTML si el bloque está excluido o la conversión está apagada.
 */
function ea_tema_convertir_bloque( $html ) {
	$ajustes = ea_tema_ajustes();
	if ( empty( $ajustes['activo'] ) || empty( $ajustes['auto'] ) || ! is_string( $html ) || '' === $html ) {
		return $html;
	}
	if ( false === stripos( $html, '<style' ) && false === stripos( $html, '<svg' ) ) {
		return $html;
	}
	// <div data-ea-claro="no"> dentro del bloque = no convertirlo.
	if ( preg_match( '#data-ea-claro\s*=\s*["\']no["\']#i', $html ) ) {
		return $html;
	}
	// Bloques con CSS claro propio o que se quedan oscuros.
	$excluidas = array_merge( ea_tema_lista_clases( $ajustes['manuales'] ), ea_tema_lista_clases( $ajustes['oscuras'] ) );
	foreach ( $excluidas as $clase ) {
		if ( preg_match( '#class\s*=\s*["\'][^"\']*(?<![\w-])' . preg_quote( $clase, '#' ) . '(?![\w-])#i', $html ) ) {
			return $html;
		}
	}

	$opciones = array(
		'tinta'  => $ajustes['tinta'],
		'claro'  => $ajustes['claro'],
		'brillo' => $ajustes['brillo'] / 100,
		'vivos'  => (int) $ajustes['vivos'],
		'azul'   => (int) $ajustes['azul'],
	);
	$clave = 'ea_tema_' . md5( EA_TEMA_VERSION . wp_json_encode( $opciones ) . $html );
	$cache = get_transient( $clave );
	if ( false !== $cache ) {
		return $cache;
	}
	$convertidor = new EA_Tema_Convertidor( $opciones );
	$resultado   = $convertidor->convertir_html( $html );
	set_transient( $clave, $resultado, MONTH_IN_SECONDS );
	return $resultado;
}

add_filter(
	'elementor/widget/render_content',
	function ( $contenido, $widget ) {
		if ( is_object( $widget ) && method_exists( $widget, 'get_name' ) && 'html' === $widget->get_name() ) {
			return ea_tema_convertir_bloque( $contenido );
		}
		return $contenido;
	},
	20,
	2
);

/* -------------------------------------------------------------------------
 * Administración
 * ---------------------------------------------------------------------- */

if ( is_admin() ) {
	require_once EA_TEMA_DIR . 'admin.php';
}
