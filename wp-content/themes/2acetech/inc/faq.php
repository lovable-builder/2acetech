<?php
/**
 * Questions and answers.
 *
 * - The shop FAQ: the [ace_faq] shortcode renders it (put it on the "FAQ" page, slug faq).
 * - Products: a product without its own questions ("Extra details" > Questions and answers) shows the questions of
 *   its main category from the category catalogue plus a few shop questions, so every product page has a FAQ.
 * - Both carry FAQPage structured data for Google.
 *
 * Every answer repeats what the legal pages already say (Dostawa i płatność, Zwroty i odstąpienie, Reklamacje,
 * Regulamin). When one of those pages changes, change the answer here too. Never promise more than they do.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

/**
 * Link to a page by slug, for answers (relative, so it works on any copy of the site).
 *
 * @param string $slug  Page slug.
 * @param string $label Link text.
 * @return string HTML.
 */
function ace_faq_link( $slug, $label ) {
	return '<a href="' . esc_url( home_url( '/' . $slug . '/' ) ) . '">' . esc_html( $label ) . '</a>';
}

/**
 * The shop FAQ, in sections. Answers are HTML (links only).
 *
 * @return array[] Each: id, title, items (each: question, answer).
 */
function ace_faq_shop() {
	$phone = (string) get_theme_mod( 'ace_phone', '' );
	$email = (string) get_theme_mod( 'ace_email', 'info@2acetech.pl' );
	return array(
		array(
			'id'    => 'dostawa',
			'title' => 'Dostawa',
			'items' => array(
				array( 'Ile kosztuje dostawa?', 'Dostawa kurierem na adres w Polsce jest bezpłatna dla każdego zamówienia, bez minimalnej kwoty. Jeśli zamówienie przyjdzie w kilku paczkach, każda jest bezpłatna.' ),
				array( 'Kiedy dostanę zamówienie?', 'Przygotowujemy i nadajemy zamówienie w ciągu do 3 dni roboczych od jego złożenia (ten termin jest dla nas wiążący). Kurier dostarcza paczkę zwykle w 2–5 dni roboczych od nadania. Razem zwykle do 8 dni roboczych. Szczegóły: ' . ace_faq_link( 'dostawa-i-platnosc', 'Dostawa i płatność' ) . '.' ),
				array( 'Skąd wysyłacie paczki?', 'Z magazynów naszych dostawców w Polsce, bezpośrednio do Ciebie. Na etykiecie jako nadawca może być wskazana inna firma, ale sprzedawcą zawsze jesteśmy my, 2ACE sp. z o.o., i to do nas kierujesz zwroty i reklamacje.' ),
				array( 'Czy wysyłacie za granicę?', 'Nie. Dostarczamy wyłącznie na adresy w Polsce. Zamówić może każdy, jeśli adres dostawy jest w Polsce.' ),
				array( 'Czy mogę odebrać zamówienie osobiście?', 'Nie. Wszystkie zamówienia wysyłamy kurierem.' ),
				array( 'Jak sprawdzić, gdzie jest moja paczka?', 'Po nadaniu wyślemy Ci e-mail z numerem przesyłki. Status zamówienia sprawdzisz też na stronie ' . ace_faq_link( 'orders-tracking', 'Śledzenie zamówienia' ) . ' albo po zalogowaniu na ' . ace_faq_link( 'my-account', 'Moje konto' ) . '.' ),
			),
		),
		array(
			'id'    => 'platnosc',
			'title' => 'Płatność',
			'items' => array(
				array( 'Jak mogę zapłacić?', 'Kartą płatniczą, Apple Pay albo Google Pay. Płatności obsługuje operator płatności Stripe. Płacisz z góry, przy składaniu zamówienia.' ),
				array( 'Czy mogę zapłacić przy odbiorze?', 'Nie. Nie przyjmujemy płatności za pobraniem.' ),
				array( 'Czy płatność jest bezpieczna?', 'Tak. Dane karty trafiają bezpośrednio do operatora płatności Stripe przez szyfrowane połączenie. My nie otrzymujemy ani nie przechowujemy pełnych numerów kart.' ),
				array( 'Czy doliczacie jakieś opłaty?', 'Nie. Ceny są w złotych i zawierają VAT. Nie pobieramy opłat za metodę płatności. Łączną cenę widzisz przed złożeniem zamówienia.' ),
			),
		),
		array(
			'id'    => 'zwroty',
			'title' => 'Zwroty',
			'items' => array(
				array( 'Czy mogę zwrócić towar?', 'Tak. Jako konsument możesz odstąpić od umowy w ciągu 14 dni bez podawania przyczyny. 14 dni liczysz od dnia, w którym dostałaś/dostałeś towar. Szczegóły: ' . ace_faq_link( 'zwroty-i-odstapienie', 'Zwroty i odstąpienie' ) . '.' ),
				array( 'Jak zgłosić zwrot?', 'Najprościej przyciskiem ' . ace_faq_link( 'odstap-od-umowy', 'Odstąp od umowy tutaj' ) . ' (bez logowania). Możesz też napisać na ' . esc_html( $email ) . ' albo wysłać list.' ),
				array( 'Kto płaci za odesłanie towaru?', 'Koszt odesłania towaru ponosisz Ty. Dostawa do Ciebie była bezpłatna, więc nic nie potrącamy z tego tytułu.' ),
				array( 'Kiedy dostanę zwrot pieniędzy?', 'Zwracamy pieniądze tą samą metodą płatności, bez opłat. Możemy poczekać z wypłatą, aż odbierzemy towar albo pokażesz dowód jego odesłania.' ),
			),
		),
		array(
			'id'    => 'gwarancja',
			'title' => 'Reklamacje i gwarancja',
			'items' => array(
				array( 'Co zrobić, gdy towar jest wadliwy?', 'Złóż reklamację do nas. Odpowiadamy za niezgodność towaru z umową, która ujawni się w ciągu 2 lat od dostarczenia. Możesz żądać naprawy albo wymiany, a w określonych przypadkach obniżenia ceny lub odstąpienia od umowy. Szczegóły: ' . ace_faq_link( 'reklamacje', 'Reklamacje' ) . '.' ),
				array( 'Ile czekam na odpowiedź na reklamację?', 'Odpowiadamy w ciągu 14 dni. Jeśli nie odpowiemy w tym terminie, reklamację uważa się za uznaną.' ),
				array( 'Kto płaci za wysyłkę przy reklamacji?', 'My.' ),
				array( 'Czy produkty mają gwarancję producenta?', 'Tylko wtedy, gdy jest to wyraźnie napisane w opisie produktu. Twoje prawa z tytułu niezgodności towaru z umową (2 lata) obowiązują zawsze, niezależnie od gwarancji.' ),
				array( 'Czy muszę kontaktować się z producentem?', 'Nie. Reklamację składasz do nas, nie do producenta ani nadawcy paczki.' ),
			),
		),
		array(
			'id'    => 'kontakt',
			'title' => 'Kontakt',
			'items' => array(
				array( 'Jak się z wami skontaktować?', 'E-mail: ' . esc_html( $email ) . ( $phone ? ', telefon: ' . esc_html( $phone ) : '' ) . '. Możesz też użyć formularza na stronie ' . ace_faq_link( 'kontakt', 'Kontakt' ) . '.' ),
				array( 'Kto jest sprzedawcą?', '2ACE sp. z o.o. z siedzibą w Warszawie. Pełne dane firmy: ' . ace_faq_link( 'dane-sprzedawcy', 'Dane sprzedawcy' ) . '.' ),
			),
		),
	);
}

