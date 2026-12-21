<?php
/**
 * The cleaning itself: find imported products, get Polish copy from Claude,
 * validate it, apply it, and keep a backup so it can be undone.
 *
 * @package 2ace-product-cleaner
 */

defined( 'ABSPATH' ) || exit;

class ACE_PC_Cleaner {

	const MARKER = '_aliclean';
	const BACKUP = '_aliclean_backup';
	const FAILS  = '_aliclean_fails';
	const FAIL_AT = '_aliclean_fail_at';
	const FAIL_MSG = '_aliclean_fail_msg';
	const MAX_AUTO_TRIES = 3;

	/* ------------------------------------------------------------------
	 * Which products
	 * ---------------------------------------------------------------- */

	/** Is this product an AliExpress import? */
	public static function is_import( $product ) {
		$sku = trim( (string) $product->get_sku() );
		if ( preg_match( '/^\d{13,}$/', $sku ) ) {
			return true;
		}
		foreach ( array_keys( get_post_meta( $product->get_id() ) ) as $key ) {
			$k = strtolower( $key );
			if ( false !== strpos( $k, 'aliexpress' ) || false !== strpos( $k, 'ald' ) ) {
				return true;
			}
		}
		return false;
	}

	/** Own products are never touched. */
	public static function is_protected( $product ) {
		$sku = (string) $product->get_sku();
		return 0 === strpos( $sku, 'RMF-' ) || 0 === stripos( $sku, 'lig' );
	}

	public static function is_cleaned( $id ) {
		return '' !== (string) get_post_meta( $id, self::MARKER, true );
	}

