<?php
namespace PharmaSure\Licensing\Admin;

use PharmaSure\Licensing\Services\LicenseAdministration;
use PharmaSure\Licensing\Services\EnterpriseTerms;
use PharmaSure\Tenancy\Admin\TenantAdmin;

final class LicenseControls {
	public static function render( array $tenants ) {
		$key = sanitize_text_field( wp_unslash( $_POST['tenant'] ?? $_GET['tenant'] ?? '' ) );
		echo '<form method="get" class="ps-platform-search"><input type="hidden" name="page" value="pharmasure-licenses"><label>Manage a pharmacy<select name="tenant"><option value="">Choose pharmacy</option>';
		foreach ( $tenants as $tenant ) { $value = $tenant['site_id'] . ':' . $tenant['id']; echo '<option value="' . esc_attr( $value ) . '" ' . selected( $key, $value, false ) . '>' . esc_html( $tenant['trading_name'] . ' /' . $tenant['slug'] ) . '</option>'; }
		echo '</select></label><button class="button">Open licence controls</button></form>';
		if ( ! $key ) { return; }
		$service = new LicenseAdministration(); $preview = null; $input = array(); $changed = false;
		try {
			$tenant = $service->tenant( $key );
			if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
				check_admin_referer( 'pharmasure_licence_change', 'licence_nonce' );
				$input = wp_unslash( $_POST );
				if ( 'apply' === ( $input['stage'] ?? '' ) ) {
					$service->apply( $key, $input, (string) ( $input['preview_token'] ?? '' ) );
					$changed = true;
					echo '<div class="ps-platform-notice is-success" role="status">Licence change saved with its audit record.</div>';
				} else { $preview = $service->preview( $key, $input ); }
			}
		} catch ( \RuntimeException $error ) { echo '<div class="ps-platform-notice is-error" role="alert">' . esc_html( $error->getMessage() ) . '</div>'; }
		if ( empty( $tenant ) ) { return; }
		global $wpdb; $p = $wpdb->get_blog_prefix( $tenant['site_id'] ) . 'ps_';
		$state = $service->snapshot( $tenant ); $license = $state['licence'];
		$plans = $wpdb->get_results( "SELECT id,name,plan_tier FROM {$p}plans WHERE is_active=1 ORDER BY name", ARRAY_A );
		$quotas = array_column( $state['quotas'], 'limit_value', 'quota_key' );
		$currentTerm = 'enterprise_monthly'; $paidEnterprise = false;
		foreach ( $plans as $plan ) { if ( (int) $plan['id'] === (int) ( $license['plan_id'] ?? 0 ) && isset( EnterpriseTerms::TERMS[ $plan['plan_tier'] ] ) ) { $currentTerm = $plan['plan_tier']; $paidEnterprise = true; } }
		$defaultOperation = $license && ( 'trial' === $license['status'] || $paidEnterprise || 'enterprise trial' === strtolower( $tenant['licence']['plan_name'] ?? '' ) ) ? 'enterprise' : 'renew';
		?>
		<section class="ps-platform-panel ps-license-controls"><h2><?php echo esc_html( $tenant['trading_name'] ); ?> — licence controls</h2>
		<p>Changes take effect immediately when confirmed. Expiry dates end at 23:59:59 UTC. Billing is recorded separately. Already issued offline tokens can remain usable until their signed expiry.</p>
		<?php if ( $preview ) : $after = $preview['proposal']['after']; ?>
		<div class="ps-license-preview"><h3>Review the change</h3><p><strong><?php echo esc_html( ucfirst( $preview['proposal']['operation'] ) ); ?></strong> · <?php echo esc_html( $preview['proposal']['reason'] ); ?></p>
		<?php if ( ! empty( $preview['proposal']['enterprise_term'] ) ) : $term = $preview['proposal']['enterprise_term']; ?><p><strong><?php echo esc_html( $term['name'] ); ?></strong> · <?php echo (int) $term['months']; ?> calendar month(s), starting <?php echo esc_html( $term['starts_on'] ); ?>, ending <?php echo esc_html( $term['expires_at'] ); ?> UTC. Existing modules and limits are retained. Pharmacy status: <?php echo esc_html( $state['tenant_status'] . ' → ' . $after['tenant_status'] ); ?>.</p><?php endif; ?>
		<div class="ps-platform-table-wrap"><table class="widefat"><thead><tr><th>Setting</th><th>Current</th><th>After confirmation</th></tr></thead><tbody>
		<?php foreach ( array( 'plan_id' => 'Plan', 'status' => 'Status', 'expires_at' => 'Expiry (UTC)', 'grace_period_days' => 'Grace days' ) as $field => $label ) { echo '<tr><td>' . esc_html( $label ) . '</td><td>' . esc_html( 'plan_id' === $field ? ( $tenant['licence']['plan_name'] ?? 'None' ) : ( $state['licence'][ $field ] ?? 'None' ) ) . '</td><td>' . esc_html( 'plan_id' === $field && ! empty( $preview['proposal']['enterprise_term'] ) ? $preview['proposal']['enterprise_term']['name'] : ( $after['licence'][ $field ] ?? 'None' ) ) . '</td></tr>'; } ?>
		<tr><td>Modules</td><td><?php echo esc_html( implode( ', ', $state['features'] ) ); ?></td><td><?php echo esc_html( implode( ', ', $after['features'] ) ); ?></td></tr>
		<?php $afterQuotas = array_column( $after['quotas'], 'limit_value', 'quota_key' ); foreach ( array_unique( array_merge( array_keys( $quotas ), array_keys( $afterQuotas ) ) ) as $quota ) { echo '<tr><td>' . esc_html( $quota ) . '</td><td>' . esc_html( $quotas[ $quota ] ?? 'None' ) . '</td><td>' . esc_html( $afterQuotas[ $quota ] ?? 'None' ) . '</td></tr>'; } ?>
		</tbody></table></div><p>Current online access: <?php echo esc_html( $tenant['licence_status'] ?: 'Missing licence' ); ?>. After confirmation: <?php echo esc_html( $after['licence']['status'] ); ?>. Any modules removed above will no longer be available online.</p>
		<form method="post"><?php wp_nonce_field( 'pharmasure_licence_change', 'licence_nonce' );
		foreach ( array( 'tenant', 'operation', 'expires_on', 'grace_days', 'plan_id', 'reason', 'enterprise_term' ) as $field ) { self::hidden( $field, $input[ $field ] ?? '' ); }
		foreach ( (array) ( $input['features'] ?? array() ) as $feature ) { self::hidden( 'features[]', $feature ); }
		foreach ( LicenseAdministration::QUOTAS as $quota ) { self::hidden( 'quota_' . $quota, $input[ 'quota_' . $quota ] ?? '' ); }
		self::hidden( 'preview_token', $preview['token'] ); self::hidden( 'stage', 'apply' ); ?>
		<button class="button button-primary" type="submit">Confirm licence change</button> <a href="<?php echo esc_url( TenantAdmin::tenant_url( $tenant, 'licensing' ) ); ?>">Cancel and edit</a></form></div>
		<?php else : ?>
		<form method="post" class="ps-license-form"><?php wp_nonce_field( 'pharmasure_licence_change', 'licence_nonce' ); self::hidden( 'tenant', $key ); self::hidden( 'stage', 'preview' ); ?>
		<div class="ps-platform-fields"><label>Action<select name="operation"><?php foreach ( array( 'issue' => 'Issue licence', 'renew' => 'Renew licence', 'upgrade' => 'Change plan / modules / quotas', 'suspend' => 'Suspend access', 'reactivate' => 'Reactivate access', 'enterprise' => 'Move / renew Enterprise term' ) as $value => $label ) { if ( ( ! $license ) !== ( 'issue' === $value ) ) { continue; } echo '<option value="' . esc_attr( $value ) . '" ' . selected( $defaultOperation, $value, false ) . '>' . esc_html( $label ) . '</option>'; } ?></select></label>
		<label class="ps-enterprise-term">Enterprise term<select name="enterprise_term"><?php foreach ( EnterpriseTerms::TERMS as $code => $term ) { echo '<option value="' . esc_attr( $code ) . '" ' . selected( $currentTerm, $code, false ) . '>' . esc_html( $term['name'] . ' (' . $term['months'] . ' months)' ) . '</option>'; } ?></select><small>Trial graduation starts today. Renewing an active paid licence retains its remaining time. Expiry is calculated in the preview.</small></label>
		<label>Expiry date (YYYY-MM-DD, UTC)<input type="text" pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}" placeholder="YYYY-MM-DD" name="expires_on" value="<?php echo esc_attr( gmdate( 'Y-m-d', max( time(), ! empty( $license['expires_at'] ) ? strtotime( $license['expires_at'] . ' UTC' ) : 0 ) + 30 * DAY_IN_SECONDS ) ); ?>"></label>
		<label>Grace days<input type="number" name="grace_days" min="0" max="30" value="<?php echo esc_attr( $license['grace_period_days'] ?? 7 ); ?>"></label></div>
		<fieldset class="ps-license-package"><legend>Package settings — apply when issuing or changing a package</legend><label>Plan<select name="plan_id"><?php foreach ( $plans as $plan ) { echo '<option value="' . (int) $plan['id'] . '" ' . selected( (int) ( $license['plan_id'] ?? 0 ), (int) $plan['id'], false ) . '>' . esc_html( $plan['name'] ) . '</option>'; } ?></select></label><p>Select the modules and limits agreed with this pharmacy. Changing a plan name alone does not select a package.</p><div class="ps-module-options">
		<?php foreach ( LicenseAdministration::FEATURES as $feature ) { echo '<label><input type="checkbox" name="features[]" value="' . esc_attr( $feature ) . '" ' . checked( in_array( $feature, $state['features'], true ), true, false ) . '> ' . esc_html( ucfirst( str_replace( '_', ' ', $feature ) ) ) . '</label>'; } ?></div><div class="ps-platform-fields">
		<?php foreach ( LicenseAdministration::QUOTAS as $quota ) { echo '<label>' . esc_html( ucfirst( str_replace( '_', ' ', $quota ) ) ) . '<input type="number" min="0" max="1000000000" name="quota_' . esc_attr( $quota ) . '" value="' . esc_attr( $quotas[ $quota ] ?? 0 ) . '"></label>'; } ?></div></fieldset>
		<label>Reason for change<textarea name="reason" minlength="8" maxlength="500" required rows="3"></textarea></label><p><button class="button button-primary" type="submit">Preview impact</button></p></form>
		<?php endif; ?>
		<h3>Licence change history</h3><p>Latest 20 changes for this pharmacy. All dates are UTC.</p>
		<?php $events = $wpdb->get_results( $wpdb->prepare( "SELECT created_at,actor_id,event_type,details,before_state,after_state FROM {$p}audit_events WHERE tenant_id=%d AND event_type LIKE 'platform.licence.%%' ORDER BY id DESC LIMIT 20", $tenant['id'] ), ARRAY_A );
		if ( ! $events ) { echo '<p>No platform licence changes recorded.</p>'; }
		foreach ( $events as $event ) { $details = json_decode( $event['details'], true ); $actor = get_userdata( $event['actor_id'] ); echo '<details class="ps-license-history"><summary>' . esc_html( $event['created_at'] . ' · ' . ( $actor ? $actor->display_name : 'User #' . $event['actor_id'] ) . ' · ' . $event['event_type'] ) . '</summary><p>' . esc_html( $details['reason'] ?? '' ) . '</p><h4>Before</h4><pre>' . esc_html( wp_json_encode( json_decode( $event['before_state'], true ), JSON_PRETTY_PRINT ) ) . '</pre><h4>After</h4><pre>' . esc_html( wp_json_encode( json_decode( $event['after_state'], true ), JSON_PRETTY_PRINT ) ) . '</pre></details>'; } ?>
		</section>
		<?php
		return $changed;
	}

	private static function hidden( $name, $value ) { echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">'; }
}
