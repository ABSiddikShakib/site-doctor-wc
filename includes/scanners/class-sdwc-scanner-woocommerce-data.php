<?php
/**
 * WooCommerce data scanner.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Scanner_WooCommerce_Data extends SDWC_Scanner_Base {

	public function get_id() {
		return 'woocommerce-data';
	}

	public function get_label() {
		return __( 'WooCommerce Data', 'site-doctor-wc' );
	}

	public function requires_woocommerce() {
		return true;
	}

	public function run() {
		global $wpdb;
		$issues = array();
		// Products without price.
		$no_price = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_price' WHERE p.post_type = 'product' AND p.post_status = 'publish' AND (pm.meta_value IS NULL OR pm.meta_value = '')" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( $no_price > 0 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'high', sprintf( __( '%d published product(s) without a price', 'site-doctor-wc' ), $no_price ), __( 'Products with no price cannot be bought.', 'site-doctor-wc' ), array( 'evidence' => 'products_without_price=' . $no_price, 'fix_key' => 'products_without_price' ) );
		}
		// Negative stock.
		$neg = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_stock' AND CAST(meta_value AS SIGNED) < 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( $neg > 0 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'medium', sprintf( __( '%d product(s) with negative stock', 'site-doctor-wc' ), $neg ), __( 'Stock below zero means overselling or a bad stock adjustment.', 'site-doctor-wc' ), array( 'evidence' => 'negative_stock=' . $neg, 'fix_key' => 'negative_stock' ) );
		}
		// Duplicate SKUs.
		$dups = $wpdb->get_results( "SELECT meta_value, COUNT(*) AS c FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value <> '' GROUP BY meta_value HAVING c > 1 LIMIT 10", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! empty( $dups ) ) {
			$skus = array();
			foreach ( $dups as $row ) {
				$skus[] = $row['meta_value'] . ' (' . $row['c'] . ')';
			}
			$issues[] = $this->issue( 'medium', __( 'Duplicate SKUs found', 'site-doctor-wc' ), __( 'Two or more products share a SKU, which confuses inventory and fulfilment.', 'site-doctor-wc' ), array( 'evidence' => implode( ', ', $skus ), 'fix_key' => 'duplicate_skus' ) );
		}
		// Orphaned variations.
		$orphans = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} v LEFT JOIN {$wpdb->posts} p ON p.ID = v.post_parent WHERE v.post_type = 'product_variation' AND (p.ID IS NULL OR p.post_type <> 'product')" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( $orphans > 0 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'medium', sprintf( __( '%d orphaned product variation(s)', 'site-doctor-wc' ), $orphans ), __( 'Variations exist whose parent product is gone.', 'site-doctor-wc' ), array( 'evidence' => 'orphaned_variations=' . $orphans, 'fix_key' => 'orphaned_variations' ) );
		}
		// Products without a category.
		$no_cat = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type = 'product' AND p.post_status = 'publish' AND NOT EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = p.ID AND tt.taxonomy = 'product_cat')" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( $no_cat > 0 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'low', sprintf( __( '%d product(s) without a category', 'site-doctor-wc' ), $no_cat ), __( 'Uncategorised products are harder for customers to find.', 'site-doctor-wc' ), array( 'evidence' => 'products_without_category=' . $no_cat, 'fix_key' => 'products_without_price' ) );
		}
		// Broken variations: variable products with no variations.
		$broken = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type = 'product' AND p.post_status = 'publish' AND EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tr.object_id = p.ID AND tt.taxonomy = 'product_type' AND t.slug = 'variable') AND NOT EXISTS (SELECT 1 FROM {$wpdb->posts} v WHERE v.post_type = 'product_variation' AND v.post_parent = p.ID)" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( $broken > 0 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'medium', sprintf( __( '%d variable product(s) with no variations', 'site-doctor-wc' ), $broken ), __( 'Variable products with no variations cannot be bought.', 'site-doctor-wc' ), array( 'evidence' => 'variable_without_variations=' . $broken ) );
		}
		// Coupons with invalid settings.
		$bad_coupons = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'coupon_amount' WHERE p.post_type = 'shop_coupon' AND p.post_status = 'publish' AND CAST(pm.meta_value AS DECIMAL(10,2)) <= 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( $bad_coupons > 0 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'low', sprintf( __( '%d coupon(s) with zero or negative amount', 'site-doctor-wc' ), $bad_coupons ), __( 'These coupons can never give a discount.', 'site-doctor-wc' ), array( 'evidence' => 'invalid_coupons=' . $bad_coupons, 'fix_key' => 'coupon_invalid' ) );
		}
		// Orders with missing customer/items (HPOS-aware, best effort).
		if ( class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$no_items = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders o WHERE NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}woocommerce_order_items oi WHERE oi.order_id = o.id)" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		} else {
			$no_items = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type = 'shop_order' AND NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}woocommerce_order_items oi WHERE oi.order_id = p.ID)" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		if ( $no_items > 0 ) {
			/* translators: %d: value. */
			$issues[] = $this->issue( 'medium', sprintf( __( '%d order(s) with no line items', 'site-doctor-wc' ), $no_items ), __( 'Orders without items are usually the result of a failed checkout or import.', 'site-doctor-wc' ), array( 'evidence' => 'orders_without_items=' . $no_items ) );
		}
		return $issues;
	}
}
