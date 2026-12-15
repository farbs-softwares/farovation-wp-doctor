<?php
/**
 * WooCommerce health scanner.
 *
 * @package Farovation_WpDoctor
 */

namespace Farovation\WpDoctor\Detection;

use Farovation\WpDoctor\Support\Compat;

defined( 'ABSPATH' ) || exit;

/**
 * Scans WooCommerce status: Action Scheduler backlog, pending orders, HPOS
 * state, payment plugins, webhooks, cache and lookup tables. Skips silently
 * when WooCommerce is not active.
 */
final class WooCommerceScanner implements Scanner {

	use ScannerHelpers;

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'woocommerce';
	}

	/**
	 * {@inheritDoc}
	 */
	public function run( ScanContext $context ): array {
		if ( ! Compat::is_woocommerce_active() ) {
			return array();
		}

		$findings = array();
		$findings = array_merge( $findings, $this->check_version( $context ) );
		$findings = array_merge( $findings, $this->check_action_scheduler( $context ) );
		$findings = array_merge( $findings, $this->check_pending_orders( $context ) );
		$findings = array_merge( $findings, $this->check_order_tables( $context ) );
		$findings = array_merge( $findings, $this->check_payment_plugins( $context ) );
		$findings = array_merge( $findings, $this->check_webhooks( $context ) );

		return $findings;
	}

	/**
	 * WooCommerce version.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_version( ScanContext $context ): array {
		$version = defined( 'WC_VERSION' ) ? WC_VERSION : '';
		if ( ! $version ) {
			return array();
		}

		if ( version_compare( (string) $version, '7.5', '<' ) ) {
			return array(
				new ScanFinding(
					'woocommerce/version_too_old',
					'high',
					array( 'wc_version' => $version ),
					__( 'WooCommerce version is outdated', 'farovation-wp-doctor' ),
					sprintf(
						/* translators: %s: WooCommerce version. */
						__( 'WooCommerce %s is installed. Update to the latest 9.x line to keep payment extensions secure.', 'farovation-wp-doctor' ),
						$version
					),
					array( 'wc_version' => $version ),
					array( 'action' => 'update-woocommerce', 'risk' => 'medium' )
				),
			);
		}

		return array();
	}

	/**
	 * Action Scheduler backlog.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_action_scheduler( ScanContext $context ): array {
		if ( ! class_exists( 'ActionScheduler' ) ) {
			// WooCommerce without AS is unusual but possible.
			return array();
		}

		global $wpdb;

		// Table name is version-dependent; sniff tables.
		$tables = $wpdb->get_col( 'SHOW TABLES' );
		$as_table = '';
		foreach ( (array) $tables as $table ) {
			if ( 1 === preg_match( '/actionscheduler_actions$/i', (string) $table ) ) {
				$as_table = (string) $table;
				break;
			}
		}

		if ( '' === $as_table ) {
			return array();
		}

		$status     = 'pending';
		$pending    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$as_table} WHERE status = %s", $status ) );
		$failed     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$as_table} WHERE status = %s", 'failed' ) );

		$oldest_pending = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT scheduled_date_gmt FROM {$as_table} WHERE status = %s ORDER BY scheduled_date_gmt ASC LIMIT 1",
				'pending'
			)
		);

		$findings = array();

		if ( $failed > 50 ) {
			$findings[] = new ScanFinding(
				'woocommerce/action_scheduler_failures',
				'high',
				array( 'failed_count' => $failed ),
				__( 'Action Scheduler has many failed tasks', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: number of failed actions. */
					__( '%s scheduled actions have failed. Failed actions often stall emails, stock sync and payment retries.', 'farovation-wp-doctor' ),
					number_format_i18n( $failed )
				),
				array( 'failed_count' => $failed, 'pending_count' => $pending ),
				array(
					'action' => 'inspect-failed-actions',
					'risk'   => 'medium',
					'note'   => __( 'Never bulk-delete failed actions without inspecting them; some retries may be legitimate.', 'farovation-wp-doctor' ),
				)
			);
		}

		if ( $pending > 500 ) {
			$findings[] = new ScanFinding(
				'woocommerce/action_scheduler_backlog',
				'high',
				array( 'pending_count' => $pending ),
				__( 'Action Scheduler backlog is growing', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: number of pending actions. */
					__( '%s actions are pending. A real OS cron must trigger the Action Scheduler, otherwise orders stall.', 'farovation-wp-doctor' ),
					number_format_i18n( $pending )
				),
				array(
					'pending_count' => $pending,
					'oldest_pending_gmt' => (string) $oldest_pending,
				),
				array(
					'action' => 'check-action-scheduler-cron',
					'risk'   => 'medium',
					'tool'   => 'wp fwd status',
				)
			);
		}

		// Oldest pending action age (queue stuck).
		if ( $oldest_pending && $pending > 0 ) {
			$age_hours = ( strtotime( (string) $oldest_pending ) - time() ) / HOUR_IN_SECONDS;
			if ( $age_hours > 12 ) {
				$findings[] = new ScanFinding(
					'woocommerce/action_scheduler_stuck',
					'critical',
					array( 'oldest_pending' => (string) $oldest_pending ),
					__( 'Action Scheduler queue is stuck', 'farovation-wp-doctor' ),
					sprintf(
						/* translators: %s: hours. */
						__( 'The oldest pending action is %s hours overdue, meaning scheduled work is not running.', 'farovation-wp-doctor' ),
						round( $age_hours, 1 )
					),
					array( 'oldest_pending_hours' => round( $age_hours, 1 ) ),
					array(
						'action' => 'ensure-as-cron',
						'risk'   => 'medium',
						'fix'    => 'add-real-cron',
					)
				);
			}
		}

		return $findings;
	}

	/**
	 * Pending (unpaid) orders count.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_pending_orders( ScanContext $context ): array {
		if ( ! function_exists( 'wc_get_order_statuses' ) || ! class_exists( 'WC_Data_Store' ) ) {
			return array();
		}

		global $wpdb;

		$order_type = 'shop_order';

		// HPOS enabled?
		$hpos_enabled       = false;
		$orders_table_known = false;
		$hpos_tables        = array(
			$wpdb->prefix . 'wc_orders',
			$wpdb->prefix . 'woocommerce_order_items',
		);

		foreach ( $hpos_tables as $t ) {
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) );
			if ( $exists ) {
				$orders_table_known = true;
			}
		}

		$pending = 0;
		if ( $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}wc_orders'" ) ) {
			$hpos_enabled = true;
			$pending      = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders WHERE status = %s AND type = %s",
					'wc-pending',
					$order_type
				)
			);
		} else {
			global $wpdb;
			$pending = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s",
					$order_type,
					'wc-pending'
				)
			);
		}

		unset( $orders_table_known );

		$findings = array();

		if ( $pending > 500 ) {
			$findings[] = new ScanFinding(
				'woocommerce/many_pending_orders',
				'medium',
				array( 'pending_orders' => $pending ),
				__( 'Large number of pending (unpaid) orders', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: number of pending orders. */
					__( '%s orders are stuck in pending status. This usually signals abandoned checkouts or a payment failure.', 'farovation-wp-doctor' ),
					number_format_i18n( $pending )
				),
				array( 'pending_orders' => $pending ),
				array(
					'action' => 'review-pending-orders',
					'risk'   => 'low',
					'note'   => __( 'Pending orders are safe to keep; review checkout completion rate and gateway logs.', 'farovation-wp-doctor' ),
				)
			);
		}

		// HPOS status info.
		$findings[] = new ScanFinding(
			'woocommerce/hpos_status',
			'info',
			array( 'hpos_active' => $hpos_enabled ),
			__( 'WooCommerce order storage status', 'farovation-wp-doctor' ),
			$hpos_enabled
				? __( 'High-Performance Order Storage (HPOS) is active.', 'farovation-wp-doctor' )
				: __( 'Orders use the legacy post-based storage. HPOS is recommended for large stores.', 'farovation-wp-doctor' ),
			array( 'hpos_active' => $hpos_enabled ),
			array(
				'action' => 'consider-hpos',
				'risk'   => 'medium',
				'note'   => __( 'HPOS migration must be tested with every payment plugin before switching.', 'farovation-wp-doctor' ),
			)
		);

		return $findings;
	}

	/**
	 * Order related table sizes.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_order_tables( ScanContext $context ): array {
		global $wpdb;

		$size = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT SUM(data_length + index_length)
				 FROM information_schema.TABLES
				 WHERE table_schema = DATABASE() AND table_name IN (%s, %s, %s, %s)',
				$wpdb->prefix . 'wc_orders',
				$wpdb->prefix . 'woocommerce_order_items',
				$wpdb->prefix . 'woocommerce_order_itemmeta',
				$wpdb->prefix . 'posts'
			)
		);

		$size = (int) $size;
		if ( $size < ( 2 * 1024 * 1024 * 1024 ) ) {
			return array();
		}

		$mb = round( $size / 1048576 );
		return array(
			new ScanFinding(
				'woocommerce/large_order_data',
				'medium',
				array( 'order_data_bytes' => $size ),
				__( 'Order data is very large', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: size in MB. */
					__( 'Order-related tables consume about %s MB. Consider HPOS + archiving old orders for performance.', 'farovation-wp-doctor' ),
					number_format_i18n( $mb )
				),
				array( 'order_data_mb' => $mb ),
				array(
					'action' => 'archive-old-orders',
					'risk'   => 'medium',
					'note'   => __( 'Never delete orders; archive them in compliance with payment licensing rules.', 'farovation-wp-doctor' ),
				)
			),
		);
	}

	/**
	 * Payment gateway plugins active status.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_payment_plugins( ScanContext $context ): array {
		if ( ! function_exists( 'WC' ) || ! isset( WC()->payment_gateways ) ) {
			return array();
		}

		try {
			$gateways = WC()->payment_gateways->payment_gateways();
		} catch ( \Throwable $e ) {
			return array();
		}

		$available = 0;
		$names     = array();
		foreach ( (array) $gateways as $gateway ) {
			if ( ! $gateway || ! is_object( $gateway ) ) {
				continue;
			}
			$enabled = isset( $gateway->enabled ) && 'yes' === $gateway->enabled;
			if ( $enabled ) {
				$available++;
				$names[] = (string) $gateway->id;
			}
		}

		if ( $available > 0 ) {
			return array(
				new ScanFinding(
					'woocommerce/payment_gateways_ok',
					'info',
					array( 'enabled_gateways' => $available ),
					__( 'Payment gateways are active', 'farovation-wp-doctor' ),
					sprintf(
						/* translators: %s: number of active gateways. */
						__( '%s payment gateway(s) are enabled for checkout.', 'farovation-wp-doctor' ),
						number_format_i18n( $available )
					),
					array( 'enabled_gateway_ids' => $names ),
					array( 'action' => 'none', 'risk' => 'none' )
				),
			);
		}

		// No enabled gateways = store cannot take payments.
		return array(
			new ScanFinding(
				'woocommerce/no_payment_gateways',
				'high',
				array( 'state' => 'none-enabled' ),
				__( 'No payment gateway is enabled', 'farovation-wp-doctor' ),
				__( 'The checkout will not be able to process payments because no gateway is enabled.', 'farovation-wp-doctor' ),
				array( 'state' => 'none-enabled' ),
				array(
					'action' => 'enable-payment-gateway',
					'risk'   => 'high',
					'note'   => __( 'This is informational — no gateway is ever enabled or disabled automatically.', 'farovation-wp-doctor' ),
				)
			),
		);
	}

	/**
	 * Webhook health.
	 *
	 * @param ScanContext $context Context.
	 * @return ScanFinding[]
	 */
	private function check_webhooks( ScanContext $context ): array {
		if ( ! class_exists( 'WC_Data_Store' ) || ! method_exists( 'WC_Data_Store', 'load' ) ) {
			return array();
		}

		try {
			$webhooks = wc_get_webhooks( array( 'limit' => 200, 'status' => 'active' ) );
		} catch ( \Throwable $e ) {
			return array();
		}

		if ( ! is_array( $webhooks ) || empty( $webhooks ) ) {
			return array();
		}

		return array(
			new ScanFinding(
				'woocommerce/webhooks_active',
				'info',
				array( 'active_webhooks' => count( $webhooks ) ),
				__( 'WooCommerce webhooks are configured', 'farovation-wp-doctor' ),
				sprintf(
					/* translators: %s: number of active webhooks. */
					__( '%s active webhook(s). Verify delivery logs if partner systems stop receiving events.', 'farovation-wp-doctor' ),
					number_format_i18n( count( $webhooks ) )
				),
				array( 'active_webhooks' => count( $webhooks ) ),
				array(
					'action' => 'none',
					'risk'   => 'none',
					'note'   => __( 'Webhook secrets are never shown or emailed.', 'farovation-wp-doctor' ),
				)
			),
		);
	}
}
