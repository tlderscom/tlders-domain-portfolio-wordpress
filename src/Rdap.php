<?php
namespace TLDers\Portfolio;

use TLDers\Core\Http;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal RDAP client: registrar, dates, status and nameservers for a registered domain.
 */
final class Rdap {

	private const BOOTSTRAP = 'https://data.iana.org/rdap/dns.json';

	/** @return array|WP_Error */
	public static function lookup( string $domain ) {
		$tld    = substr( $domain, strrpos( $domain, '.' ) + 1 );
		$server = self::server( $tld );
		if ( ! $server ) {
			return new WP_Error( 'tlders_pf_no_rdap', __( 'This TLD has no RDAP service. Enter the details by hand.', 'tlders-domain-portfolio' ) );
		}
		$data = Http::get_json( $server . 'domain/' . rawurlencode( $domain ), 6 * HOUR_IN_SECONDS, array( 'Accept' => 'application/rdap+json' ) );
		if ( is_wp_error( $data ) ) {
			return 'tlders_http_404' === $data->get_error_code()
				? new WP_Error( 'tlders_pf_unregistered', __( 'The registry says this domain is not registered.', 'tlders-domain-portfolio' ) )
				: $data;
		}
		return self::parse( $data );
	}

	public static function parse( array $data ): array {
		$events = array();
		foreach ( (array) ( $data['events'] ?? array() ) as $e ) {
			if ( ! empty( $e['eventAction'] ) && ! empty( $e['eventDate'] ) ) {
				$events[ $e['eventAction'] ] = substr( (string) $e['eventDate'], 0, 10 );
			}
		}
		$registrar = '';
		foreach ( (array) ( $data['entities'] ?? array() ) as $entity ) {
			if ( in_array( 'registrar', (array) ( $entity['roles'] ?? array() ), true ) ) {
				foreach ( (array) ( $entity['vcardArray'][1] ?? array() ) as $item ) {
					if ( 'fn' === ( $item[0] ?? '' ) && is_string( $item[3] ?? null ) ) {
						$registrar = $item[3];
					}
				}
				$registrar = $registrar ?: (string) ( $entity['handle'] ?? '' );
			}
		}
		$ns = array();
		foreach ( (array) ( $data['nameservers'] ?? array() ) as $n ) {
			if ( ! empty( $n['ldhName'] ) ) {
				$ns[] = strtolower( (string) $n['ldhName'] );
			}
		}
		return array(
			'registrar'   => sanitize_text_field( $registrar ),
			'registered'  => $events['registration'] ?? '',
			'expires'     => $events['expiration'] ?? '',
			'status'      => array_values( array_map( 'strval', (array) ( $data['status'] ?? array() ) ) ),
			'nameservers' => $ns,
		);
	}

	private static function server( string $tld ): ?string {
		$bootstrap = Http::get_json( self::BOOTSTRAP, DAY_IN_SECONDS );
		if ( is_wp_error( $bootstrap ) ) {
			return null;
		}
		foreach ( $bootstrap['services'] ?? array() as $service ) {
			if ( in_array( strtolower( $tld ), array_map( 'strtolower', (array) $service[0] ), true ) && ! empty( $service[1][0] ) ) {
				return trailingslashit( $service[1][0] );
			}
		}
		return null;
	}
}
