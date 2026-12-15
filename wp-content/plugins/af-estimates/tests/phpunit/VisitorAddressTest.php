<?php
/**
 * Who a request comes from.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Tests;

use AlderFinch\Estimates\Http\Visitor_Address;

/**
 * The per-visitor limit key: REMOTE_ADDR, IPv6 per /64, and forwarded addresses only from trusted proxies.
 */
final class VisitorAddressTest extends Test_Case {

	/**
	 * Removes the proxy filter.
	 */
	public function tear_down(): void {
		remove_all_filters( 'af_estimates_trusted_proxies' );
		parent::tear_down();
	}

	/**
	 * Trusts the given proxy ranges.
	 *
	 * @param list<string> $ranges CIDR ranges.
	 */
	private static function trust( array $ranges ): void {
		add_filter( 'af_estimates_trusted_proxies', static fn(): array => $ranges );
	}

	public function test_ipv4_is_used_as_it_is(): void {
		$this->assertSame( '203.0.113.7', Visitor_Address::key( array( 'REMOTE_ADDR' => '203.0.113.7' ) ) );
	}

	public function test_ipv6_addresses_in_one_slash_64_share_a_key(): void {
		$first  = Visitor_Address::key( array( 'REMOTE_ADDR' => '2001:db8:1:2:aaaa::1' ) );
		$second = Visitor_Address::key( array( 'REMOTE_ADDR' => '2001:db8:1:2:ffff:ffff:ffff:ffff' ) );
		$other  = Visitor_Address::key( array( 'REMOTE_ADDR' => '2001:db8:1:3::1' ) );

		$this->assertSame( '2001:db8:1:2::/64', $first );
		$this->assertSame( $first, $second );
		$this->assertNotSame( $first, $other );
	}

	public function test_a_missing_or_bad_address_is_unknown(): void {
		$this->assertSame( 'unknown', Visitor_Address::key( array() ) );
		$this->assertSame( 'unknown', Visitor_Address::key( array( 'REMOTE_ADDR' => 'not an ip' ) ) );
	}

	public function test_forwarded_for_is_ignored_without_trusted_proxies(): void {
		$server = array(
			'REMOTE_ADDR'          => '203.0.113.7',
			'HTTP_X_FORWARDED_FOR' => '198.51.100.99',
		);

		$this->assertSame( '203.0.113.7', Visitor_Address::key( $server ) );
	}

	public function test_forwarded_for_names_the_visitor_behind_a_trusted_proxy(): void {
		self::trust( array( '10.0.0.0/8' ) );

		$server = array(
			'REMOTE_ADDR'          => '10.1.2.3',
			'HTTP_X_FORWARDED_FOR' => '192.0.2.1, 198.51.100.99, 10.0.0.5',
		);

		$this->assertSame( '198.51.100.99', Visitor_Address::key( $server ), 'The right-most untrusted hop is the visitor; anything left of it is client-supplied.' );
	}

	public function test_forwarded_for_from_an_untrusted_address_is_ignored(): void {
		self::trust( array( '10.0.0.0/8' ) );

		$server = array(
			'REMOTE_ADDR'          => '203.0.113.7',
			'HTTP_X_FORWARDED_FOR' => '198.51.100.99',
		);

		$this->assertSame( '203.0.113.7', Visitor_Address::key( $server ) );
	}

	public function test_a_trusted_proxy_without_a_usable_header_counts_as_itself(): void {
		self::trust( array( '10.0.0.0/8' ) );

		$this->assertSame( '10.1.2.3', Visitor_Address::key( array( 'REMOTE_ADDR' => '10.1.2.3' ) ) );
		$this->assertSame(
			'10.1.2.3',
			Visitor_Address::key(
				array(
					'REMOTE_ADDR'          => '10.1.2.3',
					'HTTP_X_FORWARDED_FOR' => 'garbage',
				)
			)
		);
	}

	public function test_cidr_ranges_match_both_families(): void {
		$this->assertTrue( Visitor_Address::in_ranges( '173.245.49.10', array( '173.245.48.0/20' ) ) );
		$this->assertFalse( Visitor_Address::in_ranges( '173.245.64.1', array( '173.245.48.0/20' ) ) );
		$this->assertTrue( Visitor_Address::in_ranges( '2400:cb00:1::1', array( '2400:cb00::/32' ) ) );
		$this->assertFalse( Visitor_Address::in_ranges( '2400:cb01::1', array( '2400:cb00::/32' ) ) );
		$this->assertTrue( Visitor_Address::in_ranges( '10.0.0.1', array( '10.0.0.1' ) ) );
		$this->assertFalse( Visitor_Address::in_ranges( '10.0.0.1', array( '2001:db8::/32', 'nonsense' ) ) );
	}

	/**
	 * The constant is defined in its own process, so other tests keep trusting no proxy.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_constant_takes_a_comma_separated_list(): void {
		if ( ! defined( Visitor_Address::TRUSTED_PROXIES_CONST ) ) {
			define( Visitor_Address::TRUSTED_PROXIES_CONST, '10.0.0.0/8, 172.16.0.0/12' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound -- The plugin's constant.
		}

		$this->assertSame( array( '10.0.0.0/8', '172.16.0.0/12' ), Visitor_Address::trusted_proxies() );
	}
}
