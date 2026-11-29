<?php
namespace TLDers\Portfolio;

use TLDers\Core\Domain;
use TLDers\Core\Fields;
use TLDers\Core\Format;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Domain portfolio data: one private "tlders_domain" post per domain name.
 */
final class Portfolio {

	public const CPT    = 'tlders_domain';
	public const TAX    = 'tlders_domain_group';
	public const PREFIX = '_tlders_pf_';

	public static function statuses(): array {
		return array(
			'active'    => __( 'Active', 'tlders-domain-portfolio' ),
			'developed' => __( 'Developed (live site)', 'tlders-domain-portfolio' ),
			'parked'    => __( 'Parked', 'tlders-domain-portfolio' ),
			'for-sale'  => __( 'For sale', 'tlders-domain-portfolio' ),
			'sold'      => __( 'Sold', 'tlders-domain-portfolio' ),
			'expired'   => __( 'Expired / dropped', 'tlders-domain-portfolio' ),
		);
	}

	public static function fields(): array {
		/** Domain fields (TLDers Pro adds sale price and sale date for the profit and loss report). */
		return (array) apply_filters( 'tlders_pf_fields', array(
			'registrar'       => array( 'group' => 'reg', 'type' => 'string', 'label' => __( 'Registrar', 'tlders-domain-portfolio' ), 'public' => false ),
			'registered'      => array( 'group' => 'reg', 'type' => 'date', 'label' => __( 'Registered on', 'tlders-domain-portfolio' ), 'public' => false ),
			'expires'         => array( 'group' => 'reg', 'type' => 'date', 'label' => __( 'Expires on', 'tlders-domain-portfolio' ), 'public' => false ),
			'auto_renew'      => array( 'group' => 'reg', 'type' => 'boolean', 'label' => __( 'Auto-renew is on', 'tlders-domain-portfolio' ), 'public' => false ),
			'nameservers'     => array( 'group' => 'reg', 'type' => 'textarea', 'label' => __( 'Name servers', 'tlders-domain-portfolio' ), 'public' => false ),
			'status'          => array( 'group' => 'money', 'type' => 'select', 'label' => __( 'Status', 'tlders-domain-portfolio' ), 'options' => self::statuses(), 'default' => 'active', 'public' => false ),
			'renewal_cost'    => array( 'group' => 'money', 'type' => 'number', 'label' => __( 'Renewal cost per year', 'tlders-domain-portfolio' ), 'public' => false ),
			'currency'        => array( 'group' => 'money', 'type' => 'string', 'label' => __( 'Currency', 'tlders-domain-portfolio' ), 'public' => false, 'help' => __( 'ISO code. Empty = site default.', 'tlders-domain-portfolio' ) ),
			'purchase_price'  => array( 'group' => 'money', 'type' => 'number', 'label' => __( 'Purchase price', 'tlders-domain-portfolio' ), 'public' => false ),
			'purchase_date'   => array( 'group' => 'money', 'type' => 'date', 'label' => __( 'Purchase date', 'tlders-domain-portfolio' ), 'public' => false ),
			'estimated_value' => array( 'group' => 'money', 'type' => 'number', 'label' => __( 'Estimated value', 'tlders-domain-portfolio' ), 'public' => false ),
			'notes'           => array( 'group' => 'money', 'type' => 'textarea', 'label' => __( 'Notes', 'tlders-domain-portfolio' ), 'public' => false ),
		) );
	}

	/** @param int|WP_Post $post */
	public static function get( $post, string $default_currency = 'USD' ): ?array {
		$post = get_post( $post );
		if ( ! $post || self::CPT !== $post->post_type ) {
			return null;
		}
		$d             = array( 'id' => $post->ID, 'domain' => $post->post_title ) + Fields::values( $post->ID, self::PREFIX, self::fields(), true );
		$d['currency'] = strtoupper( (string) $d['currency'] ) ?: $default_currency;
		$d['status']   = $d['status'] ?: 'active';
		$d['days_left'] = $d['expires'] ? Format::days_until( $d['expires'] ) : null;
		$d['refreshed'] = (string) get_post_meta( $post->ID, self::PREFIX . 'refreshed', true );
		$d['rdap_error'] = (string) get_post_meta( $post->ID, self::PREFIX . 'rdap_error', true );
		return $d;
	}

