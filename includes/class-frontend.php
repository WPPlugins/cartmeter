<?php
/**
 * The bar in the shop: where it shows, its HTML, its files and the refresh request.
 *
 * @package FreeShippingProgressBar
 */

namespace FreeShippingProgressBar;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the bar in the places the shop owner picked.
 */
class Frontend {

	/**
	 * The page's own bar ('cart', 'checkout', 'product') or '' (then the top bar shows).
	 *
	 * @var string
	 */
	private static $page = '';

	/**
	 * Whether the top bar shows on this page.
	 *
	 * @var bool
	 */
	private static $show_top = false;

	/**
	 * Places already printed on this page.
	 *
	 * @var array<string, bool>
	 */
	private static $printed = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp', array( __CLASS__, 'setup' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_body_open', array( __CLASS__, 'top' ), 5 );
		add_action( 'wp_footer', array( __CLASS__, 'top_fallback' ), 5 );
		add_action( 'woocommerce_before_cart', array( __CLASS__, 'cart' ), 20 );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'checkout' ), 5 );
		add_action( 'woocommerce_widget_shopping_cart_before_buttons', array( __CLASS__, 'mini' ) );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'product' ), 31 );
		add_filter( 'render_block', array( __CLASS__, 'render_block' ), 10, 2 );
		add_shortcode( 'fspbar', array( __CLASS__, 'shortcode' ) );
		add_action( 'wc_ajax_fspbar_refresh', array( __CLASS__, 'refresh' ) );
		add_filter( 'woocommerce_shipping_chosen_method', array( __CLASS__, 'choose_free_shipping' ), 10, 3 );

		// The cart changed during this request: count again.
		foreach ( array( 'woocommerce_add_to_cart', 'woocommerce_cart_item_removed', 'woocommerce_cart_emptied', 'woocommerce_after_calculate_totals', 'woocommerce_applied_coupon', 'woocommerce_removed_coupon' ) as $hook ) {
			add_action( $hook, array( Goal::class, 'flush' ) );
		}
	}

	/**
	 * Runs once WordPress knows which page is shown: picks the page's bar.
	 */
	public static function setup() {
		$s = Settings::get();
		if ( is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' ) ) {
			self::$page     = 'none';
			self::$show_top = false;
			return;
		}
		if ( $s['place_cart'] && self::is_cart_page() ) {
			self::$page = 'cart';
		} elseif ( $s['place_checkout'] && self::is_checkout_page() ) {
			self::$page = 'checkout';
		} elseif ( $s['place_product'] && is_product() ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( $product && $product->needs_shipping() ) {
				self::$page = 'product';
			}
		}

		/**
		 * Filters whether the top bar shows on this page.
		 *
		 * @param bool   $show Whether it shows.
		 * @param string $page The page's own bar ('cart', 'checkout', 'product') or ''.
		 */
		self::$show_top = (bool) apply_filters( 'fspbar_show_top', $s['place_top'] && '' === self::$page, self::$page );
	}

	/**
	 * Whether this is the cart page (also a page with the Cart block that is not set as the cart page).
	 *
	 * @return bool
	 */
	private static function is_cart_page() {
		return is_cart() || ( is_singular() && has_block( 'woocommerce/cart', get_queried_object_id() ) );
	}

	/**
	 * Whether this is the checkout page.
	 *
	 * @return bool
	 */
	private static function is_checkout_page() {
		return is_checkout() || ( is_singular() && has_block( 'woocommerce/checkout', get_queried_object_id() ) );
	}

	/**
	 * Whether any place is switched on.
	 *
	 * @return bool
	 */
	private static function any_place() {
		$s = Settings::get();
		return $s['place_top'] || $s['place_cart'] || $s['place_checkout'] || $s['place_mini'] || $s['place_product'];
	}

	/**
	 * Loads the bar's CSS and JS on shop pages.
	 */
	public static function assets() {
		if ( ! self::any_place() || 'none' === self::$page ) {
			return;
		}
		self::enqueue();
	}

	/**
	 * Queues the bar's files (also called by the shortcode).
	 */
	public static function enqueue() {
		if ( wp_script_is( 'fspbar', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_style( 'fspbar', FSPBAR_URL . 'assets/css/bar.css', array(), FSPBAR_VERSION );
		wp_add_inline_style( 'fspbar', self::inline_css() );
		wp_enqueue_script(
			'fspbar',
			FSPBAR_URL . 'assets/js/bar.js',
			array(),
			FSPBAR_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			'fspbar',
			'window.fspbarConfig = ' . wp_json_encode( array( 'url' => \WC_AJAX::get_endpoint( 'fspbar_refresh' ) ) ) . ';',
			'before'
		);

		/**
		 * Fires after the bar's files are queued. Add-ons queue theirs here.
		 */
		do_action( 'fspbar_enqueue_assets' );
	}

	/**
	 * CSS variables for the chosen color.
	 *
	 * @return string
	 */
	public static function inline_css() {
		$color = Settings::color();
		$css   = '.fspbar{--fspbar-color:' . $color . ';--fspbar-on-color:' . Settings::text_color_for( $color ) . ';}';

		/**
		 * Filters the bar's inline CSS (add-ons add their design here).
		 *
		 * @param string $css CSS.
		 */
		return (string) apply_filters( 'fspbar_inline_css', $css );
	}

	// Places.

	/**
	 * Top of every page (themes call wp_body_open right after <body>).
	 */
	public static function top() {
		if ( self::$show_top && empty( self::$printed['top'] ) ) {
			self::$printed['top'] = true;
			echo wp_kses( self::bar( 'top' ), self::allowed_html() );
		}
	}

	/**
	 * Themes without wp_body_open: print the top bar in the footer; the script moves it to the top.
	 */
	public static function top_fallback() {
		if ( self::$show_top && empty( self::$printed['top'] ) ) {
			self::$printed['top'] = true;
			echo wp_kses( self::bar( 'top', array( 'data-fspbar-move' => 'top' ) ), self::allowed_html() );
		}
	}

	/**
	 * Cart page (classic cart).
	 */
	public static function cart() {
		if ( 'cart' === self::$page && empty( self::$printed['cart'] ) ) {
			self::$printed['cart'] = true;
			echo wp_kses( self::bar( 'cart' ), self::allowed_html() );
		}
	}

	/**
	 * Checkout page (classic checkout).
	 */
	public static function checkout() {
		if ( 'checkout' === self::$page && empty( self::$printed['checkout'] ) ) {
			self::$printed['checkout'] = true;
			echo wp_kses( self::bar( 'checkout' ), self::allowed_html() );
		}
	}

	/**
	 * Mini cart (the cart widget, e.g. Storefront's header cart). Also printed when WooCommerce refreshes it.
	 */
	public static function mini() {
		if ( Settings::get()['place_mini'] ) {
			echo wp_kses( self::bar( 'mini' ), self::allowed_html() );
		}
	}

	/**
	 * Product page, under Add to cart (classic themes).
	 */
	public static function product() {
		if ( 'product' === self::$page && empty( self::$printed['product'] ) ) {
			self::$printed['product'] = true;
			echo wp_kses( self::bar( 'product' ), self::allowed_html() );
		}
	}

	/**
	 * Block themes: before the Cart and Checkout blocks, after the product's Add to cart block.
	 *
	 * @param string $content Block HTML.
	 * @param array  $block   Block.
	 * @return string
	 */
	public static function render_block( $content, $block ) {
		$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		if ( 'woocommerce/cart' === $name && 'cart' === self::$page && empty( self::$printed['cart'] ) ) {
			self::$printed['cart'] = true;
			return wp_kses( self::bar( 'cart' ), self::allowed_html() ) . $content;
		}
		if ( 'woocommerce/checkout' === $name && 'checkout' === self::$page && empty( self::$printed['checkout'] ) ) {
			self::$printed['checkout'] = true;
			return wp_kses( self::bar( 'checkout' ), self::allowed_html() ) . $content;
		}
		if ( in_array( $name, array( 'woocommerce/add-to-cart-form', 'woocommerce/add-to-cart-with-options' ), true ) && 'product' === self::$page && empty( self::$printed['product'] ) ) {
			self::$printed['product'] = true;
			return $content . wp_kses( self::bar( 'product' ), self::allowed_html() );
		}
		// Mini-Cart block drawer: above its footer (subtotal and buttons).
		if ( 'woocommerce/mini-cart-footer-block' === $name && Settings::get()['place_mini'] && 'none' !== self::$page ) {
			return wp_kses( self::bar( 'mini' ), self::allowed_html() ) . $content;
		}
		return $content;
	}

	/**
	 * [fspbar] anywhere.
	 *
	 * @return string
	 */
	public static function shortcode() {
		if ( is_admin() || wp_is_json_request() ) {
			return '';
		}
		self::enqueue();
		return wp_kses( self::bar( 'inline' ), self::allowed_html() );
	}

	// HTML.

	/**
	 * The whole bar for a place.
	 *
	 * @param string $place top, cart, checkout, mini, product or inline.
	 * @param array  $attrs Extra attributes.
	 * @return string HTML.
	 */
	public static function bar( $place, array $attrs = array() ) {
		$s       = Settings::get();
		$state   = Goal::state();
		$classes = array( 'fspbar', 'fspbar--' . $place, 'fspbar--' . $s['style'] );
		if ( 'top' === $place && ! $s['top_empty'] ) {
			$classes[] = 'fspbar--hide-empty';
		}

		/**
		 * Filters the bar's CSS classes.
		 *
		 * @param string[] $classes Classes.
		 * @param string   $place   Place.
		 * @param array    $s       Settings.
		 */
		$classes = array_map( 'sanitize_html_class', (array) apply_filters( 'fspbar_bar_classes', $classes, $place, $s ) );

		$context = array();
		if ( 'product' === $place && is_product() ) {
			$context['product']    = get_queried_object_id();
			$attrs['data-product'] = $context['product'];
		}

		$attrs = array_merge(
			array(
				'class'       => implode( ' ', $classes ),
				'data-fspbar' => $place,
				'data-state'  => $state['state'],
				'data-hash'   => WC()->cart ? WC()->cart->get_cart_hash() : '',
				'aria-live'   => 'polite',
			),
			$attrs
		);
		$html  = '<div';
		foreach ( $attrs as $name => $value ) {
			$html .= ' ' . esc_attr( $name ) . '="' . esc_attr( (string) $value ) . '"';
		}
		return $html . '>' . self::inner( $state, $place, $context ) . '</div>';
	}

	/**
	 * Tags and attributes a bar may contain. Every bar is passed through wp_kses() with this list when it is
	 * printed, so text and HTML from settings and add-on filters are escaped at output.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$common = array(
			'class'       => true,
			'style'       => true,
			'dir'         => true,
			'translate'   => true,
			'role'        => true,
			'aria-hidden' => true,
			'aria-label'  => true,
			'aria-live'   => true,
			'data-*'      => true,
		);
		$shape  = array(
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
		);
		return array(
			'div'    => array_merge(
				$common,
				array(
					'aria-valuemin' => true,
					'aria-valuemax' => true,
					'aria-valuenow' => true,
				)
			),
			'p'      => $common,
			'span'   => $common,
			'strong' => $common,
			'bdi'    => $common,
			'ul'     => $common,
			'li'     => $common,
			'svg'    => array_merge(
				$common,
				array(
					'viewbox'   => true,
					'width'     => true,
					'height'    => true,
					'focusable' => true,
				)
			),
			'path'   => array_merge( $shape, array( 'd' => true ) ),
			'circle' => array_merge(
				$shape,
				array(
					'cx' => true,
					'cy' => true,
					'r'  => true,
				)
			),
		);
	}

	/**
	 * Places a bar can be in.
	 *
	 * @return string[]
	 */
	public static function places() {
		return array( 'top', 'cart', 'checkout', 'mini', 'product', 'inline' );
	}

	/**
	 * The inside of the bar (swapped by the script when the cart changes).
	 *
	 * @param array  $state   Goal::state().
	 * @param string $place   Place of the bar.
	 * @param array  $context More about the place (product: product ID on product pages).
	 * @return string HTML.
	 */
	public static function inner( array $state, $place = '', array $context = array() ) {
		$message = self::message( $state, $place, $context );
		$html    = '<div class="fspbar__inner">';
		$html   .= '<p class="fspbar__text">' . self::icon( $state ) . '<span class="fspbar__msg">' . $message . '</span></p>';

		if ( in_array( $state['state'], array( 'progress', 'done' ), true ) ) {
			$label = __( 'Progress to free shipping', 'cartmeter' );
			$html .= '<div class="fspbar__track" role="progressbar" aria-label="' . esc_attr( $label ) . '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . esc_attr( (string) (int) $state['percent'] ) . '" style="--fspbar-p:' . esc_attr( (string) (int) $state['percent'] ) . '%">';
			$html .= '<span class="fspbar__fill"></span>';
			// Goals before the last one get a marker on the bar (add-ons with several goals).
			$goals = isset( $state['goals'] ) ? (array) $state['goals'] : array();
			foreach ( array_slice( $goals, 0, -1 ) as $goal ) {
				$html .= '<span class="fspbar__mark' . ( ! empty( $goal['reached'] ) ? ' is-reached' : '' ) . '" style="--fspbar-at:' . esc_attr( (string) (int) $goal['position'] ) . '%"></span>';
			}
			$html .= '</div>';
		}

		/**
		 * Filters the inside of the bar (add-ons add a countdown, reward notes…).
		 *
		 * @param string $after   HTML printed after the progress line.
		 * @param array  $state   Goal::state().
		 * @param string $place   Place of the bar.
		 * @param array  $context More about the place.
		 */
		$html .= (string) apply_filters( 'fspbar_inner_after', '', $state, $place, $context );
		return $html . '</div>';
	}

	/**
	 * The text for the shopper's state, with the amounts filled in.
	 *
	 * @param array  $state   Goal::state().
	 * @param string $place   Place of the bar.
	 * @param array  $context More about the place.
	 * @return string HTML.
	 */
	public static function message( array $state, $place = '', array $context = array() ) {
		$goals = isset( $state['goals'] ) ? (array) $state['goals'] : array();
		$text  = '';
		if ( 'empty' === $state['state'] ) {
			$text = Settings::text( 'text_empty' );
		} elseif ( 'progress' === $state['state'] ) {
			$goal = isset( $goals[ $state['next'] ] ) ? $goals[ $state['next'] ] : array();
			$text = ! empty( $goal['text_progress'] ) ? $goal['text_progress'] : Settings::text( 'text_progress' );
		} elseif ( 'done' === $state['state'] ) {
			$goal = $goals ? end( $goals ) : array();
			$text = ! empty( $goal['text_done'] ) ? $goal['text_done'] : Settings::text( 'text_done' );
		}
		$html = self::fill( $text, $state );

		/**
		 * Filters the message on the bar.
		 *
		 * @param string $html    Message HTML.
		 * @param array  $state   Goal::state().
		 * @param string $place   Place of the bar.
		 * @param array  $context More about the place.
		 */
		return (string) apply_filters( 'fspbar_message', $html, $state, $place, $context );
	}

	/**
	 * Escapes a text and puts the amounts in place of {goal} and {remaining}.
	 *
	 * @param string $text  Text.
	 * @param array  $state Goal::state().
	 * @return string HTML.
	 */
	public static function fill( $text, array $state ) {
		return strtr(
			esc_html( $text ),
			array(
				'{goal}'      => '<strong>' . self::price( (float) $state['goal'] ) . '</strong>',
				'{remaining}' => '<strong>' . self::price( (float) $state['remaining'] ) . '</strong>',
			)
		);
	}

	/**
	 * A price in the shop's format, without ".00" on whole amounts.
	 *
	 * @param float $amount Amount.
	 * @return string HTML.
	 */
	public static function price( $amount ) {
		$whole = abs( $amount - round( $amount ) ) < 0.00001;
		return wc_price( $amount, array( 'decimals' => $whole ? 0 : wc_get_price_decimals() ) );
	}

	/**
	 * Icon before the text.
	 *
	 * @param array $state Goal::state().
	 * @return string SVG.
	 */
	public static function icon( array $state ) {
		$done = 'done' === $state['state'];
		$svg  = $done
			? '<svg class="fspbar__icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9.5" fill="currentColor"/><path d="m7.8 12.3 2.8 2.8 5.6-5.6" fill="none" stroke="var(--fspbar-check, #fff)" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>'
			: '<svg class="fspbar__icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M2.5 6.5h11v9h-11zM13.5 9.5h4l3 3.2v2.8h-7" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="7" cy="17" r="2" fill="var(--fspbar-wheel, #fff)" stroke="currentColor" stroke-width="1.8"/><circle cx="17" cy="17" r="2" fill="var(--fspbar-wheel, #fff)" stroke="currentColor" stroke-width="1.8"/></svg>';

		/**
		 * Filters the icon before the text ('' for none).
		 *
		 * @param string $svg   SVG.
		 * @param array  $state Goal::state().
		 */
		return (string) apply_filters( 'fspbar_icon', $svg, $state );
	}

	/**
	 * When free shipping appears (the shopper just reached it), choose it for them. WooCommerce would keep the paid
	 * choice from before, and the shopper would pay for shipping while the bar says it is free.
	 *
	 * WooCommerce asks this only when the shipping choices changed, so a shopper who then picks another choice keeps
	 * it. Pickup choices are never switched.
	 *
	 * @param string              $method  Choice WooCommerce would make.
	 * @param \WC_Shipping_Rate[] $rates   Shipping choices.
	 * @param string|false        $chosen  Shopper's choice before.
	 * @return string
	 */
	public static function choose_free_shipping( $method, $rates, $chosen = false ) {
		unset( $chosen );
		/**
		 * Filters whether free shipping is chosen for the shopper when it appears.
		 *
		 * @param bool $choose Default true.
		 */
		if ( ! is_array( $rates ) || ! apply_filters( 'fspbar_choose_free_shipping', true ) ) {
			return $method;
		}
		if ( isset( $rates[ $method ] ) && in_array( $rates[ $method ]->get_method_id(), array( 'local_pickup', 'pickup_location' ), true ) ) {
			return $method;
		}
		foreach ( $rates as $key => $rate ) {
			if ( 'free_shipping' === $rate->get_method_id() && (float) $rate->get_cost() <= 0 ) {
				return (string) $key;
			}
		}
		return $method;
	}

	// Refresh.

	/**
	 * ?wc-ajax=fspbar_refresh&places=top,product&product=12 — the bars for the visitor's own cart, after it changed.
	 * Read only: it changes nothing and returns the inside of each bar on the page.
	 */
	public static function refresh() {
		nocache_headers();
		Goal::flush();
		$state = Goal::state();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view of the visitor's own cart, from pages that may be cached.
		$asked   = isset( $_GET['places'] ) ? array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_GET['places'] ) ) ) ) : array();
		$product = isset( $_GET['product'] ) ? absint( $_GET['product'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$places = array();
		foreach ( array_intersect( self::places(), $asked ) as $place ) {
			$places[ $place ] = wp_kses( self::inner( $state, $place, 'product' === $place && $product ? array( 'product' => $product ) : array() ), self::allowed_html() );
		}
		$response = array(
			'state'   => $state['state'],
			'percent' => (int) $state['percent'],
			'html'    => wp_kses( self::inner( $state ), self::allowed_html() ),
			'places'  => (object) $places,
			'hash'    => WC()->cart ? WC()->cart->get_cart_hash() : '',
		);

		/**
		 * Filters the refresh answer.
		 *
		 * @param array $response Answer.
		 * @param array $state    Goal::state().
		 */
		wp_send_json( apply_filters( 'fspbar_refresh_response', $response, $state ) );
	}
}
