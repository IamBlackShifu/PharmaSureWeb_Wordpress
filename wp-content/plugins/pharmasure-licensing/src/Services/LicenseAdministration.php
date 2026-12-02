<?php
namespace PharmaSure\Licensing\Services;

use PharmaSure\Tenancy\Admin\TenantAdmin;
use PharmaSure\Core\AuditLogger;

/** Preview-bound, concurrency checked, transactional licence administration. */
final class LicenseAdministration {
	public const FEATURES = array( 'inventory', 'multi_branch', 'pos', 'clinical', 'claims', 'reporting', 'accounts', 'offline' );
	public const QUOTAS = array( 'max_branches', 'tenant_user_seats', 'inventory_writes_monthly', 'pos_writes_monthly', 'clinical_writes_monthly', 'claims_writes_monthly', 'report_schedules', 'offline_devices', 'offline_mutations_monthly' );

	public function tenant( $key ) {
		if ( ! is_multisite() || ! is_super_admin() || ! current_user_can( 'manage_network_options' ) ) { throw new \RuntimeException( 'Network super-administrator access is required.' ); }
		foreach ( TenantAdmin::platform_tenants() as $tenant ) {
			if ( $key === $tenant['site_id'] . ':' . $tenant['id'] ) {
				if ( $tenant['data_site_id'] !== (int) $tenant['site_id'] || 'archived' === $tenant['status'] ) { throw new \RuntimeException( 'Repair the pharmacy site mapping before changing its licence.' ); }
				return $tenant;
			}
		}
		throw new \RuntimeException( 'Pharmacy not found in this network.' );
	}