	/** Domains we still hold (not sold or dropped). */
	public static function all( string $default_currency = 'USD', bool $only_held = false ): array {
		$posts = get_posts( array( 'post_type' => self::CPT, 'post_status' => array( 'publish', 'private', 'draft' ), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
		$out   = array_map( static fn( $p ) => self::get( $p, $default_currency ), $posts );
		return $only_held ? array_values( array_filter( $out, static fn( $d ) => ! in_array( $d['status'], array( 'sold', 'expired' ), true ) ) ) : $out;
	}

	public static function find( string $domain ): ?int {
		$ids = get_posts( array( 'post_type' => self::CPT, 'post_status' => 'any', 'title' => $domain, 'numberposts' => 1, 'fields' => 'ids' ) );
		return $ids ? (int) $ids[0] : null;
	}

	/**
	 * Add a domain (or return the existing one).
	 *
	 * @return int|WP_Error Post ID.
	 */
	public static function add( string $raw, array $values = array() ) {
		$domain = Domain::normalize( $raw, true );
		if ( is_wp_error( $domain ) ) {
			return $domain;
		}
		$id = self::find( $domain );
		if ( ! $id ) {
			$id = wp_insert_post( array( 'post_type' => self::CPT, 'post_status' => 'publish', 'post_title' => $domain ), true );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
		}
		foreach ( self::fields() as $key => $field ) {
			if ( array_key_exists( $key, $values ) && '' !== $values[ $key ] ) {
				$v = Fields::sanitize( $field, $values[ $key ] );
				if ( '' !== $v ) {
					update_post_meta( $id, self::PREFIX . $key, $v );
				}
			}
		}
		return (int) $id;
	}

	/**
	 * Fill registrar/dates/nameservers from RDAP. Manual values are only overwritten by real registry data.
	 *
	 * @return true|WP_Error
	 */
	public static function refresh( int $id ) {
		$post = get_post( $id );
		if ( ! $post || self::CPT !== $post->post_type ) {
			return new WP_Error( 'tlders_pf_missing', 'Not found' );
		}
		$r = Rdap::lookup( $post->post_title );
		update_post_meta( $id, self::PREFIX . 'refreshed', gmdate( 'Y-m-d H:i' ) );
		if ( is_wp_error( $r ) ) {
			update_post_meta( $id, self::PREFIX . 'rdap_error', $r->get_error_message() );
			return $r;
		}
		delete_post_meta( $id, self::PREFIX . 'rdap_error' );
		foreach ( array( 'registrar', 'registered', 'expires' ) as $key ) {
			if ( '' !== $r[ $key ] ) {
				update_post_meta( $id, self::PREFIX . $key, $r[ $key ] );
			}
		}
		if ( $r['nameservers'] ) {
			update_post_meta( $id, self::PREFIX . 'nameservers', implode( "\n", $r['nameservers'] ) );
		}
		// RDAP status "client/server renew prohibited" does not tell us about auto-renew, so leave that flag alone.
		return true;
	}

	/** Totals for the summary page. */
	public static function summary( array $domains ): array {
		$s = array( 'count' => count( $domains ), 'renewal' => array(), 'invested' => array(), 'value' => array(), 'expiring_30' => 0, 'expiring_90' => 0, 'expired' => 0, 'registrars' => array(), 'tlds' => array(), 'unknown_expiry' => 0 );
		foreach ( $domains as $d ) {
			$c = $d['currency'];
			foreach ( array( 'renewal' => 'renewal_cost', 'invested' => 'purchase_price', 'value' => 'estimated_value' ) as $bucket => $field ) {
				if ( '' !== $d[ $field ] ) {
					$s[ $bucket ][ $c ] = ( $s[ $bucket ][ $c ] ?? 0 ) + (float) $d[ $field ];
				}
			}
			if ( null === $d['days_left'] ) {
				++$s['unknown_expiry'];
			} elseif ( $d['days_left'] < 0 ) {
				++$s['expired'];
			} else {
				$s['expiring_30'] += $d['days_left'] <= 30 ? 1 : 0;
				$s['expiring_90'] += $d['days_left'] <= 90 ? 1 : 0;
			}
			$reg                     = $d['registrar'] ?: __( 'Unknown', 'tlders-domain-portfolio' );
			$s['registrars'][ $reg ] = ( $s['registrars'][ $reg ] ?? 0 ) + 1;
			$tld                     = '.' . substr( $d['domain'], strrpos( $d['domain'], '.' ) + 1 );
			$s['tlds'][ $tld ]       = ( $s['tlds'][ $tld ] ?? 0 ) + 1;
		}
		arsort( $s['registrars'] );
		arsort( $s['tlds'] );
		return $s;
	}

	/**
	 * Domains whose expiry hits one of the reminder thresholds today and haven't been reminded for it.
	 *
	 * @param int[] $thresholds e.g. [60, 30, 7, 1]
	 * @return array<int, array{domain:array, threshold:int}>
	 */
	public static function due_reminders( array $domains, array $thresholds, bool $include_auto_renew ): array {
		rsort( $thresholds );
		$due = array();
		foreach ( $domains as $d ) {
			if ( null === $d['days_left'] || $d['days_left'] < 0 || ( $d['auto_renew'] && ! $include_auto_renew ) ) {
				continue;
			}
			// The smallest threshold that has been reached (e.g. 25 days left -> the 30-day reminder).
			$hit = null;
			foreach ( $thresholds as $t ) {
				if ( $d['days_left'] <= $t ) {
					$hit = $t;
				}
			}
			if ( null === $hit ) {
				continue;
			}
			$marker = $d['expires'] . ':' . $hit;
			if ( get_post_meta( $d['id'], self::PREFIX . 'notified', true ) === $marker ) {
				continue;
			}
			$due[] = array( 'domain' => $d, 'threshold' => $hit, 'marker' => $marker );
		}
		usort( $due, static fn( $a, $b ) => $a['domain']['days_left'] <=> $b['domain']['days_left'] );
		return $due;
	}

	public static function csv_columns(): array {
		return array( 'domain', 'registrar', 'registered', 'expires', 'auto_renew', 'status', 'renewal_cost', 'currency', 'purchase_price', 'purchase_date', 'estimated_value', 'notes' );
	}
}