	/**
	 * Imports that still wait for cleaning.
	 *
	 * @param int $limit      How many (0 = all).
	 * @param int  $min_age Skip products changed in the last N seconds (an import may still be running).
	 * @param bool $auto    True for the automatic run: skips products that failed 3 times, and waits 30 minutes
	 *                      after a failure, so one bad product never blocks the others or burns API credit.
	 * @return int[] Product ids, oldest first.
	 */
	public static function waiting( $limit = 0, $min_age = 0, $auto = false ) {
		$args = array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( array( 'key' => self::MARKER, 'compare' => 'NOT EXISTS' ) ),
		);
		if ( $min_age ) {
			$args['date_query'] = array( array( 'column' => 'post_modified_gmt', 'before' => gmdate( 'Y-m-d H:i:s', time() - $min_age ) ) );
		}
		$out = array();
		foreach ( get_posts( $args ) as $id ) {
			if ( $auto ) {
				$fails = (int) get_post_meta( $id, self::FAILS, true );
				if ( $fails >= self::MAX_AUTO_TRIES || ( $fails && time() - (int) get_post_meta( $id, self::FAIL_AT, true ) < 1800 ) ) {
					continue;
				}
			}
			$p = wc_get_product( $id );
			if ( $p && self::is_import( $p ) && ! self::is_protected( $p ) ) {
				$out[] = $id;
				if ( $limit && count( $out ) >= $limit ) {
					break;
				}
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Source data (what Claude sees)
	 * ---------------------------------------------------------------- */

	private static function strip_html( $html, $limit = 7000 ) {
		$s = preg_replace( '#<(script|style)[^>]*>.*?</\1>#si', ' ', (string) $html );
		$s = preg_replace( '#</(li|p|tr|h\d|div)>|<br\s*/?>#i', "\n", $s );
		$s = wp_strip_all_tags( $s );
		$s = html_entity_decode( $s, ENT_QUOTES, 'UTF-8' );
		$s = preg_replace( '/[ \t\xC2\xA0]+/', ' ', $s );
		$s = preg_replace( "/\n\s*\n+/", "\n", $s );
		return mb_substr( trim( $s ), 0, $limit );
	}

	private static function is_origin_label( $label ) {
		return (bool) preg_match( '/ships?\s*from|shipping\s*from|origin/i', $label );
	}

	/**
	 * Normalised view of the product's attributes: label => [key, options(name list), slug_to_name].
	 */
	private static function read_attributes( $product ) {
		$out = array();
		foreach ( $product->get_attributes() as $key => $attr ) {
			$name = $attr->get_name();
			if ( $attr->is_taxonomy() ) {
				$terms = wc_get_product_terms( $product->get_id(), $name, array( 'fields' => 'all' ) );
				$map   = array();
				foreach ( $terms as $t ) {
					$map[ $t->slug ] = $t->name;
				}
				$label   = wc_attribute_label( $name );
				if ( $label === $name ) { // Label not registered: build a readable one from the slug.
					$label = ucwords( str_replace( '-', ' ', preg_replace( '/^pa_/', '', $name ) ) );
				}
				$options = array_values( $map );
			} else {
				$label   = $name;
				$options = array_values( $attr->get_options() );
				$map     = array();
				foreach ( $options as $o ) {
					$map[ $o ] = $o;
				}
			}
			$out[ $label ] = array( 'key' => $key, 'options' => $options, 'map' => $map, 'variation' => $attr->get_variation() );
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Claude
	 * ---------------------------------------------------------------- */

	private static function prompt() {
		return <<<'TXT'
Jesteś redaktorem sklepu internetowego (polski sklep z elektroniką i oświetleniem).
Na podstawie danych źródłowych produktu przygotuj polskie opisy. Zwróć WYŁĄCZNIE jeden obiekt JSON, bez komentarza i bez ``` .

ZASADY (bezwzględne):
- Wszystko po polsku. Używaj WYŁĄCZNIE faktów z opisu źródłowego i atrybutów. Niczego nie wymyślaj. Brak danych = pomiń.
- Bez obietnic dostawy, bez gwarancji, bez certyfikatów i norm (CE, FCC, RoHS itp.), nawet jeśli są w źródle.
- Usuń nazwy sprzedawców i marek ze źródła (pole "Brand Name", nazwy w opisie), numery modeli, kraj pochodzenia, wzmianki o AliExpress i Chinach, nazwy aplikacji sprzedawcy.
- Pomiń nieprecyzyjne "zakresy" z filtrów (np. Luminous Flux 60-249, Wattage 0-5W) i dane sprzeczne. Przy sprzecznych wartościach wybierz ostrożniejszą i opisz to w "notes".
- Tytuł: 45-65 znaków, bez słów pisanych WIELKIMI literami (akronimy typu LED, RGB, USB, IP65 są dozwolone), bez upychania słów kluczowych.
- Zmiana nazw atrybutów: Color->Kolor, Emitting Color->Kolor światła, Size->Rozmiar, Length->Długość, Wattage->Moc, Plug Type->Wtyczka, Material->Materiał, Shape->Kształt, Voltage->Napięcie, Quantity->Ilość. WAŻNE: jeśli wartości atrybutu wyraźnie nie pasują do jego nazwy (np. "Emitting Color" zawiera długości rolek, "Wattage" zawiera "100M 800LED"), nazwij go według rzeczywistej zawartości i napisz o tym w "notes".
- Atrybuty "Ships From"/"Shipping From"/"Origin" pomiń w "attrs" (usuwa je wtyczka).
- Każdą wartość każdego zachowanego atrybutu przetłumacz na polski (np. "Warm White" -> "Ciepła biel", "EU Plug" -> "EU"). Podaj wszystkie wartości z listy, bez wyjątku.
- Atrybut zawierający tylko nieprecyzyjny zakres z filtra (np. Wattage "0-5W") albo dane sprzeczne: ustaw {"drop": true} (atrybut zostanie usunięty ze sklepu).
- Atrybut z jedną wartością u wszystkich wariantów ustaw "variation": false, chyba że jest jedynym atrybutem produktu - wtedy true.
- KATEGORIA: wybierz kategorię według tego, czym produkt NAPRAWDĘ jest (nie według słów w tytule). Lista istniejących kategorii jest w "existing_categories". Użyj istniejącej, jeśli pasuje. Jeśli żadna nie pasuje, zaproponuj nową: polska nazwa w liczbie mnogiej, 1-3 słowa, bez nazw marek; maksymalnie 3 poziomy ["Kategoria główna", "Podkategoria", "Węższa podkategoria"], np. ["Sport i turystyka", "Camping", "Materace i maty"]. Wybierz szeroką kategorię główną (np. "Zabawki i gry", "Oświetlenie", "Sport i turystyka") i, jeśli sensowne, węższą podkategorię, a trzeci poziom tylko gdy w danej podkategorii jest wyraźna grupa produktów (np. materace, pompki, krzesła). Nie twórz kategorii dla pojedynczego produktu, jeśli pasuje szersza istniejąca. KATALOG KATEGORII: jeśli w danych jest lista "category_catalog", kategoria główna MUSI być dokładnie jedną z głównych kategorii z tej listy (pisownia jak na liście). Podkategorię też wybierz z tej listy, jeśli pasuje; nową podkategorię (poziom 2 lub 3) zaproponuj tylko pod kategorią główną z listy, gdy żadna z listy nie pasuje. Nigdy nie twórz nowej kategorii głównej. Gdy nic nie pasuje, użyj "Inne produkty".
- MARKA (pole "brand"): podaj nazwę marki/producenta DOKŁADNIE tak, jak jest zapisana w źródle (pole "Brand Name" albo pierwsze słowo/słowa tytułu, gdy to wyraźnie marka), tylko do filtra marek w sklepie. Zwróć null, gdy: brak marki, wartość to "NoEnName", "No Brand", "Generic", "OEM", "Other", nazwa sklepu/sprzedawcy (Store, Shop, Official, Trading, Ltd), nazwa kraju, albo nie masz pewności. Nie zgaduj i nie twórz marek. Lista marek już istniejących w sklepie jest w "existing_brands": jeśli to ta sama marka, użyj dokładnie jej pisowni. Marki NIE wpisuj do tytułu ani opisu (zakaz wyżej obowiązuje).

FORMAT ODPOWIEDZI:
{
 "title": "...",
 "short_bullets": ["4-6 punktów, każdy max 10 słów"],
 "intro": "2-3 zdania wstępu",
 "features": ["3-8 najważniejszych cech"],
 "spec_rows": [["Nazwa parametru","Wartość"]],
 "tags": ["3-5 polskich tagów"],
 "category": ["Kategoria główna", "Podkategoria (opcjonalnie)", "Węższa podkategoria (opcjonalnie)"],
 "brand": "Nazwa marki ze źródła albo null",
 "attrs": { "<oryginalna nazwa atrybutu>": {"name": "polska nazwa", "variation": true, "values": {"<oryginalna wartość>": "<polska wartość>"}} },
 "notes": ["krótko: sprzeczności, pominięte dane, zmiany nazw wbrew liście"]
}
(spec_rows: tabela Specyfikacja, min. 3 wiersze, tylko potwierdzone dane. Dla atrybutu do usunięcia: "<nazwa>": {"drop": true}.)

DANE ŹRÓDŁOWE:

TXT;
	}

	/* ------------------------------------------------------------------
	 * The AI provider (DeepSeek by default, or Anthropic Claude)
	 * ---------------------------------------------------------------- */

	/** One HTTP call to the provider. Returns the decoded JSON body or throws with the provider's own message. */
	private static function http( $o, $method, $path, $body = null ) {
		if ( 'anthropic' === $o['provider'] ) {
			$url     = 'https://api.anthropic.com' . $path;
			$headers = array( 'x-api-key' => $o['api_key'], 'anthropic-version' => '2023-06-01', 'content-type' => 'application/json' );
		} else {
			$url     = 'https://api.deepseek.com' . $path;
			$headers = array( 'Authorization' => 'Bearer ' . $o['api_key'], 'content-type' => 'application/json' );
		}
		$args = array( 'method' => $method, 'timeout' => 150, 'headers' => $headers );
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			throw new Exception( $res->get_error_message() );
		}
		$code = wp_remote_retrieve_response_code( $res );
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 ) {
			$msg = isset( $json['error']['message'] ) ? $json['error']['message'] : 'HTTP ' . $code;
			throw new Exception( ( 'anthropic' === $o['provider'] ? 'Claude API: ' : 'DeepSeek API: ' ) . $msg );
		}
		return is_array( $json ) ? $json : array();
	}

	/** Model ids the key can use. */
	public static function list_models( $o ) {
		$j   = self::http( $o, 'GET', 'anthropic' === $o['provider'] ? '/v1/models' : '/models' );
		$ids = array();
		foreach ( isset( $j['data'] ) ? $j['data'] : array() as $m ) {
			if ( ! empty( $m['id'] ) ) {
				$ids[] = $m['id'];
			}
		}
		return $ids;
	}

	/** The model to use: the one typed in settings, else (DeepSeek) the cheapest-looking one the account offers. */
	public static function model( $o ) {
		if ( '' !== $o['model'] ) {
			return $o['model'];
		}
		if ( 'anthropic' === $o['provider'] ) {
			return 'claude-sonnet-5-5';
		}
		$cached = get_transient( 'ace_pc_model' );
		if ( $cached ) {
			return $cached;
		}
		$pick = 'deepseek-chat';
		try {
			$ids = self::list_models( $o );
			foreach ( array( '/flash/i', '/chat/i' ) as $re ) {
				foreach ( $ids as $id ) {
					if ( preg_match( $re, $id ) ) {
						$pick = $id;
						break 2;
					}
				}
			}
			if ( 'deepseek-chat' === $pick && $ids && ! in_array( $pick, $ids, true ) ) {
				foreach ( $ids as $id ) {
					if ( ! preg_match( '/reason|pro/i', $id ) ) {
						$pick = $id;
						break;
					}
				}
			}
		} catch ( Exception $e ) {
			return $pick; // Do not cache a guess made while the call failed.
		}
		set_transient( 'ace_pc_model', $pick, 12 * HOUR_IN_SECONDS );
		return $pick;
	}

	/** Ask the AI. Returns the decoded JSON object or throws. */
	private static function ask( $source, $extra = '' ) {
		$prompt = self::prompt() . wp_json_encode( $source, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) . $extra;

		// Tests (and advanced users) can supply the answer without calling the API.
		$fake = apply_filters( 'ace_pc_llm_json', null, $source, $extra );
		if ( is_array( $fake ) ) {
			return $fake;
		}

		return self::complete( $prompt );
	}

	/** Send a prompt to the provider and return the decoded JSON answer. */
	private static function complete( $prompt ) {
		$o = ACE_PC_Settings::get();
		if ( '' === $o['api_key'] ) {
			throw new Exception( __( 'No API key set (WooCommerce > Product Cleaner).', '2ace-product-cleaner' ) );
		}
		$model = self::model( $o );
		if ( 'anthropic' === $o['provider'] ) {
			$j    = self::http( $o, 'POST', '/v1/messages', array( 'model' => $model, 'max_tokens' => 8000, 'messages' => array( array( 'role' => 'user', 'content' => $prompt ) ) ) );
			$text = isset( $j['content'][0]['text'] ) ? $j['content'][0]['text'] : '';
		} else {
			$j    = self::http(
				$o,
				'POST',
				'/chat/completions',
				array(
					'model'           => $model,
					'messages'        => array(
						array( 'role' => 'system', 'content' => 'You reply with one valid JSON object only.' ),
						array( 'role' => 'user', 'content' => $prompt ),
					),
					'response_format' => array( 'type' => 'json_object' ),
					'max_tokens'      => 8000,
					'temperature'     => 0.3,
					'stream'          => false,
				)
			);
			$text = isset( $j['choices'][0]['message']['content'] ) ? $j['choices'][0]['message']['content'] : '';
		}
		$why  = ( 'anthropic' === $o['provider'] ? ( isset( $j['stop_reason'] ) ? $j['stop_reason'] : '' ) : ( isset( $j['choices'][0]['finish_reason'] ) ? $j['choices'][0]['finish_reason'] : '' ) );
		$text = preg_replace( '/^```(?:json)?\s*|\s*```$/', '', trim( $text ) );
		// What the AI actually said (first 160 characters) goes into the error, so a failure can be understood.
		$hint = sprintf( ' [finish: %s; length: %d; starts: "%s"]', $why ? $why : '?', strlen( $text ), mb_substr( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ), 0, 160 ) );
		if ( ! preg_match( '/\{.*\}/s', $text, $m ) ) {
			throw new Exception( 'The AI returned no JSON.' . $hint );
		}
		$json = json_decode( $m[0], true );
		if ( ! is_array( $json ) ) {
			throw new Exception( 'The AI answer was not valid JSON.' . $hint );
		}
		return $json;
	}

	/* ------------------------------------------------------------------
	 * Checks
	 * ---------------------------------------------------------------- */

	private static function words( $s ) {
		return count( preg_split( '/\s+/u', trim( wp_strip_all_tags( $s ) ), -1, PREG_SPLIT_NO_EMPTY ) );
	}

	private static function validate( $c, $attrs, $source_text ) {
		$e = array();
		$t = isset( $c['title'] ) ? (string) $c['title'] : '';
		$n = mb_strlen( $t );
		if ( $n < 45 || $n > 65 ) {
			$e[] = "title is $n characters (need 45-65)";
		}
		foreach ( preg_split( '/\s+/u', $t ) as $w ) {
			if ( preg_match( '/^[A-ZĄĆĘŁŃÓŚŹŻ]{5,}$/u', trim( $w, ',.' ) ) ) {
				$e[] = 'CAPS word in title';
			}
		}
		$b = isset( $c['short_bullets'] ) && is_array( $c['short_bullets'] ) ? $c['short_bullets'] : array();
		if ( count( $b ) < 4 || count( $b ) > 6 ) {
			$e[] = count( $b ) . ' short bullets (need 4-6)';
		}
		foreach ( $b as $x ) {
			if ( self::words( $x ) > 10 ) {
				$e[] = "bullet over 10 words: $x";
			}
		}
		$intro = isset( $c['intro'] ) ? (string) $c['intro'] : '';
		$sent  = preg_match_all( '/[.!?](?:\s|$)/u', $intro );
		if ( $sent < 2 || $sent > 3 ) {
			$e[] = "intro has $sent sentences (need 2-3)";
		}
		$f = isset( $c['features'] ) && is_array( $c['features'] ) ? $c['features'] : array();
		if ( count( $f ) < 3 || count( $f ) > 8 ) {
			$e[] = 'features need 3-8 items';
		}
		$rows = isset( $c['spec_rows'] ) && is_array( $c['spec_rows'] ) ? $c['spec_rows'] : array();
		if ( count( $rows ) < 3 ) {
			$e[] = 'spec table needs 3+ rows';
		}
		$tags = isset( $c['tags'] ) && is_array( $c['tags'] ) ? array_unique( $c['tags'] ) : array();
		if ( count( $tags ) < 3 || count( $tags ) > 5 ) {
			$e[] = 'tags need 3-5 distinct items';
		}
		$blob = $t . ' ' . $intro . ' ' . implode( ' ', $b ) . ' ' . implode( ' ', $f ) . ' ' . implode( ' ', $tags );
		foreach ( $rows as $r ) {
			$blob .= ' ' . implode( ' ', (array) $r );
		}
		if ( preg_match( '/aliexpress|alibaba|china|chin(?:y|ą|ach|om)\b|gwarancj|certyf|\bCE\b|FCC|RoHS|dostaw|wysył|wysyl/iu', $blob, $m ) ) {
			$e[] = 'forbidden word in copy: ' . $m[0];
		}
		if ( preg_match_all( '/(?:Brand Name|Model Number)\s*:\s*([^\n]+)/i', $source_text, $mm ) ) {
			foreach ( $mm[1] as $brand ) {
				$brand = trim( $brand );
				if ( mb_strlen( $brand ) > 2 && false !== mb_stripos( $blob, $brand ) ) {
					$e[] = "seller/brand/model in copy: $brand";
				}
			}
		}
		$cat = isset( $c['category'] ) && is_array( $c['category'] ) ? array_values( array_filter( array_map( 'trim', array_map( 'strval', $c['category'] ) ) ) ) : array();
		if ( ! $cat || count( $cat ) > 2 ) {
			$e[] = 'category must be 1 or 2 names';
		}
		foreach ( $cat as $name ) {
			if ( mb_strlen( $name ) < 3 || mb_strlen( $name ) > 40 || preg_match( '/^(uncategori[sz]ed|bez kategorii|inne|other)$/iu', $name ) ) {
				$e[] = "bad category name: $name";
			}
		}
		if ( $cat && function_exists( 'ace_catalog_top' ) && ! ace_catalog_top( $cat[0] ) ) {
			$e[] = 'main category not in the category catalogue: ' . $cat[0] . ' (choose one of the main categories in category_catalog)';
		}
		$plans = isset( $c['attrs'] ) && is_array( $c['attrs'] ) ? $c['attrs'] : array();
		$names = array();
		foreach ( $attrs as $label => $a ) {
			if ( self::is_origin_label( $label ) ) {
				continue;
			}
			$plan = isset( $plans[ $label ] ) ? $plans[ $label ] : null;
			if ( $plan && ! empty( $plan['drop'] ) ) {
				continue;
			}
			if ( ! $plan || empty( $plan['name'] ) ) {
				$e[] = "no plan for attribute $label";
				continue;
			}
			$names[] = $plan['name'];
			foreach ( $a['options'] as $o ) {
				if ( empty( $plan['values'][ $o ] ) ) {
					$e[] = "attribute $label: value '$o' not translated";
				}
			}
		}
		if ( count( $names ) !== count( array_unique( $names ) ) ) {
			$e[] = 'duplicate attribute names';
		}
		return $e;
	}

	/* ------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------- */

	/** Round UP to the next price ending in .99 (never lowers a price). */
	public static function up99( $v ) {
		$n = ceil( round( (float) $v - 0.99, 4 ) );
		return number_format( $n + 0.99, 2, '.', '' );
	}

	private static function next_sku( $prefix ) {
		global $wpdb;
		$like = $wpdb->esc_like( $prefix ) . '%';
		$skus = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value LIKE %s", $like ) );
		$top  = 0;
		foreach ( $skus as $s ) {
			if ( preg_match( '/^' . preg_quote( $prefix, '/' ) . '(\d+)$/i', $s, $m ) ) {
				$top = max( $top, (int) $m[1] );
			}
		}
		return $prefix . sprintf( '%04d', $top + 1 );
	}

	private static function html( $c ) {
		$ul = function ( $items ) {
			return '<ul>' . implode( '', array_map( function ( $i ) {
				return '<li>' . esc_html( $i ) . '</li>';
			}, $items ) ) . '</ul>';
		};
		$rows = '';
		foreach ( $c['spec_rows'] as $r ) {
			$rows .= '<tr><th>' . esc_html( $r[0] ) . '</th><td>' . esc_html( isset( $r[1] ) ? $r[1] : '' ) . '</td></tr>';
		}
		return array(
			$ul( $c['short_bullets'] ),
			'<p>' . esc_html( $c['intro'] ) . '</p><h3>Najważniejsze cechy</h3>' . $ul( $c['features'] ) . '<h3>Specyfikacja</h3><table>' . $rows . '</table>',
		);
	}

	/* ------------------------------------------------------------------
	 * Categories
	 * ---------------------------------------------------------------- */

	const MAX_TOP = 12;

	/** Category levels: main > sub > narrower sub (Sport i turystyka > Camping > Materace i maty). */
	const MAX_DEPTH = 3;

	/** The theme's fixed category catalogue as lines ("Main", "Main > Sub"), or none when the theme does not provide it. */
	public static function catalog_lines() {
		return function_exists( 'ace_catalog_lines' ) ? ace_catalog_lines() : array();
	}

	/** The shop's category tree as text lines ("Parent", "Parent > Child") for the AI. */
	public static function tree_lines() {
		$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'exclude' => array( (int) get_option( 'default_product_cat' ) ) ) );
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		$by_parent = array();
		foreach ( $terms as $t ) {
			$by_parent[ $t->parent ][] = $t;
		}
		$lines = array();
		foreach ( isset( $by_parent[0] ) ? $by_parent[0] : array() as $top ) {
			$lines[] = $top->name;
			foreach ( isset( $by_parent[ $top->term_id ] ) ? $by_parent[ $top->term_id ] : array() as $kid ) {
				$lines[] = $top->name . ' > ' . $kid->name;
				foreach ( isset( $by_parent[ $kid->term_id ] ) ? $by_parent[ $kid->term_id ] : array() as $grand ) {
					$lines[] = $top->name . ' > ' . $kid->name . ' > ' . $grand->name;
				}
			}
		}
		return $lines;
	}

	/** Find a category by name (case-insensitive) under a parent. */
	private static function find_term( $name, $parent ) {
		$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'parent' => (int) $parent ) );
		if ( is_wp_error( $terms ) ) {
			return null;
		}
		$want = mb_strtolower( trim( $name ) );
		foreach ( $terms as $t ) {
			if ( mb_strtolower( $t->name ) === $want || $t->slug === sanitize_title( $name ) ) {
				return $t;
			}
		}
		return null;
	}

	/**
	 * A short catchy phrase for a new main category, shown on its slide in the homepage
	 * carousel (term meta "ace_cat_tagline", also editable under Products > Categories).
	 * Optional: if there is no API key or the answer is unusable, nothing is stored and the
	 * theme uses its built-in phrase. It never stops a product from being cleaned.
	 *
	 * @param int    $term_id Category id.
	 * @param string $name    Category name.
	 */
	private static function write_tagline( $term_id, $name ) {
		try {
			$fake = apply_filters( 'ace_pc_tagline_json', null, $name );
			$json = is_array( $fake ) ? $fake : self::complete(
				"Napisz krótkie, chwytliwe hasło reklamowe po polsku dla kategorii sklepu internetowego: \"" . $name . "\".\n"
				. "ZASADY: 3 do 7 słów, jedno zdanie, obrazowe i zachęcające, bez marek. ZAKAZ: superlatywów i obietnic, których sklep nie może udowodnić (\"najlepsze\", \"najtańsze\", \"numer 1\", \"gwarancja\", \"bezkonkurencyjne\"). Nie używaj wykrzykników ani emoji.\n"
				. "Zwróć WYŁĄCZNIE JSON: {\"tagline\": \"...\"}"
			);
			$t = isset( $json['tagline'] ) ? trim( wp_strip_all_tags( (string) $json['tagline'] ), " \t\n\r\0\x0B\"„”" ) : '';
			$n = self::words( $t );
			if ( '' === $t || $n < 2 || $n > 9 || mb_strlen( $t ) > 80 || false !== strpos( $t, '!' ) || preg_match( '/najlepsz|najtańsz|numer\s*1|#\s*1|gwarancj|bezkonkurenc|lider/iu', $t ) ) {
				return;
			}
			update_term_meta( $term_id, 'ace_cat_tagline', $t );
			ACE_PC_Settings::log( sprintf( 'Banner phrase for "%s": %s', $name, $t ) );
		} catch ( Throwable $e ) {
			// Optional extra; the category itself is already created.
		}
	}

	/**
	 * Turn ["Parent", "Child"] into category ids, creating what is missing.
	 * Never more than MAX_TOP top-level categories: beyond that, "Inne produkty" is used.
	 *
	 * @param bool  $over_cap Only for the catch-all: ignore the cap on top-level categories.
	 * @return int[] The leaf category id (in an array).
	 */
	public static function resolve_category( $path, $over_cap = false ) {
		$path   = array_slice( array_values( array_filter( array_map( 'trim', (array) $path ) ) ), 0, self::MAX_DEPTH );
		// With the theme's catalogue: the main category must be one of its main categories (else "Inne produkty"),
		// and catalogue names keep the catalogue's spelling. The cap on main categories does not apply to them.
		$catalog = function_exists( 'ace_catalog_top' ) && $path ? ace_catalog_top( $path[0] ) : null;
		if ( function_exists( 'ace_catalog_top' ) && $path && ! $over_cap ) {
			if ( ! $catalog ) {
				ACE_PC_Settings::log( sprintf( 'Main category "%s" is not in the catalogue: "Inne produkty" used.', $path[0] ) );
				return self::resolve_category( array( 'Inne produkty' ), true );
			}
			$path[0] = $catalog['name'];
			if ( isset( $path[1] ) && ace_catalog_child( $catalog, $path[1] ) ) {
				$path[1] = ace_catalog_child( $catalog, $path[1] );
			}
			$over_cap = true;
		}
		$parent = 0;
		$leaf   = 0;
		foreach ( $path as $i => $name ) {
			$name = mb_strtoupper( mb_substr( $name, 0, 1 ) ) . mb_substr( $name, 1 ); // First letter up.
			$term = self::find_term( $name, $parent );
			if ( ! $term ) {
				if ( 0 === $parent && ! $over_cap ) {
					$tops = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'parent' => 0, 'fields' => 'ids', 'exclude' => array( (int) get_option( 'default_product_cat' ) ) ) );
					if ( is_wp_error( $tops ) || count( $tops ) >= self::MAX_TOP ) {
						return self::resolve_category( array( 'Inne produkty' ), true ); // Cap reached: the catch-all may exist beyond the cap.
					}
				}
				$made = wp_insert_term( $name, 'product_cat', array( 'parent' => $parent ) );
				if ( is_wp_error( $made ) ) {
					if ( 'term_exists' === $made->get_error_code() && $made->get_error_data() ) {
						$term = get_term( (int) $made->get_error_data(), 'product_cat' );
					} else {
						throw new Exception( 'Could not create category ' . $name . ': ' . $made->get_error_message() );
					}
				} else {
					$term = get_term( $made['term_id'], 'product_cat' );
					ACE_PC_Settings::log( sprintf( 'New category created: %s%s', $parent ? get_term( $parent )->name . ' > ' : '', $name ) );
					if ( 0 === $parent ) {
						self::write_tagline( (int) $term->term_id, $name ); // For the homepage carousel.
					}
				}
			}
			$parent = (int) $term->term_id;
			$leaf   = $parent;
		}
		if ( ! $leaf ) {
			throw new Exception( 'No category.' );
		}
		return array( $leaf );
	}

	/**
	 * Re-check the category of existing products, 15 per AI call.
	 *
	 * @param int[] $ids Product ids.
	 * @return array id => "Old > New" for the ones that changed.
	 */
	public static function recategorize( $ids ) {
		$items = array();
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p || self::is_protected( $p ) ) {
				continue;
			}
			$items[] = array(
				'id'          => (int) $id,
				'title'       => $p->get_name(),
				'description' => mb_substr( self::strip_html( $p->get_short_description() ? $p->get_short_description() : $p->get_description(), 600 ), 0, 600 ),
				'current'     => wp_get_object_terms( $id, 'product_cat', array( 'fields' => 'names' ) ),
			);
		}
		if ( ! $items ) {
			return array();
		}
		$tree   = self::tree_lines();
		$prompt = "Jesteś redaktorem sklepu internetowego. Dla KAŻDEGO produktu wybierz właściwą kategorię według tego, czym produkt NAPRAWDĘ jest (nie według słów w tytule). Zwróć WYŁĄCZNIE JSON w formacie {\"categories\": {\"<id>\": [\"Kategoria główna\", \"Podkategoria (opcjonalnie)\", \"Węższa podkategoria (opcjonalnie)\"]}}.\n"
			. "ZASADY: użyj istniejącej kategorii z listy, jeśli pasuje. Jeśli żadna nie pasuje, zaproponuj nową: polska nazwa w liczbie mnogiej, 1-3 słowa, bez marek, maksymalnie 3 poziomy (np. Sport i turystyka > Camping > Materace i maty). Wybieraj szerokie kategorie główne (np. \"Zabawki i gry\", \"Oświetlenie\", \"Sport i turystyka\") i, jeśli sensowne, podkategorię; trzeci poziom tylko dla wyraźnej grupy produktów. Nie twórz kategorii dla pojedynczego produktu, jeśli pasuje szersza.\n"
			. ( self::catalog_lines() ? "KATALOG KATEGORII (category_catalog): kategoria główna MUSI być jedną z głównych kategorii z tej listy, podkategorię wybierz z listy, jeśli pasuje; nigdy nie twórz nowej kategorii głównej, gdy nic nie pasuje użyj \"Inne produkty\".\n" . implode( "\n", self::catalog_lines() ) . "\n\n" : '' )
			. "ISTNIEJĄCE KATEGORIE:\n" . implode( "\n", $tree ) . "\n\nPRODUKTY:\n" . wp_json_encode( $items, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );

		$fake = apply_filters( 'ace_pc_recat_json', null, $items );
		$json = is_array( $fake ) ? $fake : self::complete( $prompt );
		$map  = isset( $json['categories'] ) && is_array( $json['categories'] ) ? $json['categories'] : array();

		$changed = array();
		foreach ( $items as $it ) {
			$path = isset( $map[ $it['id'] ] ) ? (array) $map[ $it['id'] ] : null;
			if ( ! $path ) {
				continue;
			}
			$old = $it['current'];
			$ids_new = self::resolve_category( $path );
			wp_set_object_terms( $it['id'], $ids_new, 'product_cat' );
			$new = wp_get_object_terms( $it['id'], 'product_cat', array( 'fields' => 'names' ) );
			if ( $old !== $new ) {
				$changed[ $it['id'] ] = implode( ', ', $old ) . ' → ' . implode( ', ', $new );
				// Keep the way back.
				update_post_meta( $it['id'], '_aliclean_prev_cats', $old );
			}
		}
		return $changed;
	}

	/* ------------------------------------------------------------------
	 * Importer "sale" prices
	 * ---------------------------------------------------------------- */

	/**
	 * Is this price pair a real, scheduled promotion (dates set by a person) rather than the importer's
	 * permanent regular-vs-sale pair?
	 */
	private static function has_schedule( $product ) {
		return $product->get_date_on_sale_from() || $product->get_date_on_sale_to();
	}

	/**
	 * Remove the importer's invented "was" price: the price customers actually pay (the sale price)
	 * becomes the regular price and the sale price is cleared. The amount charged does not change.
	 * Products or variations with a scheduled sale (from/to dates) are left alone, and so are own products.
	 * The old pair is kept in post meta `_aliclean_sale_backup`.
	 *
	 * @param int $id Product id.
	 * @return int Number of prices (product or variations) that were changed.
	 */
	public static function drop_importer_sale( $id ) {
		$product = wc_get_product( $id );
		if ( ! $product || self::is_protected( $product ) || ! self::is_import( $product ) ) {
			return 0;
		}
		$targets = $product->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $product->get_children() ) ) : array( $product );
		$backup  = get_post_meta( $id, '_aliclean_sale_backup', true );
		$backup  = is_array( $backup ) ? $backup : array();
		$changed = 0;
		foreach ( $targets as $t ) {
			$reg  = $t->get_regular_price();
			$sale = $t->get_sale_price();
			if ( '' === $sale || '' === $reg || (float) $sale >= (float) $reg || self::has_schedule( $t ) ) {
				continue;
			}
			if ( ! isset( $backup[ $t->get_id() ] ) ) {
				$backup[ $t->get_id() ] = array( $reg, $sale );
			}
			$t->set_regular_price( $sale );
			$t->set_sale_price( '' );
			$t->save();
			$changed++;
		}
		if ( $changed ) {
			update_post_meta( $id, '_aliclean_sale_backup', $backup );
			self::refresh( $id );
		}
		return $changed;
	}

	/**
	 * Apply drop_importer_sale() to a batch of products (settings page button).
	 *
	 * @param int[] $ids Product ids.
	 * @return array id => number of prices changed, only for products that changed.
	 */
	public static function drop_importer_sales( $ids ) {
		$out = array();
		foreach ( $ids as $id ) {
			$n = self::drop_importer_sale( (int) $id );
			if ( $n ) {
				$out[ (int) $id ] = $n;
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Brands (WooCommerce Brands, taxonomy product_brand), for a brand filter
	 * ---------------------------------------------------------------- */

	/** Names of the brands that already exist (the AI reuses their spelling). */
	public static function brand_names() {
		if ( ! taxonomy_exists( 'product_brand' ) ) {
			return array();
		}
		$names = get_terms( array( 'taxonomy' => 'product_brand', 'hide_empty' => false, 'fields' => 'names', 'number' => 200 ) );
		return is_wp_error( $names ) ? array() : array_values( $names );
	}

	/**
	 * A brand the AI found, or '' when it is not a usable brand. Refused: empty, "no brand" words, seller
	 * or shop names, countries, anything too long, and anything that is NOT written in the source text
	 * (so a guess can never become a brand).
	 *
	 * @param mixed  $raw  The AI's answer.
	 * @param string $blob Source text: title, description, attribute values.
	 * @return string
	 */
	public static function valid_brand( $raw, $blob ) {
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$b = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $raw ) ), " \t\n\r\0\x0B\"'„”«»" );
		if ( mb_strlen( $b ) < 2 || mb_strlen( $b ) > 40 || ! preg_match( '/\p{L}/u', $b ) || preg_match( '#https?:|www\.|@#i', $b ) ) {
			return '';
		}
		if ( preg_match( '/^(no|none|null|n\/?a|unknown|generic|unbranded|brandless|oem|odm|other|others|brand|original|own|china|mainland china|poland|polska|noenname.*|no[ -]?brand.*|no[ -]?name.*|brak.*)$/iu', $b ) ) {
			return '';
		}
		if ( preg_match( '/aliexpress|alibaba|\bstores?\b|\bshops?\b|sklep|official|\btrading\b|\bltd\b|\bco\.?,|factory|wholesale|dropship|\bseller\b|technology co/iu', $b ) ) {
			return '';
		}
		if ( false === mb_stripos( (string) $blob, $b ) ) {
			return ''; // Not in the source: a guess.
		}
		// "aiopp" -> "Aiopp"; keep every other spelling as the source has it.
		if ( mb_strtolower( $b ) === $b ) {
			$b = mb_strtoupper( mb_substr( $b, 0, 1 ) ) . mb_substr( $b, 1 );
		}
		return $b;
	}

	/** An existing brand with this name (any letter case) or slug. */
	private static function find_brand( $name ) {
		$terms = get_terms( array( 'taxonomy' => 'product_brand', 'hide_empty' => false ) );
		if ( is_wp_error( $terms ) ) {
			return null;
		}
		$want = mb_strtolower( $name );
		foreach ( $terms as $t ) {
			if ( mb_strtolower( $t->name ) === $want || $t->slug === sanitize_title( $name ) ) {
				return $t;
			}
		}
		return null;
	}

	/**
	 * Give a product its brand, creating the brand if it does not exist yet.
	 *
	 * @return int Brand term id, or 0 (no Brands taxonomy, or it could not be created).
	 */
	public static function assign_brand( $id, $name ) {
		if ( '' === $name || ! taxonomy_exists( 'product_brand' ) ) {
			return 0;
		}
		$term = self::find_brand( $name );
		if ( ! $term ) {
			$made = wp_insert_term( $name, 'product_brand' );
			if ( is_wp_error( $made ) ) {
				if ( 'term_exists' === $made->get_error_code() && $made->get_error_data() ) {
					$term = get_term( (int) $made->get_error_data(), 'product_brand' );
				} else {
					return 0;
				}
			} else {
				$term = get_term( $made['term_id'], 'product_brand' );
				ACE_PC_Settings::log( sprintf( 'New brand created: %s', $name ) );
			}
		}
		if ( ! $term || is_wp_error( $term ) ) {
			return 0;
		}
		wp_set_object_terms( $id, array( (int) $term->term_id ), 'product_brand' );
		update_post_meta( $id, '_aliclean_brand', $term->name );
		return (int) $term->term_id;
	}

	/**
	 * Find brands for products that already exist (15 per AI call). Uses the ORIGINAL title and description
	 * (kept in the cleanup backup) because the cleaned copy has no brand names in it. Products that already
	 * have a brand, and your own products (RMF-*, lig*), are skipped.
	 *
	 * @param int[] $ids Product ids.
	 * @return array id => brand for the ones that got one.
	 */
	public static function recognise_brands( $ids ) {
		if ( ! taxonomy_exists( 'product_brand' ) ) {
			throw new Exception( 'WooCommerce Brands is not available on this shop.' );
		}
		$items = array();
		$blobs = array();
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p || self::is_protected( $p ) || ! self::is_import( $p ) ) {
				continue;
			}
			if ( wp_get_object_terms( $id, 'product_brand', array( 'fields' => 'ids' ) ) ) {
				continue; // Already has one.
			}
			$snap  = get_post_meta( $id, self::BACKUP, true );
			$title = is_array( $snap ) && ! empty( $snap['post']['post_title'] ) ? $snap['post']['post_title'] : $p->get_name();
			$desc  = is_array( $snap ) && isset( $snap['post']['post_content'] ) ? $snap['post']['post_content'] : $p->get_description();
			$text  = self::strip_html( $desc, 800 );
			$items[]       = array( 'id' => (int) $id, 'title' => $title, 'description' => $text );
			$blobs[ $id ]  = $title . ' ' . $text;
		}
		if ( ! $items ) {
			return array();
		}
		$prompt = "Dla KAŻDEGO produktu podaj markę/producenta DOKŁADNIE tak, jak jest zapisana w tytule lub opisie źródłowym (pole \"Brand Name\" albo pierwsze słowo tytułu, gdy to wyraźnie marka). Zwróć WYŁĄCZNIE JSON {\"brands\": {\"<id>\": \"Marka\" albo null}}.\n"
			. "Zwróć null, gdy: brak marki, \"NoEnName\", \"No Brand\", \"Generic\", \"OEM\", nazwa sklepu lub sprzedawcy (Store, Shop, Official, Trading, Ltd), nazwa kraju, albo nie masz pewności. Nie zgaduj i nie twórz marek. Jeśli marka już istnieje na liście, użyj jej pisowni.\n"
			. "ISTNIEJĄCE MARKI: " . wp_json_encode( self::brand_names(), JSON_UNESCAPED_UNICODE ) . "\n\nPRODUKTY:\n" . wp_json_encode( $items, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );

		$fake = apply_filters( 'ace_pc_brands_json', null, $items );
		$json = is_array( $fake ) ? $fake : self::complete( $prompt );
		$map  = isset( $json['brands'] ) && is_array( $json['brands'] ) ? $json['brands'] : array();

		$done = array();
		foreach ( $items as $it ) {
			$brand = self::valid_brand( isset( $map[ $it['id'] ] ) ? $map[ $it['id'] ] : null, $blobs[ $it['id'] ] );
			if ( '' !== $brand && self::assign_brand( $it['id'], $brand ) ) {
				$done[ $it['id'] ] = $brand;
			}
		}
		return $done;
	}

	/* ------------------------------------------------------------------
	 * Backup / undo
	 * ---------------------------------------------------------------- */

	private static function snapshot( $product ) {
		$id   = $product->get_id();
		$post = get_post( $id );
		$snap = array(
			'post'   => array( 'post_title' => $post->post_title, 'post_name' => $post->post_name, 'post_content' => $post->post_content, 'post_excerpt' => $post->post_excerpt, 'post_status' => $post->post_status ),
			'sku'    => get_post_meta( $id, '_sku', true ),
			'attrs'  => get_post_meta( $id, '_product_attributes', true ),
			'cats'   => wp_get_object_terms( $id, 'product_cat', array( 'fields' => 'ids' ) ),
			'tags'   => wp_get_object_terms( $id, 'product_tag', array( 'fields' => 'ids' ) ),
			'terms'  => array(),
			'prices' => array( '_regular_price' => get_post_meta( $id, '_regular_price', true ), '_sale_price' => get_post_meta( $id, '_sale_price', true ) ),
			'vars'   => array(),
			'brands' => taxonomy_exists( 'product_brand' ) ? wp_get_object_terms( $id, 'product_brand', array( 'fields' => 'ids' ) ) : null,
		);
		if ( is_array( $snap['attrs'] ) ) {
			foreach ( $snap['attrs'] as $key => $a ) {
				if ( ! empty( $a['is_taxonomy'] ) ) {
					$snap['terms'][ $key ] = wp_get_object_terms( $id, $key, array( 'fields' => 'ids' ) );
				}
			}
		}
		foreach ( get_children( array( 'post_parent' => $id, 'post_type' => 'product_variation', 'post_status' => 'any', 'numberposts' => -1 ) ) as $v ) {
			$meta = array();
			foreach ( array( '_regular_price', '_sale_price', '_price' ) as $k ) {
				$meta[ $k ] = get_post_meta( $v->ID, $k, true );
			}
			foreach ( get_post_meta( $v->ID ) as $k => $val ) {
				if ( 0 === strpos( $k, 'attribute_' ) ) {
					$meta[ $k ] = $val[0];
				}
			}
			$snap['vars'][ $v->ID ] = array( 'status' => $v->post_status, 'meta' => $meta );
		}
		return $snap;
	}

	public static function undo( $id ) {
		$snap = get_post_meta( $id, self::BACKUP, true );
		if ( ! is_array( $snap ) ) {
			throw new Exception( __( 'No backup found for this product.', '2ace-product-cleaner' ) );
		}
		wp_update_post( array_merge( array( 'ID' => $id ), $snap['post'] ) );
		update_post_meta( $id, '_sku', $snap['sku'] );
		update_post_meta( $id, '_product_attributes', $snap['attrs'] );
		wp_set_object_terms( $id, array_map( 'intval', (array) $snap['cats'] ), 'product_cat' );
		wp_set_object_terms( $id, array_map( 'intval', (array) $snap['tags'] ), 'product_tag' );
		foreach ( (array) $snap['terms'] as $tax => $ids ) {
			wp_set_object_terms( $id, array_map( 'intval', (array) $ids ), $tax );
		}
		foreach ( (array) $snap['prices'] as $k => $val ) {
			update_post_meta( $id, $k, $val );
		}
		foreach ( (array) $snap['vars'] as $vid => $v ) {
			foreach ( get_post_meta( $vid ) as $k => $_ ) {
				if ( 0 === strpos( $k, 'attribute_' ) ) {
					delete_post_meta( $vid, $k );
				}
			}
			foreach ( $v['meta'] as $k => $val ) {
				update_post_meta( $vid, $k, $val );
			}
			wp_update_post( array( 'ID' => $vid, 'post_status' => $v['status'] ) );
		}
		if ( isset( $snap['brands'] ) && is_array( $snap['brands'] ) && taxonomy_exists( 'product_brand' ) ) {
			wp_set_object_terms( $id, array_map( 'intval', $snap['brands'] ), 'product_brand' );
		}
		delete_post_meta( $id, '_aliclean_brand' );
		delete_post_meta( $id, self::MARKER );
		delete_post_meta( $id, self::BACKUP );
		delete_post_meta( $id, '_aliclean_no_poland' );
		self::refresh( $id );
	}

	private static function refresh( $id ) {
		$p = wc_get_product( $id );
		if ( $p && $p->is_type( 'variable' ) ) {
			WC_Product_Variable::sync( $id );
		}
		wc_delete_product_transients( $id );
		clean_post_cache( $id );
	}

	/* ------------------------------------------------------------------
	 * The job
	 * ---------------------------------------------------------------- */

	/**
	 * Clean one product. Throws on anything unsafe (nothing is written then).
	 *
	 * @return array title, sku, url, notes.
	 */
	public static function clean( $id ) {
		$product = wc_get_product( $id );
		if ( ! $product || ! in_array( $product->get_type(), array( 'simple', 'variable' ), true ) ) {
			throw new Exception( __( 'Unsupported product type.', '2ace-product-cleaner' ) );
		}
		if ( self::is_protected( $product ) ) {
			throw new Exception( __( 'This is one of your own products, it is never changed.', '2ace-product-cleaner' ) );
		}
		if ( self::is_cleaned( $id ) ) {
			throw new Exception( __( 'Already cleaned. Use Undo first to run it again.', '2ace-product-cleaner' ) );
		}
		$opt   = ACE_PC_Settings::get();
		$attrs = self::read_attributes( $product );

		$vars = array();   // [ variation_id => [ label => option name ] ]
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $vid ) {
				$v = wc_get_product( $vid );
				if ( ! $v ) {
					continue;
				}
				$row = array();
				$raw = $v->get_attributes(); // key (pa_x or sanitised name) => slug / option.
				foreach ( $attrs as $label => $a ) {
					$val = isset( $raw[ $a['key'] ] ) ? $raw[ $a['key'] ] : ( isset( $raw[ sanitize_title( $a['key'] ) ] ) ? $raw[ sanitize_title( $a['key'] ) ] : '' );
					if ( isset( $a['map'][ $val ] ) ) {
						$val = $a['map'][ $val ];
					}
					$row[ $label ] = $val;
				}
				$vars[ $vid ] = $row;
			}
		}

		$source_text = self::strip_html( $product->get_description() ? $product->get_description() : $product->get_short_description() );
		$src         = array( 'title' => $product->get_name(), 'description' => $source_text, 'attributes' => array(), 'existing_categories' => self::tree_lines(), 'existing_brands' => self::brand_names() );
		if ( self::catalog_lines() ) {
			$src['category_catalog'] = self::catalog_lines(); // The theme's fixed list: main categories come only from here.
		}
		foreach ( $attrs as $label => $a ) {
			$src['attributes'][] = array( 'name' => $label, 'options' => $a['options'] );
		}

		// Ask, validate, and give Claude one chance to fix its own mistakes.
		$c    = null;
		$errs = array( 'not generated' );
		for ( $try = 1; $try <= 2; $try++ ) {
			try {
				$c = self::ask( $src, 1 === $try ? '' : "\n\nPoprzednia odpowiedź miała błędy, popraw je: " . implode( '; ', $errs ) );
			} catch ( Exception $e ) {
				if ( 1 === $try && false !== stripos( $e->getMessage(), 'json' ) ) {
					// The answer was cut off or was not JSON: ask once more, for a shorter one.
					$errs = array( 'odpowiedź nie była kompletnym obiektem JSON; zwróć jeden kompletny obiekt JSON i skróć go: najwyżej 5 punktów w short_bullets, 5 cech i 6 wierszy specyfikacji' );
					continue;
				}
				throw $e;
			}
			$errs = self::validate( $c, $attrs, $source_text . ' ' . $product->get_name() );
			if ( ! $errs ) {
				break;
			}
		}
		if ( $errs ) {
			throw new Exception( 'Copy failed the checks: ' . implode( '; ', $errs ) );
		}

		// Parent attributes: per-product ones, so shared (global) attributes stay untouched.
		$kept   = array();
		foreach ( $attrs as $label => $a ) {
			$plan = $c['attrs'][ $label ] ?? null;
			if ( self::is_origin_label( $label ) || ( $plan && ! empty( $plan['drop'] ) ) ) {
				continue;
			}
			$kept[ $label ] = $a;
		}
		$variable = $product->is_type( 'variable' );
		$wc_attrs = array();
		$plan_for = array();
		$pos      = 0;
		foreach ( $kept as $label => $a ) {
			$plan   = $c['attrs'][ $label ];
			$as_var = $variable && ( ! empty( $plan['variation'] ) || 1 === count( $kept ) );
			$opts   = array();
			foreach ( $a['options'] as $o ) {
				$opts[] = $plan['values'][ $o ];
			}
			$attr = new WC_Product_Attribute();
			$attr->set_id( 0 );
			$attr->set_name( $plan['name'] );
			$attr->set_options( array_values( array_unique( $opts ) ) );
			$attr->set_position( $pos++ );
			$attr->set_visible( true );
			$attr->set_variation( $as_var );
			$wc_attrs[]       = $attr;
			$plan_for[ $label ] = array( $plan, $as_var );
		}

		// Variations: only the ones shipping from Poland stay on sale; prices up to .99.
		$has_origin = false;
		foreach ( array_keys( $attrs ) as $label ) {
			$has_origin = $has_origin || self::is_origin_label( $label );
		}
		$var_plan = array();
		$live     = 0;
		foreach ( $vars as $vid => $row ) {
			$origin = '';
			foreach ( $row as $label => $val ) {
				if ( self::is_origin_label( $label ) ) {
					$origin = $val;
				}
			}
			$new = array();
			foreach ( $plan_for as $label => $pf ) {
				if ( $pf[1] ) {
					$new[ sanitize_title( $pf[0]['name'] ) ] = $pf[0]['values'][ $row[ $label ] ];
				}
			}
			$private = $has_origin && 'poland' !== strtolower( $origin );
			$live   += $private ? 0 : 1;
			$v       = wc_get_product( $vid );
			$reg     = $v->get_regular_price();
			$sale    = $v->get_sale_price();
			$reg_n   = '' !== $reg ? self::up99( $reg ) : '';
			$sale_n  = '' !== $sale ? self::up99( $sale ) : '';
			if ( '' !== $reg_n && '' !== $sale_n && (float) $sale_n >= (float) $reg_n ) {
				throw new Exception( "Variation $vid: sale price $sale_n is not below regular $reg_n." );
			}
			$var_plan[ $vid ] = array( 'attrs' => $new, 'private' => $private, 'reg' => $reg_n, 'sale' => $sale_n );
		}
		// Several live variations can end up with the SAME options once "Ships from" is gone (different
		// warehouses or prices of one product). Keep the cheapest, disable the others (not deleted).
		$groups    = array();
		foreach ( $var_plan as $vid => $vp ) {
			if ( ! $vp['private'] ) {
				ksort( $vp['attrs'] );
				$groups[ wp_json_encode( $vp['attrs'] ) ][] = $vid;
			}
		}
		$dupes = 0;
		foreach ( $groups as $ids ) {
			if ( count( $ids ) < 2 ) {
				continue;
			}
			usort(
				$ids,
				static function ( $a, $b ) use ( $var_plan ) {
					$pa = '' !== $var_plan[ $a ]['sale'] ? (float) $var_plan[ $a ]['sale'] : (float) $var_plan[ $a ]['reg'];
					$pb = '' !== $var_plan[ $b ]['sale'] ? (float) $var_plan[ $b ]['sale'] : (float) $var_plan[ $b ]['reg'];
					return $pa <=> $pb ?: $a <=> $b;
				}
			);
			foreach ( array_slice( $ids, 1 ) as $extra ) {
				$var_plan[ $extra ]['private'] = true;
				$live--;
				$dupes++;
			}
		}

		// Nothing ships from Poland: the text is still cleaned (Polish title, description), every
		// variation stays disabled, and the product goes to Draft so nothing is sold with a false
		// "shipped from Poland" promise. Undo restores the old status.
		$no_poland = $vars && ! $live;
		$combos = array();
		foreach ( $var_plan as $vp ) {
			if ( ! $vp['private'] ) {
				ksort( $vp['attrs'] );
				$combos[] = wp_json_encode( $vp['attrs'] );
			}
		}
		if ( count( $combos ) !== count( array_unique( $combos ) ) ) {
			throw new Exception( "Duplicate options remain after removing 'Ships from'." );
		}

		list( $short, $long ) = self::html( $c );
		$allowed = array( 'p' => array(), 'ul' => array(), 'li' => array(), 'h3' => array(), 'table' => array(), 'tr' => array(), 'th' => array(), 'td' => array(), 'strong' => array() );

		// ---- everything checked: back up, then write.
		$snap = self::snapshot( $product );
		update_post_meta( $id, self::BACKUP, $snap );

		$sku = (string) $product->get_sku();
		if ( preg_match( '/^\d{13,}$/', trim( $sku ) ) ) {
			$sku = self::next_sku( $opt['sku_prefix'] );
		}
		$product->set_name( $c['title'] );
		$product->set_slug( sanitize_title( $c['title'] ) );
		$product->set_short_description( wp_kses( $short, $allowed ) );
		$product->set_description( wp_kses( $long, $allowed ) );
		if ( $sku !== $product->get_sku() ) {
			$product->set_sku( $sku );
		}
		$product->set_attributes( $wc_attrs );
		if ( ! $variable ) {
			$r = $product->get_regular_price();
			$s = $product->get_sale_price();
			if ( '' !== $r ) {
				$product->set_regular_price( self::up99( $r ) );
			}
			if ( '' !== $s ) {
				$product->set_sale_price( self::up99( $s ) );
			}
		}
		$product->set_category_ids( self::resolve_category( $c['category'] ) );
		$product->save();
		wp_set_object_terms( $id, array_values( array_unique( $c['tags'] ) ), 'product_tag' );

		// Brand (for the brand filter): only a real brand written in the source; never blocks the cleanup.
		try {
			$brand_blob = $source_text . ' ' . $src['title'] . ' ' . wp_json_encode( $src['attributes'], JSON_UNESCAPED_UNICODE );
			$brand      = self::valid_brand( isset( $c['brand'] ) ? $c['brand'] : null, $brand_blob );
			if ( '' !== $brand && self::assign_brand( $id, $brand ) ) {
				ACE_PC_Settings::log( sprintf( '#%d brand: %s', $id, $brand ) );
			}
		} catch ( Throwable $e ) {
			// Optional extra.
		}

		foreach ( $var_plan as $vid => $vp ) {
			$v = wc_get_product( $vid );
			$v->set_attributes( $vp['attrs'] );
			if ( '' !== $vp['reg'] ) {
				$v->set_regular_price( $vp['reg'] );
			}
			if ( '' !== $vp['sale'] ) {
				$v->set_sale_price( $vp['sale'] );
			}
			$v->set_status( $vp['private'] ? 'private' : 'publish' );
			$v->save();
		}

		// The importer's price rules always add a made-up higher "regular" price (a permanent 21% "sale").
		// Customers pay the lower price, so that becomes the normal price and the strikethrough goes.
		self::drop_importer_sale( $id );
		$c['notes'] = isset( $c['notes'] ) ? (array) $c['notes'] : array();
		if ( ! empty( $dupes ) ) {
			$c['notes'][] = sprintf( 'Wyłączono %d zdublowanych wariantów (te same opcje po usunięciu "Ships from"); zostawiono najtańszy.', $dupes );
		}
		if ( $no_poland ) {
			if ( in_array( get_post_status( $id ), array( 'publish', 'private', 'pending' ), true ) ) {
				wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
			}
			update_post_meta( $id, '_aliclean_no_poland', 1 );
			$c['notes'][] = 'Żadna wersja nie jest wysyłana z Polski: wersje wyłączone, produkt w wersji roboczej (nie jest na sprzedaż).';
		}
		update_post_meta( $id, self::MARKER, gmdate( 'Y-m-d' ) );
		delete_post_meta( $id, self::FAILS );
		delete_post_meta( $id, self::FAIL_AT );
		delete_post_meta( $id, self::FAIL_MSG );
		update_post_meta( $id, '_aliclean_notes', isset( $c['notes'] ) ? array_map( 'sanitize_text_field', (array) $c['notes'] ) : array() );
		self::refresh( $id );

		return array(
			'title' => $c['title'],
			'sku'   => $sku,
			'url'   => get_permalink( $id ),
			'notes' => isset( $c['notes'] ) ? (array) $c['notes'] : array(),
			'live'  => $live,
			'total' => count( $vars ),
		);
	}
}
