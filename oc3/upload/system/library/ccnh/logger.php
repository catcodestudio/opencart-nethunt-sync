<?php
/**
 * Sync-journal storage (OpenCart 3.x). One row per order_id; the UNIQUE key
 * makes syncing idempotent — a completed row short-circuits, so an order is
 * never pushed to NetHunt twice even if the event fires again.
 */
class CcNhLogger {
	private $db;

	public function __construct($db) {
		$this->db = $db;
	}

	public static function table() { return DB_PREFIX . 'cc_nethunt_sync'; }

	/** UTF-8 safe truncate that survives hosts without mbstring. */
	private static function cut($s, $len) {
		if (function_exists('mb_substr')) {
			return mb_substr($s, 0, $len);
		}
		return preg_match('/^.{0,' . (int)$len . '}/us', $s, $m) ? $m[0] : substr($s, 0, $len);
	}

	public function find($orderId) {
		$row = $this->db->query("SELECT * FROM `" . self::table() . "` WHERE order_id = " . (int)$orderId . " LIMIT 1")->row;
		return $row ? $row : null;
	}

	public function isCompleted($orderId) {
		$row = $this->find($orderId);
		return $row !== null && (isset($row['status']) ? $row['status'] : '') === 'completed';
	}

	/** Insert a pending row (or reset an existing non-completed one). Returns row id. */
	public function begin($orderId) {
		$existing = $this->find($orderId);
		if ($existing) {
			if ((isset($existing['status']) ? $existing['status'] : '') === 'completed') {
				return (int)$existing['id'];
			}
			$this->db->query("UPDATE `" . self::table() . "` SET status = 'pending', updated_at = NOW() WHERE id = " . (int)$existing['id']);
			return (int)$existing['id'];
		}
		$this->db->query("INSERT INTO `" . self::table() . "` SET
			order_id = " . (int)$orderId . ",
			status = 'pending',
			attempts = 0,
			created_at = NOW(),
			updated_at = NOW()");
		return (int)$this->db->getLastId();
	}

	public function complete($id, $externalId, $request, $response) {
		$this->db->query("UPDATE `" . self::table() . "` SET
			status = 'completed',
			external_id = '" . $this->db->escape($externalId) . "',
			last_error = '',
			attempts = attempts + 1,
			request_excerpt = '" . $this->db->escape(self::cut($request, 4000)) . "',
			response_excerpt = '" . $this->db->escape(self::cut($response, 4000)) . "',
			updated_at = NOW()
			WHERE id = " . (int)$id);
	}

	public function fail($id, $error, $request, $response) {
		$this->db->query("UPDATE `" . self::table() . "` SET
			status = 'failed',
			last_error = '" . $this->db->escape(self::cut($error, 1000)) . "',
			attempts = attempts + 1,
			request_excerpt = '" . $this->db->escape(self::cut($request, 4000)) . "',
			response_excerpt = '" . $this->db->escape(self::cut($response, 4000)) . "',
			updated_at = NOW()
			WHERE id = " . (int)$id);
	}

	/** Failed rows still under the attempt cap, for the retry cron. */
	public function retryable($maxAttempts, $limit = 50) {
		return $this->db->query("SELECT * FROM `" . self::table() . "`
			WHERE (status = 'failed' OR (status = 'pending' AND updated_at < DATE_SUB(NOW(), INTERVAL 1 HOUR)))
			AND attempts < " . (int)$maxAttempts . "
			ORDER BY updated_at ASC LIMIT " . (int)$limit)->rows;
	}

	public function recent($limit = 100) {
		return $this->db->query("SELECT * FROM `" . self::table() . "` ORDER BY id DESC LIMIT " . (int)$limit)->rows;
	}
}