	public function snapshot( array $tenant, $lock = false ) {
		global $wpdb; $p = $wpdb->get_blog_prefix( $tenant['site_id'] ) . 'ps_';
		$tenantStatus = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$p}tenants WHERE id=%d", $tenant['id'] ) );
		$license = $wpdb->get_row( $wpdb->prepare( "SELECT id,plan_id,status,expires_at,grace_period_days,revoked_at,revocation_reason FROM {$p}licences WHERE tenant_id=%d ORDER BY created_at DESC,id DESC LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' ), $tenant['id'] ), ARRAY_A );
		if ( ! $license ) { return array( 'licence' => null, 'features' => array(), 'quotas' => array(), 'tenant_status' => $tenantStatus, 'term_code' => null ); }
		$tier = $wpdb->get_var( $wpdb->prepare( "SELECT plan_tier FROM {$p}plans WHERE id=%d", $license['plan_id'] ) );
		$termCode = isset( EnterpriseTerms::TERMS[ $tier ] ) ? $tier : null;
		$features = $wpdb->get_col( $wpdb->prepare( "SELECT entitlement_key FROM {$p}licence_entitlements WHERE licence_id=%d AND is_active=1 ORDER BY entitlement_key", $license['id'] ) );
		$quotas = $wpdb->get_results( $wpdb->prepare( "SELECT quota_key,limit_value FROM {$p}licence_quotas WHERE licence_id=%d ORDER BY quota_key", $license['id'] ), ARRAY_A );
		return array( 'licence' => $license, 'features' => $features, 'quotas' => $quotas, 'tenant_status' => $tenantStatus, 'term_code' => $termCode );
	}

	public function proposal( array $input, array $before, $now = null ) {
		foreach ( $input as $key => $value ) { if ( 'features' !== $key && ! is_scalar( $value ) ) { throw new \RuntimeException( 'Invalid licence form values.' ); } }
		if ( isset( $input['features'] ) && ( ! is_array( $input['features'] ) || count( array_filter( $input['features'], 'is_string' ) ) !== count( $input['features'] ) ) ) { throw new \RuntimeException( 'Invalid module choices.' ); }
		$now = $now ?? time(); $action = $input['operation'] ?? '';
		if ( ! in_array( $action, array( 'issue', 'renew', 'upgrade', 'suspend', 'reactivate', 'enterprise' ), true ) ) { throw new \RuntimeException( 'Choose a supported licence action.' ); }
		$current = $before['licence'];
		if ( ( 'issue' === $action ) !== ( null === $current ) ) { throw new \RuntimeException( $current ? 'Use renew or change package for an existing licence.' : 'Issue a licence first.' ); }
		$reason = trim( sanitize_textarea_field( $input['reason'] ?? '' ) );
		if ( strlen( $reason ) < 8 || strlen( $reason ) > 500 ) { throw new \RuntimeException( 'Record a reason between 8 and 500 characters.' ); }
		if ( $current && in_array( $current['status'], array( 'suspended', 'revoked', 'cancelled' ), true ) && ! in_array( $action, array( 'reactivate', 'suspend' ), true ) ) { throw new \RuntimeException( 'Reactivate this licence explicitly before renewing or changing its package.' ); }
		$after = $before;
		$after['licence'] = $current ?? array( 'plan_id' => 0, 'status' => 'active', 'expires_at' => null, 'grace_period_days' => 0 );
		$after['licence']['status'] = 'suspend' === $action ? 'suspended' : 'active';
		if ( 'reactivate' === $action ) { $after['licence']['revoked_at'] = null; $after['licence']['revocation_reason'] = null; }
		$term = null;
		if ( 'enterprise' === $action ) {
			$term = EnterpriseTerms::period( $input['enterprise_term'] ?? '', array_merge( $current, array( 'paid_enterprise' => ! empty( $before['term_code'] ) ) ), $now );
			$after['term_code'] = $term['code'];
			$after['licence']['plan_id'] = $term['code'];
			$after['licence']['expires_at'] = $term['expires_at'];
			if ( 'trial' === ( $before['tenant_status'] ?? '' ) ) { $after['tenant_status'] = 'active'; }
		}
		if ( 'suspend' !== $action ) {
			if ( 'enterprise' !== $action ) {
			$date = $input['expires_on'] ?? '';
			$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, new \DateTimeZone( 'UTC' ) );
			if ( ! $parsed || $parsed->format( 'Y-m-d' ) !== $date || $parsed->getTimestamp() + 86399 <= $now ) { throw new \RuntimeException( 'Choose a valid future expiry date (YYYY-MM-DD, end of day UTC).' ); }
			$expiry = $date . ' 23:59:59';
			if ( 'renew' === $action && ! empty( $current['expires_at'] ) && $expiry <= $current['expires_at'] ) { throw new \RuntimeException( 'A renewal must extend the recorded expiry date.' ); }
			$after['licence']['expires_at'] = $expiry;
			}
			$grace = filter_var( $input['grace_days'] ?? '', FILTER_VALIDATE_INT );
			if ( false === $grace || $grace < 0 || $grace > 30 ) { throw new \RuntimeException( 'Grace must be between 0 and 30 days.' ); }
			$after['licence']['grace_period_days'] = $grace;
		}
		if ( in_array( $action, array( 'issue', 'upgrade' ), true ) ) {
			$plan = filter_var( $input['plan_id'] ?? '', FILTER_VALIDATE_INT );
			if ( ! $plan || $plan < 1 ) { throw new \RuntimeException( 'Choose an active pharmacy plan.' ); }
			$after['licence']['plan_id'] = $plan;
			$features = $input['features'] ?? array();
			if ( ! is_array( $features ) || array_diff( $features, self::FEATURES ) || ! $features ) { throw new \RuntimeException( 'Choose at least one supported module.' ); }
			$after['features'] = array_values( array_unique( $features ) ); sort( $after['features'] );
			$after['quotas'] = array();
			foreach ( self::QUOTAS as $key ) {
				$value = filter_var( $input['quota_' . $key] ?? '', FILTER_VALIDATE_INT );
				if ( false === $value || $value < 0 || $value > 1000000000 ) { throw new \RuntimeException( 'Enter a non-negative whole number for each quota.' ); }
				$after['quotas'][] = array( 'quota_key' => $key, 'limit_value' => $value );
			}
		}
		$result = array( 'operation' => $action, 'reason' => $reason, 'after' => $after );
		if ( $term ) { $result['enterprise_term'] = $term; }
		return $result;
	}

	public function preview( $key, array $input ) {
		$tenant = $this->tenant( $key ); $before = $this->snapshot( $tenant ); $proposal = $this->proposal( $input, $before );
		if ( 'enterprise' === $proposal['operation'] ) { global $wpdb; EnterpriseTerms::assert_available( $wpdb->get_blog_prefix( $tenant['site_id'] ) . 'ps_', $proposal['enterprise_term']['code'] ); }
		if ( ! in_array( $proposal['operation'], array( 'suspend', 'enterprise' ), true ) ) { $this->validate_plan( $tenant, $proposal['after']['licence']['plan_id'] ); }
		$expires = time() + 900;
		$token = $expires . '.' . $this->signature( $key, $before, $proposal, $expires );
		return compact( 'tenant', 'before', 'proposal', 'token' );
	}

	private function signature( $key, $before, $proposal, $expires ) {
		return hash_hmac( 'sha256', wp_json_encode( array( $key, get_current_user_id(), $before, $proposal, (int) $expires ) ), wp_salt( 'auth' ) );
	}

