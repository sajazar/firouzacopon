<?php
/**
 * Plugin Name: Firouza Referral Coupons
 * Description: Lightweight referral coupon management and customer attribution for WooCommerce.
 * Version: 1.0.0
 * Author: Firouza
 * Requires Plugins: woocommerce
 * Text Domain: firouza-referrals
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Firouza_Referral_Coupons {
	const VERSION = '1.0.0';
	const TABLE_SUFFIX = 'firouza_referrals';
	const META_REFERRER = '_firouza_referrer_id';
	const META_COUPON = '_firouza_referral_coupon';

	public static function init() {
		register_activation_hook( __FILE__, array( __CLASS__, 'activate' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_firouza_create_referrer', array( __CLASS__, 'handle_create' ) );
		add_action( 'admin_post_firouza_toggle_referrer', array( __CLASS__, 'handle_toggle' ) );
		add_action( 'admin_post_firouza_delete_referrer', array( __CLASS__, 'handle_delete' ) );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'attribute_order' ), 10 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'attribute_order' ), 10 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'attribute_order' ), 20 );
		add_action( 'admin_notices', array( __CLASS__, 'woocommerce_notice' ) );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	public static function activate() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$collate = $wpdb->get_charset_collate();
		$sql = 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL,
			code varchar(100) NOT NULL,
			discount decimal(7,2) NOT NULL DEFAULT 0,
			usage_per_customer int(10) unsigned NOT NULL DEFAULT 1,
			status varchar(20) NOT NULL DEFAULT 'active',
			coupon_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY code (code),
			KEY status (status)
		) $collate;";
		dbDelta( $sql );
		update_option( 'firouza_referrals_db_version', self::VERSION );
	}

	public static function woocommerce_notice() {
		if ( current_user_can( 'manage_woocommerce' ) && ! class_exists( 'WooCommerce' ) ) {
			echo '<div class="notice notice-error"><p>افزونه فیروزا: برای استفاده، ووکامرس باید فعال باشد.</p></div>';
		}
	}

	public static function admin_menu() {
		add_menu_page(
			'کدهای معرفی',
			'کدهای معرفی',
			'manage_woocommerce',
			'firouza-referrals',
			array( __CLASS__, 'render_admin' ),
			'dashicons-groups',
			56
		);
	}

	private static function money( $amount ) {
		return function_exists( 'wc_price' ) ? wc_price( $amount ) : number_format_i18n( $amount );
	}

	public static function render_admin() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { return; }
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::table() . ' ORDER BY id DESC' );
		?>
		<div class="wrap fr-admin">
			<div class="fr-page-heading"><div class="fr-heading-icon"><span class="dashicons dashicons-groups"></span></div><div><h1>مدیریت کدهای معرفی</h1><p>صدور کد تخفیف، مدیریت معرف‌ها و بررسی عملکرد هر کد</p></div></div>
			<?php if ( isset( $_GET['created'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>کد معرفی با موفقیت ساخته شد.</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['deleted'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>معرف و کد تخفیف مرتبط با آن حذف شدند.</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['error'] ) ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['error'] ) ) ); ?></p></div>
			<?php endif; ?>

			<div class="fr-panel fr-create-panel">
				<div class="fr-panel-heading"><div><span class="fr-eyebrow">شروع همکاری</span><h2>صدور کد معرفی جدید</h2><p>مشخصات معرف و شرایط تخفیف را وارد کنید.</p></div><span class="dashicons dashicons-tag"></span></div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="firouza_create_referrer">
					<?php wp_nonce_field( 'firouza_create_referrer' ); ?>
					<table class="form-table fr-form-table">
						<tr><th><label for="fr-name">نام معرف</label></th><td><input id="fr-name" name="name" type="text" class="regular-text" required></td></tr>
						<tr><th><label for="fr-code">کد تخفیف</label></th><td><input id="fr-code" name="code" type="text" class="regular-text" required><p class="description">کد باید یکتا باشد؛ همین کد در صفحه تسویه‌حساب ووکامرس استفاده می‌شود.</p></td></tr>
						<tr><th><label for="fr-discount">درصد تخفیف</label></th><td><input id="fr-discount" name="discount" type="number" min="0.01" max="100" step="0.01" required></td></tr>
						<tr><th><label for="fr-usage">حداکثر استفاده هر مشتری</label></th><td><input id="fr-usage" name="usage" type="number" min="1" step="1" value="1" required><p class="description">این محدودیت برای هر مشتری جداگانه اعمال می‌شود.</p></td></tr>
					</table>
					<?php submit_button( 'صدور کد معرفی' ); ?>
				</form>
			</div>

			<div class="fr-list-heading"><div><span class="fr-eyebrow">گزارش‌ها</span><h2>معرف‌ها و گزارش عملکرد</h2></div><span class="fr-list-caption">مدیریت و مشاهده آمار کدهای صادرشده</span></div>
			<div class="fr-table-wrap"><table class="widefat striped fr-table">
				<thead><tr><th>معرف</th><th>کد</th><th>تخفیف</th><th>محدودیت هر مشتری</th><th>مشتریان</th><th>سفارش موفق</th><th>مجموع خرید</th><th>وضعیت</th><th>جزئیات</th></tr></thead>
				<tbody>
				<?php if ( $rows ) : foreach ( $rows as $row ) :
					$customers = self::get_customers( $row->id );
					$stats = self::get_stats( $row->id );
					$detail_id = 'fr-detail-' . (int) $row->id;
					?>
					<tr>
						<td><strong><?php echo esc_html( $row->name ); ?></strong></td>
						<td><code><?php echo esc_html( $row->code ); ?></code></td>
						<td><?php echo esc_html( rtrim( rtrim( number_format( (float) $row->discount, 2, '.', '' ), '0' ), '.' ) ); ?>٪</td>
						<td><?php echo esc_html( $row->usage_per_customer ); ?> بار</td>
						<td><?php echo esc_html( count( $customers ) ); ?></td>
						<td><?php echo esc_html( $stats['orders'] ); ?></td>
						<td><?php echo wp_kses_post( self::money( $stats['total'] ) ); ?></td>
						<td><?php echo 'active' === $row->status ? 'فعال' : 'غیرفعال'; ?></td>
						<td>
							<button type="button" class="button fr-toggle" data-target="<?php echo esc_attr( $detail_id ); ?>">نمایش مشتریان</button>
							<form style="display:inline" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="firouza_toggle_referrer">
								<input type="hidden" name="referrer_id" value="<?php echo esc_attr( $row->id ); ?>">
								<?php wp_nonce_field( 'firouza_toggle_' . $row->id ); ?>
								<button class="button" type="submit"><?php echo 'active' === $row->status ? 'غیرفعال‌سازی' : 'فعال‌سازی'; ?></button>
							</form>
							<form style="display:inline" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('با حذف این معرف، کد تخفیف و سوابق انتساب مشتریان و سفارش‌های او نیز حذف می‌شود. ادامه می‌دهید؟');">
								<input type="hidden" name="action" value="firouza_delete_referrer">
								<input type="hidden" name="referrer_id" value="<?php echo esc_attr( $row->id ); ?>">
								<?php wp_nonce_field( 'firouza_delete_' . $row->id ); ?>
								<button class="button button-link-delete" type="submit">حذف معرف</button>
							</form>
						</td>
					</tr>
					<tr id="<?php echo esc_attr( $detail_id ); ?>" class="fr-details" style="display:none">
						<td colspan="9">
							<strong>مشتریان منتسب به <?php echo esc_html( $row->name ); ?></strong>
							<?php if ( $customers ) : ?>
								<table class="widefat" style="margin-top:8px"><thead><tr><th>مشتری</th><th>ایمیل</th><th>تعداد سفارش موفق</th><th>مجموع خرید</th></tr></thead><tbody>
								<?php foreach ( $customers as $customer ) : ?>
									<tr><td><?php echo esc_html( $customer['name'] ); ?></td><td><?php echo esc_html( $customer['email'] ); ?></td><td><?php echo esc_html( $customer['orders'] ); ?></td><td><?php echo wp_kses_post( self::money( $customer['total'] ) ); ?></td></tr>
								<?php endforeach; ?>
								</tbody></table>
							<?php else : ?><p>هنوز مشتری‌ای با این کد ثبت نشده است.</p><?php endif; ?>
						</td>
					</tr>
				<?php endforeach; else : ?>
					<tr><td colspan="9">هنوز کد معرفی صادر نشده است.</td></tr>
				<?php endif; ?>
				</tbody>
			</table></div>
		</div>
		<style>
.fr-admin{max-width:1500px;margin-top:22px;color:#1f2937}.fr-page-heading{display:flex;align-items:center;gap:16px;margin:18px 0 25px;padding:22px 26px;background:linear-gradient(120deg,#172554,#1e40af 58%,#2563eb);border-radius:16px;color:#fff;box-shadow:0 8px 24px rgba(30,64,175,.13)}.fr-heading-icon{width:54px;height:54px;display:grid;place-items:center;border-radius:14px;background:rgba(255,255,255,.15)}.fr-heading-icon .dashicons{font-size:29px;width:29px;height:29px;color:#fff}.fr-page-heading h1{margin:0;color:#fff;font-size:23px;font-weight:700}.fr-page-heading p{margin:7px 0 0;color:rgba(255,255,255,.78);font-size:13px}.fr-panel{max-width:1000px;background:#fff;border:1px solid #e5eaf2;border-radius:15px;padding:24px 28px;margin:0 0 30px;box-shadow:0 4px 16px rgba(15,23,42,.035)}.fr-panel-heading,.fr-list-heading{display:flex;align-items:center;justify-content:space-between;gap:15px}.fr-panel-heading{padding-bottom:18px;border-bottom:1px solid #edf0f5}.fr-panel-heading h2,.fr-list-heading h2{margin:4px 0 0;font-size:18px;color:#172554}.fr-panel-heading p{margin:6px 0 0;color:#64748b;font-size:13px}.fr-panel-heading>.dashicons{font-size:30px;width:30px;height:30px;color:#2563eb;background:#eff6ff;padding:12px;border-radius:12px;box-sizing:content-box}.fr-eyebrow{font-size:11px;font-weight:700;color:#2563eb;letter-spacing:.3px}.fr-form-table{margin-top:12px}.fr-form-table th{width:220px;padding:17px 12px 17px 0;color:#334155;font-weight:600}.fr-form-table td{padding:12px 0}.fr-form-table input[type=text],.fr-form-table input[type=number]{min-height:39px;border:1px solid #dbe2ec;border-radius:8px;padding:5px 11px;max-width:360px;box-shadow:none}.fr-form-table input:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,.12)}.fr-form-table .description{color:#8491a5;margin-top:6px}.fr-create-panel .submit{padding-top:8px}.fr-create-panel .button-primary{background:#2563eb;border-color:#2563eb;border-radius:8px;padding:4px 20px;min-height:38px;font-weight:600}.fr-list-heading{margin:28px 0 14px}.fr-list-caption{font-size:12px;color:#8491a5}.fr-table-wrap{overflow-x:auto;background:#fff;border:1px solid #e5eaf2;border-radius:13px}.fr-table{border:0;box-shadow:none}.fr-table thead th{background:#f4f7fc;color:#475569;font-weight:700;padding:13px 11px;border-bottom:1px solid #e5eaf2}.fr-table tbody td{padding:13px 11px;vertical-align:middle}.fr-table tbody tr:nth-child(even){background:#fbfcfe}.fr-table .button{border-radius:7px}.fr-table .button-link-delete{color:#dc2626}.fr-details td{background:#f1f5fb!important;padding:18px!important}.fr-details table{max-width:100%;border:1px solid #e2e8f0}.fr-details table th{background:#e8eef8}.fr-admin .notice{border-radius:8px}@media(max-width:782px){.fr-page-heading{padding:17px}.fr-panel{padding:18px}.fr-panel-heading{align-items:flex-start}.fr-form-table th,.fr-form-table td{display:block;width:auto;padding:7px 0}.fr-form-table th{padding-top:15px}.fr-list-heading{align-items:flex-start;flex-direction:column}.fr-list-caption{display:none}}
		</style>
		<script>
		document.addEventListener('click',function(e){
			if(!e.target.classList.contains('fr-toggle')) return;
			var row=document.getElementById(e.target.getAttribute('data-target'));
			if(row) row.style.display=(row.style.display==='none'?'table-row':'none');
		});
		</script>
		<?php
	}

	public static function handle_create() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		check_admin_referer( 'firouza_create_referrer' );
		if ( ! class_exists( 'WooCommerce' ) ) { self::redirect_error( 'ابتدا ووکامرس را فعال کنید.' ); }
		global $wpdb;
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$code = isset( $_POST['code'] ) ? wc_format_coupon_code( sanitize_text_field( wp_unslash( $_POST['code'] ) ) ) : '';
		$discount = isset( $_POST['discount'] ) ? (float) wc_format_decimal( wp_unslash( $_POST['discount'] ) ) : 0;
		$usage = isset( $_POST['usage'] ) ? absint( $_POST['usage'] ) : 1;
		if ( ! $name || ! $code || $discount <= 0 || $discount > 100 || $usage < 1 ) { self::redirect_error( 'اطلاعات واردشده معتبر نیست.' ); }
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE code=%s', $code ) ) || wc_get_coupon_id_by_code( $code ) ) {
			self::redirect_error( 'این کد قبلاً در ووکامرس یا افزونه ثبت شده است.' );
		}
		$coupon = new WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( 'percent' );
		$coupon->set_amount( $discount );
		$coupon->set_usage_limit_per_user( $usage );
		$coupon->set_description( 'کد معرفی: ' . $name );
		$coupon->set_individual_use( true );
		$coupon_id = $coupon->save();
		if ( ! $coupon_id ) { self::redirect_error( 'ساخت کوپن ووکامرس ناموفق بود.' ); }
		$inserted = $wpdb->insert(
			self::table(),
			array(
				'name' => $name, 'code' => $code, 'discount' => $discount,
				'usage_per_customer' => $usage, 'status' => 'active',
				'coupon_id' => $coupon_id, 'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%f', '%d', '%s', '%d', '%s' )
		);
		if ( false === $inserted ) {
			wp_delete_post( $coupon_id, true );
			self::redirect_error( 'ثبت اطلاعات معرف در پایگاه داده ناموفق بود.' );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=firouza-referrals&created=1' ) );
		exit;
	}

	private static function redirect_error( $message ) {
		wp_safe_redirect( add_query_arg( 'error', rawurlencode( $message ), admin_url( 'admin.php?page=firouza-referrals' ) ) );
		exit;
	}

	public static function handle_toggle() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		$id = isset( $_POST['referrer_id'] ) ? absint( $_POST['referrer_id'] ) : 0;
		check_admin_referer( 'firouza_toggle_' . $id );
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id=%d', $id ) );
		if ( $row ) {
			$new_status = 'active' === $row->status ? 'inactive' : 'active';
			$wpdb->update( self::table(), array( 'status' => $new_status ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
			if ( $row->coupon_id ) {
				$coupon = new WC_Coupon( $row->coupon_id );
				if ( $coupon->get_id() ) { $coupon->set_status( 'active' === $new_status ? 'publish' : 'draft' ); $coupon->save(); }
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=firouza-referrals' ) );
		exit;
	}


	public static function handle_delete() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		$id = isset( $_POST['referrer_id'] ) ? absint( $_POST['referrer_id'] ) : 0;
		check_admin_referer( 'firouza_delete_' . $id );
		if ( ! $id ) { self::redirect_error( 'شناسه معرف معتبر نیست.' ); }

		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id=%d', $id ) );
		if ( ! $row ) { self::redirect_error( 'معرف موردنظر پیدا نشد.' ); }

		// Remove the WooCommerce coupon belonging to this referrer.
		if ( $row->coupon_id && class_exists( 'WC_Coupon' ) ) {
			$coupon = new WC_Coupon( $row->coupon_id );
			if ( $coupon->get_id() ) { $coupon->delete( true ); }
		}

		// Remove permanent attribution from customer accounts.
		$users = get_users( array(
			'fields' => 'ID',
			'number' => -1,
			'meta_key' => self::META_REFERRER,
			'meta_value' => (string) $id,
		) );
		foreach ( $users as $user_id ) {
			delete_user_meta( $user_id, self::META_REFERRER );
		}

		// Remove attribution from orders using WooCommerce CRUD (HPOS compatible).
		$orders = wc_get_orders( array(
			'limit' => -1,
			'return' => 'objects',
			'meta_key' => self::META_REFERRER,
			'meta_value' => (string) $id,
			'status' => array_keys( wc_get_order_statuses() ),
		) );
		foreach ( $orders as $order ) {
			$order->delete_meta_data( self::META_REFERRER );
			$order->save();
		}

		// Remove guest-customer attribution options associated with this referrer.
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value = %s",
			$wpdb->esc_like( 'firouza_email_ref_' ) . '%',
			(string) $id
		) );

		$wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=firouza-referrals&deleted=1' ) );
		exit;
	}

	public static function attribute_order( $order_id ) {
		if ( ! function_exists( 'wc_get_order' ) ) { return; }
		$order = is_object( $order_id ) ? $order_id : wc_get_order( $order_id );
		if ( ! $order || ! $order->is_paid() ) { return; }
		$existing = $order->get_meta( self::META_REFERRER, true );
		if ( $existing ) { return; }

		$referrer_id = 0;
		foreach ( $order->get_coupon_codes() as $code ) {
			$coupon_id = wc_get_coupon_id_by_code( $code );
			if ( ! $coupon_id ) { continue; }
			$referrer_id = (int) get_post_meta( $coupon_id, self::META_REFERRER, true );
			if ( ! $referrer_id ) {
				global $wpdb;
				$referrer_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE code=%s AND status=%s', wc_format_coupon_code( $code ), 'active' ) );
			}
			if ( $referrer_id ) { break; }
		}

		if ( ! $referrer_id ) {
			$referrer_id = self::find_customer_referrer( $order );
		}
		if ( ! $referrer_id ) { return; }

		$customer_id = (int) $order->get_customer_id();
		$email = strtolower( trim( (string) $order->get_billing_email() ) );
		// A customer's first successful referral is permanent; never overwrite it.
		if ( $customer_id ) {
			$already = get_user_meta( $customer_id, self::META_REFERRER, true );
			if ( $already && (int) $already !== $referrer_id ) { $referrer_id = (int) $already; }
			else { update_user_meta( $customer_id, self::META_REFERRER, $referrer_id ); }
		} elseif ( $email ) {
			$stored = get_option( 'firouza_email_ref_' . md5( $email ), 0 );
			if ( $stored && (int) $stored !== $referrer_id ) { $referrer_id = (int) $stored; }
			else { update_option( 'firouza_email_ref_' . md5( $email ), $referrer_id, false ); }
		}
		$order->update_meta_data( self::META_REFERRER, $referrer_id );
		$order->save();
	}

	private static function find_customer_referrer( $order ) {
		$customer_id = (int) $order->get_customer_id();
		if ( $customer_id ) {
			$value = get_user_meta( $customer_id, self::META_REFERRER, true );
			if ( $value ) { return (int) $value; }
		}
		$email = strtolower( trim( (string) $order->get_billing_email() ) );
		if ( $email ) { return (int) get_option( 'firouza_email_ref_' . md5( $email ), 0 ); }
		return 0;
	}

	private static function get_customers( $referrer_id ) {
		$orders = wc_get_orders( array(
			'limit' => -1, 'status' => array( 'wc-processing', 'wc-completed' ),
			'meta_key' => self::META_REFERRER, 'meta_value' => (string) $referrer_id,
			'return' => 'objects',
		) );
		$customers = array();
		foreach ( $orders as $order ) {
			$key = $order->get_customer_id() ? 'u:' . $order->get_customer_id() : 'e:' . strtolower( $order->get_billing_email() );
			if ( ! isset( $customers[ $key ] ) ) {
				$customers[ $key ] = array(
					'name' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
					'email' => $order->get_billing_email(), 'orders' => 0, 'total' => 0,
				);
			}
			$customers[ $key ]['orders']++;
			$customers[ $key ]['total'] += (float) $order->get_total();
		}
		return array_values( $customers );
	}

	private static function get_stats( $referrer_id ) {
		$customers = self::get_customers( $referrer_id );
		$orders = 0; $total = 0;
		foreach ( $customers as $customer ) { $orders += $customer['orders']; $total += $customer['total']; }
		return array( 'orders' => $orders, 'total' => $total );
	}
}

Firouza_Referral_Coupons::init();
