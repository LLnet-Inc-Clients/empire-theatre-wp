<?php
/**
 * The printable menu: a Letter-size PDF built from the same menu data as the
 * website, in English (/menu.pdf) and French (/fr/menu.pdf).
 *
 * Every PDF carries the menu version and date (see MenuVersion), and its
 * download name does too ("empire-menu-v3-2026-12-15.pdf"), so an old
 * printout is easy to tell from the current menu. Files are built once per
 * version and language and kept in uploads/empire-menu/.
 *
 * Dompdf (vendor/, LGPL) is loaded only while a PDF is being built.
 *
 * @package Empire
 */

namespace Empire\Menu;

use Empire\Blocks\View;
use Empire\I18n;
use Empire\Settings;
use Empire\Util\Money;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class MenuPdf {

	public const BUILD_HOOK = 'empire_menu_pdf_build';

	/** Bump when the layout changes: the PDFs are rebuilt, the menu version stays. */
	private const TEMPLATE_REV = 1;

	private const INK   = '#1d1b1a';
	private const RED   = '#d0302a';
	private const MUTED = '#5a524c';

	public static function register(): void {
		add_action( 'init', static fn() => add_rewrite_rule( '^menu\.pdf$', 'index.php?empire_menu_pdf=1', 'top' ) );
		add_filter( 'query_vars', static fn( $v ) => array_merge( $v, array( 'empire_menu_pdf' ) ) );
		add_filter( 'redirect_canonical', static fn( $r ) => get_query_var( 'empire_menu_pdf' ) ? false : $r );
		add_action( 'template_redirect', array( self::class, 'serve' ), 0 );
		add_action( self::BUILD_HOOK, array( self::class, 'build_all' ) );
	}

	/** Public address of the current PDF. */
	public static function url( string $lang = 'en' ): string {
		return I18n::url( home_url( '/menu.pdf' ), 'fr' === $lang ? 'fr' : 'en' );
	}

	/** Download name, e.g. empire-menu-v3-2026-12-15.pdf / menu-empire-v3-2026-12-15.pdf. */
	public static function filename( string $lang, array $v ): string {
		return ( 'fr' === $lang ? 'menu-empire' : 'empire-menu' ) . '-v' . (int) $v['n'] . '-' . substr( (string) $v['updated'], 0, 10 ) . '.pdf';
	}

	private static function dir(): string {
		$dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'empire-menu';
		wp_mkdir_p( $dir . '/fonts' );
		wp_mkdir_p( $dir . '/img' );
		return $dir;
	}

	private static function path( string $lang, array $v ): string {
		// The menu's own hash too: a version not yet downloaded keeps its
		// number when it changes (see MenuVersion::sync()).
		$tpl = substr( sha1( EMPIRE_VERSION . '|' . self::TEMPLATE_REV . '|' . ( $v['hash'] ?? '' ) ), 0, 12 );
		return self::dir() . '/menu-v' . (int) $v['n'] . '-' . $lang . '-' . $tpl . '.pdf';
	}

	/** The current PDF file for a language, built if needed. */
	public static function file( string $lang ): string {
		$lang = 'fr' === $lang ? 'fr' : 'en';
		$v    = MenuVersion::sync();
		$path = self::path( $lang, $v );
		if ( ! file_exists( $path ) ) {
			self::build( $lang, $v );
		}
		return $path;
	}

	public static function build_all(): void {
		foreach ( array( 'en', 'fr' ) as $lang ) {
			try {
				self::file( $lang );
			} catch ( \Throwable $e ) {
				error_log( 'Empire menu PDF (' . $lang . '): ' . $e->getMessage() ); // phpcs:ignore
			}
		}
	}

	public static function serve(): void {
		if ( ! get_query_var( 'empire_menu_pdf' ) ) {
			return;
		}
		$lang = View::lang();
		try {
			$path = self::file( $lang );
		} catch ( \Throwable $e ) {
			error_log( 'Empire menu PDF: ' . $e->getMessage() ); // phpcs:ignore
			wp_die( esc_html( I18n::t( 'The printable menu is being updated. Please try again in a minute.' ) ), '', array( 'response' => 503 ) );
		}
		MenuVersion::mark_served();
		$v    = MenuVersion::current();
		$etag = '"' . basename( $path, '.pdf' ) . '"';
		status_header( 200 );
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . self::filename( $lang, $v ) . '"' );
		header( 'Cache-Control: no-cache' );
		header( 'ETag: ' . $etag );
		header( 'X-Robots-Tag: noindex' );
		if ( trim( (string) ( $_SERVER['HTTP_IF_NONE_MATCH'] ?? '' ) ) === $etag ) { // phpcs:ignore
			status_header( 304 );
			exit;
		}
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore
		exit;
	}

	/** Build one PDF. Throws when Dompdf fails. */
	private static function build( string $lang, array $v ): void {
		$path = self::path( $lang, $v );
		$lock = 'empire_menu_pdf_lock_' . $lang;
		if ( get_transient( $lock ) ) {
			// Another request is building it: wait for it rather than build twice.
			for ( $i = 0; $i < 30 && ! file_exists( $path ); $i++ ) {
				usleep( 500000 );
			}
			if ( file_exists( $path ) ) {
				return;
			}
		}
		set_transient( $lock, 1, 90 );
		wp_raise_memory_limit( 'admin' );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 90 ); // phpcs:ignore
		}
		$prev = I18n::lang();
		I18n::set_lang( $lang );
		try {
			$html = self::html( $lang, $v );
			$out  = self::render( $html, $lang, $v );
		} finally {
			I18n::set_lang( $prev );
			delete_transient( $lock );
		}
		$tmp = $path . '.tmp';
		if ( false === file_put_contents( $tmp, $out ) || ! rename( $tmp, $path ) ) { // phpcs:ignore
			throw new \RuntimeException( 'Could not write ' . $path );
		}
		// Older PDFs of this language are no longer needed.
		foreach ( (array) glob( self::dir() . '/menu-v*-' . $lang . '-*.pdf' ) as $old ) {
			if ( $old !== $path ) {
				wp_delete_file( $old );
			}
		}
	}

	private static function render( string $html, string $lang, array $v ): string {
		if ( ! class_exists( '\Dompdf\Dompdf' ) ) {
			require_once EMPIRE_DIR . 'vendor/autoload.php';
		}
		$dir     = self::dir();
		$options = new \Dompdf\Options();
		$options->setChroot( array( rtrim( EMPIRE_DIR, '/' ), $dir ) );
		$options->setIsRemoteEnabled( false );
		$options->setIsPhpEnabled( false );
		$options->setIsJavascriptEnabled( false );
		$options->setFontDir( $dir . '/fonts' );
		$options->setFontCache( $dir . '/fonts' );
		$options->setTempDir( get_temp_dir() );
		$options->setDefaultFont( 'Inter' );
		$options->setDefaultPaperSize( 'letter' );
		$options->setIsFontSubsettingEnabled( true );
		$pdf = new \Dompdf\Dompdf( $options );
		$pdf->loadHtml( $html, 'UTF-8' );
		$pdf->setPaper( 'letter', 'portrait' );
		$pdf->addInfo( 'Title', (string) Settings::get( 'business.name' ) . ' – ' . I18n::t( 'Menu' ) . ' v' . (int) $v['n'] );
		$pdf->addInfo( 'Creator', 'Empire plugin ' . EMPIRE_VERSION );
		$pdf->render();
		$canvas = $pdf->getCanvas();
		$font   = $pdf->getFontMetrics()->getFont( 'Inter' );
		$text   = 'fr' === $lang ? 'Page {PAGE_NUM} de {PAGE_COUNT}' : 'Page {PAGE_NUM} of {PAGE_COUNT}';
		$canvas->page_text( $canvas->get_width() - 32.4 - 60, $canvas->get_height() - 40, $text, $font, 7.5, array( 0.35, 0.32, 0.3 ) );
		return (string) $pdf->output();
	}

	/**
	 * A square JPEG copy of a photo for the PDF (Dompdf embeds JPEG as is;
	 * WebP would become a large PNG). Cached by attachment and modified time.
	 */
	private static function photo( int $id ): string {
		$src = get_attached_file( $id );
		if ( ! $src || ! file_exists( $src ) ) {
			return '';
		}
		$mod  = strtotime( (string) get_post_field( 'post_modified_gmt', $id ) ) ?: 0;
		$dest = self::dir() . '/img/' . $id . '-' . $mod . '.jpg';
		if ( file_exists( $dest ) ) {
			return $dest;
		}
		$editor = wp_get_image_editor( $src );
		if ( is_wp_error( $editor ) ) {
			return '';
		}
		$editor->resize( 360, 360, true );
		$editor->set_quality( 78 );
		// The site turns generated JPEGs into WebP (see Plugin); this copy must stay JPEG.
		$keep = static function ( $formats ) {
			unset( $formats['image/jpeg'] );
			return $formats;
		};
		add_filter( 'image_editor_output_format', $keep, 99 );
		$saved = $editor->save( $dest, 'image/jpeg' );
		remove_filter( 'image_editor_output_format', $keep, 99 );
		if ( is_wp_error( $saved ) ) {
			return '';
		}
		foreach ( (array) glob( self::dir() . '/img/' . $id . '-*.jpg' ) as $old ) {
			if ( $old !== $saved['path'] ) {
				wp_delete_file( $old );
			}
		}
		return (string) $saved['path'];
	}

	/** "Wed–Thu 5–10:30 pm · Sat 12–11:30 pm" from a weekly hours setting. */
	public static function week_label( array $week, string $lang ): string {
		$names = 'fr' === $lang
			? array( 'mon' => 'lun.', 'tue' => 'mar.', 'wed' => 'mer.', 'thu' => 'jeu.', 'fri' => 'ven.', 'sat' => 'sam.', 'sun' => 'dim.' )
			: array( 'mon' => 'Mon', 'tue' => 'Tue', 'wed' => 'Wed', 'thu' => 'Thu', 'fri' => 'Fri', 'sat' => 'Sat', 'sun' => 'Sun' );
		$groups = array();
		foreach ( Settings::DAYS as $d ) {
			$ranges = (array) ( $week[ $d ] ?? array() );
			$label  = implode(
				', ',
				array_map( static fn( $r ) => Time::hm_label( $r[0], $lang ) . '–' . Time::hm_label( $r[1], $lang ), $ranges )
			);
			$last = count( $groups ) - 1;
			if ( $last >= 0 && $groups[ $last ]['label'] === $label ) {
				$groups[ $last ]['to'] = $d;
			} else {
				$groups[] = array( 'from' => $d, 'to' => $d, 'label' => $label );
			}
		}
		$parts = array();
		foreach ( $groups as $g ) {
			if ( '' === $g['label'] ) {
				continue;
			}
			$days    = $g['from'] === $g['to'] ? $names[ $g['from'] ] : $names[ $g['from'] ] . '–' . $names[ $g['to'] ];
			$parts[] = $days . ' ' . $g['label'];
		}
		return implode( ' · ', $parts );
	}

	private static function e( string $s ): string {
		return htmlspecialchars( $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/** The price cell: before tax, with the price including tax below; or "Price TBC". */
	private static function price( array $i, string $lang ): string {
		if ( ! $i['price_confirmed'] || ( null === $i['price_cents'] && ! $i['sizes'] ) ) {
			return '<span class="tbc">' . self::e( Money::format( null, $lang ) ) . '</span>';
		}
		if ( $i['sizes'] ) {
			return '';
		}
		return '<b>' . self::e( Money::format( $i['price_cents'], $lang ) ) . '</b><br><span class="tax">' . self::e( sprintf( I18n::t( '%s with tax' ), Money::format( $i['with_tax_cents'], $lang ) ) ) . '</span>';
	}

	private static function item( array $i, string $lang ): string {
		$name  = 'fr' === $lang && $i['name_fr'] ? $i['name_fr'] : $i['name'];
		$desc  = 'fr' === $lang && $i['description_fr'] ? $i['description_fr'] : (string) $i['description'];
		$lines = '';
		if ( $desc ) {
			$lines .= '<div class="ds">' . self::e( $desc ) . '</div>';
		}
		if ( $i['sizes'] && $i['price_confirmed'] ) {
			$sizes = array();
			foreach ( $i['sizes'] as $s ) {
				if ( null !== $s['price_cents'] ) {
					$sizes[] = '<span class="nb">' . self::e( 'fr' === $lang && $s['label_fr'] ? $s['label_fr'] : $s['label'] ) . ' <b>' . self::e( Money::format( $s['price_cents'], $lang ) ) . '</b></span>';
				}
			}
			$lines .= $sizes ? '<div class="sz">' . implode( ' &middot; ', $sizes ) . '</div>' : '';
		}
		foreach ( (array) $i['options'] as $g ) {
			$choices = array();
			foreach ( (array) ( $g['choices'] ?? array() ) as $c ) {
				$label     = 'fr' === $lang && ! empty( $c['label_fr'] ) ? $c['label_fr'] : (string) $c['label'];
				$choices[] = '<span class="nb">' . self::e( $label ) . ( ! empty( $c['price_cents'] ) && $i['price_confirmed'] ? ' +' . self::e( Money::format( (int) $c['price_cents'], $lang ) ) : '' ) . '</span>';
			}
			if ( $choices ) {
				$glabel = 'fr' === $lang && ! empty( $g['label_fr'] ) ? $g['label_fr'] : (string) ( $g['label'] ?? '' );
				$lines .= '<div class="op">' . ( $glabel ? '<b>' . self::e( $glabel ) . ':</b> ' : '' ) . implode( ', ', $choices ) . '</div>';
			}
		}
		if ( $i['labels'] ) {
			$tags = '';
			foreach ( $i['labels'] as $slug ) {
				$names = MenuType::LABELS[ $slug ] ?? array( $slug, $slug );
				$tags .= '<span class="tag">' . self::e( 'fr' === $lang ? $names[1] : $names[0] ) . '</span> ';
			}
			$lines .= '<div class="tags">' . $tags . '</div>';
		}
		$photo = $i['photo_id'] ? self::photo( (int) $i['photo_id'] ) : '';
		$text  = '<table class="ln"><tr><td class="nm">' . self::e( $name ) . '</td><td class="ld"></td><td class="pr">' . self::price( $i, $lang ) . '</td></tr></table>' . $lines;
		if ( ! $photo ) {
			return $text;
		}
		return '<table class="wp"><tr><td class="ph"><img src="' . self::e( $photo ) . '" alt=""></td><td class="tx">' . $text . '</td></tr></table>';
	}

	/** The menu as Dompdf-friendly HTML (tables and floats; no flex or grid). */
	public static function html( string $lang, array $v ): string {
		$font = EMPIRE_DIR . 'assets/fonts/pdf/';
		$css  = '
@font-face{font-family:"Inter";font-weight:400;src:url("' . $font . 'Inter-Regular.ttf") format("truetype")}
@font-face{font-family:"Inter";font-weight:600;src:url("' . $font . 'Inter-SemiBold.ttf") format("truetype")}
@font-face{font-family:"Inter";font-weight:700;src:url("' . $font . 'Inter-Bold.ttf") format("truetype")}
@font-face{font-family:"Archivo Black";font-weight:400;src:url("' . $font . 'ArchivoBlack-Regular.ttf") format("truetype")}
@page{margin:0.45in 0.45in 0.75in 0.45in}
body{font-family:"Inter";font-size:9pt;line-height:1.3;color:' . self::INK . '}
.hd{font-family:"Archivo Black";font-weight:400}
table{border-collapse:collapse;width:100%}
td{vertical-align:top;padding:0}
.top td{vertical-align:middle}
.top .logo img{height:44pt}
.top .contact{text-align:right;font-size:9pt;color:' . self::MUTED . ';line-height:1.45}
.top .contact b{color:' . self::INK . ';font-size:11pt}
.title{margin:6pt 0 0 0}
.title .hd{font-size:30pt;color:' . self::RED . ';line-height:1}
.title .tag-line{font-size:10pt;color:' . self::MUTED . '}
.checker{margin:8pt 0 6pt 0;height:7pt}
.checker td{height:7pt;width:2.0833%}
.hours{font-size:8.5pt;color:' . self::MUTED . ';margin-bottom:4pt}
.sec{margin-top:12pt}
.sec-hd{background:' . self::RED . ';color:#fff;font-family:"Archivo Black";font-size:15pt;padding:5pt 10pt 4pt 10pt;border-radius:5pt;page-break-after:avoid}
.sec-note{font-size:8.5pt;color:' . self::MUTED . ';margin:4pt 2pt 0 2pt;page-break-after:avoid}
.items{margin-top:2pt}
.items tr{page-break-inside:avoid}
.items td.cell{width:50%;padding:8pt 8pt 6pt 2pt;border-bottom:0.6pt solid #e7e1dc}
.items td.cell.r{padding-left:10pt;padding-right:2pt}
.ln td{vertical-align:bottom}
.ln .nm{font-weight:700;font-size:10.5pt;white-space:nowrap;padding-right:3pt}
.ln .ld{border-bottom:1.2pt dotted #b9b1aa;width:100%}
.ln .pr{text-align:right;white-space:nowrap;padding-left:3pt;font-size:10pt}
.pr .tax{font-size:7pt;color:' . self::MUTED . ';font-weight:400}
.pr .tbc{font-size:8pt;color:' . self::MUTED . ';font-weight:600}
.ds{margin-top:2pt;color:#3d3632}
.sz,.op{margin-top:2pt;font-size:8.5pt}
.nb{white-space:nowrap}
.tags{margin-top:3pt}
.tag{font-size:6.5pt;font-weight:700;text-transform:uppercase;letter-spacing:0.4pt;color:#123f82;background:#e8eff9;padding:1pt 4pt;border-radius:3pt}
.wp .ph{width:58pt;padding-right:7pt}
.wp .ph img{width:58pt;height:58pt;border-radius:6pt}
#foot{position:fixed;left:0;right:0;bottom:-0.55in;height:0.45in;font-size:7.5pt;color:' . self::MUTED . ';border-top:0.8pt solid #e7e1dc;padding-top:4pt}
#foot b{color:' . self::INK . '}
';
		// Header.
		$name    = (string) Settings::get( 'business.name' );
		$addr    = (array) Settings::get( 'business.address' );
		$phone   = (string) Settings::get( 'business.phone' );
		$tagline = 'fr' === $lang ? I18n::t( (string) Settings::get( 'business.tagline' ) ) : (string) Settings::get( 'business.tagline' );
		$web     = preg_replace( '#^https?://#', '', untrailingslashit( View::page_url( 'menu', $lang ) ) );
		$logo    = 'data:image/svg+xml;base64,' . base64_encode( View::logo( 128 ) ); // phpcs:ignore
		$out     = '<table class="top"><tr><td class="logo"><img src="' . $logo . '" alt="Empire"></td>'
			. '<td class="contact"><b>' . self::e( $phone ) . '</b><br>' . self::e( trim( ( $addr['street'] ?? '' ) . ', ' . ( $addr['city'] ?? '' ) . ' ' . ( $addr['region'] ?? '' ) ) ) . '<br>' . self::e( $web ) . '</td></tr></table>'
			. '<div class="title"><span class="hd">' . self::e( I18n::t( 'Menu' ) ) . '</span><br><span class="tag-line">' . self::e( $name . ( $tagline ? ' · ' . $tagline : '' ) ) . '</span></div>';
		$cells = '';
		for ( $c = 0; $c < 48; $c++ ) {
			$cells .= '<td style="background:' . ( $c % 2 ? '#ffffff' : self::INK ) . '"></td>';
		}
		$out .= '<table class="checker"><tr>' . $cells . '</tr></table>';
		if ( Settings::get( 'hours.confirmed' ) ) {
			$k   = self::week_label( (array) Settings::get( 'hours.weekly.kitchen' ), $lang );
			$ic  = self::week_label( (array) Settings::get( 'hours.weekly.icecream' ), $lang );
			$out .= '<div class="hours">' . ( $k ? '<b>' . self::e( I18n::t( 'Kitchen' ) ) . ':</b> ' . self::e( $k ) : '' ) . ( $k && $ic ? ' &nbsp;·&nbsp; ' : '' ) . ( $ic ? '<b>' . self::e( I18n::t( 'Ice cream window' ) ) . ':</b> ' . self::e( $ic ) : '' ) . '</div>';
		} else {
			$out .= '<div class="hours">' . self::e( sprintf( I18n::t( 'Call %s for today’s hours.' ), $phone ) ) . ' ' . self::e( sprintf( I18n::t( 'Order ahead: %s' ), $phone ) ) . '</div>';
		}

		// Sections, two items per row.
		foreach ( Menu::sections() as $s ) {
			if ( ! $s['items'] ) {
				continue;
			}
			$note = 'fr' === $lang && $s['note_fr'] ? $s['note_fr'] : $s['note'];
			if ( in_array( $s['slug'], array( 'icecream', 'slushies' ), true ) ) {
				$note = trim( $note . ' ' . sprintf( I18n::t( 'Flavours change often: ask at the window, or see today’s flavours at %s' ), $web ) );
			}
			$out .= '<div class="sec"><div class="sec-hd">' . self::e( 'fr' === $lang && $s['name_fr'] ? $s['name_fr'] : $s['name'] ) . '</div>'
				. ( $note ? '<div class="sec-note">' . self::e( $note ) . '</div>' : '' ) . '<table class="items">';
			foreach ( array_chunk( $s['items'], 2 ) as $pair ) {
				$out .= '<tr><td class="cell">' . self::item( $pair[0], $lang ) . '</td><td class="cell r">' . ( isset( $pair[1] ) ? self::item( $pair[1], $lang ) : '' ) . '</td></tr>';
			}
			$out .= '</table></div>';
		}

		// Footer on every page.
		$tax  = Settings::get( 'tax.small_food_rule' ) ? I18n::t( 'Prices are before tax; the price with 13% HST is shown beside each. Food and drinks totalling $4 or less pay 5% GST only.' ) : I18n::t( 'Prices are before tax; the price with 13% HST is shown beside each.' );
		$foot = '<div id="foot"><b>' . self::e( sprintf( I18n::t( 'Menu updated %1$s · Version %2$d' ), MenuVersion::date_label( $lang, $v ), (int) $v['n'] ) ) . '</b><br>'
			. self::e( $tax ) . '<br>'
			. self::e( sprintf( I18n::t( 'Prices and items can change. The latest menu is always at %s' ), preg_replace( '#^https?://#', '', self::url( $lang ) ) ) ) . '</div>';

		return '<!doctype html><html lang="' . ( 'fr' === $lang ? 'fr-CA' : 'en-CA' ) . '"><head><meta charset="utf-8"><style>' . $css . '</style></head><body>' . $foot . $out . '</body></html>';
	}
}
