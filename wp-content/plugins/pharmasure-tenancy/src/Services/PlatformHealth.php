<?php
namespace PharmaSure\Tenancy\Services;

/** Aggregate operational signals only; never returns patient or transaction details. */
final class PlatformHealth {
	public static function enrich( array $tenant ) {
		global $wpdb;
		$p = $wpdb->get_blog_prefix( $tenant['data_site_id'] ) . 'ps_';
		$tenant['signals_available'] = true;
		foreach ( array( 'drugs' => 'medicines', 'sales' => 'sales', 'stock_receipts' => 'receipts' ) as $table => $key ) {
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $p . $table ) ) );
			$tenant[ $key ] = $exists ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}{$table} WHERE tenant_id=%d", $tenant['id'] ) ) : null;
			if ( ! $exists ) { $tenant['signals_available'] = false; }
		}
		$tenant['last_activity'] = null; $tenant['active_users_30d'] = null;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $p . 'audit_events' ) ) ) ) {
			$activity = $wpdb->get_row( $wpdb->prepare( "SELECT MAX(created_at) last_activity,COUNT(DISTINCT CASE WHEN created_at>=UTC_TIMESTAMP()-INTERVAL 30 DAY THEN actor_id END) active_users FROM {$p}audit_events WHERE tenant_id=%d AND status='success' AND event_type NOT LIKE 'platform.%%' AND event_type NOT LIKE 'licence.%%'", $tenant['id'] ), ARRAY_A );
			$tenant['last_activity'] = $activity['last_activity']; $tenant['active_users_30d'] = (int) $activity['active_users'];
		} else { $tenant['signals_available'] = false; }
		$tenant['onboarding'] = array( 'Owner assigned' => ! empty( $tenant['owner_email'] ), 'Stock received' => $tenant['receipts'] === null ? null : $tenant['receipts'] > 0, 'First sale' => $tenant['sales'] === null ? null : $tenant['sales'] > 0 );
		$tenant['actions'] = self::actions( $tenant );
		$tenant['health'] = $tenant['actions'] ? 'attention' : 'healthy';
		return $tenant;
	}

	public static function actions( array $tenant, $now = null ) {
		$now = $now ?? time(); $actions = array();
		$add = static function( $priority, $title, $detail, $destination ) use ( &$actions ) { $actions[] = compact( 'priority', 'title', 'detail', 'destination' ); };
		$status = $tenant['licence_status'];
		if ( ! $status || in_array( $status, array( 'expired', 'suspended', 'revoked', 'cancelled', 'past_due' ), true ) ) {
			$add( 1, 'Review licence access', $status ? 'Licence is ' . $status . '.' : 'No licence has been issued.', 'licensing' );
		} elseif ( 'grace' === $status ) {
			$add( 1, 'Renew licence in grace', 'The pharmacy is operating within its grace period.', 'licensing' );
		} elseif ( ! empty( $tenant['licence']['expires_at'] ) && strtotime( $tenant['licence']['expires_at'] . ' UTC' ) <= $now + 30 * DAY_IN_SECONDS ) {
			$add( 2, 'Renewal due within 30 days', 'Expires ' . $tenant['licence']['expires_at'] . ' UTC.', 'licensing' );
		}
		if ( empty( $tenant['site_id'] ) || $tenant['data_site_id'] !== (int) $tenant['site_id'] || empty( $tenant['signals_available'] ) ) { $add( 1, 'Review pharmacy setup', 'Site mapping or operational tables need attention.', 'tenant' ); }
		if ( ! empty( $tenant['onboarding'] ) && in_array( false, $tenant['onboarding'], true ) ) { $add( 2, 'Complete onboarding', implode( ', ', array_keys( array_filter( $tenant['onboarding'], static fn( $ready ) => false === $ready ) ) ) . ' outstanding.', 'tenant' ); }
		if ( ! empty( $tenant['last_activity'] ) && strtotime( $tenant['last_activity'] . ' UTC' ) < $now - 14 * DAY_IN_SECONDS ) { $add( 2, 'Follow up on inactivity', 'No recorded operational activity in 14 days.', 'tenant' ); }
		return $actions;
	}
}
