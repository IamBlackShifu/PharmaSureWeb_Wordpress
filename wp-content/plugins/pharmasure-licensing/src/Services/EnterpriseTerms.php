<?php
namespace PharmaSure\Licensing\Services;

final class EnterpriseTerms {
	public const TERMS = array(
		'enterprise_monthly' => array( 'name' => 'Enterprise monthly', 'months' => 1 ),
		'enterprise_quarterly' => array( 'name' => 'Enterprise quarterly', 'months' => 3 ),
		'enterprise_half_yearly' => array( 'name' => 'Enterprise half-yearly', 'months' => 6 ),
		'enterprise_yearly' => array( 'name' => 'Enterprise yearly', 'months' => 12 ),
	);

	/** Calendar months with month-end clamping, rather than fixed 30-day periods. */
	public static function period( $term, array $license, $now ) {
		if ( ! isset( self::TERMS[ $term ] ) ) { throw new \RuntimeException( 'Choose a supported Enterprise term.' ); }
		$zone = new \DateTimeZone( 'UTC' );
		$start = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $zone )->setTime( 0, 0 );
		// Paid renewals retain unused time. Graduating a trial starts the paid term today.
		if ( 'trial' !== $license['status'] && ( ! array_key_exists( 'paid_enterprise', $license ) || $license['paid_enterprise'] ) && ! empty( $license['expires_at'] ) && strtotime( $license['expires_at'] . ' UTC' ) > $now ) {
			$start = ( new \DateTimeImmutable( $license['expires_at'], $zone ) )->setTime( 0, 0 )->modify( '+1 day' );
		}
		$target = $start->modify( 'first day of this month' )->modify( '+' . self::TERMS[ $term ]['months'] . ' months' );
		$boundary = $target->setDate( (int) $target->format( 'Y' ), (int) $target->format( 'm' ), min( (int) $start->format( 'd' ), (int) $target->format( 't' ) ) );
		return array( 'code' => $term, 'name' => self::TERMS[ $term ]['name'], 'months' => self::TERMS[ $term ]['months'], 'starts_on' => $start->format( 'Y-m-d' ), 'expires_at' => $boundary->modify( '-1 day' )->format( 'Y-m-d' ) . ' 23:59:59' );
	}

	/** Validate the catalogue without modifying it during preview. */
	public static function assert_available( $prefix, $term ) {
		global $wpdb;
		if ( ! isset( self::TERMS[ $term ] ) ) { throw new \RuntimeException( 'Unsupported Enterprise term.' ); }
		$product = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$prefix}products WHERE sku=%s AND is_active=1", 'PHARMASURE-ENTERPRISE' ) );
		if ( ! $product ) { throw new \RuntimeException( 'The Enterprise product must be active on this pharmacy site.' ); }
		$plan = $wpdb->get_row( $wpdb->prepare( "SELECT id,is_active FROM {$prefix}plans WHERE product_id=%d AND plan_tier=%s ORDER BY id LIMIT 1", $product, $term ), ARRAY_A );
		if ( $plan && ! (int) $plan['is_active'] ) { throw new \RuntimeException( 'This Enterprise term has been disabled on the pharmacy site.' ); }
	}

	/** Create only the selected catalogue record, inside the confirmed licence transaction. */
	public static function ensure_plan( $prefix, $term ) {
		global $wpdb;
		if ( ! isset( self::TERMS[ $term ] ) ) { throw new \RuntimeException( 'Unsupported Enterprise term.' ); }
		$product = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$prefix}products WHERE sku=%s AND is_active=1 FOR UPDATE", 'PHARMASURE-ENTERPRISE' ) );
		if ( ! $product ) { throw new \RuntimeException( 'The Enterprise product must be configured on this pharmacy site.' ); }
		$plan = $wpdb->get_row( $wpdb->prepare( "SELECT id,is_active FROM {$prefix}plans WHERE product_id=%d AND plan_tier=%s ORDER BY id LIMIT 1 FOR UPDATE", $product, $term ), ARRAY_A );
		if ( $plan ) {
			if ( ! (int) $plan['is_active'] ) { throw new \RuntimeException( 'This Enterprise term has been disabled on the pharmacy site.' ); }
			return (int) $plan['id'];
		}
		$ok = $wpdb->insert( $prefix . 'plans', array( 'product_id' => $product, 'name' => self::TERMS[ $term ]['name'], 'plan_tier' => $term, 'description' => self::TERMS[ $term ]['months'] . '-calendar-month Enterprise licence term. Pricing is managed separately.', 'is_active' => 1 ) );
		if ( false === $ok ) { throw new \RuntimeException( 'Enterprise plan could not be saved.' ); }
		return (int) $wpdb->insert_id;
	}
}
