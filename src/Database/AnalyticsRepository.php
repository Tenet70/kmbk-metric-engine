<?php
/**
 * High-performance Analytics Repository for KMBK Metric Engine.
 *
 * Uses %i identifier placeholders and static prepared queries throughout.
 *
 * @package KMBKMetricEngine\Database
 */

declare(strict_types=1);

namespace KMBKMetricEngine\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AnalyticsRepository {

	public function pageviews_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'kmbkmt_pageviews';
	}

	public function daily_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'kmbkmt_daily_stats';
	}

	/**
	 * Record a single cookieless pageview.
	 *
	 * @param array<string, mixed> $data Sanitized pageview data.
	 * @return int Inserted hit ID.
	 */
	public function record_pageview( array $data ): int {
		global $wpdb;

		$table        = $this->pageviews_table();
		$session_hash = (string) ( $data['session_hash'] ?? '' );

		// Determine if this hit is the first pageview in this 30-minute session (entry page).
		$is_entry = 1;
		if ( '' !== $session_hash ) {
			$window_start = gmdate( 'Y-m-d H:i:s', time() - ( 35 * MINUTE_IN_SECONDS ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
			$existing = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE session_hash = %s AND created_at >= %s LIMIT 1',
					$table,
					$session_hash,
					$window_start
				)
			);
			if ( $existing > 0 ) {
				$is_entry = 0;
			}
		}

		$insert = array(
			'visitor_hash'    => substr( (string) ( $data['visitor_hash'] ?? '' ), 0, 16 ),
			'session_hash'    => substr( $session_hash, 0, 16 ),
			'url_path'        => substr( (string) ( $data['url_path'] ?? '/' ), 0, 500 ),
			'page_title'      => substr( (string) ( $data['page_title'] ?? '' ), 0, 255 ),
			'post_id'         => absint( $data['post_id'] ?? 0 ),
			'post_type'       => substr( sanitize_key( (string) ( $data['post_type'] ?? '' ) ), 0, 50 ),
			'referrer_domain' => substr( (string) ( $data['referrer_domain'] ?? '' ), 0, 191 ),
			'referrer_url'    => substr( (string) ( $data['referrer_url'] ?? '' ), 0, 500 ),
			'channel'         => substr( sanitize_key( (string) ( $data['channel'] ?? 'direct' ) ), 0, 32 ),
			'utm_source'      => substr( (string) ( $data['utm_source'] ?? '' ), 0, 120 ),
			'utm_medium'      => substr( (string) ( $data['utm_medium'] ?? '' ), 0, 120 ),
			'utm_campaign'    => substr( (string) ( $data['utm_campaign'] ?? '' ), 0, 150 ),
			'utm_term'        => substr( (string) ( $data['utm_term'] ?? '' ), 0, 150 ),
			'utm_content'     => substr( (string) ( $data['utm_content'] ?? '' ), 0, 150 ),
			'device_type'     => substr( sanitize_key( (string) ( $data['device_type'] ?? 'desktop' ) ), 0, 20 ),
			'browser'         => substr( (string) ( $data['browser'] ?? 'Unknown' ), 0, 50 ),
			'os'              => substr( (string) ( $data['os'] ?? 'Unknown' ), 0, 50 ),
			'screen_bucket'   => substr( (string) ( $data['screen_bucket'] ?? '' ), 0, 20 ),
			'country_code'    => substr( strtoupper( sanitize_key( (string) ( $data['country_code'] ?? '' ) ) ), 0, 8 ),
			'is_entry'        => $is_entry,
			'is_404'          => ! empty( $data['is_404'] ) ? 1 : 0,
			'engagement_sec'  => min( 3600, absint( $data['engagement_sec'] ?? 0 ) ),
			'scroll_depth'    => min( 100, absint( $data['scroll_depth'] ?? 0 ) ),
			'created_at'      => current_time( 'mysql', true ),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table.
		$wpdb->insert( $table, $insert );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Update active engagement time and max scroll depth for an existing pageview.
	 */
	public function update_engagement( int $hit_id, string $visitor_hash, int $engagement_sec, int $scroll_depth ): bool {
		if ( $hit_id <= 0 || '' === $visitor_hash ) {
			return false;
		}
		global $wpdb;
		$table          = $this->pageviews_table();
		$engagement_sec = min( 3600, max( 0, $engagement_sec ) );
		$scroll_depth   = min( 100, max( 0, $scroll_depth ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$updated = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET engagement_sec = GREATEST(engagement_sec, %d), scroll_depth = GREATEST(scroll_depth, %d) WHERE id = %d AND visitor_hash = %s',
				$table,
				$engagement_sec,
				$scroll_depth,
				$hit_id,
				substr( $visitor_hash, 0, 16 )
			)
		);

		return false !== $updated;
	}

	/**
	 * Compute top-level KPIs for a UTC datetime range with optional filters.
	 *
	 * @param array<string, string> $filters Optional filters: page, referrer, device, channel, utm_campaign.
	 * @return array<string, float|int>
	 */
	public function get_summary( string $start, string $end, array $filters = array() ): array {
		global $wpdb;
		$table        = $this->pageviews_table();
		$page         = (string) ( $filters['page'] ?? '' );
		$referrer     = (string) ( $filters['referrer'] ?? '' );
		$device       = (string) ( $filters['device'] ?? '' );
		$channel      = (string) ( $filters['channel'] ?? '' );
		$utm_campaign = (string) ( $filters['utm_campaign'] ?? '' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(*) AS pageviews,
					COUNT(DISTINCT visitor_hash) AS visitors,
					COUNT(DISTINCT session_hash) AS sessions,
					AVG(CASE WHEN engagement_sec > 0 THEN engagement_sec ELSE NULL END) AS avg_engagement,
					AVG(CASE WHEN scroll_depth > 0 THEN scroll_depth ELSE NULL END) AS avg_scroll
				FROM %i
				WHERE created_at >= %s AND created_at <= %s
					AND ( %s = '' OR url_path = %s )
					AND ( %s = '' OR referrer_domain = %s )
					AND ( %s = '' OR device_type = %s )
					AND ( %s = '' OR channel = %s )
					AND ( %s = '' OR utm_campaign = %s )",
				$table,
				$start,
				$end,
				$page,
				$page,
				$referrer,
				$referrer,
				$device,
				$device,
				$channel,
				$channel,
				$utm_campaign,
				$utm_campaign
			)
		);

		// Compute single-page bounced sessions (1 hit and < 10s active engagement).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$bounces = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM (
					SELECT session_hash
					FROM %i
					WHERE created_at >= %s AND created_at <= %s
						AND ( %s = '' OR url_path = %s )
						AND ( %s = '' OR referrer_domain = %s )
						AND ( %s = '' OR device_type = %s )
						AND ( %s = '' OR channel = %s )
						AND ( %s = '' OR utm_campaign = %s )
					GROUP BY session_hash
					HAVING COUNT(*) = 1 AND MAX(engagement_sec) < 10
				) AS bounced_sessions",
				$table,
				$start,
				$end,
				$page,
				$page,
				$referrer,
				$referrer,
				$device,
				$device,
				$channel,
				$channel,
				$utm_campaign,
				$utm_campaign
			)
		);

		$pageviews = $row ? (int) $row->pageviews : 0;
		$visitors  = $row ? (int) $row->visitors : 0;
		$sessions  = $row ? (int) $row->sessions : 0;

		return array(
			'pageviews'         => $pageviews,
			'visitors'          => $visitors,
			'sessions'          => $sessions,
			'views_per_session' => $sessions > 0 ? round( $pageviews / $sessions, 2 ) : 0.0,
			'bounce_rate'       => $sessions > 0 ? round( ( $bounces / $sessions ) * 100, 1 ) : 0.0,
			'avg_engagement'    => $row && null !== $row->avg_engagement ? round( (float) $row->avg_engagement, 1 ) : 0.0,
			'avg_scroll'        => $row && null !== $row->avg_scroll ? round( (float) $row->avg_scroll, 1 ) : 0.0,
		);
	}

	/**
	 * Fetch time-series buckets (hourly or daily) for charts.
	 *
	 * @param array<string, string> $filters Optional filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_timeseries( string $start, string $end, string $granularity = 'day', array $filters = array() ): array {
		global $wpdb;
		$table        = $this->pageviews_table();
		$page         = (string) ( $filters['page'] ?? '' );
		$referrer     = (string) ( $filters['referrer'] ?? '' );
		$device       = (string) ( $filters['device'] ?? '' );
		$channel      = (string) ( $filters['channel'] ?? '' );
		$utm_campaign = (string) ( $filters['utm_campaign'] ?? '' );
		$fmt          = 'hour' === $granularity ? '%Y-%m-%d %H:00' : '%Y-%m-%d';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					DATE_FORMAT(created_at, %s) AS bucket,
					COUNT(*) AS pageviews,
					COUNT(DISTINCT visitor_hash) AS visitors,
					COUNT(DISTINCT session_hash) AS sessions,
					ROUND(AVG(CASE WHEN engagement_sec > 0 THEN engagement_sec ELSE NULL END), 1) AS avg_engagement
				FROM %i
				WHERE created_at >= %s AND created_at <= %s
					AND ( %s = '' OR url_path = %s )
					AND ( %s = '' OR referrer_domain = %s )
					AND ( %s = '' OR device_type = %s )
					AND ( %s = '' OR channel = %s )
					AND ( %s = '' OR utm_campaign = %s )
				GROUP BY bucket
				ORDER BY bucket ASC",
				$fmt,
				$table,
				$start,
				$end,
				$page,
				$page,
				$referrer,
				$referrer,
				$device,
				$device,
				$channel,
				$channel,
				$utm_campaign,
				$utm_campaign
			)
		);

		$by_bucket = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$by_bucket[ (string) $r->bucket ] = array(
					'bucket'         => (string) $r->bucket,
					'pageviews'      => (int) $r->pageviews,
					'visitors'       => (int) $r->visitors,
					'sessions'       => (int) $r->sessions,
					'avg_engagement' => null !== $r->avg_engagement ? (float) $r->avg_engagement : 0.0,
				);
			}
		}

		// Fill empty time buckets so charts always render smoothly without gaps.
		$series    = array();
		$cursor    = strtotime( $start );
		$end_ts    = strtotime( $end );
		$step      = 'hour' === $granularity ? HOUR_IN_SECONDS : DAY_IN_SECONDS;
		$php_fmt   = 'hour' === $granularity ? 'Y-m-d H:00' : 'Y-m-d';
		$max_steps = 400;
		$steps     = 0;

		while ( false !== $cursor && false !== $end_ts && $cursor <= $end_ts && $steps < $max_steps ) {
			$key      = gmdate( $php_fmt, $cursor );
			$series[] = $by_bucket[ $key ] ?? array(
				'bucket'         => $key,
				'pageviews'      => 0,
				'visitors'       => 0,
				'sessions'       => 0,
				'avg_engagement' => 0.0,
			);
			$cursor  += $step;
			++$steps;
		}

		return $series;
	}

	/**
	 * Top pages with views, unique visitors, avg engagement time, scroll depth, and entries.
	 *
	 * @param array<string, string> $filters Optional filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_top_pages( string $start, string $end, int $limit = 20, array $filters = array() ): array {
		global $wpdb;
		$table        = $this->pageviews_table();
		$referrer     = (string) ( $filters['referrer'] ?? '' );
		$device       = (string) ( $filters['device'] ?? '' );
		$channel      = (string) ( $filters['channel'] ?? '' );
		$utm_campaign = (string) ( $filters['utm_campaign'] ?? '' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					url_path,
					MAX(page_title) AS page_title,
					MAX(post_id) AS post_id,
					MAX(post_type) AS post_type,
					COUNT(*) AS pageviews,
					COUNT(DISTINCT visitor_hash) AS visitors,
					SUM(is_entry) AS entries,
					ROUND(AVG(CASE WHEN engagement_sec > 0 THEN engagement_sec ELSE NULL END), 1) AS avg_engagement,
					ROUND(AVG(CASE WHEN scroll_depth > 0 THEN scroll_depth ELSE NULL END), 1) AS avg_scroll
				FROM %i
				WHERE created_at >= %s AND created_at <= %s
					AND is_404 = 0
					AND ( %s = '' OR referrer_domain = %s )
					AND ( %s = '' OR device_type = %s )
					AND ( %s = '' OR channel = %s )
					AND ( %s = '' OR utm_campaign = %s )
				GROUP BY url_path
				ORDER BY pageviews DESC
				LIMIT %d",
				$table,
				$start,
				$end,
				$referrer,
				$referrer,
				$device,
				$device,
				$channel,
				$channel,
				$utm_campaign,
				$utm_campaign,
				max( 1, min( 200, $limit ) )
			)
		);

		$result = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$result[] = array(
					'url_path'       => (string) $r->url_path,
					'page_title'     => (string) $r->page_title,
					'post_id'        => (int) $r->post_id,
					'post_type'      => (string) $r->post_type,
					'pageviews'      => (int) $r->pageviews,
					'visitors'       => (int) $r->visitors,
					'entries'        => (int) $r->entries,
					'avg_engagement' => null !== $r->avg_engagement ? (float) $r->avg_engagement : 0.0,
					'avg_scroll'     => null !== $r->avg_scroll ? (float) $r->avg_scroll : 0.0,
				);
			}
		}
		return $result;
	}

	/**
	 * Top referring domains.
	 *
	 * @param array<string, string> $filters Optional filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_top_referrers( string $start, string $end, int $limit = 20, array $filters = array() ): array {
		global $wpdb;
		$table        = $this->pageviews_table();
		$page         = (string) ( $filters['page'] ?? '' );
		$device       = (string) ( $filters['device'] ?? '' );
		$channel      = (string) ( $filters['channel'] ?? '' );
		$utm_campaign = (string) ( $filters['utm_campaign'] ?? '' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					CASE WHEN referrer_domain = '' THEN 'Direct / None' ELSE referrer_domain END AS label,
					referrer_domain AS raw_key,
					MAX(channel) AS channel,
					COUNT(*) AS pageviews,
					COUNT(DISTINCT visitor_hash) AS visitors
				FROM %i
				WHERE created_at >= %s AND created_at <= %s
					AND ( %s = '' OR url_path = %s )
					AND ( %s = '' OR device_type = %s )
					AND ( %s = '' OR channel = %s )
					AND ( %s = '' OR utm_campaign = %s )
				GROUP BY referrer_domain
				ORDER BY visitors DESC, pageviews DESC
				LIMIT %d",
				$table,
				$start,
				$end,
				$page,
				$page,
				$device,
				$device,
				$channel,
				$channel,
				$utm_campaign,
				$utm_campaign,
				max( 1, min( 200, $limit ) )
			)
		);

		$result = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$result[] = array(
					'label'     => (string) $r->label,
					'key'       => (string) $r->raw_key,
					'channel'   => (string) $r->channel,
					'pageviews' => (int) $r->pageviews,
					'visitors'  => (int) $r->visitors,
				);
			}
		}
		return $result;
	}

	/**
	 * Generic grouped breakdown for whitelisted dimensions (device_type, browser, os, channel, utm_*, etc.).
	 *
	 * @param array<string, string> $filters Optional filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_breakdown( string $column, string $start, string $end, int $limit = 15, array $filters = array() ): array {
		$allowed = array(
			'channel',
			'device_type',
			'browser',
			'os',
			'screen_bucket',
			'country_code',
			'post_type',
			'utm_source',
			'utm_medium',
			'utm_campaign',
			'utm_term',
			'utm_content',
		);

		if ( ! in_array( $column, $allowed, true ) ) {
			return array();
		}

		global $wpdb;
		$table        = $this->pageviews_table();
		$page         = (string) ( $filters['page'] ?? '' );
		$referrer     = (string) ( $filters['referrer'] ?? '' );
		$device       = (string) ( $filters['device'] ?? '' );
		$channel      = (string) ( $filters['channel'] ?? '' );
		$utm_campaign = (string) ( $filters['utm_campaign'] ?? '' );
		$exclude_blank = 0 === strpos( $column, 'utm_' ) || 'country_code' === $column || 'post_type' === $column ? 1 : 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					%i AS dim_key,
					COUNT(*) AS pageviews,
					COUNT(DISTINCT visitor_hash) AS visitors
				FROM %i
				WHERE created_at >= %s AND created_at <= %s
					AND ( %d = 0 OR %i != '' )
					AND ( %s = '' OR url_path = %s )
					AND ( %s = '' OR referrer_domain = %s )
					AND ( %s = '' OR device_type = %s )
					AND ( %s = '' OR channel = %s )
					AND ( %s = '' OR utm_campaign = %s )
				GROUP BY %i
				ORDER BY visitors DESC, pageviews DESC
				LIMIT %d",
				$column,
				$table,
				$start,
				$end,
				$exclude_blank,
				$column,
				$page,
				$page,
				$referrer,
				$referrer,
				$device,
				$device,
				$channel,
				$channel,
				$utm_campaign,
				$utm_campaign,
				$column,
				max( 1, min( 100, $limit ) )
			)
		);

		$result = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$key      = (string) $r->dim_key;
				$result[] = array(
					'key'       => $key,
					'label'     => '' !== $key ? $key : __( 'Unknown', 'kmbk-metric-engine' ),
					'pageviews' => (int) $r->pageviews,
					'visitors'  => (int) $r->visitors,
				);
			}
		}
		return $result;
	}

	/**
	 * Top entry (landing) pages.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_entry_pages( string $start, string $end, int $limit = 15 ): array {
		global $wpdb;
		$table = $this->pageviews_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT url_path, MAX(page_title) AS page_title, COUNT(*) AS entries, COUNT(DISTINCT visitor_hash) AS visitors
				FROM %i
				WHERE created_at >= %s AND created_at <= %s AND is_entry = 1 AND is_404 = 0
				GROUP BY url_path
				ORDER BY entries DESC
				LIMIT %d',
				$table,
				$start,
				$end,
				max( 1, min( 100, $limit ) )
			)
		);

		$result = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$result[] = array(
					'url_path'   => (string) $r->url_path,
					'page_title' => (string) $r->page_title,
					'entries'    => (int) $r->entries,
					'visitors'   => (int) $r->visitors,
				);
			}
		}
		return $result;
	}

	/**
	 * Top 404 Not Found URLs.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_404_pages( string $start, string $end, int $limit = 15 ): array {
		global $wpdb;
		$table = $this->pageviews_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT url_path, MAX(referrer_url) AS last_referrer, COUNT(*) AS hits, COUNT(DISTINCT visitor_hash) AS visitors
				FROM %i
				WHERE created_at >= %s AND created_at <= %s AND is_404 = 1
				GROUP BY url_path
				ORDER BY hits DESC
				LIMIT %d',
				$table,
				$start,
				$end,
				max( 1, min( 100, $limit ) )
			)
		);

		$result = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$result[] = array(
					'url_path'      => (string) $r->url_path,
					'last_referrer' => (string) $r->last_referrer,
					'hits'          => (int) $r->hits,
					'visitors'      => (int) $r->visitors,
				);
			}
		}
		return $result;
	}

	/**
	 * Author performance leaderboard by joining post_id to wp_posts.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_top_authors( string $start, string $end, int $limit = 15 ): array {
		global $wpdb;
		$table = $this->pageviews_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table joined with core posts/users.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT p.post_author AS author_id, COUNT(pv.id) AS pageviews, COUNT(DISTINCT pv.visitor_hash) AS visitors, COUNT(DISTINCT pv.post_id) AS posts_viewed
				FROM %i AS pv
				INNER JOIN %i AS p ON p.ID = pv.post_id
				WHERE pv.created_at >= %s AND pv.created_at <= %s AND pv.post_id > 0
				GROUP BY p.post_author
				ORDER BY pageviews DESC
				LIMIT %d',
				$table,
				$wpdb->posts,
				$start,
				$end,
				max( 1, min( 50, $limit ) )
			)
		);

		$result = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$user     = get_userdata( (int) $r->author_id );
				$result[] = array(
					'author_id'    => (int) $r->author_id,
					'author_name'  => $user ? $user->display_name : '#' . (int) $r->author_id,
					'pageviews'    => (int) $r->pageviews,
					'visitors'     => (int) $r->visitors,
					'posts_viewed' => (int) $r->posts_viewed,
				);
			}
		}
		return $result;
	}

	/**
	 * Fetch 30-day pageviews for a batch of post IDs (for Posts/Pages admin column).
	 *
	 * @param array<int, int> $post_ids Post IDs.
	 * @return array<int, int> Map of post_id => views.
	 */
	public function get_posts_views_batch( array $post_ids, int $days = 30 ): array {
		$ids = array_values( array_filter( array_map( 'absint', $post_ids ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		global $wpdb;
		$table   = $this->pageviews_table();
		$since   = gmdate( 'Y-m-d H:i:s', time() - ( max( 1, $days ) * DAY_IN_SECONDS ) );
		$id_list = implode( ',', $ids );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT post_id, COUNT(*) AS views FROM %i WHERE created_at >= %s AND FIND_IN_SET(post_id, %s) > 0 GROUP BY post_id',
				$table,
				$since,
				$id_list
			)
		);

		$map = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$map[ (int) $r->post_id ] = (int) $r->views;
			}
		}
		return $map;
	}

	/**
	 * Roll up a single YYYY-MM-DD date into the compact daily_stats summary table.
	 */
	public function rollup_date( string $date ): void {
		global $wpdb;
		$pv    = $this->pageviews_table();
		$daily = $this->daily_table();
		$start = $date . ' 00:00:00';
		$end   = $date . ' 23:59:59';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Daily summary rollup.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (stat_date, metric_type, metric_key, views, visitors, engagement_sum, scroll_sum)
				SELECT %s, 'page', LEFT(url_path, 191), COUNT(*), COUNT(DISTINCT visitor_hash), SUM(engagement_sec), SUM(scroll_depth)
				FROM %i
				WHERE created_at >= %s AND created_at <= %s
				GROUP BY LEFT(url_path, 191)
				ON DUPLICATE KEY UPDATE
					views = VALUES(views),
					visitors = VALUES(visitors),
					engagement_sum = VALUES(engagement_sum),
					scroll_sum = VALUES(scroll_sum)",
				$daily,
				$date,
				$pv,
				$start,
				$end
			)
		);
	}

	/**
	 * Prune raw pageview rows older than $days (retaining daily rollups).
	 */
	public function prune_older_than( int $days ): void {
		global $wpdb;
		$table  = $this->pageviews_table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( max( 7, $days ) * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled retention cleanup.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $table, $cutoff ) );
	}
}