/**
 * Category questions by catalogue main category (ace_catalog_key of the name). Only answers that are true for every
 * product of the category; anything product-specific belongs in the product's own questions.
 *
 * @return array[] key => list of question, answer.
 */
function ace_faq_categories() {
	return array(
		'oswietlenie'                => array(
			array( 'Czy montaż lampy wymaga elektryka?', 'Lampy podłączane na stałe do instalacji 230 V powinien podłączyć uprawniony elektryk. Lampy z wtyczką lub zasilane przez USB podłączasz sam. Sposób zasilania znajdziesz w specyfikacji produktu.' ),
			array( 'Czy mogę zwrócić lampę po rozpakowaniu?', 'Tak, w ciągu 14 dni. Możesz ją sprawdzić tak, jak w sklepie stacjonarnym. Jeśli korzystanie wykroczy poza sprawdzenie, możemy obniżyć zwrot o zmniejszenie wartości towaru.' ),
		),
		'dom-i-kuchnia'              => array(
			array( 'Czy montaż wentylatora sufitowego wymaga elektryka?', 'Tak. Wentylatory sufitowe i lampy z wentylatorem podłącza się do instalacji 230 V, więc montaż powinien wykonać uprawniony elektryk.' ),
			array( 'Jak dobrać rozmiar urządzenia do pomieszczenia?', 'Sprawdź wymiary i dane techniczne w zakładce Specyfikacja. Jeśli nie masz pewności, napisz do nas przed zakupem.' ),
		),
		'sport-i-turystyka'          => array(
			array( 'Czy produkt jest wodoodporny?', 'Tylko jeśli jest to napisane w specyfikacji produktu (np. klasa wodoodporności lub słup wody). Nie zakładaj wodoodporności, jeśli jej tam nie ma.' ),
			array( 'Czy mogę zwrócić namiot lub materac po rozłożeniu?', 'Tak, w ciągu 14 dni. Możesz go rozłożyć i sprawdzić w domu, tak jak w sklepie. Użycie w terenie wykracza poza sprawdzenie i może obniżyć kwotę zwrotu.' ),
		),
		'uroda-i-zdrowie'            => array(
			array( 'Czy urządzenie zastępuje wizytę u lekarza?', 'Nie. Nasze urządzenia nie są wyrobami medycznymi, chyba że opis wyraźnie mówi inaczej. W razie problemów zdrowotnych skonsultuj się z lekarzem.' ),
		),
		'zabawki-i-gry'              => array(
			array( 'Od jakiego wieku jest zabawka?', 'Wiek i ostrzeżenia znajdziesz na opakowaniu i w opisie produktu. Zabawki z małymi elementami nie są dla dzieci poniżej 3 lat.' ),
		),
		'elektronika'                => array(
			array( 'Czy urządzenie będzie działać z moim telefonem?', 'Wymagania (system, wersja Bluetooth, złącze) znajdziesz w specyfikacji produktu. Jeśli nie masz pewności, napisz do nas przed zakupem.' ),
		),
		'komputery-i-gaming'         => array(
			array( 'Czy akcesorium pasuje do mojego sprzętu?', 'Zgodność (złącza, systemy, wymiary) znajdziesz w specyfikacji produktu. Jeśli nie masz pewności, napisz do nas przed zakupem.' ),
		),
	);
}

