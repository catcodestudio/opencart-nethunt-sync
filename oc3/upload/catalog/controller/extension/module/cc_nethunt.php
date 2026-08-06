<?php
require_once DIR_SYSTEM . 'library/ccnh/settings.php';
require_once DIR_SYSTEM . 'library/ccnh/logger.php';
require_once DIR_SYSTEM . 'library/ccnh/order_mapper.php';
require_once DIR_SYSTEM . 'library/ccnh/sender.php';

/**
 * NetHunt Sync — storefront side (OpenCart 3.0.x): the order event handler
 * and the retry cron endpoint (OpenCart 3 has no cron registry).
 */
class ControllerExtensionModuleCcNethunt extends Controller {

	/**
	 * catalog/model/checkout/order/addOrderHistory/after
	 * args: [order_id, order_status_id, comment, notify]
	 */
	public function orderHistoryAdded(&$route, &$args, &$output) {
		$settings = new CcNhSettings($this->config);
		if ($settings->get('status', '0') !== '1' || !$settings->isConfigured()) {
			return;
		}

		$orderId  = (int)(isset($args[0]) ? $args[0] : 0);
		$statusId = (int)(isset($args[1]) ? $args[1] : 0);
		if ($orderId <= 0 || $statusId <= 0) {
			return;
		}

		if ((string)$settings->get('send_on', 'create') === 'status') {
			if ($statusId !== (int)$settings->get('trigger_status', 0)) {
				return;
			}
		}
		// send_on === 'create': fire on the first real status; the journal's
		// UNIQUE(order_id) key guarantees a single push per order.

		$this->load->model('checkout/order');
		$order = $this->model_checkout_order->getOrder($orderId);
		if (!$order) {
			return;
		}

		$payload = CcNhOrderMapper::build($this->db, $order, $settings);
		if (empty($payload['Products'])) {
			return;
		}

		$sender = new CcNhSender($this->db, $settings);
		$res    = $sender->send($orderId, $payload);
		$this->annotate($orderId, $statusId, $res);
	}

	/** Add an internal order note summarizing the sync result. */
	private function annotate($orderId, $statusId, $res) {
		if (!empty($res['skipped'])) {
			return;
		}
		$note = !empty($res['ok'])
			? 'NetHunt: OK' . (!empty($res['external_id']) ? ' #' . $res['external_id'] : '')
			: 'NetHunt: ' . (isset($res['error']) ? $res['error'] : 'error');

		$this->db->query("INSERT INTO `" . DB_PREFIX . "order_history` SET
			order_id = " . (int)$orderId . ",
			order_status_id = " . (int)$statusId . ",
			notify = 0,
			comment = '" . $this->db->escape($note) . "',
			date_added = NOW()");
	}

	/**
	 * Cron: retry failed pushes.
	 *   php index.php route=extension/module/cc_nethunt/cronRetry
	 */
	public function cronRetry() {
		$settings = new CcNhSettings($this->config);
		if ($settings->get('status', '0') !== '1' || $settings->get('retry_enabled', '1') !== '1' || !$settings->isConfigured()) {
			$this->response->setOutput('disabled');
			return;
		}

		if (!$this->authorized($settings)) {
			$this->response->setOutput('forbidden');
			return;
		}

		$logger = new CcNhLogger($this->db);
		$sender = new CcNhSender($this->db, $settings);
		$maxAtt = (int)$settings->get('max_attempts', 5);

		$this->load->model('checkout/order');

		$done = 0;
		foreach ($logger->retryable($maxAtt) as $row) {
			$orderId = (int)$row['order_id'];
			$order   = $this->model_checkout_order->getOrder($orderId);
			if (!$order) {
				continue;
			}
			$payload = CcNhOrderMapper::build($this->db, $order, $settings);
			if (empty($payload['Products'])) {
				continue;
			}
			$sender->send($orderId, $payload);
			$done++;
		}
		$this->response->setOutput('retried ' . $done);
	}

	/**
	 * The cron route is publicly reachable. When a token is configured, a direct
	 * URL hit must carry &token=<value>; an empty token leaves the endpoint open
	 * so an update never breaks someone's existing cron line.
	 */
	private function authorized($settings) {
		$expected = (string)$settings->get('cron_token', '');
		if ($expected === '') {
			return true;
		}
		$given = isset($this->request->get['token']) ? (string)$this->request->get['token'] : '';
		return hash_equals($expected, $given);
	}
}