	private function validate_plan( $tenant, $id ) {
		global $wpdb; $p = $wpdb->get_blog_prefix( $tenant['site_id'] ) . 'ps_';
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$p}plans WHERE id=%d AND is_active=1", $id ) ) ) { throw new \RuntimeException( 'This plan is unavailable on the pharmacy site.' ); }
	}

	public function apply( $key, array $input, $token ) {
		global $wpdb;
		$tenant = $this->tenant( $key );
		$parts = explode( '.', $token, 2 );
		if ( count( $parts ) !== 2 || ! ctype_digit( $parts[0] ) || (int) $parts[0] < time() || (int) $parts[0] > time() + 900 ) { throw new \RuntimeException( 'Preview expired. Review the change again.' ); }
		switch_to_blog( (int) $tenant['site_id'] ); $started = false;
		try {
			$p = $wpdb->prefix . 'ps_';
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) { throw new \RuntimeException( 'Could not start the licence transaction.' ); } $started = true;
			// Serialize all licence operations, including concurrent first issuance.
			$locked = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$p}tenants WHERE id=%d FOR UPDATE", $tenant['id'] ) );
			if ( ! $locked ) { throw new \RuntimeException( 'Pharmacy could not be locked for this change.' ); }
			$before = $this->snapshot( $tenant, true ); $proposal = $this->proposal( $input, $before );
			if ( ! hash_equals( $this->signature( $key, $before, $proposal, $parts[0] ), $parts[1] ) ) { throw new \RuntimeException( 'The licence or submitted values changed. Preview the change again.' ); }
			if ( 'enterprise' === $proposal['operation'] ) { $proposal['after']['licence']['plan_id'] = EnterpriseTerms::ensure_plan( $p, $proposal['enterprise_term']['code'] ); }
			if ( 'suspend' !== $proposal['operation'] ) { $this->validate_plan( $tenant, $proposal['after']['licence']['plan_id'] ); }
			$data = $proposal['after']['licence']; unset( $data['id'] );
			if ( $before['licence'] ) {
				$id = (int) $before['licence']['id'];
				$ok = $wpdb->update( $p . 'licences', $data, array( 'id' => $id, 'tenant_id' => $tenant['id'] ) );
			} else {
				$data['tenant_id'] = $tenant['id']; $data['activated_at'] = current_time( 'mysql', true ); $data['licence_key'] = 'PS-' . bin2hex( random_bytes( 24 ) );
				$ok = $wpdb->insert( $p . 'licences', $data ); $id = (int) $wpdb->insert_id;
			}
			if ( false === $ok ) { throw new \RuntimeException( 'Licence could not be saved.' ); }
			if ( $proposal['after']['tenant_status'] !== $before['tenant_status'] && false === $wpdb->update( $p . 'tenants', array( 'status' => $proposal['after']['tenant_status'] ), array( 'id' => $tenant['id'] ) ) ) { throw new \RuntimeException( 'Pharmacy graduation could not be saved.' ); }
			if ( in_array( $proposal['operation'], array( 'issue', 'upgrade' ), true ) ) {
				foreach ( array( 'licence_entitlements', 'licence_quotas' ) as $table ) { if ( false === $wpdb->delete( $p . $table, array( 'licence_id' => $id ) ) ) { throw new \RuntimeException( 'Package could not be saved.' ); } }
				foreach ( $proposal['after']['features'] as $feature ) { if ( false === $wpdb->insert( $p . 'licence_entitlements', array( 'licence_id' => $id, 'entitlement_key' => $feature, 'is_active' => 1 ) ) ) { throw new \RuntimeException( 'Modules could not be saved.' ); } }
				foreach ( $proposal['after']['quotas'] as $quota ) { if ( false === $wpdb->insert( $p . 'licence_quotas', array_merge( $quota, array( 'licence_id' => $id ) ) ) ) { throw new \RuntimeException( 'Quotas could not be saved.' ); } }
			}
			$audit = AuditLogger::log( array( 'tenant_id' => $tenant['id'], 'actor_id' => get_current_user_id(), 'action' => 'platform.licence.' . $proposal['operation'], 'object_type' => 'licence', 'object_id' => $id, 'before_state' => $before, 'after_state' => $proposal['after'], 'details' => array( 'reason' => $proposal['reason'], 'site_id' => $tenant['site_id'], 'effective_at' => current_time( 'mysql', true ), 'enterprise_term' => $proposal['enterprise_term'] ?? null ) ) );
			if ( ! $audit ) { throw new \RuntimeException( 'Audit could not be saved; licence change was rolled back.' ); }
			if ( false === $wpdb->query( 'COMMIT' ) ) { throw new \RuntimeException( 'Licence change could not be committed.' ); } $started = false;
			wp_cache_delete( 'pharmasure_license_' . $tenant['id'] );
			return $audit;
		} finally {
			if ( $started ) { $wpdb->query( 'ROLLBACK' ); }
			restore_current_blog();
		}
	}
}
