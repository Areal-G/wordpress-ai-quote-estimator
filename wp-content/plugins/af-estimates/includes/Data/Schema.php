<?php
/**
 * Database tables.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Table names and definitions. Bump VERSION whenever a definition changes; Installer::maybe_upgrade() then runs
 * dbDelta() once on the next request.
 */
final class Schema {

	public const VERSION        = '2';
	public const VERSION_OPTION = 'af_estimates_db_version';

	/**
	 * The leads table, with the site's prefix.
	 */
	public static function leads_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'af_leads';
	}

	/**
	 * The lead events table, with the site's prefix.
	 */
	public static function events_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'af_lead_events';
	}

	/**
	 * The rate-limit counters, with the site's prefix.
	 */
	public static function rate_limits_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'af_rate_limits';
	}

	/**
	 * CREATE TABLE statements in the format dbDelta() expects (two spaces before PRIMARY KEY, one key per line).
	 *
	 * @return list<string>
	 */
	public static function statements(): array {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();
		$leads   = self::leads_table();
		$events  = self::events_table();
		$limits  = self::rate_limits_table();

		return array(
			"CREATE TABLE {$leads} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  reference varchar(20) NOT NULL,
  token_hash char(64) NOT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'new',
  project_type varchar(20) NOT NULL,
  description text NOT NULL,
  home_built varchar(20) NOT NULL,
  start_window varchar(20) NOT NULL,
  zip varchar(10) NOT NULL,
  finish varchar(20) NOT NULL,
  name varchar(120) NOT NULL,
  email varchar(190) NOT NULL,
  phone varchar(30) NOT NULL DEFAULT '',
  answers longtext NULL,
  estimate longtext NULL,
  estimate_low int(10) unsigned NULL,
  estimate_high int(10) unsigned NULL,
  pricing varchar(10) NOT NULL,
  pricing_reason varchar(20) NOT NULL DEFAULT '',
  ai_meta longtext NULL,
  webhook_status varchar(10) NOT NULL DEFAULT 'pending',
  webhook_attempts smallint(5) unsigned NOT NULL DEFAULT 0,
  notes text NULL,
  consent_at datetime NOT NULL,
  visitor_hash char(64) NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY reference (reference),
  KEY status (status),
  KEY created_at (created_at),
  KEY email (email),
  KEY webhook_status (webhook_status)
) {$charset};",
			"CREATE TABLE {$events} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  lead_id bigint(20) unsigned NOT NULL,
  type varchar(30) NOT NULL,
  data longtext NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY lead_id (lead_id)
) {$charset};",
			"CREATE TABLE {$limits} (
  bucket varchar(64) NOT NULL,
  slot int(10) unsigned NOT NULL,
  hits int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (bucket,slot)
) {$charset};",
		);
	}
}
