<?php
/**
 * Elemental · Modo claro — convertidor automático.
 *
 * Lee el CSS de un bloque pensado para fondo oscuro y añade, justo después de cada regla,
 * una copia con los colores envueltos en light-dark(claro, original):
 *
 *   .x { color: #FFF }  ->  .x { color: #FFF }
 *                           @supports (color: light-dark(#000, #fff)) { .x { color: light-dark(#0B1035, #FFF) } }
 *
 * - En modo oscuro (color-scheme: dark) light-dark() devuelve el color original: nada cambia.
 * - En modo claro (color-scheme: light) devuelve el color convertido.
 * - Navegadores sin soporte ignoran la copia y ven el bloque tal cual.
 *
 * Reglas de color (según el contexto de la propiedad):
 * - Fondos negros / azul oscuro (familia #000687)  -> blanco o tinte azul muy claro.
 * - Textos blancos o casi blancos                  -> azul tinta (#0B1035), con la misma transparencia.
 * - Colores de marca (púrpura, azul brillante, verde, amarillo, naranja, rojo…) -> se conservan.
 *   En textos se oscurecen lo justo para que se lean sobre blanco.
 * - Resplandores (sombras y degradados translúcidos de acento) -> más suaves.
 * - Texto sobre un fondo de acento sólido (botones, pastillas, íconos) -> se conserva.
 * - Títulos con degradado (background-clip: text) -> versión viva: saturación al máximo,
 *   amarillos movidos a naranja (oscurecer un amarillo lo vuelve café) y mezcla en HSL.
 * - Morados -> azul de marca (la identidad en claro es blanco + azul).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EA_Tema_Convertidor {

	const SOPORTE       = '@supports (color: light-dark(#000, #fff))';
	const PREFIJO_CLARO = ':where(html[data-theme="light"]) ';

	/** @var array Opciones: tinta, claro, brillo (0-1), contraste. */
	private $op;
	private $tinta;
	private $claro;

	/** @var array Definiciones de variables: --nombre => [valores]. */
	private $defs = array();

	/** @var array Selectores (sin ::before/::after) que tienen un fondo de acento sólido. */
	private $superficies = array();

	/** @var array Pseudo-elementos con tamaño propio (viñetas, marcas): no cubren el texto. */
	private $pseudo_pequenos = array();

	/** @var array Selectores con texto en degradado (background-clip: text) => degradado de referencia. */
	private $texto_degradado = array();

	const PREFIJO_VIVO = 'html[data-theme="light"]:root ';

	private static $nombres = array(
		'white'  => array( 255, 255, 255, 1 ),
		'black'  => array( 0, 0, 0, 1 ),
		'navy'   => array( 0, 0, 128, 1 ),
		'gray'   => array( 128, 128, 128, 1 ),
		'grey'   => array( 128, 128, 128, 1 ),
		'silver' => array( 192, 192, 192, 1 ),
		'red'    => array( 255, 0, 0, 1 ),
		'blue'   => array( 0, 0, 255, 1 ),
		'yellow' => array( 255, 255, 0, 1 ),
		'orange' => array( 255, 165, 0, 1 ),
		'green'  => array( 0, 128, 0, 1 ),
		'purple' => array( 128, 0, 128, 1 ),
	);

	private static $contextos = array(
		'background'              => 'fondo',
		'background-color'        => 'fondo',
		'background-image'        => 'fondo',
		'color'                   => 'texto',
		'-webkit-text-fill-color' => 'texto',
		'caret-color'             => 'texto',
		'text-decoration-color'   => 'texto',
		'-webkit-text-stroke-color' => 'texto',
		'border'                  => 'borde',
		'border-top'              => 'borde',
		'border-right'            => 'borde',
		'border-bottom'           => 'borde',
		'border-left'             => 'borde',
		'border-color'            => 'borde',
		'border-top-color'        => 'borde',
		'border-right-color'      => 'borde',
		'border-bottom-color'     => 'borde',
		'border-left-color'       => 'borde',
		'border-block'            => 'borde',
		'border-inline'           => 'borde',
		'outline'                 => 'borde',
		'outline-color'           => 'borde',
		'column-rule'             => 'borde',
		'column-rule-color'       => 'borde',
		'box-shadow'              => 'sombra',
		'text-shadow'             => 'sombra',
		'filter'                  => 'sombra',
		'-webkit-filter'          => 'sombra',
		'fill'                    => 'relleno',
		'stroke'                  => 'relleno',
		'stop-color'              => 'fondo',
		'flood-color'             => 'relleno',
	);

	/** Atajos cuyas propiedades largas posteriores deben copiarse para no perderlas. */
	private static $atajos = array( 'background', 'border', 'border-top', 'border-right', 'border-bottom', 'border-left', 'outline' );

	public function __construct( $opciones = array() ) {
		$this->op    = array_merge(
			array(
				'tinta'     => '#0B1035',
				'claro'     => '#FFFFFF',
				'brillo'    => 0.5,
				'contraste' => 3.6,
				'vivos'     => 1,    // Títulos con degradado en versión viva.
				'azul'      => 1,    // Morados -> azul de marca en claro.
				'contraste_vivo' => 2.6, // Contraste mínimo de esos títulos sobre blanco (texto grande).
			),
			(array) $opciones
		);
		$this->tinta = $this->parsear_color( $this->op['tinta'] );
		$this->claro = $this->parsear_color( $this->op['claro'] );
		if ( ! $this->tinta ) {
			$this->tinta = array( 11, 16, 53, 1 );
		}
		if ( ! $this->claro ) {
			$this->claro = array( 255, 255, 255, 1 );
		}
	}

	/* =====================================================================
	 * API pública
	 * ================================================================== */

	/** Convierte los <style> y los colores de atributos SVG de un fragmento HTML. */
	public function convertir_html( $html ) {
		$yo   = $this;
		$html = preg_replace_callback(
			'#(<style\b[^>]*>)(.*?)(</style>)#is',
			function ( $m ) use ( $yo ) {
				return $m[1] . $yo->convertir_css( $m[2] ) . $m[3];
			},
			$html
		);
		$html = preg_replace_callback(
			'#<(stop|path|polygon|polyline|circle|rect|ellipse|line|g|text|tspan|use)\b([^>]*?)(/?)>#i',
			array( $this, 'svg_atributos' ),
			$html
		);
		return $html;
	}

	/** Devuelve el CSS original con las reglas de modo claro añadidas. */
	public function convertir_css( $css ) {
		$this->defs            = array();
		$this->superficies     = array();
		$this->pseudo_pequenos = array();
		$this->texto_degradado = array();
		$nodos             = $this->parsear( $css );
		$this->recolectar( $nodos );
		return $this->reconstruir( $nodos );
	}

	/* =====================================================================
	 * Lectura del CSS
	 * ================================================================== */

	private function parsear( $css ) {
		$nodos  = array();
		$n      = strlen( $css );
		$i      = 0;
		$inicio = 0;
		while ( $i < $n ) {
			$c = $css[ $i ];
			if ( '/' === $c && $i + 1 < $n && '*' === $css[ $i + 1 ] ) {
				$fin = strpos( $css, '*/', $i + 2 );
				$i   = false === $fin ? $n : $fin + 2;
				continue;
			}
			if ( '"' === $c || "'" === $c ) {
				$i = $this->saltar_cadena( $css, $i );
				continue;
			}
			if ( ';' === $c ) {
				$nodos[] = array( 'tipo' => 'texto', 'texto' => substr( $css, $inicio, $i + 1 - $inicio ) );
				$i++;
				$inicio = $i;
				continue;
			}
			if ( '}' === $c ) { // Llave suelta: se conserva tal cual.
				$i++;
				continue;
			}
			if ( '{' === $c ) {
				$prelude = substr( $css, $inicio, $i - $inicio );
				$fin     = $this->buscar_cierre( $css, $i );
				$cuerpo  = substr( $css, $i + 1, $fin - $i - 1 );
				$limpio  = trim( $this->sin_comentarios( $prelude ) );
				if ( '' !== $limpio && '@' === $limpio[0] ) {
					$nombre = strtolower( preg_replace( '/^@([\w-]+).*$/s', '$1', $limpio ) );
					if ( in_array( $nombre, array( 'media', 'supports', 'container', 'layer', 'scope', 'document', '-moz-document' ), true ) ) {
						$nodos[] = array( 'tipo' => 'grupo', 'prelude' => $prelude, 'hijos' => $this->parsear( $cuerpo ) );
					} else {
						$nodos[] = array( 'tipo' => 'literal', 'prelude' => $prelude, 'cuerpo' => $cuerpo );
					}
				} else {
					$nodos[] = array( 'tipo' => 'regla', 'prelude' => $prelude, 'selector' => $this->normalizar( $limpio ), 'cuerpo' => $cuerpo, 'decls' => $this->declaraciones( $cuerpo ) );
				}
				$i      = $fin + 1;
				$inicio = $i;
				continue;
			}
			$i++;
		}
		if ( $inicio < $n ) {
			$nodos[] = array( 'tipo' => 'texto', 'texto' => substr( $css, $inicio ) );
		}
		return $nodos;
	}

	private function saltar_cadena( $s, $i ) {
		$q = $s[ $i ];
		$n = strlen( $s );
		$i++;
		while ( $i < $n ) {
			if ( '\\' === $s[ $i ] ) {
				$i += 2;
				continue;
			}
			if ( $s[ $i ] === $q ) {
				return $i + 1;
			}
			$i++;
		}
		return $n;
	}

	private function buscar_cierre( $s, $i ) {
		$n   = strlen( $s );
		$nivel = 0;
		while ( $i < $n ) {
			$c = $s[ $i ];
			if ( '/' === $c && $i + 1 < $n && '*' === $s[ $i + 1 ] ) {
				$fin = strpos( $s, '*/', $i + 2 );
				$i   = false === $fin ? $n : $fin + 2;
				continue;
			}
			if ( '"' === $c || "'" === $c ) {
				$i = $this->saltar_cadena( $s, $i );
				continue;
			}
			if ( '{' === $c ) {
				$nivel++;
			} elseif ( '}' === $c ) {
				$nivel--;
				if ( 0 === $nivel ) {
					return $i;
				}
			}
			$i++;
		}
		return $n;
	}

	private function cierre_parentesis( $s, $i ) {
		$n     = strlen( $s );
		$nivel = 0;
		while ( $i < $n ) {
			$c = $s[ $i ];
			if ( '"' === $c || "'" === $c ) {
				$i = $this->saltar_cadena( $s, $i );
				continue;
			}
			if ( '(' === $c ) {
				$nivel++;
			} elseif ( ')' === $c ) {
				$nivel--;
				if ( 0 === $nivel ) {
					return $i;
				}
			}
			$i++;
		}
		return $n - 1;
	}

	private function sin_comentarios( $s ) {
		return preg_replace( '#/\*.*?\*/#s', '', $s );
	}

	/** Quita estados y posiciones (:hover, :nth-child…) para comparar selectores. */
	private function sin_estados( $sel ) {
		return preg_replace( '/:(hover|focus|focus-visible|focus-within|active|visited|first-child|last-child|only-child|nth-child|nth-of-type|nth-last-child|first-of-type|last-of-type)(\([^)]*\))?/i', '', $sel );
	}

	private function normalizar( $sel ) {
		return trim( preg_replace( '/\s+/', ' ', $sel ) );
	}

	/** Parte el cuerpo de una regla en [propiedad, valor, importante]. Devuelve null si hay CSS anidado. */
	private function declaraciones( $cuerpo ) {
		$cuerpo = $this->sin_comentarios( $cuerpo );
		$out    = array();
		$n      = strlen( $cuerpo );
		$i      = 0;
		$ini    = 0;
		$nivel  = 0;
		while ( $i <= $n ) {
			$c = $i < $n ? $cuerpo[ $i ] : ';';
			if ( '"' === $c || "'" === $c ) {
				$i = $this->saltar_cadena( $cuerpo, $i );
				continue;
			}
			if ( '{' === $c ) {
				return null; // CSS anidado: no se toca.
			}
			if ( '(' === $c ) {
				$nivel++;
			} elseif ( ')' === $c ) {
				$nivel--;
			} elseif ( ';' === $c && $nivel <= 0 ) {
				$trozo = trim( substr( $cuerpo, $ini, $i - $ini ) );
				$ini   = $i + 1;
				$dos   = strpos( $trozo, ':' );
				if ( '' !== $trozo && false !== $dos ) {
					$prop  = trim( substr( $trozo, 0, $dos ) );
					$valor = trim( substr( $trozo, $dos + 1 ) );
					$imp   = false;
					if ( preg_match( '/\s*!\s*important\s*$/i', $valor ) ) {
						$imp   = true;
						$valor = trim( preg_replace( '/\s*!\s*important\s*$/i', '', $valor ) );
					}
					$out[] = array( $prop, $valor, $imp );
				}
			}
			$i++;
		}
		return $out;
	}

	/** Separa una lista de selectores por comas de primer nivel. */
	private function lista_selectores( $sel ) {
		$out   = array();
		$nivel = 0;
		$ini   = 0;
		$n     = strlen( $sel );
		for ( $i = 0; $i < $n; $i++ ) {
			$c = $sel[ $i ];
			if ( '(' === $c || '[' === $c ) {
				$nivel++;
			} elseif ( ')' === $c || ']' === $c ) {
				$nivel--;
			} elseif ( ',' === $c && 0 === $nivel ) {
				$out[] = trim( substr( $sel, $ini, $i - $ini ) );
				$ini   = $i + 1;
			}
		}
		$out[] = trim( substr( $sel, $ini ) );
		return array_values( array_filter( $out, 'strlen' ) );
	}

	/* =====================================================================
	 * Primer recorrido: variables y superficies de acento
	 * ================================================================== */

	private function recolectar( $nodos ) {
		foreach ( $nodos as $nodo ) {
			if ( 'grupo' === $nodo['tipo'] ) {
				$this->recolectar( $nodo['hijos'] );
				continue;
			}
			if ( 'regla' !== $nodo['tipo'] || null === $nodo['decls'] ) {
				continue;
			}
			$con_tamano = false;
			foreach ( $nodo['decls'] as $d ) {
				if ( 0 === strpos( $d[0], '--' ) ) {
					$this->defs[ $d[0] ][] = $d[1];
				}
				$p = strtolower( $d[0] );
				if ( ( 'width' === $p || 'height' === $p ) && ! preg_match( '/^(100%|auto|inherit)$/i', trim( $d[1] ) ) ) {
					$con_tamano = true;
				}
			}
			if ( $con_tamano ) {
				foreach ( $this->lista_selectores( $nodo['selector'] ) as $s ) {
					if ( preg_match( '/::?(before|after)\s*$/i', $s ) ) {
						$this->pseudo_pequenos[ $this->sin_estados( $s ) ] = true;
					}
				}
			}
		}
		// Superficies (necesitan las variables ya recogidas).
		$this->recolectar_superficies( $nodos );
		if ( ! empty( $this->op['vivos'] ) ) {
			$this->recolectar_degradados( $nodos, false );
			$this->recolectar_degradados( $nodos, true );
		}
	}

	/** Quita el prefijo html[data-theme="light"] (o su :where) de un selector. */
	private function sin_prefijo_claro( $s ) {
		return trim( preg_replace( '/^\s*(?::where\(\s*)?(?:html|:root)\[data-theme\s*=\s*["\']?light["\']?\]\s*\)?\s*/i', '', $s ) );
	}

	private function es_selector_claro( $s ) {
		return (bool) preg_match( '/^\s*(?::where\(\s*)?(?:html|:root)\[data-theme\s*=\s*["\']?light/i', $s );
	}

	/** Degradado (background / background-image) de una regla, o null. */
	private function degradado_de( $decls ) {
		$val = null;
		foreach ( $decls as $d ) {
			$p = strtolower( $d[0] );
			if ( 'background' !== $p && 'background-image' !== $p ) {
				continue;
			}
			$v = trim( $d[1] );
			if ( ! preg_match( '/gradient\s*\(/i', $v ) && preg_match( '/^var\(\s*(--[\w-]+)\s*\)$/', $v, $m ) && isset( $this->defs[ $m[1] ] ) ) {
				$v = trim( end( $this->defs[ $m[1] ] ) );
			}
			if ( preg_match( '/gradient\s*\(/i', $v ) ) {
				$val = $v;
			}
		}
		return $val;
	}

	private function tiene_clip_texto( $decls ) {
		foreach ( $decls as $d ) {
			$p = strtolower( $d[0] );
			if ( ( 'background-clip' === $p || '-webkit-background-clip' === $p ) && preg_match( '/\btext\b/i', $d[1] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * 1.ª pasada (claras = false): reglas con background-clip:text y su degradado.
	 * 2.ª pasada (claras = true): si la sección trae su propio degradado claro, se toma ese de referencia.
	 */
	private function recolectar_degradados( $nodos, $claras ) {
		foreach ( $nodos as $nodo ) {
			if ( 'grupo' === $nodo['tipo'] ) {
				$this->recolectar_degradados( $nodo['hijos'], $claras );
				continue;
			}
			if ( 'regla' !== $nodo['tipo'] || null === $nodo['decls'] ) {
				continue;
			}
			foreach ( $this->lista_selectores( $nodo['selector'] ) as $s ) {
				if ( $this->es_selector_claro( $s ) !== $claras ) {
					continue;
				}
				$clave = $this->normalizar( $this->sin_prefijo_claro( $s ) );
				if ( ! $claras && ! $this->tiene_clip_texto( $nodo['decls'] ) && ! isset( $this->texto_degradado[ $clave ] ) ) {
					continue;
				}
				if ( $claras && ! isset( $this->texto_degradado[ $clave ] ) ) {
					continue;
				}
				$g = $this->degradado_de( $nodo['decls'] );
				if ( $g ) {
					$this->texto_degradado[ $clave ] = $g;
				} elseif ( ! $claras && ! isset( $this->texto_degradado[ $clave ] ) ) {
					$this->texto_degradado[ $clave ] = '';
				}
			}
		}
	}

	private function recolectar_superficies( $nodos ) {
		foreach ( $nodos as $nodo ) {
			if ( 'grupo' === $nodo['tipo'] ) {
				$this->recolectar_superficies( $nodo['hijos'] );
				continue;
			}
			if ( 'regla' !== $nodo['tipo'] || null === $nodo['decls'] ) {
				continue;
			}
			foreach ( $nodo['decls'] as $d ) {
				$p = strtolower( $d[0] );
				if ( ! in_array( $p, array( 'background', 'background-color' ), true ) ) {
					continue;
				}
				if ( preg_match( '/gradient\s*\(|url\s*\(/i', $d[1] ) ) {
					continue;
				}
				$tokens = $this->tokens( $d[1] );
				if ( 1 !== count( $tokens ) ) {
					continue;
				}
				$cands = $this->candidatos( $tokens[0] );
				if ( ! $cands ) {
					continue;
				}
				$solido = true;
				foreach ( $cands as $c ) {
					if ( 'acento' !== $this->clase( $c ) || $c[3] < 0.6 ) {
						$solido = false;
					}
				}
				if ( $solido ) {
					foreach ( $this->lista_selectores( $nodo['selector'] ) as $s ) {
						$es_pseudo = (bool) preg_match( '/::?(before|after)\s*$/i', $s );
						if ( $es_pseudo && isset( $this->pseudo_pequenos[ $this->sin_estados( $s ) ] ) ) {
							continue; // Viñeta o marca pequeña: el texto no está encima.
						}
						$base                       = preg_replace( '/::?(before|after)\s*$/i', '', $s );
						$this->superficies[ $base ] = true;
					}
				}
			}
		}
	}

	/* =====================================================================
	 * Segundo recorrido: reconstrucción con las reglas claras
	 * ================================================================== */

	private function reconstruir( $nodos ) {
		$out = '';
		foreach ( $nodos as $nodo ) {
			switch ( $nodo['tipo'] ) {
				case 'texto':
					$out .= $nodo['texto'];
					break;
				case 'literal':
					$out .= $nodo['prelude'] . '{' . $nodo['cuerpo'] . '}';
					break;
				case 'grupo':
					$out .= $nodo['prelude'] . '{' . $this->reconstruir( $nodo['hijos'] ) . '}';
					break;
				case 'regla':
					$out .= $nodo['prelude'] . '{' . $nodo['cuerpo'] . '}' . $this->regla_clara( $nodo );
					break;
			}
		}
		return $out;
	}

	private function regla_clara( $nodo ) {
		if ( null === $nodo['decls'] || '' === $nodo['selector'] ) {
			return '';
		}
		$lista      = $this->lista_selectores( $nodo['selector'] );
		$libres     = array();
		$protegidos = array();
		foreach ( $lista as $s ) {
			if ( $this->texto_protegido( $s ) ) {
				$protegidos[] = $s;
			} else {
				$libres[] = $s;
			}
		}
		$out = '';
		if ( $libres ) {
			$out .= $this->bloque_claro( implode( ',', $libres ), $nodo['decls'], false );
		}
		if ( $protegidos ) {
			$out .= $this->bloque_claro( implode( ',', $protegidos ), $nodo['decls'], true );
		}
		$filtros = array();
		foreach ( $nodo['decls'] as $d ) {
			list( $prop, $valor, $imp ) = $d;
			$p = strtolower( $prop );
			if ( ( 'filter' === $p || '-webkit-filter' === $p ) && preg_match( '/invert\(\s*(1|100%)\s*\)/i', $valor ) ) {
				$sin       = trim( preg_replace( '/\s*invert\(\s*(1|100%)\s*\)\s*/i', ' ', $valor ) );
				$filtros[] = $prop . ':' . ( '' === $sin ? 'none' : $sin ) . ( $imp ? ' !important' : '' );
			}
		}
		// Variables con un trío RGB morado (--c: 60, 0, 128 para usar en rgb(var(--c) / .5)): light-dark() no aplica, va por selector.
		if ( ! empty( $this->op['azul'] ) ) {
			$trios = array();
			foreach ( $nodo['decls'] as $d ) {
				if ( 0 !== strpos( $d[0], '--' ) || ! preg_match( '/^\s*(\d{1,3})\s*[,\s]\s*(\d{1,3})\s*[,\s]\s*(\d{1,3})\s*$/', $d[1], $m ) ) {
					continue;
				}
				$c = array( (int) $m[1], (int) $m[2], (int) $m[3], 1 );
				if ( $this->es_morado( $c ) ) {
					$z       = $this->azulizar( $c );
					$sep     = false !== strpos( $d[1], ',' ) ? ', ' : ' ';
					$trios[] = $d[0] . ':' . implode( $sep, array( (int) round( $z[0] ), (int) round( $z[1] ), (int) round( $z[2] ) ) ) . ( $d[2] ? ' !important' : '' );
				}
			}
			if ( $trios ) {
				$sels = array();
				foreach ( $lista as $s ) {
					if ( ! $this->es_selector_claro( $s ) ) {
						$sels[] = self::PREFIJO_CLARO . $s . ':where(:not([data-ea-oscuro], [data-ea-oscuro] *))';
					}
				}
				if ( $sels ) {
					$out .= implode( ',', $sels ) . '{' . implode( ';', $trios ) . '}';
				}
			}
		}
		if ( ! empty( $this->op['vivos'] ) && ! $this->tiene_clip_texto( $nodo['decls'] ) ) {
			$out .= $this->resaltado_vivo( $lista, $nodo['decls'] );
		}
		if ( ! empty( $this->op['vivos'] ) && $this->tiene_clip_texto( $nodo['decls'] ) ) {
			foreach ( $lista as $s ) {
				if ( $this->es_selector_claro( $s ) ) {
					continue;
				}
				$clave = $this->normalizar( $s );
				if ( empty( $this->texto_degradado[ $clave ] ) ) {
					continue;
				}
				$vivo = $this->degradado_vivo( $this->texto_degradado[ $clave ] );
				if ( $vivo ) {
					$out .= self::PREFIJO_VIVO . $s . '{' . $vivo . '}';
				}
			}
		}
		if ( $filtros ) {
			$sels = array();
			foreach ( $lista as $s ) {
				if ( ! preg_match( '/^(html|:root)\b/i', $s ) ) {
					$sels[] = self::PREFIJO_CLARO . $s;
				}
			}
			if ( $sels ) {
				$out .= implode( ',', $sels ) . '{' . implode( ';', $filtros ) . '}';
			}
		}
		return $out;
	}

	/** Regla @supports con las declaraciones convertidas para un grupo de selectores. */
	private function bloque_claro( $selector, $decls, $texto_protegido ) {
		$nuevas         = array();
		$atajos_activos = array();

		foreach ( $decls as $d ) {
			list( $prop, $valor, $imp ) = $d;
			$p   = strtolower( $prop );
			$sfx = $imp ? ' !important' : '';
			if ( 0 === strpos( $p, '--' ) ) {
				// Variables con morados: pasan a azul (así también cambian los usos indirectos, p. ej. --c: var(--purpura)).
				$azul = empty( $this->op['azul'] ) ? null : $this->transformar_azul( $valor );
				if ( null !== $azul ) {
					$nuevas[] = $prop . ':' . $azul . $sfx;
				}
				continue;
			}
			$ctx   = isset( self::$contextos[ $p ] ) ? self::$contextos[ $p ] : null;
			$nuevo = null;
			if ( $ctx && ! ( 'texto' === $ctx && $texto_protegido ) ) {
				$nuevo = $this->transformar( $valor, $ctx );
			}
			if ( null !== $nuevo ) {
				$nuevas[] = $prop . ':' . $nuevo . $sfx;
				if ( in_array( $p, self::$atajos, true ) ) {
					$atajos_activos[] = $p;
				}
				continue;
			}
			// Propiedad larga posterior a un atajo convertido: se repite para que el atajo no la anule.
			foreach ( $atajos_activos as $a ) {
				if ( 0 === strpos( $p, $a . '-' ) ) {
					$nuevas[] = $prop . ':' . $valor . $sfx;
					break;
				}
			}
		}

		if ( ! $nuevas ) {
			return '';
		}
		return self::SOPORTE . '{' . $selector . '{' . implode( ';', $nuevas ) . '}}';
	}

	/** El texto de esta regla está sobre un fondo de acento (botón, pastilla seleccionada…): no se toca. */
	private function texto_protegido( $s ) {
		$sin_not = preg_replace( '/:not\((?:[^()]|\([^()]*\))*\)/i', '', $s );
		if ( preg_match( '/\[aria-(selected|pressed|checked)=["\']?true["\']?\]|\.is-lit\b/i', $sin_not ) ) {
			return true;
		}
		$base = preg_replace( '/::?(before|after)\s*$/i', '', $s );
		return isset( $this->superficies[ $base ] );
	}

	/* =====================================================================
	 * Valores y tokens de color
	 * ================================================================== */

	/** Devuelve el valor con los colores envueltos en light-dark(), o null si no cambia nada. */
	private function transformar( $valor, $ctx ) {
		$tokens = $this->tokens( $valor );
		if ( ! $tokens ) {
			return null;
		}
		$degradado  = (bool) preg_match( '/gradient\s*\(/i', $valor );
		$con_acento = (bool) preg_match( '/color-mix\s*\(/i', $valor );
		foreach ( $tokens as $k => $t ) {
			$tokens[ $k ]['cands'] = $this->candidatos( $t );
			if ( $tokens[ $k ]['cands'] ) {
				foreach ( $tokens[ $k ]['cands'] as $c ) {
					if ( 'acento' === $this->clase( $c ) && $c[3] >= 0.3 ) {
						$con_acento = true;
					}
				}
			}
		}
		$out    = '';
		$pos    = 0;
		$cambio = false;
		foreach ( $tokens as $t ) {
			$out .= substr( $valor, $pos, $t['ini'] - $pos );
			$pos  = $t['fin'];
			$txt  = substr( $valor, $t['ini'], $t['fin'] - $t['ini'] );
			$nuevo = null;
			if ( $t['cands'] ) {
				$res = array();
				foreach ( $t['cands'] as $c ) {
					$res[] = (string) $this->convertir_color( $c, $ctx, $con_acento, $degradado );
				}
				$res = array_values( array_unique( $res ) );
				if ( 1 === count( $res ) && '' !== $res[0] ) {
					$nuevo = $res[0];
				}
			}
			if ( null !== $nuevo ) {
				$out   .= 'light-dark(' . $nuevo . ', ' . $txt . ')';
				$cambio = true;
			} else {
				$out .= $txt;
			}
		}
		$out .= substr( $valor, $pos );
		return $cambio ? $out : null;
	}

	/** Encuentra los colores literales y las var() de un valor. */
	private function tokens( $v ) {
		$t = array();
		$n = strlen( $v );
		$i = 0;
		while ( $i < $n ) {
			$ch = $v[ $i ];
			if ( '"' === $ch || "'" === $ch ) {
				$i = $this->saltar_cadena( $v, $i );
				continue;
			}
			if ( '#' === $ch ) {
				if ( preg_match( '/\G#([0-9a-fA-F]+)/', $v, $m, 0, $i ) ) {
					$len = strlen( $m[1] );
					if ( in_array( $len, array( 3, 4, 6, 8 ), true ) ) {
						$c = $this->parsear_color( $m[0] );
						if ( $c ) {
							$t[] = array( 'ini' => $i, 'fin' => $i + strlen( $m[0] ), 'tipo' => 'lit', 'color' => $c );
						}
					}
					$i += strlen( $m[0] );
					continue;
				}
				$i++;
				continue;
			}
			if ( ctype_alpha( $ch ) || ( '-' === $ch && $i + 1 < $n && ( ctype_alpha( $v[ $i + 1 ] ) || '-' === $v[ $i + 1 ] ) ) ) {
				// Un identificador pegado a un número (12px, 1e3) no es un color.
				if ( $i > 0 && ( ctype_digit( $v[ $i - 1 ] ) || '.' === $v[ $i - 1 ] ) ) {
					preg_match( '/\G[\w-]+/', $v, $m, 0, $i );
					$i += max( 1, strlen( $m[0] ) );
					continue;
				}
				preg_match( '/\G-*[A-Za-z_][\w-]*/', $v, $m, 0, $i );
				$id = $m[0];
				$j  = $i + strlen( $id );
				$nombre = strtolower( $id );
				if ( $j < $n && '(' === $v[ $j ] ) {
					$fin = $this->cierre_parentesis( $v, $j );
					if ( in_array( $nombre, array( 'rgb', 'rgba', 'hsl', 'hsla' ), true ) ) {
						$c = $this->parsear_color( substr( $v, $i, $fin + 1 - $i ) );
						if ( $c ) {
							$t[] = array( 'ini' => $i, 'fin' => $fin + 1, 'tipo' => 'lit', 'color' => $c );
						}
						$i = $fin + 1;
						continue;
					}
					if ( 'var' === $nombre ) {
						list( $vn, $fb ) = $this->partir_var( substr( $v, $j + 1, $fin - $j - 1 ) );
						$t[] = array( 'ini' => $i, 'fin' => $fin + 1, 'tipo' => 'var', 'nombre' => $vn, 'fallback' => $fb );
						$i   = $fin + 1;
						continue;
					}
					if ( in_array( $nombre, array( 'url', 'color-mix', 'light-dark', 'env', 'attr', 'image-set', '-webkit-image-set', 'element', 'calc', 'min', 'max', 'clamp', 'cubic-bezier', 'steps' ), true ) ) {
						$i = $fin + 1;
						continue;
					}
					$i = $j + 1; // Función contenedora (degradados, drop-shadow…): se recorre por dentro.
					continue;
				}
				if ( isset( self::$nombres[ $nombre ] ) ) {
					$t[] = array( 'ini' => $i, 'fin' => $j, 'tipo' => 'lit', 'color' => self::$nombres[ $nombre ] );
				}
				$i = $j;
				continue;
			}
			$i++;
		}
		return $t;
	}

	private function partir_var( $dentro ) {
		$nivel = 0;
		$n     = strlen( $dentro );
		for ( $i = 0; $i < $n; $i++ ) {
			$c = $dentro[ $i ];
			if ( '(' === $c ) {
				$nivel++;
			} elseif ( ')' === $c ) {
				$nivel--;
			} elseif ( ',' === $c && 0 === $nivel ) {
				return array( trim( substr( $dentro, 0, $i ) ), trim( substr( $dentro, $i + 1 ) ) );
			}
		}
		return array( trim( $dentro ), null );
	}

	/** Colores posibles de un token (un literal tiene uno; una variable puede tener varios). */
	private function candidatos( $t, $prof = 0 ) {
		if ( 'lit' === $t['tipo'] ) {
			return array( $t['color'] );
		}
		return $this->resolver_var( $t['nombre'], $t['fallback'], $prof );
	}

	private function resolver_var( $nombre, $fallback, $prof ) {
		if ( $prof > 6 ) {
			return null;
		}
		$cands = array();
		if ( isset( $this->defs[ $nombre ] ) ) {
			foreach ( $this->defs[ $nombre ] as $v ) {
				$r = $this->resolver_valor( $v, $prof + 1 );
				if ( null === $r ) {
					return null;
				}
				$cands = array_merge( $cands, $r );
			}
		}
		if ( null !== $fallback && '' !== $fallback ) {
			$r = $this->resolver_valor( $fallback, $prof + 1 );
			if ( null === $r ) {
				return null;
			}
			$cands = array_merge( $cands, $r );
		}
		return $cands ? $cands : null;
	}

	private function resolver_valor( $v, $prof ) {
		$v      = trim( $v );
		$tokens = $this->tokens( $v );
		if ( 1 !== count( $tokens ) || 0 !== $tokens[0]['ini'] || strlen( $v ) !== $tokens[0]['fin'] ) {
			return null; // No es un color simple (degradado, número, etc.).
		}
		return $this->candidatos( $tokens[0], $prof );
	}

	/* =====================================================================
	 * Colores
	 * ================================================================== */

	public function parsear_color( $txt ) {
		$t = strtolower( trim( $txt ) );
		if ( isset( self::$nombres[ $t ] ) ) {
			return self::$nombres[ $t ];
		}
		if ( '' !== $t && '#' === $t[0] ) {
			$h = substr( $t, 1 );
			if ( ! ctype_xdigit( $h ) ) {
				return null;
			}
			if ( 3 === strlen( $h ) || 4 === strlen( $h ) ) {
				$h = preg_replace( '/(.)/', '$1$1', $h );
			}
			if ( 6 === strlen( $h ) ) {
				$h .= 'ff';
			}
			if ( 8 !== strlen( $h ) ) {
				return null;
			}
			return array( hexdec( substr( $h, 0, 2 ) ), hexdec( substr( $h, 2, 2 ) ), hexdec( substr( $h, 4, 2 ) ), round( hexdec( substr( $h, 6, 2 ) ) / 255, 3 ) );
		}
		if ( ! preg_match( '/^(rgba?|hsla?)\((.*)\)$/s', $t, $m ) ) {
			return null;
		}
		$args = preg_split( '/[\s,\/]+/', trim( $m[2] ), -1, PREG_SPLIT_NO_EMPTY );
		if ( count( $args ) < 3 ) {
			return null;
		}
		foreach ( $args as $a ) {
			if ( ! preg_match( '/^-?[\d.]+(%|deg)?$/', $a ) ) {
				return null;
			}
		}
		$alfa = 1;
		if ( isset( $args[3] ) ) {
			$alfa = '%' === substr( $args[3], -1 ) ? floatval( $args[3] ) / 100 : floatval( $args[3] );
		}
		if ( 0 === strpos( $m[1], 'rgb' ) ) {
			$rgb = array();
			for ( $k = 0; $k < 3; $k++ ) {
				$rgb[] = '%' === substr( $args[ $k ], -1 ) ? floatval( $args[ $k ] ) * 2.55 : floatval( $args[ $k ] );
			}
			return array( $rgb[0], $rgb[1], $rgb[2], $alfa );
		}
		$rgb = $this->hsl_a_rgb( floatval( $args[0] ), floatval( $args[1] ) / 100, floatval( $args[2] ) / 100 );
		return array( $rgb[0], $rgb[1], $rgb[2], $alfa );
	}

	private function a_hsl( $c ) {
		$r   = $c[0] / 255;
		$g   = $c[1] / 255;
		$b   = $c[2] / 255;
		$max = max( $r, $g, $b );
		$min = min( $r, $g, $b );
		$l   = ( $max + $min ) / 2;
		$h   = 0;
		$s   = 0;
		$d   = $max - $min;
		if ( $d > 0 ) {
			$s = $d / ( 1 - abs( 2 * $l - 1 ) );
			if ( $max === $r ) {
				$h = 60 * fmod( ( $g - $b ) / $d, 6 );
			} elseif ( $max === $g ) {
				$h = 60 * ( ( $b - $r ) / $d + 2 );
			} else {
				$h = 60 * ( ( $r - $g ) / $d + 4 );
			}
			if ( $h < 0 ) {
				$h += 360;
			}
		}
		return array( $h, min( 1, $s ), $l );
	}

	private function hsl_a_rgb( $h, $s, $l ) {
		$c  = ( 1 - abs( 2 * $l - 1 ) ) * $s;
		$x  = $c * ( 1 - abs( fmod( $h / 60, 2 ) - 1 ) );
		$m  = $l - $c / 2;
		$hh = fmod( $h, 360 );
		if ( $hh < 60 ) {
			$rgb = array( $c, $x, 0 );
		} elseif ( $hh < 120 ) {
			$rgb = array( $x, $c, 0 );
		} elseif ( $hh < 180 ) {
			$rgb = array( 0, $c, $x );
		} elseif ( $hh < 240 ) {
			$rgb = array( 0, $x, $c );
		} elseif ( $hh < 300 ) {
			$rgb = array( $x, 0, $c );
		} else {
			$rgb = array( $c, 0, $x );
		}
		return array( ( $rgb[0] + $m ) * 255, ( $rgb[1] + $m ) * 255, ( $rgb[2] + $m ) * 255 );
	}

	/**
	 * base   = negro, grises oscuros y la familia del azul corporativo (#000687): fondos de sección.
	 * luz    = blancos y colores muy claros: textos y líneas.
	 * acento = el resto: los secundarios de la marca. Se conservan.
	 */
	private function clase( $c ) {
		list( $h, $s, $l ) = $this->a_hsl( $c );
		$neutro = $s < 0.18;
		if ( $l < 0.09 ) {
			return 'base';
		}
		if ( $neutro && $l < 0.3 ) {
			return 'base';
		}
		if ( ! $neutro && $h >= 215 && $h <= 250 && $l < 0.33 ) {
			return 'base';
		}
		if ( $l > 0.75 || ( $neutro && $l > 0.6 ) ) {
			return 'luz';
		}
		return 'acento';
	}

	private function convertir_color( $c, $ctx, $con_acento, $degradado ) {
		$azul = false;
		if ( ! empty( $this->op['azul'] ) && $this->es_morado( $c ) ) {
			$c    = $this->azulizar( $c );
			$azul = true;
			if ( $c[3] < 1 && ( $degradado || 'sombra' === $ctx ) ) {
				return $this->formato( $this->azul_suave( $c ) );
			}
		}
		$r = $this->convertir_color_base( $c, $ctx, $con_acento, $degradado );
		if ( null === $r && $azul ) {
			$r = $this->formato( $c );
		}
		return $r;
	}

	/* ---------- Morados -> azul ---------- */

	/** Valor de una variable con sus morados literales envueltos en light-dark(azul, morado). */
	private function transformar_azul( $valor ) {
		$tokens = $this->tokens( $valor );
		$out    = '';
		$pos    = 0;
		$cambio = false;
		foreach ( $tokens as $t ) {
			if ( 'lit' !== $t['tipo'] || ! $this->es_morado( $t['color'] ) ) {
				continue;
			}
			$c      = $this->azul_suave( $this->azulizar( $t['color'] ) );
			$out   .= substr( $valor, $pos, $t['ini'] - $pos ) . 'light-dark(' . $this->formato( $c ) . ', ' . substr( $valor, $t['ini'], $t['fin'] - $t['ini'] ) . ')';
			$pos    = $t['fin'];
			$cambio = true;
		}
		return $cambio ? $out . substr( $valor, $pos ) : null;
	}

	/** Brillos translúcidos: azul claro y más suaves (en blanco un azul intenso se ve como mancha). */
	private function azul_suave( $c ) {
		if ( $c[3] >= 1 ) {
			return $c;
		}
		list( $h, $s, $l ) = $this->a_hsl( $c );
		$rgb    = $this->hsl_a_rgb( $h, $s, max( 0.68, $l ) );
		$brillo = max( 0, min( 1, (float) $this->op['brillo'] ) );
		return array( $rgb[0], $rgb[1], $rgb[2], $c[3] * $brillo );
	}

	private function es_morado( $c ) {
		list( $h, $s ) = $this->a_hsl( $c );
		return $h >= 252 && $h <= 305 && $s >= 0.3;
	}

	/** Mismo color en el tono del azul brillante (#002AFF); los morados oscuros suben a ese azul. */
	private function azulizar( $c ) {
		list( , $s, $l ) = $this->a_hsl( $c );
		$rgb = $this->hsl_a_rgb( 230, $s, max( 0.5, $l ) );
		return array( $rgb[0], $rgb[1], $rgb[2], $c[3] );
	}

	/* ---------- Títulos con degradado: versión viva ---------- */

	/** Color de título vivo sobre blanco: saturado, sin irse a café ni a pastel. */
	private function vivo( $c ) {
		if ( ! empty( $this->op['azul'] ) && $this->es_morado( $c ) ) {
			$c = $this->azulizar( $c );
		}
		list( $h, $s, $l ) = $this->a_hsl( $c );
		if ( $s < 0.18 ) {
			return $l > 0.6 ? array( $this->tinta[0], $this->tinta[1], $this->tinta[2], $c[3] ) : $c;
		}
		$objetivo = (float) $this->op['contraste_vivo'];
		// Ya es vivo (p. ej. #002AFF): se deja igual.
		if ( $s >= 0.95 && $l >= 0.42 && $l <= 0.6 && $this->contraste_blanco( $c ) >= $objetivo ) {
			return $c;
		}
		// Amarillos -> naranja: un amarillo oscurecido se ve café.
		if ( $h >= 36 && $h <= 72 ) {
			$h = 30 + ( $h - 36 ) * 0.2;
		}
		$l   = 0.56;
		$rgb = $this->hsl_a_rgb( $h, 1, $l );
		while ( $l > 0.2 && $this->contraste_blanco( $rgb ) < $objetivo ) {
			$l  -= 0.01;
			$rgb = $this->hsl_a_rgb( $h, 1, $l );
		}
		return array( $rgb[0], $rgb[1], $rgb[2], $c[3] );
	}

	/** Palabra resaltada de un título con color sólido (h2 em, .titulo strong…): mismo trato vivo. */
	private function resaltado_vivo( $lista, $decls ) {
		$color = null;
		foreach ( $decls as $d ) {
			if ( 'color' === strtolower( $d[0] ) ) {
				$color = $d[1];
			}
		}
		if ( null === $color ) {
			return '';
		}
		$tokens = $this->tokens( $color );
		if ( 1 !== count( $tokens ) ) {
			return '';
		}
		$cands = $this->candidatos( $tokens[0] );
		if ( ! $cands || 1 !== count( $cands ) || 'acento' !== $this->clase( $cands[0] ) || $cands[0][3] < 0.9 ) {
			return '';
		}
		$sels = array();
		foreach ( $lista as $s ) {
			if ( $this->es_selector_claro( $s ) || $this->texto_protegido( $s ) ) {
				continue;
			}
			// Último compuesto = em/strong/mark/b/i (o un span "destacado"), dentro de un título.
			$partes = preg_split( '/\s*[\s>+~]\s*/', trim( $this->sin_estados( $s ) ) );
			$ultimo = end( $partes );
			$antes  = implode( ' ', array_slice( $partes, 0, -1 ) );
			if ( preg_match( '/^(em|strong|mark|b|i)\b|destac|resalt|acento|highlight/i', $ultimo ) && preg_match( '/titul|title|heading|\bh[1-3]\b/i', $antes ) ) {
				$sels[] = self::PREFIJO_VIVO . $s;
			}
		}
		if ( ! $sels ) {
			return '';
		}
		return implode( ',', $sels ) . '{color:' . $this->formato( $this->vivo( $cands[0] ) ) . '}';
	}

	/** Declaraciones claras para un título en degradado: colores vivos, mezcla HSL y un brillo suave. */
	private function degradado_vivo( $valor ) {
		$tokens = $this->tokens( $valor );
		if ( ! $tokens ) {
			return null;
		}
		$out  = '';
		$pos  = 0;
		$suma = array( 0, 0, 0 );
		$n    = 0;
		foreach ( $tokens as $t ) {
			$cands = $this->candidatos( $t );
			if ( ! $cands ) {
				return null;
			}
			$v    = $this->vivo( $cands[0] );
			$out .= substr( $valor, $pos, $t['ini'] - $pos ) . $this->formato( $v );
			$pos  = $t['fin'];
			if ( $v[3] > 0.5 ) {
				$suma = array( $v[0], $v[1], $v[2] ); // El brillo toma el último color del degradado.
				$n    = 1;
			}
		}
		$out .= substr( $valor, $pos );
		// Mezcla en HSL: conserva la saturación, así entre verde y naranja pasa por un lima vivo y no por verde oliva.
		// Navegadores sin soporte descartan esa línea y se quedan con la anterior.
		$mezcla = preg_replace_callback(
			'/\b((?:repeating-)?linear-gradient\()\s*([^,]*),/i',
			function ( $m ) {
				$primero = trim( $m[2] );
				if ( preg_match( '/^(-?[\d.]+(deg|turn|rad|grad)|to\s)/i', $primero ) ) {
					return $m[1] . 'in hsl ' . $primero . ',';
				}
				return $m[1] . 'in hsl, ' . $primero . ',';
			},
			$out
		);
		$decl = 'background-image:' . $out . ';background-image:' . $mezcla;
		if ( $n ) {
			$decl .= ';filter:drop-shadow(0 0 .28em ' . $this->formato( array( $suma[0], $suma[1], $suma[2], 0.22 ) ) . ')';
		}
		return $decl;
	}

	private function convertir_color_base( $c, $ctx, $con_acento, $degradado ) {
		$clase = $this->clase( $c );
		$brillo = max( 0, min( 1, (float) $this->op['brillo'] ) );
		switch ( $ctx ) {
			case 'fondo':
				if ( 'base' === $clase ) {
					return $this->formato( $this->base_a_claro( $c ) );
				}
				if ( 'luz' === $clase ) {
					return $con_acento ? null : $this->formato( $this->luz_a_oscuro( $c ) );
				}
				if ( $degradado && $c[3] < 0.6 && $brillo < 1 ) {
					return $this->formato( array( $c[0], $c[1], $c[2], $c[3] * $brillo ) );
				}
				return null;
			case 'texto':
				if ( 'luz' === $clase ) {
					list( , $s ) = $this->a_hsl( $c );
					if ( $s < 0.18 ) {
						return $this->formato( array( $this->tinta[0], $this->tinta[1], $this->tinta[2], $c[3] ) );
					}
				}
				return $this->asegurar_contraste( $c );
			case 'borde':
				if ( 'luz' === $clase ) {
					return $this->formato( $this->luz_a_oscuro( $c ) );
				}
				return null;
			case 'relleno':
				if ( 'base' === $clase ) {
					return $this->formato( $this->base_a_claro( $c ) );
				}
				if ( 'luz' === $clase ) {
					return $this->formato( $this->luz_a_oscuro( $c ) );
				}
				return null;
			case 'sombra':
				if ( 'luz' === $clase || $brillo >= 1 ) {
					return null;
				}
				return $this->formato( array( $c[0], $c[1], $c[2], $c[3] * $brillo ) );
		}
		return null;
	}

	/** Fondo oscuro -> blanco (neutros) o tinte azul muy claro (familia del azul corporativo). */
	private function base_a_claro( $c ) {
		list( $h, $s, $l ) = $this->a_hsl( $c );
		if ( $s < 0.18 || $l < 0.02 ) {
			return array( $this->claro[0], $this->claro[1], $this->claro[2], $c[3] );
		}
		$rgb = $this->hsl_a_rgb( $h, min( $s, 0.6 ), 1 - $l * 0.3 );
		return array( $rgb[0], $rgb[1], $rgb[2], $c[3] );
	}

	/** Color claro -> tinta (neutros) o el mismo tono oscurecido. */
	private function luz_a_oscuro( $c ) {
		list( $h, $s, $l ) = $this->a_hsl( $c );
		if ( $s < 0.18 ) {
			return array( $this->tinta[0], $this->tinta[1], $this->tinta[2], $c[3] );
		}
		$rgb = $this->hsl_a_rgb( $h, $s, max( 0.12, min( 0.3, 1 - $l ) ) );
		return array( $rgb[0], $rgb[1], $rgb[2], $c[3] );
	}

	/** Oscurece un color de texto lo justo para que se lea sobre blanco. Null si ya se lee. */
	private function asegurar_contraste( $c ) {
		if ( $c[3] < 0.35 ) {
			return null; // Decorativo.
		}
		$objetivo = (float) $this->op['contraste'];
		if ( $this->contraste_blanco( $c ) >= $objetivo ) {
			return null;
		}
		list( $h, $s, $l ) = $this->a_hsl( $c );
		$rgb = array( $c[0], $c[1], $c[2] );
		while ( $l > 0.08 ) {
			$l  -= 0.02;
			$rgb = $this->hsl_a_rgb( $h, $s, $l );
			if ( $this->contraste_blanco( $rgb ) >= $objetivo ) {
				break;
			}
		}
		return $this->formato( array( $rgb[0], $rgb[1], $rgb[2], $c[3] ) );
	}

	private function contraste_blanco( $c ) {
		$lin = array();
		for ( $k = 0; $k < 3; $k++ ) {
			$v     = $c[ $k ] / 255;
			$lin[] = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
		}
		$lum = 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
		return 1.05 / ( $lum + 0.05 );
	}

	private function formato( $c ) {
		$r = (int) round( max( 0, min( 255, $c[0] ) ) );
		$g = (int) round( max( 0, min( 255, $c[1] ) ) );
		$b = (int) round( max( 0, min( 255, $c[2] ) ) );
		$a = round( max( 0, min( 1, $c[3] ) ), 3 );
		if ( $a >= 1 ) {
			return sprintf( '#%02X%02X%02X', $r, $g, $b );
		}
		return 'rgba(' . $r . ', ' . $g . ', ' . $b . ', ' . rtrim( rtrim( sprintf( '%.3F', $a ), '0' ), '.' ) . ')';
	}

	/* =====================================================================
	 * Atributos SVG (fill, stroke, stop-color)
	 * ================================================================== */

	public function svg_atributos( $m ) {
		$attrs  = $m[2];
		$nuevos = array();
		if ( preg_match_all( '#\s(fill|stroke|stop-color)\s*=\s*"([^"]*)"#i', $attrs, $mm, PREG_SET_ORDER ) ) {
			foreach ( $mm as $a ) {
				$c = $this->parsear_color( $a[2] );
				if ( ! $c ) {
					continue;
				}
				$prop  = strtolower( $a[1] );
				$nuevo = $this->convertir_color( $c, 'stop-color' === $prop ? 'fondo' : 'relleno', false, false );
				if ( null !== $nuevo ) {
					$nuevos[] = $prop . ':light-dark(' . $nuevo . ', ' . trim( $a[2] ) . ')';
				}
			}
		}
		if ( ! $nuevos ) {
			return $m[0];
		}
		$decl = implode( ';', $nuevos );
		if ( preg_match( '#\sstyle\s*=\s*"#i', $attrs ) ) {
			$attrs = preg_replace_callback(
				'#(\sstyle\s*=\s*")([^"]*)"#i',
				function ( $s ) use ( $decl ) {
					return $s[1] . rtrim( $s[2], '; ' ) . ';' . $decl . '"';
				},
				$attrs,
				1
			);
		} else {
			$attrs .= ' style="' . $decl . '"';
		}
		return '<' . $m[1] . $attrs . $m[3] . '>';
	}
}
