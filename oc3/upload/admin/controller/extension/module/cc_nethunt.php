<?php
require_once DIR_SYSTEM . 'library/ccnh/crypto.php';
require_once DIR_SYSTEM . 'library/ccnh/settings.php';
require_once DIR_SYSTEM . 'library/ccnh/logger.php';
require_once DIR_SYSTEM . 'library/ccnh/client.php';
require_once DIR_SYSTEM . 'library/ccnh/folder_provisioner.php';

/**
 * NetHunt Sync — admin controller (OpenCart 3.0.x).
 */
class ControllerExtensionModuleCcNethunt extends Controller {
	private $route = 'extension/module/cc_nethunt';

	private function jsonResponse($data) {
		if (ob_get_level() > 0) {
			ob_clean();
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($data));
	}

	public function index() {
		$this->load->language($this->route);
		$this->document->setTitle($this->language->get('heading_title'));

		$settings = new CcNhSettings($this->config);
		$all = $settings->all();

		$data = array();
		foreach (CcNhSettings::defaults() as $key => $default) {
			$data[$key] = $all[$key];
		}
		// Never echo the secret back; expose a "set" flag for the placeholder.
		$data['api_key_set'] = (isset($all['api_key']) ? $all['api_key'] : '') !== '' ? 1 : 0;
		$data['api_key'] = '';

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$ut = $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', 'user_token=' . $ut, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', 'user_token=' . $ut . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, 'user_token=' . $ut, true)),
		);
		$data['save']       = $this->url->link($this->route . '/save', 'user_token=' . $ut, true);
		$data['test']       = $this->url->link($this->route . '/test', 'user_token=' . $ut, true);
		$data['log']        = $this->url->link($this->route . '/log', 'user_token=' . $ut, true);
		$data['back']       = $this->url->link('marketplace/extension', 'user_token=' . $ut . '&type=module', true);
		$data['user_token'] = $ut;
		$data['cron_url']   = HTTP_CATALOG . 'index.php?route=extension/module/cc_nethunt/cronRetry';

		$data['header']      = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer']      = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save() {
		$this->load->language($this->route);
		if (!$this->user->hasPermission('modify', $this->route)) {
			$this->jsonResponse(array('error' => $this->language->get('error_permission')));
			return;
		}
		$post = $this->request->post;

		$data     = array();
		$plainKey = '';
		foreach (CcNhSettings::defaults() as $key => $default) {
			$field = 'module_cc_nethunt_' . $key;
			if (in_array($key, CcNhSettings::$secret_keys, true)) {
				$plain = trim((string)(isset($post[$field]) ? $post[$field] : ''));
				if ($plain !== '') {
					$plainKey     = $plain;
					$data[$field] = CcNhCrypto::encrypt($plain);        // new secret
				} else {
					$stored       = (string)$this->config->get($field); // keep existing (encrypted)
					$data[$field] = $stored;
					$plainKey     = $stored !== '' ? CcNhCrypto::decrypt($stored) : '';
				}
			} else {
				$data[$field] = isset($post[$field]) ? $post[$field] : $default;
			}
		}

		// With a token present, make sure the target NetHunt folder exists and
		// carries every canonical field (creates one when the id is empty), and
		// persist the field name => id map the Sender translates through.
		$provisionMsg = '';
		if ($plainKey !== '') {
			$folderId = trim((string)(isset($data['module_cc_nethunt_folder_id']) ? $data['module_cc_nethunt_folder_id'] : ''));
			// A changed folder id invalidates the stored map — rebuild either way.
			$label = (string)(isset($data['module_cc_nethunt_source_label']) ? $data['module_cc_nethunt_source_label'] : 'OpenCart');
			$prov  = CcNhFolderProvisioner::ensure($plainKey, $folderId, $label);
			if ($prov['ok']) {
				$data['module_cc_nethunt_folder_id'] = $prov['folder_id'];
				$data['module_cc_nethunt_field_map'] = json_encode($prov['field_map'], JSON_UNESCAPED_UNICODE);
				$provisionMsg = ' ' . $prov['message'];
			} else {
				$this->jsonResponse(array('error' => $this->language->get('error_folder') . ' ' . $prov['message']));
				return;
			}
		}

		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('module_cc_nethunt', $data);

		$this->jsonResponse(array('success' => $this->language->get('text_success') . $provisionMsg));
	}

	public function test() {
		$this->load->language($this->route);
		if (!$this->user->hasPermission('access', $this->route)) {
			$this->jsonResponse(array('error' => $this->language->get('error_permission')));
			return;
		}
		$settings = new CcNhSettings($this->config);

		// Use the token typed into the form when present, else the stored one.
		$key = trim((string)(isset($this->request->post['api_key']) ? $this->request->post['api_key'] : ''));
		if ($key === '') {
			$key = (string)$settings->get('api_key', '');
		}
		if ($key === '') {
			$this->jsonResponse(array('ok' => false, 'error' => 'API token empty'));
			return;
		}
		$client = new CcNhClient($key);
		$res    = $client->testConnection();
		$this->jsonResponse(array('ok' => (bool)$res['ok'], 'error' => $res['ok'] ? '' : $res['error']));
	}

	public function log() {
		$this->load->language($this->route);
		if (!$this->user->hasPermission('access', $this->route)) {
			$this->response->setOutput($this->language->get('error_permission'));
			return;
		}
		$logger = new CcNhLogger($this->db);
		$data['rows'] = $logger->recent(100);
		$data['user_token'] = $this->session->data['user_token'];
		$this->response->setOutput($this->load->view('extension/module/cc_nethunt_log', $data));
	}

	public function install() {
		$prefix = DB_PREFIX;
		$this->db->query("CREATE TABLE IF NOT EXISTS `{$prefix}cc_nethunt_sync` (
			`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			`order_id` BIGINT UNSIGNED NOT NULL,
			`external_id` VARCHAR(128) DEFAULT NULL,
			`status` VARCHAR(16) NOT NULL DEFAULT 'pending',
			`attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			`last_error` TEXT NULL,
			`request_excerpt` MEDIUMTEXT NULL,
			`response_excerpt` MEDIUMTEXT NULL,
			`created_at` DATETIME NOT NULL,
			`updated_at` DATETIME NOT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `order_id` (`order_id`),
			KEY `status` (`status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('cc_nethunt_order_history_added');
		$this->model_setting_event->addEvent('cc_nethunt_order_history_added', 'catalog/model/checkout/order/addOrderHistory/after', 'extension/module/cc_nethunt/orderHistoryAdded');

		// OpenCart 3 has no cron registry — the retry task is a plain URL shown on
		// the settings screen for the hosting crontab.

		$this->load->model('user/user_group');
		foreach (array('access', 'modify') as $type) {
			try {
				$this->model_user_user_group->addPermission((int)$this->user->getGroupId(), $type, $this->route);
			} catch (Exception $e) {
			}
		}
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('cc_nethunt_order_history_added');
		// Table preserved to keep sync history.
	}
}
