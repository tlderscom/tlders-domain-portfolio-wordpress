<?php
namespace TLDers\Portfolio;

use TLDers\Core\Features;
use TLDers\Core\Domain;
use TLDers\Core\Fields;
use TLDers\Core\Format;
use TLDers\Core\Module as Base;
use TLDers\Core\Plugin;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class Module extends Base {

	public const CRON = 'tlders_pf_daily';

	public function slug(): string {
		return 'portfolio';
	}

	public function name(): string {
		return 'TLDers Domain Portfolio Manager';
	}

	public function version(): string {
		return '0.2.2';
	}

	public function description(): string {
		return __( 'Track your domains, expiry dates, renewals and value.', 'tlders-domain-portfolio' );
	}

	protected function menu_title(): string {
		return __( 'Portfolio', 'tlders-domain-portfolio' );
	}

	public function free_features(): array {
		return array(
			__( 'Domains with registrar, dates, name servers, costs, value and groups', 'tlders-domain-portfolio' ),
			__( 'Auto-fill and weekly refresh from RDAP', 'tlders-domain-portfolio' ),
			__( 'Renewal reminder emails and a dashboard widget', 'tlders-domain-portfolio' ),
			__( 'Portfolio summary, bulk add, CSV import and export', 'tlders-domain-portfolio' ),
		);
	}

	public function pro_features(): array {
		return array(
			'portfolio.sync' => array( 'label' => __( 'Registrar sync', 'tlders-domain-portfolio' ), 'description' => __( 'Import domains, expiry dates and auto-renew from Namecheap, GoDaddy and Cloudflare, every day.', 'tlders-domain-portfolio' ) ),
			'portfolio.alerts' => array( 'label' => __( 'Slack and webhook renewal alerts', 'tlders-domain-portfolio' ), 'description' => __( 'Renewal reminders also go to Slack, Discord or any webhook.', 'tlders-domain-portfolio' ) ),
			'portfolio.pnl' => array( 'label' => __( 'Profit and loss report', 'tlders-domain-portfolio' ), 'description' => __( 'Purchases, renewals and sales per year with a chart, plus sale price and date fields.', 'tlders-domain-portfolio' ) ),
			'portfolio.market' => array( 'label' => __( 'List for sale in one click', 'tlders-domain-portfolio' ), 'description' => __( 'Create a Domain Marketplace listing from a portfolio domain, with its price filled in.', 'tlders-domain-portfolio' ) ),
		);
	}

	public function settings_fields(): array {
		return array(
			'currency'           => array( 'type' => 'text', 'label' => __( 'Default currency', 'tlders-domain-portfolio' ), 'default' => 'USD' ),
			'reminder_days'      => array( 'type' => 'text', 'label' => __( 'Remind me (days before expiry)', 'tlders-domain-portfolio' ), 'default' => '60, 30, 7, 1' ),
			'alert_email'        => array( 'type' => 'email', 'label' => __( 'Reminder email', 'tlders-domain-portfolio' ), 'default' => get_option( 'admin_email' ) ),
			'include_auto_renew' => array( 'type' => 'checkbox', 'label' => __( 'Remind for auto-renew domains', 'tlders-domain-portfolio' ), 'default' => false, 'description' => __( 'Off: domains marked auto-renew are skipped (a card can still fail, so you may want this on).', 'tlders-domain-portfolio' ) ),
			'auto_refresh'       => array( 'type' => 'checkbox', 'label' => __( 'Refresh from RDAP weekly', 'tlders-domain-portfolio' ), 'default' => true, 'description' => __( 'Keeps registrar, expiry and name servers in sync with the registry (20 domains per day).', 'tlders-domain-portfolio' ) ),
		);
	}

	protected function after_sanitize( array $clean ): array {
		$clean['currency']      = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $clean['currency'] ) ) ?: 'USD';
		$clean['reminder_days'] = implode( ', ', $this->parse_days( (string) $clean['reminder_days'] ) ?: array( 30, 7 ) );
		return $clean;
	}

	private function parse_days( string $list ): array {
		$days = array_unique( array_filter( array_map( 'intval', explode( ',', $list ) ), static fn( $d ) => $d > 0 && $d <= 365 ) );
		rsort( $days );
		return array_values( $days );
	}

	public function currency(): string {
		return (string) ( $this->setting( 'currency' ) ?: 'USD' );
	}

	protected function hooks(): void {
		add_filter( 'wp_insert_post_data', array( $this, 'normalize_title' ), 10, 2 );
		add_action( 'add_meta_boxes_' . Portfolio::CPT, array( $this, 'add_meta_box' ) );
		add_action( 'save_post_' . Portfolio::CPT, array( $this, 'save_meta' ), 10, 2 );
		add_filter( 'manage_' . Portfolio::CPT . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . Portfolio::CPT . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
		add_filter( 'manage_edit-' . Portfolio::CPT . '_sortable_columns', static fn( $c ) => $c + array( 'tlders_expires' => 'tlders_expires' ) );
		add_action( 'pre_get_posts', array( $this, 'sort_by_expiry' ) );
		add_filter( 'bulk_actions-edit-' . Portfolio::CPT, static fn( $a ) => $a + array( 'tlders_pf_refresh' => __( 'Refresh from RDAP', 'tlders-domain-portfolio' ) ) );
		add_filter( 'handle_bulk_actions-edit-' . Portfolio::CPT, array( $this, 'bulk_refresh' ), 10, 3 );
		add_action( self::CRON, array( $this, 'daily' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'dashboard_widget' ) );
		add_action( 'admin_post_tlders_pf_export', array( $this, 'export_csv' ) );
		add_action( 'admin_post_tlders_pf_import', array( $this, 'import_csv' ) );
		add_action( 'admin_post_tlders_pf_bulk_add', array( $this, 'bulk_add' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
	}

	public function init(): void {
		register_post_type(
			Portfolio::CPT,
			array(
				'labels'          => array(
					'name'          => __( 'My Domains', 'tlders-domain-portfolio' ),
					'singular_name' => __( 'Domain', 'tlders-domain-portfolio' ),
					'add_new_item'  => __( 'Add Domain', 'tlders-domain-portfolio' ),
					'edit_item'     => __( 'Edit Domain', 'tlders-domain-portfolio' ),
					'all_items'     => __( 'My Domains', 'tlders-domain-portfolio' ),
					'search_items'  => __( 'Search domains', 'tlders-domain-portfolio' ),
					'not_found'     => __( 'No domains yet.', 'tlders-domain-portfolio' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => Plugin::MENU_SLUG,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
				'rewrite'         => false,
			)
		);
		register_taxonomy(
			Portfolio::TAX,
			Portfolio::CPT,
			array(
				'labels'            => array( 'name' => __( 'Domain Groups', 'tlders-domain-portfolio' ), 'singular_name' => __( 'Domain Group', 'tlders-domain-portfolio' ) ),
				'public'            => false,
				'show_ui'           => true,
				'hierarchical'      => true,
				'show_admin_column' => true,
				'rewrite'           => false,
			)
		);
		Fields::register( Portfolio::CPT, Portfolio::PREFIX, Portfolio::fields() );

		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/** Titles are domain names: "https://www.Example.com/" -> "example.com". */
	public function normalize_title( array $data, array $postarr ): array {
		if ( Portfolio::CPT === $data['post_type'] && '' !== $data['post_title'] ) {
			$d = Domain::normalize( wp_unslash( $data['post_title'] ), true );
			if ( ! is_wp_error( $d ) ) {
				$data['post_title'] = $d;
				$data['post_name']  = sanitize_title( $d );
			}
		}
		return $data;
	}

	/* ------------------------------------------------------------- Edit screen */

	public function add_meta_box(): void {
		add_meta_box( 'tlders_pf', __( 'Domain details', 'tlders-domain-portfolio' ), array( $this, 'render_meta_box' ), Portfolio::CPT, 'normal', 'high' );
	}

	public function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'tlders_pf_save', 'tlders_pf_nonce' );
		$d = Portfolio::get( $post, $this->currency() );
		echo '<p><label><input type="checkbox" name="tlders_pf_refresh" value="1"> ' . esc_html__( 'Fill registrar, dates and name servers from RDAP when I save', 'tlders-domain-portfolio' ) . '</label>';
		if ( $d && $d['refreshed'] ) {
			/* translators: %s date */
			echo '<br><small>' . esc_html( sprintf( __( 'Last RDAP refresh: %s UTC', 'tlders-domain-portfolio' ), $d['refreshed'] ) ) . '</small>';
		}
		if ( $d && $d['rdap_error'] ) {
			echo '<br><small style="color:#b32d2e">' . esc_html( $d['rdap_error'] ) . '</small>';
		}
		echo '</p>';
		Fields::render_groups( $post->ID, Portfolio::PREFIX, Portfolio::fields(), 'tlders_pf', array( 'reg' => __( 'Registration', 'tlders-domain-portfolio' ), 'money' => __( 'Costs, value and status', 'tlders-domain-portfolio' ) ) );
	}

	public function save_meta( int $post_id, WP_Post $post ): void {
		if ( ! Fields::can_save( $post_id, 'tlders_pf_nonce', 'tlders_pf_save' ) ) {
			return;
		}
		Fields::save( $post_id, Portfolio::PREFIX, Portfolio::fields(), Fields::posted( 'tlders_pf' ) );
		$new_without_expiry = '' === (string) get_post_meta( $post_id, Portfolio::PREFIX . 'expires', true ) && ! get_post_meta( $post_id, Portfolio::PREFIX . 'refreshed', true );
		if ( ! empty( $_POST['tlders_pf_refresh'] ) || $new_without_expiry ) { // phpcs:ignore WordPress.Security.NonceVerification -- verified in can_save().
			Portfolio::refresh( $post_id );
		}
	}

	/* -------------------------------------------------------------- List table */

	public function columns( array $cols ): array {
		$date = $cols['date'] ?? null;
		unset( $cols['date'] );
		$cols['title']           = __( 'Domain', 'tlders-domain-portfolio' );
		$cols['tlders_expires']  = __( 'Expires', 'tlders-domain-portfolio' );
		$cols['tlders_registrar'] = __( 'Registrar', 'tlders-domain-portfolio' );
		$cols['tlders_renew']    = __( 'Renewal', 'tlders-domain-portfolio' );
		$cols['tlders_status']   = __( 'Status', 'tlders-domain-portfolio' );
		$cols['tlders_value']    = __( 'Value', 'tlders-domain-portfolio' );
		return $cols;
	}

	public function column( string $col, int $post_id ): void {
		$d = Portfolio::get( $post_id, $this->currency() );
		if ( ! $d ) {
			return;
		}
		switch ( $col ) {
			case 'tlders_expires':
				echo wp_kses_post( $this->expiry_html( $d ) );
				break;
			case 'tlders_registrar':
				echo esc_html( $d['registrar'] ?: '—' );
				break;
			case 'tlders_renew':
				echo esc_html( ( Format::price( $d['renewal_cost'], $d['currency'], 'yr' ) ?: '—' ) . ( $d['auto_renew'] ? ' · ' . __( 'auto', 'tlders-domain-portfolio' ) : '' ) );
				break;
			case 'tlders_status':
				echo esc_html( Portfolio::statuses()[ $d['status'] ] ?? $d['status'] );
				break;
			case 'tlders_value':
				echo esc_html( Format::price( $d['estimated_value'], $d['currency'] ) ?: '—' );
				break;
		}
	}

	private function expiry_html( array $d ): string {
		if ( null === $d['days_left'] ) {
			return $d['rdap_error'] ? '<span title="' . esc_attr( $d['rdap_error'] ) . '">—</span>' : '—';
		}
		$color = $d['days_left'] < 0 ? '#b32d2e' : ( $d['days_left'] <= 30 ? ( $d['auto_renew'] ? '#996800' : '#b32d2e' ) : 'inherit' );
		$left  = $d['days_left'] < 0
			/* translators: %d days */
			? sprintf( _n( 'expired %d day ago', 'expired %d days ago', -$d['days_left'], 'tlders-domain-portfolio' ), -$d['days_left'] )
			/* translators: %d days */
			: sprintf( _n( '%d day left', '%d days left', $d['days_left'], 'tlders-domain-portfolio' ), $d['days_left'] );
		return sprintf( '%s<br><small style="color:%s">%s</small>', esc_html( Format::date( $d['expires'] ) ), esc_attr( $color ), esc_html( $left ) );
	}

	public function sort_by_expiry( \WP_Query $q ): void {
		if ( ! is_admin() || ! $q->is_main_query() || Portfolio::CPT !== $q->get( 'post_type' ) ) {
			return;
		}
		$orderby = $q->get( 'orderby' );
		if ( 'tlders_expires' === $orderby || '' === $orderby ) {
			// Default view: soonest expiry first; domains without a date last (see expiry_clauses()).
			$q->set( 'tlders_pf_sort', 'DESC' === strtoupper( (string) $q->get( 'order' ) ) ? 'DESC' : 'ASC' );
			add_filter( 'posts_clauses', array( $this, 'expiry_clauses' ), 10, 2 );
		}
	}

	/**
	 * LEFT JOIN on the expiry key only, so domains without a date are kept and sorted last.
	 * (An OR meta_query would order those rows by an arbitrary other meta value.)
	 */
	public function expiry_clauses( array $clauses, \WP_Query $q ): array {
		$dir = $q->get( 'tlders_pf_sort' );
		if ( ! $dir ) {
			return $clauses;
		}
		global $wpdb;
		$clauses['join']   .= $wpdb->prepare( " LEFT JOIN {$wpdb->postmeta} tlders_exp ON (tlders_exp.post_id = {$wpdb->posts}.ID AND tlders_exp.meta_key = %s)", Portfolio::PREFIX . 'expires' );
		$clauses['orderby'] = "(tlders_exp.meta_value IS NULL) ASC, tlders_exp.meta_value {$dir}, {$wpdb->posts}.post_title ASC";
		return $clauses;
	}

	public function bulk_refresh( string $redirect, string $action, array $ids ): string {
		if ( 'tlders_pf_refresh' !== $action ) {
			return $redirect;
		}
		$ok = 0;
		foreach ( array_slice( $ids, 0, 50 ) as $id ) {
			if ( current_user_can( 'edit_post', $id ) && true === Portfolio::refresh( (int) $id ) ) {
				++$ok;
			}
		}
		return add_query_arg( array( 'tlders_pf_msg' => 'refreshed', 'tlders_pf_n' => $ok, 'tlders_pf_of' => min( 50, count( $ids ) ) ), $redirect );
	}

	/* ------------------------------------------------------- Reminders + cron */

	public function daily(): void {
		$this->send_reminders();
		if ( $this->setting( 'auto_refresh' ) ) {
			$stale = array_filter( Portfolio::all( $this->currency(), true ), static fn( $d ) => ! $d['refreshed'] || strtotime( $d['refreshed'] . ' UTC' ) < time() - WEEK_IN_SECONDS );
			usort( $stale, static fn( $a, $b ) => strcmp( $a['refreshed'], $b['refreshed'] ) );
			foreach ( array_slice( $stale, 0, 20 ) as $d ) {
				Portfolio::refresh( $d['id'] );
			}
		}
	}

	/** @return int Number of domains in the email (0 = nothing sent). */
	public function send_reminders(): int {
		$to  = (string) $this->setting( 'alert_email' );
		$due = Portfolio::due_reminders( Portfolio::all( $this->currency(), true ), $this->parse_days( (string) $this->setting( 'reminder_days' ) ), (bool) $this->setting( 'include_auto_renew' ) );
		if ( $due ) {
			/** Renewal reminders are due today (TLDers Pro also posts them to a webhook). */
			do_action( 'tlders_pf_reminders_due', $due, $this );
		}
		if ( ! $due || ! is_email( $to ) ) {
			return 0;
		}
		$lines = array();
		foreach ( $due as $item ) {
			$d       = $item['domain'];
			$lines[] = sprintf(
				/* translators: 1: domain, 2: days, 3: date, 4: registrar, 5: renewal cost */
				__( '%1$s expires in %2$d days (%3$s) at %4$s%5$s', 'tlders-domain-portfolio' ),
				$d['domain'],
				$d['days_left'],
				Format::date( $d['expires'] ),
				$d['registrar'] ?: __( 'unknown registrar', 'tlders-domain-portfolio' ),
				'' !== $d['renewal_cost'] ? ' · ' . Format::price( $d['renewal_cost'], $d['currency'], 'yr' ) : ''
			) . ( $d['auto_renew'] ? ' · ' . __( 'auto-renew on', 'tlders-domain-portfolio' ) : '' );
		}
		$sent = wp_mail(
			$to,
			/* translators: 1: site name, 2: count */
			sprintf( _n( '[%1$s] %2$d domain needs renewing', '[%1$s] %2$d domains need renewing', count( $due ), 'tlders-domain-portfolio' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), count( $due ) ),
			implode( "\n", $lines ) . "\n\n" . admin_url( 'edit.php?post_type=' . Portfolio::CPT )
		);
		if ( $sent ) {
			foreach ( $due as $item ) {
				update_post_meta( $item['domain']['id'], Portfolio::PREFIX . 'notified', $item['marker'] );
			}
		}
		return $sent ? count( $due ) : 0;
	}

	/* --------------------------------------------------------------- Dashboard */

	public function dashboard_widget(): void {
		if ( current_user_can( 'edit_posts' ) ) {
			wp_add_dashboard_widget( 'tlders_pf_widget', __( 'Domains expiring soon', 'tlders-domain-portfolio' ), array( $this, 'render_widget' ) );
		}
	}

	public function render_widget(): void {
		$soon = array_filter( Portfolio::all( $this->currency(), true ), static fn( $d ) => null !== $d['days_left'] && $d['days_left'] <= 90 );
		usort( $soon, static fn( $a, $b ) => $a['days_left'] <=> $b['days_left'] );
		if ( ! $soon ) {
			echo '<p>' . esc_html__( 'Nothing expires in the next 90 days.', 'tlders-domain-portfolio' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><tbody>';
			foreach ( array_slice( $soon, 0, 10 ) as $d ) {
				printf( '<tr><td><a href="%s">%s</a></td><td>%s</td></tr>', esc_url( (string) get_edit_post_link( $d['id'] ) ), esc_html( $d['domain'] ), wp_kses_post( $this->expiry_html( $d ) ) );
			}
			echo '</tbody></table>';
		}
		printf( '<p><a href="%s">%s</a></p>', esc_url( admin_url( 'edit.php?post_type=' . Portfolio::CPT ) ), esc_html__( 'All domains', 'tlders-domain-portfolio' ) );
	}

	/* ------------------------------------------------- Summary, import, export */

	protected function render_settings_extra(): void {
		/** TLDers Pro adds its tools for this plugin here. */
		do_action( 'tlders_pf_settings_extra', $this );
		foreach ( array_keys( $this->pro_features() ) as $id ) {
			if ( ! Features::can_use( $id ) ) {
				echo Features::locked( $id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in locked().
			}
		}
		$s = Portfolio::summary( Portfolio::all( $this->currency(), true ) );
		$money = static fn( array $by ) => $by ? implode( ' + ', array_map( static fn( $c, $v ) => Format::price( $v, $c ), array_keys( $by ), $by ) ) : '—';

		echo '<h2>' . esc_html__( 'Portfolio summary', 'tlders-domain-portfolio' ) . '</h2><table class="widefat striped" style="max-width:720px"><tbody>';
		$rows = array(
			__( 'Domains held', 'tlders-domain-portfolio' )                => (string) $s['count'],
			__( 'Yearly renewal cost', 'tlders-domain-portfolio' )         => $money( $s['renewal'] ),
			__( 'Invested (purchase prices)', 'tlders-domain-portfolio' )  => $money( $s['invested'] ),
			__( 'Estimated value', 'tlders-domain-portfolio' )             => $money( $s['value'] ),
			__( 'Expiring within 30 days', 'tlders-domain-portfolio' )     => (string) $s['expiring_30'],
			__( 'Expiring within 90 days', 'tlders-domain-portfolio' )     => (string) $s['expiring_90'],
			__( 'Already expired', 'tlders-domain-portfolio' )             => (string) $s['expired'],
			__( 'No expiry date yet', 'tlders-domain-portfolio' )          => (string) $s['unknown_expiry'],
			__( 'By registrar', 'tlders-domain-portfolio' )                => implode( ', ', array_map( static fn( $k, $v ) => "$k ($v)", array_keys( $s['registrars'] ), $s['registrars'] ) ) ?: '—',
			__( 'By extension', 'tlders-domain-portfolio' )                => implode( ', ', array_map( static fn( $k, $v ) => "$k ($v)", array_keys( $s['tlds'] ), $s['tlds'] ) ) ?: '—',
		);
		foreach ( $rows as $label => $value ) {
			printf( '<tr><th style="width:40%%">%s</th><td>%s</td></tr>', esc_html( $label ), esc_html( $value ) );
		}
		echo '</tbody></table>';

		$post_url = esc_url( admin_url( 'admin-post.php' ) );
		echo '<h2>' . esc_html__( 'Add domains', 'tlders-domain-portfolio' ) . '</h2>';
		printf(
			'<form method="post" action="%s"><input type="hidden" name="action" value="tlders_pf_bulk_add">%s<p><textarea name="domains" rows="5" class="large-text code" placeholder="example.com&#10;another-domain.io"></textarea></p><p class="description">%s</p>%s</form>',
			$post_url, // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
			wp_nonce_field( 'tlders_pf_bulk_add', '_wpnonce', true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built by WordPress core.
			esc_html__( 'One domain per line. Registrar, dates and name servers are filled from RDAP (the first 10 now, the rest by the daily refresh).', 'tlders-domain-portfolio' ),
			get_submit_button( __( 'Add domains', 'tlders-domain-portfolio' ), 'secondary', 'submit', false ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built by WordPress core.
		);

		echo '<h2>' . esc_html__( 'Import / export (CSV)', 'tlders-domain-portfolio' ) . '</h2>';
		printf(
			'<p><a class="button" href="%s">%s</a></p>',
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tlders_pf_export' ), 'tlders_pf_export' ) ),
			esc_html__( 'Download CSV', 'tlders-domain-portfolio' )
		);
		printf(
			'<form method="post" action="%s" enctype="multipart/form-data"><input type="hidden" name="action" value="tlders_pf_import">%s<input type="file" name="csv" accept=".csv,text/csv" required> %s<p class="description">%s</p></form>',
			$post_url, // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
			wp_nonce_field( 'tlders_pf_import', '_wpnonce', true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built by WordPress core.
			get_submit_button( __( 'Import CSV', 'tlders-domain-portfolio' ), 'secondary', 'submit', false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built by WordPress core.
			/* translators: %s column list */
			esc_html( sprintf( __( 'First row must be a header. Recognised columns: %s. Existing domains are updated; empty cells are ignored.', 'tlders-domain-portfolio' ), implode( ', ', Portfolio::csv_columns() ) ) )
		);
	}

	private function back( array $args ): void {
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . $this->page_slug() ) ) );
		exit;
	}

	public function bulk_add(): void {
		check_admin_referer( 'tlders_pf_bulk_add' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'tlders-domain-portfolio' ) );
		}
		$lines = preg_split( '/[\r\n,]+/', sanitize_textarea_field( wp_unslash( $_POST['domains'] ?? '' ) ) );
		$added = 0;
		$bad   = 0;
		$fresh = 0;
		foreach ( array_slice( array_filter( array_map( 'trim', $lines ) ), 0, 500 ) as $line ) {
			$existing = Domain::is_valid( strtolower( $line ) ) ? Portfolio::find( strtolower( $line ) ) : null;
			$id       = Portfolio::add( $line );
			if ( is_wp_error( $id ) ) {
				++$bad;
				continue;
			}
			if ( ! $existing ) {
				++$added;
				if ( $fresh < 10 ) {
					Portfolio::refresh( $id );
					++$fresh;
				}
			}
		}
		$this->back( array( 'tlders_pf_msg' => 'added', 'tlders_pf_n' => $added, 'tlders_pf_bad' => $bad ) );
	}

	/** Prevent spreadsheet formula injection when the CSV is opened in Excel/Sheets. */
	public static function csv_cell( $value ): string {
		$value = (string) $value;
		return '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ? "'" . $value : $value;
	}

	public function export_csv(): void {
		check_admin_referer( 'tlders_pf_export' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'tlders-domain-portfolio' ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="domains-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $out, Portfolio::csv_columns() );
		foreach ( Portfolio::all( $this->currency() ) as $d ) {
			$row = array();
			foreach ( Portfolio::csv_columns() as $col ) {
				$v     = $d[ $col ] ?? '';
				$row[] = self::csv_cell( 'auto_renew' === $col ? ( $v ? 'yes' : 'no' ) : $v );
			}
			fputcsv( $out, $row );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/** @return array{0:int,1:int} [imported, skipped] */
	public static function import_rows( array $rows ): array {
		$header = array_map( static fn( $h ) => strtolower( trim( (string) $h, " \t\n\r\0\x0B\xEF\xBB\xBF" ) ), (array) array_shift( $rows ) );
		$di     = array_search( 'domain', $header, true );
		if ( false === $di ) {
			return array( 0, count( $rows ) );
		}
		$ok   = 0;
		$skip = 0;
		foreach ( array_slice( $rows, 0, 5000 ) as $row ) {
			$values = array();
			foreach ( $header as $i => $col ) {
				if ( 'domain' !== $col && in_array( $col, Portfolio::csv_columns(), true ) && isset( $row[ $i ] ) ) {
					$v = ltrim( trim( (string) $row[ $i ] ), "'" );
					if ( 'auto_renew' === $col ) {
						$v = in_array( strtolower( $v ), array( '1', 'yes', 'true', 'y', 'on' ), true ) ? '1' : ( '' === $v ? '' : '0' );
						if ( '0' === $v ) {
							$v = ''; // Stored as "absent"; don't overwrite with false via add().
						}
					}
					$values[ $col ] = $v;
				}
			}
			$id = Portfolio::add( (string) ( $row[ $di ] ?? '' ), $values );
			is_wp_error( $id ) ? ++$skip : ++$ok;
		}
		return array( $ok, $skip );
	}

	public function import_csv(): void {
		check_admin_referer( 'tlders_pf_import' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'tlders-domain-portfolio' ) );
		}
		$tmp = isset( $_FILES['csv']['tmp_name'] ) ? (string) $_FILES['csv']['tmp_name'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! $tmp || ! is_uploaded_file( $tmp ) || filesize( $tmp ) > 5 * MB_IN_BYTES ) {
			$this->back( array( 'tlders_pf_msg' => 'importfail' ) );
		}
		$rows = array();
		$fh   = fopen( $tmp, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		while ( $fh && false !== ( $r = fgetcsv( $fh, 0, ',', '"', '\\' ) ) ) {
			$rows[] = $r;
		}
		if ( $fh ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		[ $ok, $skip ] = self::import_rows( $rows );
		$this->back( array( 'tlders_pf_msg' => 'imported', 'tlders_pf_n' => $ok, 'tlders_pf_bad' => $skip ) );
	}

	public function notices(): void {
		$msg = isset( $_GET['tlders_pf_msg'] ) ? sanitize_key( $_GET['tlders_pf_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $msg ) {
			return;
		}
		$n   = isset( $_GET['tlders_pf_n'] ) ? absint( $_GET['tlders_pf_n'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$bad = isset( $_GET['tlders_pf_bad'] ) ? absint( $_GET['tlders_pf_bad'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$of  = isset( $_GET['tlders_pf_of'] ) ? absint( $_GET['tlders_pf_of'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$texts = array(
			/* translators: 1: added, 2: invalid */
			'added'      => sprintf( __( 'Added %1$d domains. %2$d lines were not valid domain names.', 'tlders-domain-portfolio' ), $n, $bad ),
			/* translators: 1: imported, 2: skipped */
			'imported'   => sprintf( __( 'Imported %1$d rows. %2$d rows were skipped.', 'tlders-domain-portfolio' ), $n, $bad ),
			/* translators: 1: refreshed, 2: selected */
			'refreshed'  => sprintf( __( 'Refreshed %1$d of %2$d domains from RDAP.', 'tlders-domain-portfolio' ), $n, $of ),
			'importfail' => __( 'The CSV file could not be read (maximum 5 MB).', 'tlders-domain-portfolio' ),
		);
		if ( isset( $texts[ $msg ] ) ) {
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', 'importfail' === $msg ? 'error' : 'success', esc_html( $texts[ $msg ] ) );
		}
	}
}
