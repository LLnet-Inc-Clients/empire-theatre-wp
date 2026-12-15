<?php
/**
 * Customer data retention and the privacy page.
 *
 * @package Empire
 */

namespace Empire;

use Empire\Blocks\View;

defined( 'ABSPATH' ) || exit;

final class Privacy {

	/**
	 * Once a day (from the hourly job): strip names, phones, emails and notes from
	 * orders and booking requests older than privacy.order_days, forget customers
	 * with no recent order, and delete spent or abandoned sign-ups.
	 */
	public static function cleanup(): void {
		if ( get_transient( 'empire_privacy_cleanup' ) ) {
			return;
		}
		set_transient( 'empire_privacy_cleanup', 1, DAY_IN_SECONDS );
		global $wpdb;
		$days   = max( 30, (int) Settings::get( 'privacy.order_days', 180 ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$orders = Install::table( 'orders' );
		$cust   = Install::table( 'customers' );
		$subs   = Install::table( 'subscribers' );
		$book   = Install::table( 'booking_requests' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "UPDATE $orders SET name = '', phone = '', email = '', notes = NULL, email_token = '', ip_hash = '' WHERE created_at < %s AND ( name <> '' OR phone <> '' OR email <> '' )", $cutoff ) );
		$wpdb->query( $wpdb->prepare( "DELETE c FROM $cust c WHERE c.created_at < %s AND NOT EXISTS ( SELECT 1 FROM $orders o WHERE o.customer_id = c.id AND o.created_at >= %s )", $cutoff, $cutoff ) );
		$wpdb->query( $wpdb->prepare( "UPDATE $book SET name = '', email = '', phone = '', notes = NULL WHERE created_at < %s AND ( name <> '' OR email <> '' OR phone <> '' )", $cutoff ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM $subs WHERE ( sent_at IS NOT NULL AND sent_at < %s ) OR ( unsubscribed_at IS NOT NULL ) OR ( confirmed_at IS NULL AND created_at < %s )", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) );
		// phpcs:enable
	}

	/** The privacy page block. Plain statements of what the plugin actually does. */
	public static function render( array $a ): string {
		$days  = (int) Settings::get( 'privacy.order_days', 180 );
		$email = (string) Settings::get( 'business.email' );
		$fr    = 'fr' === View::lang();
		$who   = $email
			? sprintf( $fr ? 'Écrivez-nous à %1$s ou appelez au %2$s.' : 'Email %1$s or call %2$s.', $email, View::phone() )
			: sprintf( $fr ? 'Appelez-nous au %s.' : 'Call us at %s.', View::phone() );
		$sections = $fr
			? array(
				'Ce que nous recueillons' => array(
					'Commandes pour emporter : votre nom, votre numéro de téléphone, votre courriel, votre commande et vos notes. Nous en avons besoin pour préparer la commande, vous confirmer l’heure de cueillette et vous joindre en cas de problème.',
					'« Avisez-moi » : votre courriel et le film choisi. Nous vous écrivons une fois, le jour de la première, après que vous avez confirmé votre adresse.',
					'Votre adresse IP est brouillée (hachée) pour bloquer les commandes en rafale; nous ne gardons pas l’adresse elle-même.',
				),
				'Combien de temps' => array(
					sprintf( 'Après %d jours, nous effaçons le nom, le téléphone, le courriel et les notes des commandes. Il ne reste que les articles et les montants, pour notre comptabilité.', $days ),
					'Les inscriptions « Avisez-moi » sont supprimées 30 jours après l’envoi, dès que vous vous désabonnez, ou après 7 jours si l’adresse n’a jamais été confirmée.',
				),
				'Ce que nous ne faisons pas' => array(
					'Nous ne vendons ni ne partageons vos renseignements. Pas de publicité ciblée, pas de témoins de suivi.',
					'Le panier de commande reste dans votre navigateur jusqu’à ce que vous fermiez l’onglet.',
					'Les bandes-annonces YouTube ne se chargent que si vous cliquez dessus (mode de confidentialité renforcée de YouTube).',
				),
				'Vos droits' => array( 'Vous pouvez demander de voir, de corriger ou d’effacer vos renseignements. ' . $who ),
			)
			: array(
				'What we collect' => array(
					'Pickup orders: your name, phone number, email, the order and your notes. We need these to make the order, confirm your pickup time and reach you if something goes wrong.',
					'"Tell me when it opens": your email and the film you picked. We email you once, on opening day, after you confirm your address.',
					'Your IP address is scrambled (hashed) to stop floods of fake orders; we do not keep the address itself.',
				),
				'How long we keep it' => array(
					sprintf( 'After %d days we erase the name, phone, email and notes from orders. Only the items and amounts stay, for our bookkeeping.', $days ),
					'"Tell me when it opens" sign-ups are deleted 30 days after the email goes out, as soon as you unsubscribe, or after 7 days if the address was never confirmed.',
				),
				'What we don’t do' => array(
					'We never sell or share your information. No targeted ads and no tracking cookies.',
					'Your order cart stays in your browser until you close the tab.',
					'YouTube trailers only load when you click them (YouTube’s privacy-enhanced mode).',
				),
				'Your rights' => array( 'You can ask to see, correct or erase your information. ' . $who ),
			);
		$out = '<div ' . Blocks\Blocks::wrap( 'empire-prose', $a ) . '>';
		foreach ( $sections as $hd => $paras ) {
			$out .= '<h2>' . esc_html( $hd ) . '</h2>';
			foreach ( $paras as $p ) {
				$out .= '<p>' . esc_html( $p ) . '</p>';
			}
		}
		return $out . '</div>';
	}
}
