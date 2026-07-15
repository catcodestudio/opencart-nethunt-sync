<?php
namespace Opencart\Catalog\Controller\Extension\CcNethunt;

require_once DIR_EXTENSION . 'cc_nethunt/system/library/ccnh/settings.php';
require_once DIR_EXTENSION . 'cc_nethunt/system/library/ccnh/logger.php';
require_once DIR_EXTENSION . 'cc_nethunt/system/library/ccnh/order_mapper.php';
require_once DIR_EXTENSION . 'cc_nethunt/system/library/ccnh/sender.php';

use Opencart\System\Library\Ccnh\Settings;
use Opencart\System\Library\Ccnh\Logger;
use Opencart\System\Library\Ccnh\OrderMapper;
use Opencart\System\Library\Ccnh\Sender;

/**
 * Retry of failed NetHunt pushes. Registered as extension/cc_nethunt/cron.retry.
 */
class Cron extends \Opencart\System\Engine\Controller {

	public function retry(): void {
		$settings = new Settings($this->config);
		if ($settings->get('status', '0') !== '1' || $settings->get('retry_enabled', '1') !== '1' || !$settings->isConfigured()) {
			return;
		}

		$logger = new Logger($this->db);
		$sender = new Sender($this->db, $settings);
		$maxAtt = (int)$settings->get('max_attempts', 5);

		$this->load->model('checkout/order');

		foreach ($logger->retryable($maxAtt) as $row) {
			$orderId = (int)$row['order_id'];
			$order   = $this->model_checkout_order->getOrder($orderId);
			if (!$order) {
				continue;
			}
			$payload = OrderMapper::build($this->db, $order, $settings);
			if (empty($payload['Products'])) {
				continue;
			}
			$sender->send($orderId, $payload);
		}
	}
}