/**
 * The shop questions every product shows after its category questions.
 *
 * @return array[] question, answer.
 */
function ace_faq_product_common() {
	$shop = ace_faq_shop();
	return array( $shop[0]['items'][1], $shop[2]['items'][0], $shop[3]['items'][0] );
}

/**
 * Category + shop questions for a product without its own questions.
 *
 * @param WC_Product $product Product.
 * @return array[] question, answer (HTML).
 */
function ace_faq_default_for_product( $product ) {
	$items = array();
	$cats  = function_exists( 'ace_category_catalog' ) ? $product->get_category_ids() : array();
	$map   = ace_faq_categories();
	foreach ( $cats as $id ) {
		$top = get_term( $id, 'product_cat' );
		while ( $top && ! is_wp_error( $top ) && $top->parent ) {
			$top = get_term( $top->parent, 'product_cat' );
		}
		if ( ! $top || is_wp_error( $top ) ) {
			continue;
		}
		$entry = ace_catalog_top( $top->name );
		$key   = ace_catalog_key( $entry ? $entry['name'] : $top->name );
		if ( isset( $map[ $key ] ) ) {
			$items = $map[ $key ];
			break;
		}
	}
	return array_merge( $items, ace_faq_product_common() );
}

/**
 * FAQPage structured data.
 *
 * @param array[] $items question, answer (HTML allowed).
 * @return string Script tag, or ''.
 */
function ace_faq_schema( $items ) {
	if ( ! $items ) {
		return '';
	}
	$data = array(
		'@context'   => 'https://schema.org',
		'@type'      => 'FAQPage',
		'mainEntity' => array_map(
			static function ( $qa ) {
				return array(
					'@type'          => 'Question',
					'name'           => html_entity_decode( wp_strip_all_tags( $qa[0] ), ENT_QUOTES, 'UTF-8' ),
					'acceptedAnswer' => array( '@type' => 'Answer', 'text' => html_entity_decode( wp_strip_all_tags( $qa[1] ), ENT_QUOTES, 'UTF-8' ) ),
				);
			},
			array_values( $items )
		),
	);
	return '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>';
}

/**
 * Questions as an accordion.
 *
 * @param array[] $items question, answer (HTML: links only).
 * @return string HTML.
 */
function ace_faq_list_html( $items ) {
	$html = '<div class="faq">';
	foreach ( $items as $qa ) {
		$html .= '<details class="faq__item"><summary class="faq__q">' . esc_html( $qa[0] ) . '</summary><div class="faq__a">'
			. wpautop( wp_kses( $qa[1], array( 'a' => array( 'href' => true ) ) ) ) . '</div></details>';
	}
	return $html . '</div>';
}

/**
 * [ace_faq]: the shop FAQ with a table of contents and FAQPage data.
 *
 * @return string HTML.
 */
function ace_faq_shortcode() {
	$sections = ace_faq_shop();
	$html     = '<nav class="faq-toc" aria-label="' . esc_attr__( 'FAQ topics', '2acetech' ) . '"><ul>';
	foreach ( $sections as $s ) {
		$html .= '<li><a href="#' . esc_attr( $s['id'] ) . '">' . esc_html( $s['title'] ) . '</a></li>';
	}
	$html .= '</ul></nav>';
	$all   = array();
	foreach ( $sections as $s ) {
		$html .= '<h2 id="' . esc_attr( $s['id'] ) . '">' . esc_html( $s['title'] ) . '</h2>' . ace_faq_list_html( $s['items'] );
		$all   = array_merge( $all, $s['items'] );
	}
	return $html . ace_faq_schema( $all );
}
add_shortcode( 'ace_faq', 'ace_faq_shortcode' );

/** FAQPage data on product pages (own questions, else the category defaults that the FAQ tab shows). */
function ace_faq_product_schema() {
	if ( ! function_exists( 'is_product' ) || ! is_product() ) {
		return;
	}
	$product = wc_get_product( get_queried_object_id() );
	if ( $product && function_exists( 'ace_faq_items' ) ) {
		echo ace_faq_schema( ace_faq_items( $product ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON built with wp_json_encode.
	}
}
add_action( 'wp_footer', 'ace_faq_product_schema' );
